<?php
require_once __DIR__ . "/bootstrap.php";
require_once APP_ROOT . "/vendor/autoload.php";
require_once APP_ROOT . "/bin/Utilities/xlsx_helper.php";
require_once APP_ROOT . "/bin/Model/Inventory.php";
require_once APP_ROOT . "/bin/Model/Receipts.php";

$view = (isset($_GET['view']) && $_GET['view'] === 'weekly') ? 'weekly' : 'inventory';

if ($view === 'weekly') {
    // Request date back one week (matches other Weekly Count pages)
    $endDate    = date('Y-m-d');
    $startDate  = date('Y-m-d', strtotime('-7 days'));
    $rangeLabel = $startDate . ' – ' . $endDate . ' (last 7 days)';
    $heading    = 'Weekly Receipt Counts';

    $receiptsModel = new Receipts();
    $rows = $receiptsModel->getReceiptsByDateRange($startDate, $endDate);

    // Already grouped by Program + Condition from the model
    $data = $rows;

    $grandTotalReceived = 0;
    foreach ($data as $row) {
        $grandTotalReceived += (float)($row['Received'] ?? 0);
    }
} else {
    $heading = 'Inventory';
    $inventoryModel = new Inventory();
    $data = $inventoryModel->getInventory();
}

/*
 * Export XLSX for Excel
 * Must run before ANY HTML output.
 */
if (isset($_GET['export']) && $_GET['export'] === 'xlsx') {
    if ($view === 'weekly') {
        $headers = !empty($data) ? array_keys($data[0]) : [
            'Program',
            'Condition',
            'Received'
        ];

        // Optional total row for the weekly summary
        $exportRows = $data;
        if (!empty($data)) {
            $exportRows[] = [
                'Program'   => 'GRAND TOTAL',
                'Condition' => '',
                'Received'  => $grandTotalReceived
            ];
        }

        xlsx_helper::download(
            'receipts_weekly_' . date('Y-m-d') . '.xlsx',
            $headers,
            $exportRows,
            ['Program', 'Condition'],
            'weekly_receipts'
        );
    } else {
        $headers = !empty($data) ? array_keys($data[0]) : [
            'Part',
            'Nomen',
            'NIIN',
            'Condition Code',
            'Qty',
            'Program',
            'Purpose Code',
            'Location',
            'Unit Price'
        ];

        xlsx_helper::download(
            'inventory_' . date('Y-m-d') . '.xlsx',
            $headers,
            $data,
            ['Part', 'NIIN', 'Program', 'Location'],
            'inventory'
        );
    }
}

$exportUrl    = $_SERVER['PHP_SELF'] . ($view === 'weekly' ? '?view=weekly&export=xlsx' : '?export=xlsx');
$inventoryUrl = $_SERVER['PHP_SELF'];
$weeklyUrl    = $_SERVER['PHP_SELF'] . '?view=weekly';

include 'menu.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($heading) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

