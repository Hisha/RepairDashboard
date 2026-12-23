<?php
// RD-002 AI chat page (aichat.php) on RepairDashboard.
// Open to all dashboard users (no login/auth). The API key is held server-side
// (config/ai.php, git-ignored); the browser never sees it. Query-type selector
// routes dashboard-data requests (DB tool offered) vs general questions.
// Queue position is shown from GET /metrics (live queue count + engine state).

require_once __DIR__ . '/bootstrap.php';
include 'menu.php';
require_once APP_ROOT . '/bin/Utilities/ai_bridge.php';

$bridge = new ai_bridge();

$answer      = null;
$queueStatus = null;
$errorMessage = null;

$queryType = $_POST['query_type'] ?? 'dashboard';
$question  = $_POST['question']   ?? '';

// Only process when the form was submitted (question present).
if ($question !== '') {
    try {
        // Queue position snapshot: poll /metrics before the request goes in.
        $queueStatus = $bridge->queueStatus();
        $answer = $bridge->ask($question, $queryType);
    } catch (RuntimeException $e) {
        $errorMessage = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>AI Chat — MESC Dashboard</title>
    <style>
        body {
            font-family: Arial, Helvetica, sans-serif;
            margin: 20px;
            background: #f8f9fa;
            color: #212529;
        }
        .ai-wrap {
            width: 100%;
            padding-left: 10px;
        }
        .ai-card {
            background: #fff;
            border: 1px solid #ddd;
            border-radius: 6px;
            padding: 15px;
            box-sizing: border-box;
            max-width: 100%;
        }
        .ai-card h3 {
            margin-top: 0;
            margin-bottom: 15px;
        }
        .ai-form {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .ai-form textarea {
            width: 100%;
            min-height: 120px;
            padding: 8px;
            border: 1px solid #555;
            border-radius: 4px;
            font-size: 14px;
        }
        .ai-form select {
            padding: 4px 6px;
            border: 1px solid #555;
            border-radius: 4px;
            font-size: 13px;
        }
        .ai-answer {
            background: #f1f3f5;
            border: 1px solid #ddd;
            border-radius: 6px;
            padding: 12px;
            margin-top: 15px;
            white-space: pre-wrap;
            font-size: 14px;
        }
        .ai-queue {
            font-size: 12px;
            font-weight: bold;
            margin-top: 10px;
        }
    </style>
</head>
<body>
    <div class="ai-wrap">
        <div class="ai-card">
            <h3>AI Chat</h3>

            <form method="post" action="aichat.php" class="ai-form">
                <label for="query_type">Query type</label>
                <select name="query_type" id="query_type">
                    <option value="general" <?= $queryType === 'general' ? 'selected' : '' ?>>General question</option>
                    <option value="dashboard" <?= $queryType === 'dashboard' ? 'selected' : '' ?>>Dashboard data</option>
                </select>

                <label for="question">Question</label>
                <textarea name="question" id="question" placeholder="Ask the AI..."><?= htmlspecialchars($question) ?></textarea>

                <button type="submit">Ask</button>
            </form>

            <?php if ($queueStatus !== null): ?>
                <div class="ai-queue">
                    Queue position: <?= htmlspecialchars($queueStatus['queued']) ?> request(s) ahead — engine: <?= htmlspecialchars($queueStatus['state']) ?>
                </div>
            <?php endif; ?>

            <?php if ($answer !== null): ?>
                <div class="ai-answer"><?= htmlspecialchars($answer) ?></div>
            <?php elseif ($errorMessage !== null): ?>
                <div class="ai-answer" style="color: red;">Error: <?= htmlspecialchars($errorMessage) ?></div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>