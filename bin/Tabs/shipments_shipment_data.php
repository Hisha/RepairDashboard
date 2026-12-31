<?php
require_once APP_ROOT . '/bin/Model/Shipments.php';
require_once APP_ROOT . '/bin/Utilities/helpers.php';

$shipmentsModel = new Shipments();

$selectedFiscalYear = isset($_GET['fy']) ? (int)$_GET['fy'] : null;
$selectedNiin = $_GET['niin'] ?? null;
$selectedCog = $_GET['cog'] ?? null;

$fyRange = helpers::getFiscalYearDateRange($selectedFiscalYear);

$view = (isset($_GET['view']) && $_GET['view'] === 'weekly') ? 'weekly' : 'full';

// Weekly: request date back one week. Full: fiscal year range.
if ($view === 'weekly') {
    $endDate    = date('Y-m-d');
    $startDate  = date('Y-m-d', strtotime('-7 days'));
    $rangeLabel = $startDate . ' – ' . $endDate . ' (last 7 days)';
    $heading    = 'Weekly Shipment Count';
} else {
    $startDate  = $fyRange['start_date'];
    $endDate    = $fyRange['end_date'];
    $rangeLabel = $fyRange['label'] . ' (' . $startDate . ' – ' . $endDate . ')';
    $heading    = $fyRange['label'] . ' Shipment Data';
}

// For weekly, ignore NIIN filter (high-level aggregate); keep COG if provided.
$niinFilter = ($view === 'weekly') ? null : $selectedNiin;

$data = $shipmentsModel->getShipmentsListByFiscalYear(
    $niinFilter,
    $selectedCog,
    $startDate,
    $endDate
);

// Weekly view: group by Program + Condition, sum Qty
$groupedData = [];
$grandTotalQty = 0;

if ($view === 'weekly') {
    foreach ($data as $row) {
        $program   = trim((string)($row['Program'] ?? 'Unknown'));
        $condition = trim((string)($row['Condition'] ?? ''));
        $qty       = (float)($row['Qty'] ?? 0);

        $key = $program . "\0" . $condition;

        if (!isset($groupedData[$key])) {
            $groupedData[$key] = [
                'Program'   => $program,
                'Condition' => $condition,
                'Qty'       => 0
            ];
        }

        $groupedData[$key]['Qty'] += $qty;
        $grandTotalQty += $qty;
    }

    // Sort by Program (natural), then Condition
    uasort($groupedData, function ($a, $b) {
        $cmp = strnatcasecmp($a['Program'], $b['Program']);
        if ($cmp !== 0) {
            return $cmp;
        }
        return strnatcasecmp($a['Condition'], $b['Condition']);
    });
}

$baseQuery = 'tab=shipment_data&fy=' . urlencode((string)$fyRange['fiscal_year']);
if (!empty($selectedCog)) {
    $baseQuery .= '&cog=' . urlencode($selectedCog);
}
if (!empty($selectedNiin) && $view !== 'weekly') {
    $baseQuery .= '&niin=' . urlencode($selectedNiin);
}
$fullUrl   = 'shipments.php?' . $baseQuery;
$weeklyUrl = 'shipments.php?' . $baseQuery . '&view=weekly';

$exportQuery = $baseQuery . ($view === 'weekly' ? '&view=weekly' : '') . '&export=xlsx';
?>

<style>
.shipment-data-table {
    min-width: <?= $view === 'weekly' ? '420px' : '1100px' ?>;
}
</style>

<div class="shipment-data-toolbar">
    <h2><?= htmlspecialchars($heading) ?></h2>
    <div class="view-toggle">
        <a class="view-btn <?= $view === 'full' ? 'active' : '' ?>"
           href="<?= htmlspecialchars($fullUrl) ?>">Full Detail</a>
        <a class="view-btn <?= $view === 'weekly' ? 'active' : '' ?>"
           href="<?= htmlspecialchars($weeklyUrl) ?>">Weekly Count</a>
    </div>
</div>

<div class="range-info">
    <strong>Date range:</strong> <?= htmlspecialchars($rangeLabel) ?>
    <?php if ($view === 'weekly'): ?>
        &nbsp;|&nbsp; High-level summary by Program and Condition
    <?php endif; ?>
</div>

<?php if ($view !== 'weekly'): ?>
<div class="filter-summary">
    <strong>Filters:</strong>
    FY = <?= htmlspecialchars($fyRange['label']) ?>
    <?php if (!empty($selectedCog)): ?>
        | COG = <?= htmlspecialchars($selectedCog) ?>
    <?php endif; ?>
    <?php if (!empty($selectedNiin)): ?>
        | NIIN = <?= htmlspecialchars($selectedNiin) ?>
    <?php endif; ?>
</div>
<?php elseif (!empty($selectedCog)): ?>
<div class="filter-summary">
    <strong>Filters:</strong>
    COG = <?= htmlspecialchars($selectedCog) ?>
</div>
<?php endif; ?>

<a class="export-link" href="shipments.php?<?= htmlspecialchars($exportQuery) ?>">Export Excel</a>

<?php if ($view === 'weekly'): ?>
    <?php if (empty($groupedData)): ?>
        <p>No shipment data found for the last 7 days.</p>
    <?php else: ?>
    <div class="shipment-data-table-wrap">
        <table class="shipment-data-table">
            <thead>
            <tr>
                <th>Program</th>
                <th>Condition</th>
                <th class="number-cell">Qty</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($groupedData as $row): ?>
                <tr>
                    <td><?= htmlspecialchars($row['Program']) ?></td>
                    <td><?= htmlspecialchars($row['Condition']) ?></td>
                    <td class="number-cell"><?= number_format($row['Qty'], 0) ?></td>
                </tr>
            <?php endforeach; ?>
            <tr class="grand-total-row">
                <td colspan="2">Totals:</td>
                <td class="number-cell"><?= number_format($grandTotalQty, 0) ?></td>
            </tr>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
<?php else: ?>
    <?php if (empty($data)): ?>
        <p>No shipment data found.</p>
    <?php else: ?>
    <div class="shipment-data-table-wrap">
        <table class="shipment-data-table">
            <thead>
            <tr>
                <th>Ship Date</th>
                <th>NIIN</th>
                <th>Part</th>
                <th>Nomen</th>
                <th>Qty</th>
                <th>Program</th>
                <th>Condition</th>
                <th>Issued To</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($data as $row): ?>
                <?php
                $isHighlighted = (!empty($selectedNiin) && (string)$row['NIIN'] === (string)$selectedNiin);
                ?>
                <tr<?= $isHighlighted ? ' class="highlight-niin" id="selected-niin-row"' : '' ?>>
                    <td><?= htmlspecialchars($row['Ship Date']) ?></td>
                    <td><?= htmlspecialchars($row['NIIN']) ?></td>
                    <td><?= htmlspecialchars($row['Part']) ?></td>
                    <td><?= htmlspecialchars($row['Nomen']) ?></td>
                    <td class="number-cell"><?= number_format((float)$row['Qty'], 0) ?></td>
                    <td><?= htmlspecialchars($row['Program']) ?></td>
                    <td><?= htmlspecialchars($row['Condition']) ?></td>
                    <td><?= htmlspecialchars($row['Issued To']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <?php if (!empty($selectedNiin)): ?>
    <script>
    (() => {
        const row = document.getElementById('selected-niin-row');
        if (!row) {
            return;
        }

        row.scrollIntoView({
            behavior: 'smooth',
            block: 'center',
            inline: 'nearest'
        });
    })();
    </script>
    <?php endif; ?>
<?php endif; ?>
