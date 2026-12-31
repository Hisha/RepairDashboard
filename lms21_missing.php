<?php
require_once __DIR__ . '/bootstrap.php';
require_once APP_ROOT . '/bin/Model/LMS21Data.php';

$model = new LMS21Data();

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['btnInsert'])) {
    $niin = trim($_POST['niin'] ?? '');
    $cog = trim($_POST['cog'] ?? '');
    $lrc = trim($_POST['lrc'] ?? '');
    $stdPriceRaw = trim($_POST['std_price'] ?? '');
    
    if ($niin === '') {
        $error = 'NIIN is required.';
    } elseif ($cog === '') {
        $error = 'COG is required.';
    } elseif ($lrc === '') {
        $error = 'LRC is required.';
    } elseif ($stdPriceRaw === '' || !is_numeric($stdPriceRaw)) {
        $error = 'STD Price must be numeric.';
    } else {
        $success = $model->insertLms21Data(
            $niin,
            $cog,
            $lrc,
            (float)$stdPriceRaw
            );
        
        if ($success) {
            $message = "Inserted LMS21Data entry for NIIN {$niin}.";
        } else {
            $error = "Failed to insert LMS21Data entry for NIIN {$niin}.";
        }
    }
}

$missingNiins = $model->getMissingNiins();
$lrcRows = $model->getLrcOptions();
$lrcOptions = array_map(fn($row) => $row['normalized_program'], $lrcRows);

include 'menu.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Missing LMS21Data Entries</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="page-wrap">
    <h1>Missing LMS21Data Entries</h1>

    <?php if ($message !== ''): ?>
        <div class="message success"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <div class="message error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="count-box">
        Missing NIINs: <strong><?= number_format(count($missingNiins)) ?></strong>
    </div>

    <div class="table-wrap lms21-table-wrap">
        <table>
            <thead>
                <tr>
                	<th>NIIN</th>
                    <th>Listed Subgroup</th>
                    <th>Suggested Program</th>
                    <th>COG</th>
                    <th>STD Price</th>
                    <th>LRC</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($missingNiins)): ?>
                    <?php foreach ($missingNiins as $row): ?>
                        <tr>
                            <form method="post" action="lms21_missing.php" class="inline-form">
                        
                                <td class="niin-cell">
                                    <?= htmlspecialchars($row['NIIN']) ?>
                                    <input type="hidden" name="niin" value="<?= htmlspecialchars($row['NIIN']) ?>">
                                </td>
                        
                                <td><?= htmlspecialchars($row['listed_subgroup']) ?></td>
                        
                                <td><?= htmlspecialchars($row['normalized_program']) ?></td>
                        
                                <td>
                                    <input
                                        type="text"
                                        name="cog"
                                        maxlength="10"
                                        placeholder="Enter COG"
                                        required
                                    >
                                </td>
                        
                                <td>
                                    <input
                                        type="number"
                                        name="std_price"
                                        step="0.01"
                                        min="0"
                                        placeholder="Enter STD Price"
                                        required
                                    >
                                </td>
                        
                                <td>
                                    <select name="lrc" required>
                                        <option value="">Select LRC</option>
                                        <?php foreach ($lrcOptions as $lrc): ?>
                                            <option
                                                value="<?= htmlspecialchars($lrc) ?>"
                                                <?= $lrc === $row['normalized_program'] ? 'selected' : '' ?>
                                            >
                                                <?= htmlspecialchars($lrc) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                        
                                <td>
                                    <button type="submit" name="btnInsert" class="insert-btn">Insert</button>
                                </td>
                        
                            </form>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="7" style="text-align:center; padding:20px;">
                            No missing LMS21Data NIINs found.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
</body>
</html>