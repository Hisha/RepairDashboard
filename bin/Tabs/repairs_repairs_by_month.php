<?php
require_once APP_ROOT . '/bin/Model/Repairs.php';

$repairsModel = new Repairs();
$rows = $repairsModel->getRepairsByMonthAndSubgroup($fyRange['start_date'], $fyRange['end_date']);

$lastMonth = '';
$lastSubgroup = '';
$lastCondition = '';
?>

<div class="filter-summary">
    <strong>Fiscal Year:</strong> <?= htmlspecialchars($fyRange['label']) ?><br>
    <strong>Rows:</strong> <?= number_format(count($rows)) ?>
</div>

<div class="repairs-by-month-table-wrap">
    <table class="repairs-by-month-table">
        <thead>
            <tr>
                <th>MonthYear</th>
                <th>SUBGROUPTYPE</th>
                <th>Condition</th>
                <th>NIIN</th>
                <th>Sum of Qty</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($rows)): ?>
                <?php foreach ($rows as $row): ?>

                    <?php if ($row['MonthYear'] !== $lastMonth): ?>
                        <tr class="month-row">
                            <td><?= htmlspecialchars($row['MonthYear']) ?></td>
                            <td></td>
                            <td></td>
                            <td></td>
                            <td></td>
                        </tr>
                        <?php
                        $lastMonth = $row['MonthYear'];
                        $lastSubgroup = '';
                        $lastCondition = '';
                        ?>
                    <?php endif; ?>

                    <?php if ($row['SUBGROUPTYPE'] !== $lastSubgroup): ?>
                        <tr class="subgroup-row">
                            <td></td>
                            <td><?= htmlspecialchars($row['SUBGROUPTYPE']) ?></td>
                            <td></td>
                            <td></td>
                            <td></td>
                        </tr>
                        <?php
                        $lastSubgroup = $row['SUBGROUPTYPE'];
                        $lastCondition = '';
                        ?>
                    <?php endif; ?>

                    <?php if ($row['ConditionCode'] !== $lastCondition): ?>
                        <tr class="condition-row">
                            <td></td>
                            <td></td>
                            <td><?= htmlspecialchars($row['ConditionCode']) ?></td>
                            <td></td>
                            <td></td>
                        </tr>
                        <?php $lastCondition = $row['ConditionCode']; ?>
                    <?php endif; ?>

                    <tr class="part-row">
                        <td></td>
                        <td></td>
                        <td></td>
                        <td><?= htmlspecialchars($row['NIIN']) ?></td>
                        <td class="number-cell"><?= number_format((float)$row['Qty']) ?></td>
                    </tr>

                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="5">No data found.</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>