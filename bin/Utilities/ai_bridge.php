<?php

// RD-002 server-side AI bridge (bin/Utilities/ai_bridge.php).
// Posts chat requests to the Strata/Qwen4 server (config/ai.php, git-ignored)
// with the API key held server-side only; the browser never sees the key.
//
// Query-type routing: "dashboard" requests enable "strata_mcp": true so the DB
// tool (repairdb MCP server on K40AIServer) is offered to the model; "general"
// requests are answered normally with no DB tool call.
//
// Schema catalog: dashboard requests prepend bin/Utilities/ai_schema.md (or
// config/ai_schema.md if present) as a system message so the model can SELECT
// against known tables instead of browsing information_schema every turn.
//
// Streaming: streamAsk() POSTs stream=true and forwards Strata's SSE bytes to
// the current PHP output buffer (aichat.php sets text/event-stream headers).
// Queue position: poll GET /metrics for the live queue count and engine state.

class ai_bridge
{
    protected $host;
    protected $port;
    protected $apiKey;      // server-side only, never broadcast to the browser
    protected $model;

    protected $timeout       = 120;   // curl timeout for non-stream ask()
    protected $streamTimeout = 300;   // thinking + MCP tool round-trips + answer

    const SCHEMA_MARKER = 'RepairDashboard schema catalog';

    public function __construct()
    {
        $configPath = APP_ROOT . '/config/ai.php';

        if (!file_exists($configPath)) {
            exit("AI configuration file not found: {$configPath}");
        }

        $config = require $configPath;

        $this->host   = $config['host']    ?? '';
        $this->port   = $config['port']    ?? 0;
        $this->apiKey = $config['api_key'] ?? '';
        $this->model  = $config['model']   ?? '';
    }

    public function modelName()
    {
        return $this->model;
    }

