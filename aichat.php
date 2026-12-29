<?php
// RD-002 AI chat page (aichat.php) on RepairDashboard.
// Open to all dashboard users (no login/auth). The API key is held server-side
// (config/ai.php, git-ignored); the browser never sees it. Query-type selector
// routes dashboard-data requests (DB tool + schema catalog) vs general questions.
//
// Streaming: POST application/json to this same script. The bridge proxies
// Strata's SSE (thinking / tool activity / answer tokens) to the browser so
// the UI can render the model working instead of a spinner.

require_once __DIR__ . '/bootstrap.php';
require_once APP_ROOT . '/bin/Utilities/ai_bridge.php';

$bridge = new ai_bridge();

$contentType = $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '';
$isJsonPost  = $_SERVER['REQUEST_METHOD'] === 'POST'
    && stripos($contentType, 'application/json') !== false;
$action = isset($_GET['action']) ? $_GET['action'] : '';

// Live queue/engine snapshot for the status pill (polled by the page).
if ($action === 'queue' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    try {
        echo json_encode($bridge->queueStatus());
    } catch (Exception $e) {
        http_response_code(502);
        echo json_encode(['error' => $e->getMessage(), 'queued' => null, 'state' => 'unknown']);
    }
    exit;
}

// Streaming chat: JSON body { messages, query_type }. Do not include menu.php.
if ($isJsonPost) {
    if (function_exists('session_status') && session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    @ini_set('output_buffering', 'off');
    @ini_set('zlib.output_compression', false);
    @ini_set('implicit_flush', '1');
    while (function_exists('ob_get_level') && ob_get_level() > 0) {
        @ob_end_flush();
    }

    header('Content-Type: text/event-stream; charset=utf-8');
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    header('Connection: keep-alive');
    header('X-Accel-Buffering: no');
    header('Content-Encoding: none');

    $raw     = file_get_contents('php://input');
    $payload = json_decode($raw, true);
    if (!is_array($payload)) {
        echo "event: error\ndata: " . json_encode(['message' => 'Invalid JSON body']) . "\n\n";
        echo "event: done\ndata: {}\n\n";
        exit;
    }

    $queryType = (isset($payload['query_type']) && $payload['query_type'] === 'general')
        ? 'general'
        : 'dashboard';
    $messages = isset($payload['messages']) && is_array($payload['messages'])
        ? $payload['messages']
        : [];
    if (isset($payload['question']) && is_string($payload['question']) && $payload['question'] !== '') {
        $messages[] = ['role' => 'user', 'content' => $payload['question']];
    }

    try {
        $bridge->streamAsk($messages, $queryType);
    } catch (Exception $e) {
        echo "event: error\ndata: " . json_encode(['message' => $e->getMessage()]) . "\n\n";
        echo "event: done\ndata: {}\n\n";
    }
    exit;
}

$modelName = $bridge->modelName();

include 'menu.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>AI Chat — MESC Dashboard</title>
    <style>
        :root {
            --ai-navy: #0b1f33;
            --ai-navy-2: #14324c;
            --ai-ink: #1a2332;
            --ai-muted: #5c6b7a;
            --ai-line: #e2e8f0;
            --ai-bg: #eef2f6;
            --ai-card: #ffffff;
            --ai-accent: #1d4e89;
            --ai-accent-2: #2b6cb0;
            --ai-gold: #c9a227;
            --ai-think: #5b4fc9;
            --ai-tool: #0f766e;
            --ai-ok: #2f855a;
            --ai-err: #c53030;
            --ai-user: #0b1f33;
            --ai-radius: 12px;
            --ai-shadow: 0 8px 24px rgba(11, 31, 51, 0.08);
        }
        .ai-shell {
            font-family: "Segoe UI", Arial, Helvetica, sans-serif;
            color: var(--ai-ink);
            max-width: 980px;
            margin: 12px auto 24px;
            padding: 0 12px;
            box-sizing: border-box;
        }
        .ai-card {
            background: var(--ai-card);
            border: 1px solid var(--ai-line);
            border-radius: 14px;
            box-shadow: var(--ai-shadow);
            display: flex;
            flex-direction: column;
            height: calc(100vh - 130px);
            min-height: 560px;
            overflow: hidden;
        }
        .ai-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 14px 18px;
            background: linear-gradient(180deg, var(--ai-navy) 0%, var(--ai-navy-2) 100%);
            color: #fff;
        }
        .ai-head-left {
            display: flex;
            align-items: center;
            gap: 12px;
            min-width: 0;
        }
        .ai-mark {
            width: 36px;
            height: 36px;
            border-radius: 9px;
            background: rgba(201, 162, 39, 0.18);
            border: 1px solid rgba(201, 162, 39, 0.45);
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .ai-head h3 {
            margin: 0;
            font-size: 16px;
            font-weight: 650;
            letter-spacing: 0.01em;
        }
        .ai-head p {
            margin: 2px 0 0;
            font-size: 12px;
            color: rgba(255,255,255,0.68);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .ai-head-right {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-shrink: 0;
        }
        .ai-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 11px;
            font-weight: 600;
            letter-spacing: 0.02em;
            padding: 5px 10px;
            border-radius: 999px;
            background: rgba(255,255,255,0.08);
            border: 1px solid rgba(255,255,255,0.14);
            color: #e2e8f0;
            text-transform: uppercase;
        }
        .ai-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #718096;
            box-shadow: 0 0 0 0 rgba(47, 133, 90, 0.0);
        }
        .ai-dot.idle { background: #68d391; }
        .ai-dot.generating, .ai-dot.reading {
            background: #f6e05e;
            animation: ai-pulse 1.4s ease-in-out infinite;
        }
        .ai-dot.unloaded, .ai-dot.unknown { background: #fc8181; }
        @keyframes ai-pulse {
            0%, 100% { box-shadow: 0 0 0 0 rgba(246, 224, 94, 0.55); }
            50% { box-shadow: 0 0 0 6px rgba(246, 224, 94, 0); }
        }
        .ai-icon-btn {
            appearance: none;
            background: rgba(255,255,255,0.08);
            border: 1px solid rgba(255,255,255,0.14);
            color: #fff;
            border-radius: 8px;
            padding: 6px 10px;
            font-size: 12px;
            cursor: pointer;
        }
        .ai-icon-btn:hover { background: rgba(255,255,255,0.16); }
        .ai-thread {
            flex: 1;
            overflow-y: auto;
            padding: 18px 20px 8px;
            background: linear-gradient(180deg, #f7f9fc 0%, #eef2f6 100%);
        }
        .ai-empty {
            max-width: 560px;
            margin: 36px auto 0;
            text-align: center;
            color: var(--ai-muted);
        }
        .ai-empty h4 {
            margin: 0 0 8px;
            color: var(--ai-navy);
            font-size: 18px;
        }
        .ai-empty p { margin: 0 0 18px; font-size: 13px; line-height: 1.5; }
        .ai-examples {
            display: grid;
            gap: 8px;
            text-align: left;
        }
        .ai-ex {
            background: #fff;
            border: 1px solid var(--ai-line);
            border-radius: 10px;
            padding: 10px 12px;
            font-size: 13px;
            color: var(--ai-ink);
            cursor: pointer;
            transition: border-color 0.15s, box-shadow 0.15s;
        }
        .ai-ex:hover {
            border-color: var(--ai-accent-2);
            box-shadow: 0 2px 8px rgba(29, 78, 137, 0.12);
        }
        .ai-ex small {
            display: block;
            color: var(--ai-muted);
            font-size: 11px;
            margin-top: 3px;
        }
        .ai-row {
            display: flex;
            margin: 0 0 16px;
        }
        .ai-row.user { justify-content: flex-end; }
        .ai-bubble {
            max-width: 78%;
            background: var(--ai-user);
            color: #fff;
            padding: 10px 14px;
            border-radius: 14px 14px 4px 14px;
            font-size: 14px;
            line-height: 1.5;
            white-space: pre-wrap;
            word-wrap: break-word;
        }
        .ai-asst {
            width: 100%;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .ai-think, .ai-tool, .ai-answer, .ai-error {
            background: #fff;
            border: 1px solid var(--ai-line);
            border-radius: 10px;
            overflow: hidden;
        }
        .ai-think {
            border-left: 3px solid var(--ai-think);
        }
        .ai-think-toggle {
            width: 100%;
            display: flex;
            align-items: center;
            gap: 8px;
            background: #f5f3ff;
            border: 0;
            padding: 8px 12px;
            cursor: pointer;
            font-size: 12px;
            font-weight: 650;
            color: var(--ai-think);
            text-align: left;
        }
        .ai-think-toggle .chev {
            margin-left: auto;
            transition: transform 0.15s;
        }
        .ai-think.collapsed .ai-think-body { display: none; }
        .ai-think.collapsed .chev { transform: rotate(-90deg); }
        .ai-think-body {
            padding: 10px 12px 12px;
            font-size: 12.5px;
            line-height: 1.55;
            color: #4a5568;
            white-space: pre-wrap;
            word-wrap: break-word;
            font-family: ui-monospace, "Cascadia Code", "Segoe UI Mono", Consolas, monospace;
            max-height: 280px;
            overflow-y: auto;
            background: #fafaff;
        }
        .ai-cursor::after {
            content: "▍";
            display: inline;
            color: var(--ai-accent-2);
            animation: ai-blink 1s steps(1) infinite;
        }
        @keyframes ai-blink { 50% { opacity: 0; } }
        .ai-tool {
            border-left: 3px solid var(--ai-tool);
        }
        .ai-tool-head {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 8px 12px;
            background: #f0fdfa;
            font-size: 12px;
            font-weight: 650;
            color: var(--ai-tool);
        }
        .ai-tool-head .ai-tool-name {
            font-family: ui-monospace, Consolas, monospace;
            font-weight: 700;
        }
        .ai-badge {
            margin-left: auto;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            padding: 2px 7px;
            border-radius: 999px;
            background: #ccfbf1;
            color: var(--ai-tool);
        }
        .ai-badge.running {
            background: #fefcbf;
            color: #975a16;
        }
        .ai-badge.done {
            background: #c6f6d5;
            color: var(--ai-ok);
        }
        .ai-tool-body {
            padding: 8px 12px 12px;
            font-size: 12px;
        }
        .ai-tool-body pre {
            margin: 0;
            padding: 8px 10px;
            background: #0b1f33;
            color: #e2e8f0;
            border-radius: 6px;
            overflow-x: auto;
            font-family: ui-monospace, Consolas, monospace;
            font-size: 11.5px;
            line-height: 1.45;
            white-space: pre-wrap;
            word-break: break-word;
        }
        .ai-tool-result {
            margin-top: 8px;
            padding: 8px 10px;
            background: #f7fafc;
            border: 1px dashed var(--ai-line);
            border-radius: 6px;
            color: #4a5568;
            white-space: pre-wrap;
            max-height: 180px;
            overflow: auto;
            font-family: ui-monospace, Consolas, monospace;
            font-size: 11.5px;
        }
        .ai-answer {
            padding: 12px 16px 14px;
            font-size: 14.5px;
            line-height: 1.6;
        }
        .ai-answer .ai-md > *:first-child { margin-top: 0; }
        .ai-answer .ai-md > *:last-child { margin-bottom: 0; }
        .ai-answer h1, .ai-answer h2, .ai-answer h3 {
            color: var(--ai-navy);
            margin: 14px 0 8px;
            line-height: 1.25;
        }
        .ai-answer h1 { font-size: 1.25em; }
        .ai-answer h2 { font-size: 1.12em; }
        .ai-answer h3 { font-size: 1.02em; }
        .ai-answer p { margin: 0 0 10px; }
        .ai-answer ul, .ai-answer ol { margin: 0 0 10px; padding-left: 1.3em; }
        .ai-answer li { margin: 0 0 4px; }
        .ai-answer a { color: var(--ai-accent-2); }
        .ai-answer code {
            font-family: ui-monospace, Consolas, monospace;
            font-size: 0.88em;
            background: #edf2f7;
            padding: 1px 5px;
            border-radius: 4px;
        }
        .ai-answer pre.ai-code {
            background: #0b1f33;
            color: #e2e8f0;
            padding: 10px 12px;
            border-radius: 8px;
            overflow-x: auto;
            margin: 8px 0 12px;
        }
        .ai-answer pre.ai-code code {
            background: none;
            color: inherit;
            padding: 0;
            font-size: 12px;
        }
        .ai-code-lang {
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #a0aec0;
            margin-bottom: 6px;
        }
        .ai-answer table {
            border-collapse: collapse;
            width: 100%;
            margin: 8px 0 12px;
            font-size: 13px;
        }
        .ai-answer th, .ai-answer td {
            border: 1px solid var(--ai-line);
            padding: 6px 8px;
            text-align: left;
        }
        .ai-answer th {
            background: #edf2f7;
            color: var(--ai-navy);
            font-weight: 650;
        }
        .ai-answer tr:nth-child(even) td { background: #f8fafc; }
        .ai-answer-actions {
            display: flex;
            gap: 8px;
            padding: 0 4px 2px;
        }
        .ai-mini {
            appearance: none;
            background: transparent;
            border: 1px solid var(--ai-line);
            border-radius: 6px;
            font-size: 11px;
            padding: 3px 8px;
            color: var(--ai-muted);
            cursor: pointer;
        }
        .ai-mini:hover { border-color: var(--ai-accent-2); color: var(--ai-accent); }
        .ai-error {
            border-left: 3px solid var(--ai-err);
            padding: 10px 12px;
            color: var(--ai-err);
            font-size: 13px;
            background: #fff5f5;
        }
        .ai-statusline {
            font-size: 12px;
            color: var(--ai-muted);
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 2px 2px 4px;
        }
        .ai-spin {
            width: 12px;
            height: 12px;
            border: 2px solid #cbd5e0;
            border-top-color: var(--ai-accent-2);
            border-radius: 50%;
            animation: ai-spin 0.7s linear infinite;
        }
        @keyframes ai-spin { to { transform: rotate(360deg); } }
        .ai-composer {
            border-top: 1px solid var(--ai-line);
            background: #fff;
            padding: 12px 14px 14px;
        }
        .ai-modes {
            display: flex;
            gap: 6px;
            margin-bottom: 8px;
        }
        .ai-mode {
            appearance: none;
            border: 1px solid var(--ai-line);
            background: #fff;
            border-radius: 999px;
            padding: 5px 12px;
            font-size: 12px;
            font-weight: 600;
            color: var(--ai-muted);
            cursor: pointer;
        }
        .ai-mode.active {
            background: var(--ai-navy);
            border-color: var(--ai-navy);
            color: #fff;
        }
        .ai-hint {
            font-size: 11px;
            color: var(--ai-muted);
            margin: 0 0 8px 2px;
        }
        .ai-input-row {
            display: flex;
            gap: 8px;
            align-items: flex-end;
        }
        .ai-input-row textarea {
            flex: 1;
            resize: none;
            min-height: 44px;
            max-height: 160px;
            padding: 10px 12px;
            border: 1px solid #c5d0dc;
            border-radius: 10px;
            font-family: inherit;
            font-size: 14px;
            line-height: 1.4;
            outline: none;
        }
        .ai-input-row textarea:focus {
            border-color: var(--ai-accent-2);
            box-shadow: 0 0 0 3px rgba(43, 108, 176, 0.15);
        }
        .ai-send, .ai-stop {
            appearance: none;
            border: 0;
            border-radius: 10px;
            padding: 10px 16px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            min-width: 84px;
            height: 44px;
        }
        .ai-send {
            background: var(--ai-navy);
            color: #fff;
        }
        .ai-send:hover { background: var(--ai-navy-2); }
        .ai-send:disabled {
            opacity: 0.45;
            cursor: not-allowed;
        }
        .ai-stop {
            background: #fff5f5;
            color: var(--ai-err);
            border: 1px solid #feb2b2;
        }
        .ai-foot {
            display: flex;
            justify-content: space-between;
            margin-top: 6px;
            font-size: 11px;
            color: var(--ai-muted);
        }
        @media (max-width: 640px) {
            .ai-card { height: calc(100vh - 90px); min-height: 0; }
            .ai-bubble { max-width: 92%; }
            .ai-head p { display: none; }
        }
    </style>
</head>
<body>
    <div class="ai-shell">
        <div class="ai-card">
            <div class="ai-head">
                <div class="ai-head-left">
                    <div class="ai-mark" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
                            <path d="M12 3l2.2 6.4H21l-5.4 3.9 2.1 6.5L12 16.9 6.3 19.8l2.1-6.5L3 9.4h6.8L12 3z" fill="#c9a227"/>
                        </svg>
                    </div>
                    <div>
                        <h3>AI Chat</h3>
                        <p>Strata · <?= htmlspecialchars($modelName !== '' ? $modelName : 'Qwen4') ?> · RepairDashboard</p>
                    </div>
                </div>
                <div class="ai-head-right">
                    <span class="ai-pill" id="aiQueuePill" title="Live engine / queue from /metrics">
                        <span class="ai-dot unknown" id="aiDot"></span>
                        <span id="aiQueueLabel">connecting</span>
                    </span>
                    <button type="button" class="ai-icon-btn" id="aiClearBtn" title="Clear conversation">Clear</button>
                </div>
            </div>

            <div class="ai-thread" id="aiThread"></div>

            <div class="ai-composer">
                <div class="ai-modes">
                    <button type="button" class="ai-mode active" data-mode="dashboard" id="modeDashboard">Dashboard data</button>
                    <button type="button" class="ai-mode" data-mode="general" id="modeGeneral">General question</button>
                </div>
                <p class="ai-hint" id="aiHint">Dashboard data sends a local schema catalog and a read-only SELECT/search tool. The model should query data directly — not browse information_schema. General questions skip the DB tool.</p>
                <div class="ai-input-row">
                    <textarea id="aiQuestion" rows="2" placeholder="Ask about repairs, NIINs, backorders, shipments…"></textarea>
                    <button type="button" class="ai-send" id="aiSendBtn">Ask</button>
                    <button type="button" class="ai-stop" id="aiStopBtn" hidden>Stop</button>
                </div>
                <div class="ai-foot">
                    <span>Enter to send · Shift+Enter for a new line</span>
                    <span id="aiFootStatus"></span>
                </div>
            </div>
        </div>
    </div>

<script>
(function () {
    const STREAM_URL = 'aichat.php';
    const QUEUE_URL  = 'aichat.php?action=queue';
    const STORAGE_KEY = 'rd002_ai_chat_v1';

    const thread   = document.getElementById('aiThread');
    const input    = document.getElementById('aiQuestion');
    const sendBtn  = document.getElementById('aiSendBtn');
    const stopBtn  = document.getElementById('aiStopBtn');
    const clearBtn = document.getElementById('aiClearBtn');
    const hint     = document.getElementById('aiHint');
    const foot     = document.getElementById('aiFootStatus');
    const pillLbl  = document.getElementById('aiQueueLabel');
    const pillDot  = document.getElementById('aiDot');

    const HINTS = {
        dashboard: 'Dashboard data sends a local schema catalog and a read-only SELECT/search tool. The model should query data directly — not browse information_schema. General questions skip the DB tool.',
        general:   'General questions are answered from the model only — the RepairDashboard database tool is not offered.'
    };

    const EXAMPLES = [
        { q: 'How many open backorders are currently on the dashboard?', mode: 'dashboard', label: 'Open backorders', sub: 'Dashboard data' },
        { q: 'List the top NIINs by backorder quantity this fiscal year.', mode: 'dashboard', label: 'Top NIINs by backorder', sub: 'Dashboard data' },
        { q: 'Summarize recent shipments and any notable delays.', mode: 'dashboard', label: 'Recent shipments', sub: 'Dashboard data' },
        { q: 'What is the difference between a NIIN and an NSN?', mode: 'general', label: 'NIIN vs NSN', sub: 'General' }
    ];

    let queryType = 'dashboard';
    let messages  = [];
    let abortCtl  = null;
    let busy      = false;
    let queueTimer = null;

    function esc(s) {
        return String(s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function renderMarkdown(src) {
        if (!src) return '';
        const fences = [];
        let text = String(src).replace(/```([a-zA-Z0-9_+-]*)\n?([\s\S]*?)```/g, function (_, lang, code) {
            const i = fences.length;
            const langHtml = lang ? '<div class="ai-code-lang">' + esc(lang) + '</div>' : '';
            fences.push('<pre class="ai-code">' + langHtml + '<code>' + esc(code.replace(/\n$/, '')) + '</code></pre>');
            return '\u0000FENCE' + i + '\u0000';
        });

        const blocks = text.split(/\n{2,}/);
        const html = blocks.map(function (block) {
            const t = block.replace(/^\n+|\n+$/g, '');
            if (!t) return '';
            if (/^\u0000FENCE\d+\u0000$/.test(t.trim())) return t.trim();

            const rows = t.split('\n');
            if (rows.length >= 2 && /^\s*\|/.test(rows[0]) && /^\s*\|?\s*:?-{3,}/.test(rows[1])) {
                const parseRow = function (row) {
                    return row.replace(/^\s*\|/, '').replace(/\|\s*$/, '').split('|').map(function (c) {
                        return c.trim();
                    });
                };
                const head = parseRow(rows[0]);
                const body = rows.slice(2).filter(function (r) { return /\|/.test(r); }).map(parseRow);
                let tbl = '<table><thead><tr>' + head.map(function (c) { return '<th>' + inlineMd(c) + '</th>'; }).join('') + '</tr></thead><tbody>';
                body.forEach(function (r) {
                    tbl += '<tr>' + r.map(function (c) { return '<td>' + inlineMd(c) + '</td>'; }).join('') + '</tr>';
                });
                return tbl + '</tbody></table>';
            }

            if (/^#{1,3} /.test(t)) {
                return t.split('\n').map(function (line) {
                    const m = /^(#{1,3})\s+(.*)$/.exec(line);
                    if (!m) return '<p>' + inlineMd(line) + '</p>';
                    const tag = 'h' + m[1].length;
                    return '<' + tag + '>' + inlineMd(m[2]) + '</' + tag + '>';
                }).join('');
            }

            if (/^\s*([-*] |\d+\. )/.test(t)) {
                const isOl = /^\s*\d+\. /.test(t);
                const tag = isOl ? 'ol' : 'ul';
                const items = t.split('\n').map(function (line) {
                    return line.replace(/^\s*([-*] |\d+\. )/, '');
                }).filter(Boolean);
                return '<' + tag + '>' + items.map(function (i) { return '<li>' + inlineMd(i) + '</li>'; }).join('') + '</' + tag + '>';
            }

            return '<p>' + inlineMd(t).replace(/\n/g, '<br>') + '</p>';
        }).join('');

        return html.replace(/\u0000FENCE(\d+)\u0000/g, function (_, i) {
            return fences[Number(i)] || '';
        });
    }

    function inlineMd(s) {
        s = esc(s);
        s = s.replace(/`([^`]+)`/g, '<code>$1</code>');
        s = s.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
        s = s.replace(/\*([^*]+)\*/g, '<em>$1</em>');
        s = s.replace(/\[([^\]]+)\]\((https?:[^)]+)\)/g, '<a href="$2" target="_blank" rel="noopener noreferrer">$1</a>');
        return s;
    }

    function prettyJson(str) {
        try {
            return JSON.stringify(JSON.parse(str), null, 2);
        } catch (e) {
            return str;
        }
    }

    function extractTextParts(content) {
        const out = { text: '', thinking: '' };
        if (content == null) return out;
        if (typeof content === 'string') { out.text = content; return out; }
        if (Array.isArray(content)) {
            content.forEach(function (p) {
                if (typeof p === 'string') { out.text += p; return; }
                if (!p || typeof p !== 'object') return;
                const t = p.type || '';
                if (t === 'thinking' || t === 'reasoning' || t === 'thought') {
                    out.thinking += p.thinking || p.reasoning || p.text || p.content || '';
                } else {
                    out.text += p.text || (typeof p.content === 'string' ? p.content : '') || '';
                }
            });
            return out;
        }
        if (typeof content === 'object') {
            out.text = content.text || (typeof content.content === 'string' ? content.content : '') || '';
            out.thinking = content.thinking || content.reasoning || '';
            return out;
        }
        out.text = String(content);
        return out;
    }

    // Stream <think>…</think> (Qwen) even when the server puts it in delta.content.
    function ThinkSplitter() {
        this.inThink = false;
        this.hold = '';
    }
    ThinkSplitter.prototype.push = function (chunk) {
        const thinking = [];
        const answer = [];
        let s = this.hold + (chunk || '');
        this.hold = '';
        while (s.length) {
            if (this.inThink) {
                const end = s.indexOf('</think>');
                if (end === -1) {
                    const lt = s.lastIndexOf('<');
                    if (lt !== -1 && '</think>'.indexOf(s.slice(lt)) === 0) {
                        thinking.push(s.slice(0, lt));
                        this.hold = s.slice(lt);
                    } else {
                        thinking.push(s);
                    }
                    break;
                }
                thinking.push(s.slice(0, end));
                s = s.slice(end + 8);
                this.inThink = false;
                if (s.charAt(0) === '\n') s = s.slice(1);
            } else {
                const start = s.indexOf('<think>');
                if (start === -1) {
                    const lt = s.lastIndexOf('<');
                    if (lt !== -1 && '<think>'.indexOf(s.slice(lt)) === 0) {
                        answer.push(s.slice(0, lt));
                        this.hold = s.slice(lt);
                    } else {
                        answer.push(s);
                    }
                    break;
                }
                answer.push(s.slice(0, start));
                s = s.slice(start + 7);
                this.inThink = true;
                if (s.charAt(0) === '\n') s = s.slice(1);
            }
        }
        return { thinking: thinking.join(''), answer: answer.join('') };
    };

    function save() {
        try {
            sessionStorage.setItem(STORAGE_KEY, JSON.stringify({ queryType: queryType, messages: messages }));
        } catch (e) {}
    }
    function load() {
        try {
            const raw = sessionStorage.getItem(STORAGE_KEY);
            if (!raw) return;
            const data = JSON.parse(raw);
            if (data && Array.isArray(data.messages)) messages = data.messages;
            if (data && (data.queryType === 'general' || data.queryType === 'dashboard')) {
                queryType = data.queryType;
            }
        } catch (e) {}
    }

    function setMode(mode) {
        queryType = mode === 'general' ? 'general' : 'dashboard';
        document.querySelectorAll('.ai-mode').forEach(function (btn) {
            btn.classList.toggle('active', btn.getAttribute('data-mode') === queryType);
        });
        hint.textContent = HINTS[queryType];
        save();
    }

    function setBusy(on) {
        busy = on;
        sendBtn.disabled = on;
        sendBtn.hidden = on;
        stopBtn.hidden = !on;
        input.disabled = on;
    }

    function setQueue(q) {
        if (!q) return;
        const state = (q.state || 'unknown').toLowerCase();
        pillDot.className = 'ai-dot ' + state.replace(/[^a-z]/g, '');
        const n = q.queued;
        if (n == null) {
            pillLbl.textContent = state;
        } else if (state === 'idle' && Number(n) === 0) {
            pillLbl.textContent = 'idle';
        } else {
            pillLbl.textContent = state + ' · ' + n + ' queued';
        }
    }

    async function pollQueue() {
        try {
            const r = await fetch(QUEUE_URL, { cache: 'no-store' });
            if (!r.ok) throw new Error('queue http ' + r.status);
            setQueue(await r.json());
        } catch (e) {
            pillDot.className = 'ai-dot unknown';
            pillLbl.textContent = 'offline';
        }
    }

    function emptyState() {
        const wrap = document.createElement('div');
        wrap.className = 'ai-empty';
        wrap.id = 'aiEmpty';
        wrap.innerHTML = '<h4>Talk to the RepairDashboard model</h4>' +
            '<p>Ask a dashboard question to search live data, or switch to General for anything else. Reasoning, tool calls, and the answer stream in as Strata works.</p>';
        const grid = document.createElement('div');
        grid.className = 'ai-examples';
        EXAMPLES.forEach(function (ex) {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'ai-ex';
            b.innerHTML = esc(ex.label) + '<small>' + esc(ex.sub) + '</small>';
            b.addEventListener('click', function () {
                setMode(ex.mode);
                input.value = ex.q;
                autoGrow();
                input.focus();
            });
            grid.appendChild(b);
        });
        wrap.appendChild(grid);
        return wrap;
    }

    function renderHistory() {
        thread.innerHTML = '';
        if (!messages.length) {
            thread.appendChild(emptyState());
            return;
        }
        messages.forEach(function (m) {
            if (m.role === 'user') appendUser(m.content, false);
            else if (m.role === 'assistant') appendAssistantStatic(m.content);
        });
        thread.scrollTop = thread.scrollHeight;
    }

    function appendUser(text, scroll) {
        const empty = document.getElementById('aiEmpty');
        if (empty) empty.remove();
        const row = document.createElement('div');
        row.className = 'ai-row user';
        const bub = document.createElement('div');
        bub.className = 'ai-bubble';
        bub.textContent = text;
        row.appendChild(bub);
        thread.appendChild(row);
        if (scroll !== false) thread.scrollTop = thread.scrollHeight;
    }

    function appendAssistantStatic(content) {
        const ui = makeAssistantUI();
        const split = new ThinkSplitter().push(content);
        if (split.thinking) {
            ui.think.classList.remove('collapsed');
            ui.think.hidden = false;
            ui.thinkBody.textContent = split.thinking.trim();
            ui.thinkLabel.textContent = 'Reasoning';
            ui.think.classList.add('collapsed');
        }
        if (split.answer.trim()) {
            ui.answer.hidden = false;
            ui.md.innerHTML = renderMarkdown(split.answer.trim());
            ui.actions.hidden = false;
        }
        thread.appendChild(ui.root);
        return ui;
    }

    function makeAssistantUI() {
        const root = document.createElement('div');
        root.className = 'ai-row';
        const col = document.createElement('div');
        col.className = 'ai-asst';

        const status = document.createElement('div');
        status.className = 'ai-statusline';
        status.innerHTML = '<span class="ai-spin"></span><span class="ai-status-text">Queued on Strata…</span>';

        const think = document.createElement('div');
        think.className = 'ai-think';
        think.hidden = true;
        const thinkBtn = document.createElement('button');
        thinkBtn.type = 'button';
        thinkBtn.className = 'ai-think-toggle';
        thinkBtn.innerHTML = '<span class="ai-think-label">Thinking</span><span class="chev">▾</span>';
        const thinkBody = document.createElement('div');
        thinkBody.className = 'ai-think-body ai-cursor';
        think.appendChild(thinkBtn);
        think.appendChild(thinkBody);
        thinkBtn.addEventListener('click', function () {
            think.classList.toggle('collapsed');
        });

        const tools = document.createElement('div');
        tools.className = 'ai-tools';

        const answer = document.createElement('div');
        answer.className = 'ai-answer';
        answer.hidden = true;
        const md = document.createElement('div');
        md.className = 'ai-md ai-cursor';
        answer.appendChild(md);

        const actions = document.createElement('div');
        actions.className = 'ai-answer-actions';
        actions.hidden = true;
        const copyBtn = document.createElement('button');
        copyBtn.type = 'button';
        copyBtn.className = 'ai-mini';
        copyBtn.textContent = 'Copy answer';
        actions.appendChild(copyBtn);

        const err = document.createElement('div');
        err.className = 'ai-error';
        err.hidden = true;

        col.appendChild(status);
        col.appendChild(think);
        col.appendChild(tools);
        col.appendChild(answer);
        col.appendChild(actions);
        col.appendChild(err);
        root.appendChild(col);

        const ui = {
            root: root,
            status: status,
            statusText: status.querySelector('.ai-status-text'),
            think: think,
            thinkLabel: thinkBtn.querySelector('.ai-think-label'),
            thinkBody: thinkBody,
            tools: tools,
            toolMap: {},
            toolArgs: {},
            answer: answer,
            md: md,
            actions: actions,
            err: err,
            copyBtn: copyBtn,
            started: Date.now(),
            thinking: '',
            content: '',
            splitter: new ThinkSplitter()
        };

        copyBtn.addEventListener('click', function () {
            const text = ui.content || ui.md.innerText || '';
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(function () {
                    copyBtn.textContent = 'Copied';
                    setTimeout(function () { copyBtn.textContent = 'Copy answer'; }, 1200);
                });
            }
        });
        return ui;
    }

    function stickBottom() {
        const near = thread.scrollHeight - thread.scrollTop - thread.clientHeight < 80;
        if (near) thread.scrollTop = thread.scrollHeight;
    }

    function setStatus(ui, text, spinning) {
        ui.status.hidden = !text;
        ui.statusText.textContent = text || '';
        const spin = ui.status.querySelector('.ai-spin');
        if (spin) spin.style.display = spinning ? '' : 'none';
    }

    function upsertTool(ui, spec) {
        const key = String(spec.index != null ? spec.index : (spec.id || spec.name || '0'));
        let card = ui.toolMap[key];
        if (!card) {
            card = document.createElement('div');
            card.className = 'ai-tool';
            card.innerHTML =
                '<div class="ai-tool-head">' +
                    '<span>Tool</span>' +
                    '<span class="ai-tool-name"></span>' +
                    '<span class="ai-badge running">running</span>' +
                '</div>' +
                '<div class="ai-tool-body"><pre></pre><div class="ai-tool-result" hidden></div></div>';
            ui.tools.appendChild(card);
            ui.toolMap[key] = card;
        }
        if (spec.name) card.querySelector('.ai-tool-name').textContent = spec.name;
        const badge = card.querySelector('.ai-badge');
        if (spec.status === 'done' || spec.result) {
            badge.textContent = 'done';
            badge.className = 'ai-badge done';
        } else {
            badge.textContent = spec.status || 'running';
            badge.className = 'ai-badge running';
        }
        if (spec.arguments != null && spec.arguments !== '') {
            card.querySelector('pre').textContent = prettyJson(spec.arguments);
        }
        if (spec.result != null && spec.result !== '') {
            const res = card.querySelector('.ai-tool-result');
            res.hidden = false;
            res.textContent = typeof spec.result === 'string' ? spec.result : JSON.stringify(spec.result, null, 2);
        }
        stickBottom();
        return card;
    }

    function applyDelta(ui, delta) {
        if (!delta || typeof delta !== 'object') return;

        const reason = delta.reasoning_content || delta.reasoning || delta.thinking || delta.thoughts || '';
        if (reason) {
            ui.thinking += reason;
            ui.think.hidden = false;
            ui.think.classList.remove('collapsed');
            ui.thinkBody.textContent = ui.thinking;
            ui.thinkLabel.textContent = 'Thinking';
            setStatus(ui, 'Thinking…', true);
        }

        let rawContent = delta.content;
        if (rawContent != null) {
            const parts = extractTextParts(rawContent);
            if (parts.thinking) {
                ui.thinking += parts.thinking;
                ui.think.hidden = false;
                ui.think.classList.remove('collapsed');
                ui.thinkBody.textContent = ui.thinking;
                ui.thinkLabel.textContent = 'Thinking';
                setStatus(ui, 'Thinking…', true);
            }
            rawContent = parts.text;
        }

        if (typeof rawContent === 'string' && rawContent.length) {
            const split = ui.splitter.push(rawContent);
            if (split.thinking) {
                ui.thinking += split.thinking;
                ui.think.hidden = false;
                ui.think.classList.remove('collapsed');
                ui.thinkBody.textContent = ui.thinking;
                ui.thinkLabel.textContent = 'Thinking';
                setStatus(ui, 'Thinking…', true);
            }
            if (split.answer) {
                ui.content += split.answer;
                ui.answer.hidden = false;
                ui.md.innerHTML = renderMarkdown(ui.content);
                setStatus(ui, 'Writing answer…', true);
                if (ui.thinking && !ui._collapsedOnce) {
                    ui._collapsedOnce = true;
                    const secs = Math.max(1, Math.round((Date.now() - ui.started) / 1000));
                    ui.thinkLabel.textContent = 'Reasoning · ' + secs + 's';
                    ui.think.classList.add('collapsed');
                    ui.thinkBody.classList.remove('ai-cursor');
                }
            }
        }

        if (Array.isArray(delta.tool_calls)) {
            delta.tool_calls.forEach(function (tc) {
                const fn = tc.function || tc;
                const idx = tc.index != null ? tc.index : (tc.id || 0);
                const key = String(idx);
                if (fn.arguments) {
                    ui.toolArgs[key] = (ui.toolArgs[key] || '') + fn.arguments;
                }
                const existingName = ui.toolMap[key]
                    ? ui.toolMap[key].querySelector('.ai-tool-name').textContent
                    : '';
                upsertTool(ui, {
                    index: idx,
                    id: tc.id,
                    name: fn.name || existingName || 'tool',
                    arguments: ui.toolArgs[key] || '',
                    status: 'running'
                });
                setStatus(ui, 'Using database tool…', true);
            });
        }

        if (delta.function_call) {
            upsertTool(ui, {
                index: 0,
                name: delta.function_call.name || 'tool',
                arguments: delta.function_call.arguments || '',
                status: 'running'
            });
            setStatus(ui, 'Using database tool…', true);
        }

        if (delta.mcp || delta.strata_mcp || delta.tool) {
            const t = delta.mcp || delta.strata_mcp || delta.tool;
            upsertTool(ui, {
                name: t.name || t.tool || 'mcp',
                arguments: t.arguments || t.args || t.input || '',
                result: t.result || t.output || '',
                status: t.status || (t.result ? 'done' : 'running')
            });
            setStatus(ui, 'Using database tool…', true);
        }

        stickBottom();
    }

    function applyNamedEvent(ui, event, data) {
        if (!data) data = {};
        if (event === 'queue') {
            setQueue(data);
            const n = data.queued;
            if (n > 0) setStatus(ui, n + ' request(s) ahead in the Strata queue…', true);
            else setStatus(ui, 'Engine: ' + (data.state || 'working') + '…', true);
            return;
        }
        if (event === 'thinking' || event === 'reasoning') {
            const text = data.text || data.content || data.delta || '';
            if (text) applyDelta(ui, { reasoning_content: text });
            return;
        }
        if (event === 'token' || event === 'content' || event === 'answer') {
            applyDelta(ui, { content: data.text || data.content || data.delta || '' });
            return;
        }
        if (event === 'tool' || event === 'tool_call' || event === 'mcp') {
            upsertTool(ui, {
                id: data.id,
                index: data.index,
                name: data.name || data.tool,
                arguments: data.arguments || data.args || data.input || '',
                result: data.result || data.output,
                status: data.status || 'running'
            });
            setStatus(ui, 'Using database tool…', true);
            return;
        }
        if (event === 'tool_result' || event === 'mcp_result') {
            upsertTool(ui, {
                id: data.id,
                index: data.index,
                name: data.name || data.tool,
                result: data.result || data.output || data.content || '',
                status: 'done'
            });
            return;
        }
        if (event === 'error') {
            ui.err.hidden = false;
            ui.err.textContent = data.message || data.error || 'Strata returned an error.';
            setStatus(ui, '', false);
        }
    }

    function finishAssistant(ui, errMsg) {
        ui.thinkBody.classList.remove('ai-cursor');
        ui.md.classList.remove('ai-cursor');
        Object.keys(ui.toolMap).forEach(function (k) {
            const badge = ui.toolMap[k].querySelector('.ai-badge');
            if (badge && badge.classList.contains('running')) {
                badge.textContent = 'done';
                badge.className = 'ai-badge done';
            }
        });
        if (ui.thinking) {
            const secs = Math.max(1, Math.round((Date.now() - ui.started) / 1000));
            ui.thinkLabel.textContent = 'Reasoning · ' + secs + 's';
            if (ui.content) ui.think.classList.add('collapsed');
        }
        if (errMsg) {
            ui.err.hidden = false;
            ui.err.textContent = errMsg;
            setStatus(ui, '', false);
        } else if (!ui.content && !ui.thinking && !Object.keys(ui.toolMap).length) {
            setStatus(ui, 'No content returned.', false);
        } else {
            setStatus(ui, '', false);
        }
        if (ui.content) {
            ui.answer.hidden = false;
            ui.md.innerHTML = renderMarkdown(ui.content);
            ui.actions.hidden = false;
        }
        stickBottom();
    }

    async function send() {
        const q = (input.value || '').trim();
        if (!q || busy) return;
        input.value = '';
        autoGrow();

        messages.push({ role: 'user', content: q });
        save();
        appendUser(q, true);
        const ui = makeAssistantUI();
        thread.appendChild(ui.root);
        stickBottom();
        setBusy(true);
        foot.textContent = '';

        abortCtl = new AbortController();
        let assembled = '';
        let errMsg = null;

        try {
            const resp = await fetch(STREAM_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'text/event-stream'
                },
                body: JSON.stringify({
                    messages: messages,
                    query_type: queryType
                }),
                signal: abortCtl.signal
            });

            if (!resp.ok) {
                const t = await resp.text();
                throw new Error(t || ('HTTP ' + resp.status));
            }
            if (!resp.body) throw new Error('This browser did not expose a readable stream.');

            const reader = resp.body.getReader();
            const decoder = new TextDecoder();
            let buf = '';
            let currentEvent = '';

            while (true) {
                const pack = await reader.read();
                if (pack.done) break;
                buf += decoder.decode(pack.value, { stream: true });
                buf = buf.replace(/\r\n/g, '\n');

                let sep;
                while ((sep = buf.indexOf('\n\n')) !== -1) {
                    const frame = buf.slice(0, sep);
                    buf = buf.slice(sep + 2);
                    currentEvent = '';
                    const dataLines = [];
                    frame.split('\n').forEach(function (line) {
                        if (!line || line.charAt(0) === ':') return;
                        if (line.indexOf('event:') === 0) {
                            currentEvent = line.slice(6).trim();
                        } else if (line.indexOf('data:') === 0) {
                            dataLines.push(line.slice(5).replace(/^ /, ''));
                        }
                    });
                    const dataStr = dataLines.join('\n');
                    if (!dataStr) continue;
                    if (dataStr === '[DONE]') continue;

                    let payload = null;
                    try { payload = JSON.parse(dataStr); }
                    catch (e) { payload = { content: dataStr }; }

                    if (payload && payload.error) {
                        const msg = typeof payload.error === 'string'
                            ? payload.error
                            : (payload.error.message || JSON.stringify(payload.error));
                        errMsg = msg;
                        applyNamedEvent(ui, 'error', { message: msg });
                        continue;
                    }

                    if (currentEvent && currentEvent !== 'message') {
                        applyNamedEvent(ui, currentEvent, payload);
                        if (currentEvent === 'done') currentEvent = '';
                        continue;
                    }

                    const choice = payload && payload.choices && payload.choices[0];
                    if (choice) {
                        if (choice.delta) applyDelta(ui, choice.delta);
                        else if (choice.message) {
                            const msg = choice.message;
                            if (msg.reasoning_content) applyDelta(ui, { reasoning_content: msg.reasoning_content });
                            if (msg.content) applyDelta(ui, { content: msg.content });
                            if (msg.tool_calls) applyDelta(ui, { tool_calls: msg.tool_calls });
                        }
                    } else if (payload) {
                        applyDelta(ui, payload.delta || payload);
                    }
                }
            }
            assembled = ui.content || '';
        } catch (e) {
            if (e.name === 'AbortError') {
                errMsg = errMsg || 'Stopped.';
            } else {
                errMsg = e.message || String(e);
            }
        }

        finishAssistant(ui, errMsg);
        const finalText = (ui.content || '').trim();
        if (finalText) {
            messages.push({ role: 'assistant', content: finalText });
        } else if (ui.thinking && !errMsg) {
            messages.push({ role: 'assistant', content: ui.content || '' });
        }
        save();
        setBusy(false);
        abortCtl = null;
        input.focus();
        pollQueue();
    }

    function autoGrow() {
        input.style.height = 'auto';
        input.style.height = Math.min(input.scrollHeight, 160) + 'px';
    }

    document.querySelectorAll('.ai-mode').forEach(function (btn) {
        btn.addEventListener('click', function () { setMode(btn.getAttribute('data-mode')); });
    });
    sendBtn.addEventListener('click', send);
    stopBtn.addEventListener('click', function () {
        if (abortCtl) abortCtl.abort();
    });
    clearBtn.addEventListener('click', function () {
        if (busy && abortCtl) abortCtl.abort();
        messages = [];
        save();
        renderHistory();
        input.focus();
    });
    input.addEventListener('input', autoGrow);
    input.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            send();
        }
    });

    load();
    setMode(queryType);
    renderHistory();
    pollQueue();
    queueTimer = setInterval(pollQueue, busy ? 2500 : 5000);
    input.focus();
})();
</script>
</body>
</html>
