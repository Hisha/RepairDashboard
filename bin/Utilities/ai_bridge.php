<?php

// RD-002 server-side AI bridge (bin/Utilities/ai_bridge.php).
// Posts chat requests to the Strata/Qwen4 server (config/ai.php, git-ignored)
// with the API key held server-side only; the browser never sees the key.
//
// Query-type routing: "dashboard" requests enable "strata_mcp": true so the DB
// tool (repairdb MCP server on K40AIServer) is offered to the model; "general"
// requests are answered normally with no DB tool call.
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

    // Keep only well-formed OpenAI-style messages. Caps history so a long
    // browser session cannot blow the context window or the POST body.
    protected function normalizeMessages($messages)
    {
        $allowed = ['user' => true, 'assistant' => true, 'system' => true];
        $out = [];
        if (!is_array($messages)) {
            return $out;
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
            if (strlen($content) > 32000) {
                $content = substr($content, 0, 32000);
            }
            if ($content === '') {
                continue;
            }
            $out[] = ['role' => $role, 'content' => $content];
            if (count($out) >= 40) {
                break;
            }
        }
        return $out;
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
