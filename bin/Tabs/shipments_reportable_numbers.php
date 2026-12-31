<?php
require_once APP_ROOT . '/bin/Model/MonthlyReportableNumbers.php';

$model = new MonthlyReportableNumbers();

$availableMonths = $model->getAvailableMonths();
$selectedMonth = $_GET['report_month'] ?? ($availableMonths[0]['month_value'] ?? '');

$data = $selectedMonth !== ''
    ? $model->getMonthlyReportableNumbers($selectedMonth)
    : [];
    
    $selectedMonthLabel = '';
    foreach ($availableMonths as $month) {
        if ($month['month_value'] === $selectedMonth) {
            $selectedMonthLabel = $month['month_label'];
            break;
        }
    }
    ?>

<form method="get" action="shipments.php" style="margin-bottom: 15px;">
    <input type="hidden" name="tab" value="reportable_numbers">
    <input type="hidden" name="fy" value="<?= htmlspecialchars((string)$fyRange['fiscal_year']) ?>">

    <label for="report_month"><strong>Month:</strong></label>
    <select name="report_month" id="report_month" onchange="this.form.submit()">
        <?php foreach ($availableMonths as $month): ?>
            <option value="<?= htmlspecialchars($month['month_value']) ?>"
                <?= $month['month_value'] === $selectedMonth ? 'selected' : '' ?>>
                <?= htmlspecialchars($month['month_label']) ?>
            </option>
        <?php endforeach; ?>
    </select>
</form>

<a class="export-link"
   href="shipments.php?tab=reportable_numbers&fy=<?= urlencode((string)$fyRange['fiscal_year']) ?>&report_month=<?= urlencode($selectedMonth) ?>&export=xlsx">
    Export Excel
</a>

<div class="filter-summary">
    <strong>Selected Month:</strong>
    <?= htmlspecialchars($selectedMonthLabel !== '' ? $selectedMonthLabel : 'None') ?>
    <br>
    <strong>Programs:</strong> <?= number_format(count($data)) ?>
</div>

<div class="reportable-table-wrap">
    <table class="reportable-table">
        <thead>
            <tr>
                <th>Program</th>
                <th>Shipment Count</th>
                <th>Shipped Qty</th>
                <th>Receipt Count</th>
                <th>Receipt Qty</th>
                <th>Canceled Reqs</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($data)): ?>
                <?php foreach ($data as $row): ?>
                    <tr>
                        <td><?= htmlspecialchars($row['Program']) ?></td>
                        <td class="number-cell"><?= number_format((float)$row['Shipment Count']) ?></td>
                        <td class="number-cell"><?= number_format((float)$row['Shipped Qty']) ?></td>
                        <td class="number-cell"><?= number_format((float)$row['Receipt Count']) ?></td>
                        <td class="number-cell"><?= number_format((float)$row['Receipt Qty']) ?></td>
                        <td class="number-cell"><?= number_format((float)$row['Canceled Reqs']) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="6">No data found.</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>