<?php
require_once APP_ROOT . '/bin/Model/Repairs.php';

$repairsModel = new Repairs();
$data = $repairsModel->getRepairSheetCandidates();
?>

<h2>Repair Sheets</h2>

<div class="filter-summary">
    <strong>Rows:</strong> <?= number_format(count($data)) ?><br>
    <strong>Criteria:</strong> A OnHand below Quarterly Demand and repairable D/F/G inventory exists.
</div>

<div class="repair-sheet-table-wrap">
    <table class="repair-sheet-table">
        <thead>
            <tr>
                <th>NIIN</th>
                <th>Quarterly Demand</th>
                <th>A OnHand</th>
                <th>Repairable Qty</th>
                <th>Last Ship Date</th>
                <th>Program</th>
                <th>Repair Sheet</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($data)): ?>
                <?php foreach ($data as $row): ?>
                    <tr>
                        <td><?= htmlspecialchars($row['NIIN']) ?></td>
                        <td class="number-cell"><?= number_format((float)$row['Quarterly Demand'], 2) ?></td>
                        <td class="number-cell"><?= number_format((float)$row['A OnHand'], 0) ?></td>
                        <td class="number-cell"><?= number_format((float)$row['Repairable Qty'], 0) ?></td>
                        <td><?= htmlspecialchars($row['LastShipDate']) ?></td>
                        <td><?= htmlspecialchars($row['Program']) ?></td>
                        <td>
                            <a class="sheet-btn"
                               target="_blank"
                               href="repair_sheet.php?niin=<?= urlencode($row['NIIN']) ?>">
                                Output Repair Sheet
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="7">No repair sheet candidates found.</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>