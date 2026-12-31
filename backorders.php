<?php
require_once __DIR__ . '/bootstrap.php';
require_once APP_ROOT . '/vendor/autoload.php';
require_once APP_ROOT . '/bin/Utilities/xlsx_helper.php';
require_once APP_ROOT . '/bin/Model/BackOrders.php';

$allowedTabs = ['all', 'aging', 'canes'];
$selectedTab = (string)($_GET['tab'] ?? 'all');
if (!in_array($selectedTab, $allowedTabs, true)) {
    $selectedTab = 'all';
}
$selectedPriority = trim((string)($_GET['priority'] ?? ''));
$agingBucket = (string)($_GET['age'] ?? '30plus');
$ageRanges = [
    '30plus' => ['label' => 'All Over 30 Days', 'min' => 31, 'max' => null],
    '31-60'  => ['label' => '31–60 Days', 'min' => 31, 'max' => 60],
    '61-90'  => ['label' => '61–90 Days', 'min' => 61, 'max' => 90],
    '91-120' => ['label' => '91–120 Days', 'min' => 91, 'max' => 120],
    '121plus'=> ['label' => '121+ Days', 'min' => 121, 'max' => null],
];
if (!isset($ageRanges[$agingBucket])) {
    $agingBucket = '30plus';
}

function backordersUrl(string $tab, string $age, string $priority = '', bool $export = false): string
{
    $params = ['tab' => $tab];
    if ($tab === 'aging') $params['age'] = $age;
    if ($priority !== '') $params['priority'] = $priority;
    if ($export) $params['export'] = 'xlsx';
    return 'backorders.php?' . http_build_query($params);
}

function isHighPriority(string $priority): bool
{
    return in_array(strtoupper(trim($priority)), ['999', 'ANORS', 'CASREP'], true);
}

$allHeaders = ['Date Received', 'Program', 'Priority', 'Command', 'Req Number', 'NIIN', 'Nomen', 'QTY', 'Notes'];
$canesHeaders = ['NIIN', 'Part Number', 'Nomen', 'Qty Needed', 'CANES Qty'];
$canesNumericColumns = ['Qty Needed', 'CANES Qty'];

$reqs = new BackOrders();
$today = new DateTimeImmutable('today');
if ($selectedTab === 'aging') {
    $range = $ageRanges[$agingBucket];
    // Inclusive date boundaries: older than 30 days starts at 31 days.
    $endDate = $today->modify('-' . $range['min'] . ' days')->format('Y-m-d');
    $startDate = $range['max'] === null
    ? '1000-01-01'
        : $today->modify('-' . $range['max'] . ' days')->format('Y-m-d');
        $backorders = $reqs->getBackOrderListByDateRange($startDate, $endDate);
        if ($selectedPriority !== '') {
            $backorders = array_values(array_filter($backorders, static fn($r) => (string)($r['Priority'] ?? '') === $selectedPriority));
        }
        $tableHeaders = $allHeaders;
} elseif ($selectedTab === 'canes') {
    $backorders = $reqs->getCanesAvailability($selectedPriority !== '' ? $selectedPriority : null);
    $tableHeaders = $canesHeaders;
} else {
    $backorders = $reqs->getBackOrderList($selectedPriority !== '' ? $selectedPriority : null);
    $tableHeaders = $allHeaders;
}

if (($_GET['export'] ?? '') === 'xlsx') {
    if ($selectedTab === 'canes') {
        $filename = 'backorders_canes_';
        $textColumns = ['NIIN', 'Part Number', 'Nomen'];
        $sheetName = 'CANES Availability';
    } else {
        $filename = $selectedTab === 'aging' ? 'backorders_aging_' . $agingBucket . '_' : 'backorders_';
        $textColumns = ['Req Number', 'NIIN'];
        $sheetName = 'Backorders';
    }
    xlsx_helper::download($filename . date('Y-m-d') . '.xlsx', $tableHeaders, $backorders, $textColumns, $sheetName);
    exit;
}