<div class="page-wrap">

    <h1><?= htmlspecialchars($heading) ?></h1>

    <div class="toolbar">
        <div class="toolbar-left">
            <div class="search-box">
                <input
                    type="text"
                    id="tableSearch"
                    placeholder="<?= $view === 'weekly' ? 'Search Weekly Counts...' : 'Search Inventory...' ?>"
                    onkeyup="filterTable()"
                >
            </div>

            <div class="view-toggle">
                <a class="view-btn <?= $view === 'inventory' ? 'active' : '' ?>"
                   href="<?= htmlspecialchars($inventoryUrl) ?>">Inventory</a>
                <a class="view-btn <?= $view === 'weekly' ? 'active' : '' ?>"
                   href="<?= htmlspecialchars($weeklyUrl) ?>">Weekly Count</a>
            </div>
        </div>

        <div>
            <a class="export-btn" href="<?= htmlspecialchars($exportUrl) ?>">Export to Excel</a>
        </div>
    </div>

    <?php if ($view === 'weekly'): ?>
    <div class="range-info">
        <strong>Date range:</strong> <?= htmlspecialchars($rangeLabel) ?>
        &nbsp;|&nbsp; High-level summary by Program and Condition
    </div>
    <?php endif; ?>

    <div class="top-scroll" id="topScroll">
        <div class="top-scroll-inner" id="topScrollInner"></div>
    </div>

    <div class="table-wrap" id="tableWrap">
        <table id="inventoryTable">
            <thead>
                <tr>
                    <?php if ($view === 'weekly'): ?>
                        <th onclick="sortTable(0)">Program<span class="sort-indicator"></span></th>
                        <th onclick="sortTable(1)">Condition<span class="sort-indicator"></span></th>
                        <th onclick="sortTable(2)">Received<span class="sort-indicator"></span></th>
                    <?php else: ?>
                        <th onclick="sortTable(0)">Part<span class="sort-indicator"></span></th>
                        <th onclick="sortTable(1)">Nomen<span class="sort-indicator"></span></th>
                        <th onclick="sortTable(2)">NIIN<span class="sort-indicator"></span></th>
                        <th onclick="sortTable(3)">Condition Code<span class="sort-indicator"></span></th>
                        <th onclick="sortTable(4)">Qty<span class="sort-indicator"></span></th>
                        <th onclick="sortTable(5)">Program<span class="sort-indicator"></span></th>
                        <th onclick="sortTable(6)">Purpose Code<span class="sort-indicator"></span></th>
                        <th onclick="sortTable(7)">Location<span class="sort-indicator"></span></th>
                        <th onclick="sortTable(8)">Unit Price<span class="sort-indicator"></span></th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($data)): ?>
                    <?php if ($view === 'weekly'): ?>
                        <?php foreach ($data as $row): ?>
                            <tr>
                                <td><?= htmlspecialchars((string)($row['Program'] ?? '')) ?></td>
                                <td><?= htmlspecialchars((string)($row['Condition'] ?? '')) ?></td>
                                <td class="number-cell"><?= htmlspecialchars((string)($row['Received'] ?? '')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="grand-total-row">
                            <td>GRAND TOTAL</td>
                            <td></td>
                            <td class="number-cell"><?= htmlspecialchars((string)$grandTotalReceived) ?></td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($data as $row): ?>
                            <tr>
                                <td><?= htmlspecialchars((string)($row['Part'] ?? '')) ?></td>
                                <td><?= htmlspecialchars((string)($row['Nomen'] ?? '')) ?></td>
                                <td><?= htmlspecialchars((string)($row['NIIN'] ?? '')) ?></td>
                                <td><?= htmlspecialchars((string)($row['Condition Code'] ?? '')) ?></td>
                                <td><?= htmlspecialchars((string)($row['Qty'] ?? '')) ?></td>
                                <td><?= htmlspecialchars((string)($row['Program'] ?? '')) ?></td>
                                <td><?= htmlspecialchars((string)($row['Purpose Code'] ?? '')) ?></td>
                                <td><?= htmlspecialchars((string)($row['Location'] ?? '')) ?></td>
                                <td><?= htmlspecialchars((string)($row['Unit Price'] ?? '')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="<?= $view === 'weekly' ? '3' : '9' ?>" style="text-align:center; padding:20px;">
                            <?= $view === 'weekly' ? 'No receipt data found for the last 7 days.' : 'No Inventory found.' ?>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <div id="noResultsMessage" class="no-results">
            No matching records found.
        </div>
    </div>
</div>

<script>
let currentSortColumn = -1;
let currentSortDirection = 'asc';

function filterTable() {
    const input = document.getElementById('tableSearch');
    const filter = input.value.toLowerCase();
    const rows = document.querySelectorAll('#inventoryTable tbody tr');
    let visibleCount = 0;

    rows.forEach(row => {
        // Keep grand total row visible when filtering weekly view
        if (row.classList.contains('grand-total-row')) {
            row.style.display = '';
            return;
        }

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
    const tbody = document.querySelector('#inventoryTable tbody');
    const rows = Array.from(tbody.querySelectorAll('tr')).filter(r => !r.classList.contains('grand-total-row'));
    const totalRow = tbody.querySelector('tr.grand-total-row');

    let dir = 'asc';

    if (currentSortColumn === col && currentSortDirection === 'asc') {
        dir = 'desc';
    }

    rows.sort((a, b) => {
        let A = a.children[col].innerText.trim();
        let B = b.children[col].innerText.trim();

        let numA = parseFloat(A.replace(/,/g, '').replace(/\$/g, ''));
        let numB = parseFloat(B.replace(/,/g, '').replace(/\$/g, ''));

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
    if (totalRow) {
        tbody.appendChild(totalRow);
    }

    currentSortColumn = col;
    currentSortDirection = dir;

    updateSortIndicators(col, dir);
    syncScrollWidths();
}

function updateSortIndicators(col, dir) {
    document.querySelectorAll('.sort-indicator').forEach(el => el.textContent = '');

    const arrows = document.querySelectorAll('#inventoryTable th .sort-indicator');
    if (arrows[col]) {
        arrows[col].textContent = dir === 'asc' ? '▲' : '▼';
    }
}

const topScroll = document.getElementById('topScroll');
const tableWrap = document.getElementById('tableWrap');
const topScrollInner = document.getElementById('topScrollInner');
const inventoryTable = document.getElementById('inventoryTable');

function syncScrollWidths() {
    if (inventoryTable) {
        topScrollInner.style.width = inventoryTable.scrollWidth + 'px';
    }
}

let syncingTop = false;
let syncingBottom = false;

topScroll.addEventListener('scroll', () => {
    if (syncingBottom) return;
    syncingTop = true;
    tableWrap.scrollLeft = topScroll.scrollLeft;
    syncingTop = false;
});

tableWrap.addEventListener('scroll', () => {
    if (syncingTop) return;
    syncingBottom = true;
    topScroll.scrollLeft = tableWrap.scrollLeft;
    syncingBottom = false;
});

window.addEventListener('load', syncScrollWidths);
window.addEventListener('resize', syncScrollWidths);
</script>

</body>
</html>