    // POST /v1/chat/completions: OpenAI-compatible, non-stream.
    // $question: the user's question. $queryType: "dashboard" (DB tool offered) or "general".
    public function ask($question, $queryType = 'general')
    {
        $messages = [['role' => 'user', 'content' => $question]];
        $body = $this->buildBody($messages, $queryType, false);

        $url = $this->completionsUrl();

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $this->timeout);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $this->authHeaders());
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));

        $resp = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code !== 200) {
            throw new RuntimeException("Strata server returned HTTP {$code}");
        }

        $data = json_decode($resp, true);
        if (!is_array($data)) {
            throw new RuntimeException("Strata server returned invalid JSON");
        }

        // standard OpenAI chat-completion shape: choices[0].message.content
        $choices = $data['choices'] ?? [];
        if (empty($choices)) {
            throw new RuntimeException("Strata server returned no choices");
        }
        $message = $choices[0]['message'] ?? [];
        $content = $message['content'] ?? '';

        return $content;
    }

    // POST /v1/chat/completions with stream=true. Writes raw SSE to the client.
    // $messages: list of ['role' => 'user'|'assistant'|'system', 'content' => string].
    // Emits a leading `event: queue` frame from /metrics, then proxies Strata.
    public function streamAsk($messages, $queryType = 'general')
    {
        $messages = $this->normalizeMessages($messages);
        if (empty($messages)) {
            $this->sseEvent('error', ['message' => 'No messages to send']);
            $this->sseEvent('done', new stdClass());
            return;
        }

        // Snapshot the FIFO so the UI can show "N ahead" before tokens start.
        try {
            $this->sseEvent('queue', $this->queueStatus());
        } catch (Exception $e) {
            $this->sseEvent('queue', [
                'queued' => null,
                'state'  => 'unknown',
                'error'  => $e->getMessage(),
            ]);
        }
        $this->flushOutput();

        $body = $this->buildBody($messages, $queryType, true);
        $url  = $this->completionsUrl();

        $httpCode = 0;
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $this->authHeaders());
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        curl_setopt($ch, CURLOPT_TIMEOUT, $this->streamTimeout);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, false);
        curl_setopt($ch, CURLOPT_HEADER, false);
        curl_setopt($ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
        curl_setopt($ch, CURLOPT_BUFFERSIZE, 256);
        curl_setopt($ch, CURLOPT_WRITEFUNCTION, function ($ch, $data) {
            if (connection_aborted()) {
                return 0; // abort the Strata request if the browser navigates away
            }
            echo $data;
            $this->flushOutput();
            return strlen($data);
        });

        $ok  = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err && !$ok) {
            $this->sseEvent('error', ['message' => 'Strata stream failed: ' . $err]);
        } elseif ($httpCode && $httpCode !== 200) {
            $this->sseEvent('error', ['message' => "Strata server returned HTTP {$httpCode}"]);
        }

        $this->sseEvent('done', new stdClass());
        $this->flushOutput();
    }

    // GET /metrics: the live queue count and engine state, for the queue-position display.
    public function queueStatus()
    {
        $url = 'http://' . $this->host . ':' . $this->port . '/metrics';

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Authorization: Bearer ' . $this->apiKey]);

        $resp = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code !== 200) {
            throw new RuntimeException("Strata server returned HTTP {$code} for /metrics");
        }

        $data = json_decode($resp, true);
        if (!is_array($data)) {
            throw new RuntimeException("Strata server returned invalid JSON for /metrics");
        }

        $live = $data['live'] ?? [];
        return [
            'queued' => $live['queued'] ?? 0,   // requests waiting ahead in the FIFO queue
            'state'  => $live['state'] ?? 'idle', // idle / reading / generating / unloaded
        ];
    }

    protected function completionsUrl()
    {
        return 'http://' . $this->host . ':' . $this->port . '/v1/chat/completions';
    }

    protected function authHeaders()
    {
        return [
            'Content-Type: application/json',
            'Accept: text/event-stream',
            'Authorization: Bearer ' . $this->apiKey,
        ];
    }

    protected function buildBody($messages, $queryType, $stream)
    {
        $messages = $this->normalizeMessages($messages);
        if ($queryType === 'dashboard') {
            $messages = $this->prependSchema($messages);
        }

        $body = [
            'messages' => $messages,
            'model'    => $this->model,
            'stream'   => (bool) $stream,
        ];
        // dashboard-data requests opt in to the MCP DB tool; general requests do not.
        if ($queryType === 'dashboard') {
            $body['strata_mcp'] = true;
        }
        return $body;
    }

    // Inject the schema catalog as the first system message so Qwen does not
    // spend a tool round-trip on information_schema. Skipped if already present
    // (e.g. a retried body) or if no catalog file is readable.
    protected function prependSchema($messages)
    {
        foreach ($messages as $m) {
            if (($m['role'] ?? '') === 'system'
                && strpos((string) ($m['content'] ?? ''), self::SCHEMA_MARKER) !== false) {
                return $messages;
            }
        }

        $schema = $this->loadSchemaCatalog();
        if ($schema === '') {
            return $messages;
        }

        array_unshift($messages, [
            'role'    => 'system',
            'content' => $schema,
        ]);
        return $messages;
    }

    // config/ai_schema.md wins (live dump). Otherwise bin/Utilities/ai_schema.md.
    protected function loadSchemaCatalog()
    {
        $candidates = [
            APP_ROOT . '/config/ai_schema.md',
            APP_ROOT . '/bin/Utilities/ai_schema.md',
        ];
        foreach ($candidates as $path) {
            if (!is_readable($path)) {
                continue;
            }
            $text = file_get_contents($path);
            if (!is_string($text) || trim($text) === '') {
                continue;
            }
            // Keep the catalog short: on a slow card, prefill time is ~linear
            // in prompt tokens. 8k chars ≈ a few seconds of READING, not 90+.
            if (strlen($text) > 8000) {
                $text = substr($text, 0, 8000) . "\n\n[schema truncated — shorten config/ai_schema.md]";
            }
            return $text;
        }
        return '';
    }

    // Keep only well-formed OpenAI-style messages. Caps history so a long
    // browser session cannot blow the context window or the POST body.
    // System messages are preserved; the cap applies to user/assistant turns.
    protected function normalizeMessages($messages)
    {
        $allowed = ['user' => true, 'assistant' => true, 'system' => true];
        $system  = [];
        $turns   = [];
        if (!is_array($messages)) {
            return [];
        }
        foreach ($messages as $m) {
            if (!is_array($m)) {
                continue;
            }
            $role = isset($m['role']) ? (string) $m['role'] : '';
            if (!isset($allowed[$role])) {
                continue;
            }
            $content = $m['content'] ?? '';
            if (is_array($content) || is_object($content)) {
                $content = json_encode($content);
            }
            if (!is_string($content)) {
                $content = (string) $content;
            }
            $maxLen = ($role === 'system') ? 8000 : 16000;
            if (strlen($content) > $maxLen) {
                $content = substr($content, 0, $maxLen);
            }
            if ($content === '') {
                continue;
            }
            $row = ['role' => $role, 'content' => $content];
            if ($role === 'system') {
                $system[] = $row;
            } else {
                $turns[] = $row;
            }
        }
        if (count($turns) > 40) {
            $turns = array_slice($turns, -40);
        }
        return array_merge($system, $turns);
    }

    protected function sseEvent($event, $data)
    {
        echo 'event: ' . $event . "\n";
        echo 'data: ' . json_encode($data) . "\n\n";
    }

    protected function flushOutput()
    {
        if (function_exists('ob_get_level') && ob_get_level() > 0) {
            @ob_flush();
        }
        @flush();
    }
}