include 'menu.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Backordered Requisitions</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="page-wrap">
    <div class="page-header">
        <h1>Backordered Requisitions</h1>
        <span class="count"><?= number_format(count($backorders)) ?> records</span>
    </div>
    <div class="tab-bar">
        <a class="tab-link <?= $selectedTab === 'all' ? 'active' : '' ?>" href="<?= htmlspecialchars(backordersUrl('all', '30plus', $selectedPriority)) ?>">All Backorders</a>
        <a class="tab-link <?= $selectedTab === 'aging' ? 'active' : '' ?>" href="<?= htmlspecialchars(backordersUrl('aging', $agingBucket, $selectedPriority)) ?>">Aging Backorders</a>
        <a class="tab-link <?= $selectedTab === 'canes' ? 'active' : '' ?>" href="<?= htmlspecialchars(backordersUrl('canes', '30plus', $selectedPriority)) ?>">CANES Availability</a>
    </div>
    <div class="tab-panel">
        <?php if ($selectedTab === 'aging'): ?>
            <div class="aging-controls">
                <?php foreach ($ageRanges as $key => $range): ?>
                    <a class="aging-link <?= $agingBucket === $key ? 'active' : '' ?>" href="<?= htmlspecialchars(backordersUrl('aging', $key, $selectedPriority)) ?>"><?= htmlspecialchars($range['label']) ?></a>
                <?php endforeach; ?>
            </div>
            <p class="aging-info">Showing currently backordered requisitions received <?= htmlspecialchars($ageRanges[$agingBucket]['label']) ?> ago, measured in calendar days through <?= htmlspecialchars($today->format('Y-m-d')) ?>.</p>
        <?php elseif ($selectedTab === 'canes'): ?>
            <p class="aging-info">Showing distinct backordered NIINs that have matching on-hand quantity in CANES inventory. NIINs with no CANES stock are omitted. Qty Needed is the total backordered quantity; CANES Qty is the summed on-hand quantity from CANES.</p>
        <?php endif; ?>
        <?php if ($selectedPriority !== ''): ?>
            <div class="filter-info">Showing priority <strong><?= htmlspecialchars($selectedPriority) ?></strong>
                <a class="clear-filter" href="<?= htmlspecialchars(backordersUrl($selectedTab, $agingBucket)) ?>">Clear Filter</a>
            </div>
        <?php endif; ?>
        <div class="toolbar">
            <div class="search-box"><input type="text" id="tableSearch" placeholder="<?= $selectedTab === 'canes' ? 'Search CANES availability...' : 'Search backorders...' ?>" oninput="filterTable()"></div>
            <?php if ($selectedTab === 'canes'): ?>
                <div class="legend">
                    <span class="legend-chip can-fill-chip"></span> CANES can fully fill
                    <span class="legend-chip partial-fill-chip"></span> Partial fill (CANES Qty &lt; Qty Needed)
                </div>
            <?php else: ?>
                <div class="legend"><span class="priority-chip"></span> High Priority Highlighted</div>
            <?php endif; ?>
            <a class="export-btn" href="<?= htmlspecialchars(backordersUrl($selectedTab, $agingBucket, $selectedPriority, true)) ?>">Export to Excel</a>
        </div>
        <div class="table-wrap">
            <table id="backorderTable">
                <thead><tr>
                    <?php foreach ($tableHeaders as $i => $header): ?>
                        <th onclick="sortTable(<?= $i ?>)"><?= htmlspecialchars($header) ?><span class="sort-indicator"></span></th>
                    <?php endforeach; ?>
                </tr></thead>
                <tbody>
                    <?php foreach ($backorders as $row): ?>
                        <?php
                        if ($selectedTab === 'canes') {
                            $qtyNeeded = (int)($row['Qty Needed'] ?? 0);
                            $canesQty = (int)($row['CANES Qty'] ?? 0);
                            $rowClass = ($canesQty >= $qtyNeeded && $qtyNeeded > 0) ? 'can-fill' : 'partial-fill';
                        } else {
                            $rowClass = isHighPriority((string)($row['Priority'] ?? '')) ? 'high-priority' : '';
                        }
                        ?>
                        <tr class="<?= $rowClass ?>">
                            <?php foreach ($tableHeaders as $column): ?>
                                <?php
                                $isNumeric = $selectedTab === 'canes' && in_array($column, $canesNumericColumns, true);
                                $rawValue = $row[$column] ?? '';
                                $displayValue = $isNumeric && $rawValue !== '' && $rawValue !== null
                                    ? number_format((int)$rawValue)
                                    : (string)$rawValue;
                                ?>
                                <td<?= $isNumeric ? ' class="number-cell"' : '' ?>><?= htmlspecialchars($displayValue) ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <div id="noResultsMessage" class="no-results">No matching records found.</div>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', filterTable);
let currentSortColumn = -1;
let currentSortDirection = 'asc';

function filterTable() {
    const input = document.getElementById('tableSearch');
    const filter = input.value.toLowerCase();
    const rows = document.querySelectorAll('#backorderTable tbody tr');
    let visibleCount = 0;

    rows.forEach(row => {
        const text = row.innerText.toLowerCase();

        if (text.includes(filter)) {
            row.style.display = '';
            visibleCount++;
        } else {
            row.style.display = 'none';
        }
    });

    document.getElementById('noResultsMessage').style.display =
        visibleCount === 0 ? 'block' : 'none';
}

function sortTable(col) {
    const tbody = document.querySelector('#backorderTable tbody');
    const rows = Array.from(tbody.querySelectorAll('tr'));

    let dir = 'asc';

    if (currentSortColumn === col && currentSortDirection === 'asc') {
        dir = 'desc';
    }

    rows.sort((a, b) => {
        let A = a.children[col].innerText.trim();
        let B = b.children[col].innerText.trim();

        let numA = parseFloat(A.replace(/,/g, ''));
        let numB = parseFloat(B.replace(/,/g, ''));

        let dateA = Date.parse(A);
        let dateB = Date.parse(B);

        let result = 0;

        if (!isNaN(dateA) && !isNaN(dateB)) {
            result = dateA - dateB;
        } else if (!isNaN(numA) && !isNaN(numB)) {
            result = numA - numB;
        } else {
            result = A.localeCompare(B, undefined, { numeric: true, sensitivity: 'base' });
        }

        return dir === 'asc' ? result : -result;
    });

    tbody.innerHTML = '';
    rows.forEach(row => tbody.appendChild(row));

    currentSortColumn = col;
    currentSortDirection = dir;

    updateSortIndicators(col, dir);
}

function updateSortIndicators(col, dir) {
    document.querySelectorAll('.sort-indicator').forEach(el => el.textContent = '');

    const arrows = document.querySelectorAll('#backorderTable th .sort-indicator');
    if (arrows[col]) {
        arrows[col].textContent = dir === 'asc' ? '▲' : '▼';
    }
}
</script>

</body>
</html>
