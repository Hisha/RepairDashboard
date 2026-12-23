<?php

// RD-002 server-side AI bridge (bin/Utilities/ai_bridge.php).
// Posts chat requests to the Strata/Qwen4 server (config/ai.php, git-ignored)
// with the API key held server-side only; the browser never sees the key.
//
// Query-type routing: "dashboard" requests enable "strata_mcp": true so the DB
// tool (repairdb MCP server on K40AIServer) is offered to the model; "general"
// requests are answered normally with no DB tool call.
//
// Queue position: poll GET /metrics for the live queue count and engine state.

class ai_bridge
{
    protected $host;
    protected $port;
    protected $apiKey;      // server-side only, never broadcast to the browser
    protected $model;
    
    protected $timeout = 120;   // curl timeout (seconds); the server's FIFO queue can hold a request
    
    public function __construct()
    {
        $configPath = APP_ROOT . '/config/ai.php';
        
        if (!file_exists($configPath)) {
            exit("AI configuration file not found: {$configPath}");
        }
        
        $config = require $configPath;
        
        $this->host   = $config['host']   ?? '';
        $this->port   = $config['port']   ?? 0;
        $this->apiKey = $config['api_key'] ?? '';
        $this->model  = $config['model']  ?? '';
    }
    
    // POST /v1/chat/completions: OpenAI-compatible, non-stream.
    // $question: the user's question. $queryType: "dashboard" (DB tool offered) or "general".
    public function ask($question, $queryType = 'general')
    {
        $messages = [['role' => 'user', 'content' => $question]];
        $body = [
            'messages' => $messages,
            'model'    => $this->model,
            'stream'   => false,
        ];
        // dashboard-data requests opt in to the MCP DB tool; general requests do not.
        if ($queryType === 'dashboard') {
            $body['strata_mcp'] = true;
        }
        
        $url = 'http://' . $this->host . ':' . $this->port . '/v1/chat/completions';
        
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $this->timeout);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->apiKey,
        ]);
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
}