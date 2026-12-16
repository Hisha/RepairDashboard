<?php
require_once APP_ROOT . '/bin/Model/MinMax.php';

$allowedViews = [MinMax::RANK_CAV, MinMax::RANK_MESC, MinMax::RANK_ALL];
$view = strtolower((string)($_GET['view'] ?? MinMax::RANK_CAV));
if (!in_array($view, $allowedViews, true)) {
    $view = MinMax::RANK_CAV;
}

$minmaxModel = new MinMax();
$minmaxRows = $minmaxModel->getMinMaxData(null, $view);

$rowCount = count($minmaxRows);
$topN = MinMax::TOP_N_DEMAND_DRIVERS;

$baseTabUrl = 'procurements.php?tab=minmax';
$cavUrl = $baseTabUrl;
$mescUrl = $baseTabUrl . '&view=mesc';
$allUrl = $baseTabUrl . '&view=all';
$exportUrl = $baseTabUrl
    . ($view === MinMax::RANK_CAV ? '' : '&view=' . rawurlencode($view))
    . '&export=xlsx';

if ($view === MinMax::RANK_MESC) {
    $viewCaption = 'Showing the top ' . (int)$topN . ' MESC demand drivers, ranked by 5-quarter shipping demand.';
} elseif ($view === MinMax::RANK_ALL) {
    $viewCaption = 'Showing all supported NIINs, ranked by CAV quarterly demand.';
} else {
    $viewCaption = 'Showing the top ' . (int)$topN . ' CAV quarterly demand drivers.';
}

/**
 * Row highlight class from recommended action.
 */
function minmaxRowClass(?string $action): string
{
    switch ($action) {
        case 'Purchase':
        case 'Repair and Purchase':
            return 'minmax-purchase-row';
        case 'Evaluate Repair Capability':
        case 'Monitor Backorders':
            return 'minmax-warning-row';
        case 'Repair Only':
            return 'minmax-repair-row';
        case 'No Action Required':
        case 'Review Excess Inventory':
            return 'minmax-ok-row';
        default:
            return 'minmax-neutral-row';
    }
}

function minmaxFormatNumber($value, int $decimals = 0): string
{
    if ($value === null || $value === '') {
        return '';
    }
    return number_format((float)$value, $decimals);
}
?>

<style>
.minmax-subtext {
    margin: 0 0 12px 0;
    color: #555;
    font-size: 14px;
}

.procurement-legend {
    margin: 0 0 15px 0;
    font-size: 14px;
    padding: 8px 10px;
    background: #f8f9fa;
    border: 1px solid #dee2e6;
    border-radius: 6px;
}

.legend-item {
    display: inline-block;
    padding: 3px 8px;
    margin: 0 4px 4px 0;
    border-radius: 4px;
    font-weight: bold;
}

.legend-red { background: #f8d7da; }
.legend-yellow { background: #fff3cd; }
.legend-green { background: #d1e7dd; }
.legend-grey { background: #e9ecef; }
.legend-neutral { background: #ffffff; border: 1px solid #ced4da; }

.minmax-purchase-row {
    background-color: #f8d7da !important;
}
tr.minmax-purchase-row:hover {
    background-color: #f5c2c7 !important;
}

.minmax-warning-row {
    background-color: #fff3cd !important;
}
tr.minmax-warning-row:hover {
    background-color: #ffe69c !important;
}

.minmax-repair-row {
    background-color: #d1e7dd !important;
}
tr.minmax-repair-row:hover {
    background-color: #badbcc !important;
}

.minmax-ok-row {
    background-color: #e9ecef !important;
}
tr.minmax-ok-row:hover {
    background-color: #dee2e6 !important;
}

.minmax-neutral-row {
    background-color: inherit;
}

#minmaxTable td.number-cell {
    text-align: right;
}

#minmaxTable td.reason-cell {
    white-space: normal;
    min-width: 280px;
    max-width: 520px;
    text-align: left;
}

#minmaxTable td.action-cell {
    font-weight: bold;
    white-space: nowrap;
}

/*
 * Rec. Purchase Qty sits at the far right of a wide table. The vertical
 * scrollbar on .table-wrap was covering the last column. Freeze it to the
 * right edge (Excel-style) and reserve scrollbar gutter so the values stay
 * fully visible while the middle columns scroll underneath.
 */
#minmaxTableWrap {
    scrollbar-gutter: stable;
}

#minmaxTable th.minmax-qty-col,
#minmaxTable td.minmax-qty-col {
    position: sticky;
    right: 0;
    min-width: 160px;
    width: 160px;
    white-space: nowrap;
    text-align: right;
    padding-right: 16px;
    border-left: 1px solid #bfc7cf;
    box-shadow: -6px 0 8px -4px rgba(0, 0, 0, 0.18);
}

#minmaxTable th.minmax-qty-col {
    z-index: 4;
    background: #2c3e50;
}

#minmaxTable td.minmax-qty-col {
    z-index: 1;
    font-weight: bold;
}

#minmaxTable tbody tr td.minmax-qty-col {
    background-color: #ffffff;
}

#minmaxTable tbody tr:nth-child(even) td.minmax-qty-col {
    background-color: #f4f6f8;
}

tr.minmax-purchase-row td.minmax-qty-col {
    background-color: #f8d7da !important;
}
tr.minmax-purchase-row:hover td.minmax-qty-col {
    background-color: #f5c2c7 !important;
}

tr.minmax-warning-row td.minmax-qty-col {
    background-color: #fff3cd !important;
}
tr.minmax-warning-row:hover td.minmax-qty-col {
    background-color: #ffe69c !important;
}

tr.minmax-repair-row td.minmax-qty-col {
    background-color: #d1e7dd !important;
}
tr.minmax-repair-row:hover td.minmax-qty-col {
    background-color: #badbcc !important;
}

tr.minmax-ok-row td.minmax-qty-col {
    background-color: #e9ecef !important;
}
tr.minmax-ok-row:hover td.minmax-qty-col {
    background-color: #dee2e6 !important;
}

tr.minmax-neutral-row td.minmax-qty-col {
    background-color: #ffffff !important;
}

.view-toggle {
    display: flex;
    gap: 8px;
    align-items: center;
}

.view-btn {
    display: inline-block;
    padding: 8px 14px;
    font-size: 14px;
    font-weight: bold;
    text-decoration: none;
    border-radius: 4px;
    border: 1px solid #0d6efd;
    color: #0d6efd;
    background: #fff;
}

.view-btn:hover {
    background: #e7f1ff;
}

.view-btn.active {
    background: #0d6efd;
    color: #fff;
}

.minmax-toolbar-right {
    display: flex;
    gap: 10px;
    align-items: center;
    flex-wrap: wrap;
}
</style>

<h2>Inventory Min/Max</h2>

<p class="minmax-subtext">
    Recommended A-condition stock levels from LMS-21 EL1 / CANES demand,
    current inventory, and in-house repair recovery.
    Procurement records do not set min/max.
    Outstanding backorders increase the recommended buy so receipts are
    not immediately drained below minimum.
    5-Qtr Demand is actual shipped qty over the last 15 months, divided by 5.
    Min/Max are based on 5-Qtr Demand (CAV is comparison only).
    Rec. Purchase Qty uses current A On Hand plus backorders, aimed at
    Min+1 or Max depending on PURCHASE_TARGET in MinMax.php.
    <?= htmlspecialchars($viewCaption) ?>
</p>

<p class="procurement-legend">
    <strong>Legend:</strong>
    <span class="legend-item legend-red">Red</span> = Purchase / Repair and Purchase
    <span class="legend-item legend-yellow">Yellow</span> = Evaluate Repair Capability / Monitor Backorders
    <span class="legend-item legend-green">Green</span> = Repair Only
    <span class="legend-item legend-grey">Grey</span> = No Action / Excess
    <span class="legend-item legend-neutral">White</span> = Insufficient Data
    <span style="margin-left: 12px; color: #555;">Rows: <?= number_format($rowCount) ?></span>
</p>

<div class="toolbar">
    <div class="search-box">
        <input
            type="text"
            id="minmaxTableSearch"
            placeholder="Search min/max recommendations..."
            onkeyup="filterMinmaxTable()"
        >
    </div>

    <div class="minmax-toolbar-right">
        <div class="view-toggle">
            <a class="view-btn <?= $view === MinMax::RANK_CAV ? 'active' : '' ?>" href="<?= htmlspecialchars($cavUrl) ?>">CAV Top <?= (int)$topN ?></a>
            <a class="view-btn <?= $view === MinMax::RANK_MESC ? 'active' : '' ?>" href="<?= htmlspecialchars($mescUrl) ?>">MESC Top <?= (int)$topN ?></a>
            <a class="view-btn <?= $view === MinMax::RANK_ALL ? 'active' : '' ?>" href="<?= htmlspecialchars($allUrl) ?>">See All</a>
        </div>
        <a class="export-btn" href="<?= htmlspecialchars($exportUrl) ?>">Export to Excel</a>
    </div>
</div>

<div class="top-scroll" id="minmaxTopScroll">
    <div class="top-scroll-inner" id="minmaxTopScrollInner"></div>
</div>

<div class="table-wrap" id="minmaxTableWrap">
    <table id="minmaxTable">
        <thead>
            <tr>
                <th onclick="sortMinmaxTable(0)">NIIN<span class="sort-indicator"></span></th>
                <th onclick="sortMinmaxTable(1)">Nomen<span class="sort-indicator"></span></th>
                <th onclick="sortMinmaxTable(2)">COG<span class="sort-indicator"></span></th>
                <th onclick="sortMinmaxTable(3)">CAV Qtr Demand<span class="sort-indicator"></span></th>
                <th onclick="sortMinmaxTable(4)">5-Qtr Demand<span class="sort-indicator"></span></th>
                <th onclick="sortMinmaxTable(5)">A On Hand<span class="sort-indicator"></span></th>
                <th onclick="sortMinmaxTable(6)">D On Hand<span class="sort-indicator"></span></th>
                <th onclick="sortMinmaxTable(7)">G On Hand<span class="sort-indicator"></span></th>
                <th onclick="sortMinmaxTable(8)">F On Hand<span class="sort-indicator"></span></th>
                <th onclick="sortMinmaxTable(9)">Backorders<span class="sort-indicator"></span></th>
                <th onclick="sortMinmaxTable(10)">Min<span class="sort-indicator"></span></th>
                <th onclick="sortMinmaxTable(11)">Max<span class="sort-indicator"></span></th>
                <th onclick="sortMinmaxTable(12)">Est. Recovery<span class="sort-indicator"></span></th>
                <th onclick="sortMinmaxTable(13)">Projected A<span class="sort-indicator"></span></th>
                <th onclick="sortMinmaxTable(14)">Recommended Action<span class="sort-indicator"></span></th>
                <th onclick="sortMinmaxTable(15)">Reason<span class="sort-indicator"></span></th>
                <th class="minmax-qty-col" onclick="sortMinmaxTable(16)">Rec. Purchase Qty<span class="sort-indicator"></span></th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($minmaxRows)): ?>
                <?php foreach ($minmaxRows as $row): ?>
                    <?php
                    $action = (string)($row['Recommended_Action'] ?? '');
                    $rowClass = minmaxRowClass($action);
                    ?>
                    <tr class="<?= $rowClass ?>">
                        <td><?= htmlspecialchars((string)($row['NIIN'] ?? '')) ?></td>
                        <td><?= htmlspecialchars((string)($row['NOMEN'] ?? '')) ?></td>
                        <td><?= htmlspecialchars((string)($row['COG'] ?? '')) ?></td>
                        <td class="number-cell"><?= htmlspecialchars(minmaxFormatNumber($row['CAV_QTRDEMAND'] ?? 0, 2)) ?></td>
                        <td class="number-cell"><?= htmlspecialchars(minmaxFormatNumber($row['Avg_Quarterly_Demand_5qtr'] ?? 0, 2)) ?></td>
                        <td class="number-cell"><?= htmlspecialchars(minmaxFormatNumber($row['A OnHand'] ?? 0)) ?></td>
                        <td class="number-cell"><?= htmlspecialchars(minmaxFormatNumber($row['D OnHand'] ?? 0)) ?></td>
                        <td class="number-cell"><?= htmlspecialchars(minmaxFormatNumber($row['G OnHand'] ?? 0)) ?></td>
                        <td class="number-cell"><?= htmlspecialchars(minmaxFormatNumber($row['F OnHand'] ?? 0)) ?></td>
                        <td class="number-cell"><?= htmlspecialchars(minmaxFormatNumber($row['Outstanding_Backorders'] ?? 0)) ?></td>
                        <td class="number-cell"><?= htmlspecialchars(minmaxFormatNumber($row['Recommended_Minimum'] ?? 0)) ?></td>
                        <td class="number-cell"><?= htmlspecialchars(minmaxFormatNumber($row['Recommended_Maximum'] ?? 0)) ?></td>
                        <td class="number-cell"><?= htmlspecialchars(minmaxFormatNumber($row['Estimated_Recovery'] ?? 0)) ?></td>
                        <td class="number-cell"><?= htmlspecialchars(minmaxFormatNumber($row['Projected_A_Inventory'] ?? 0)) ?></td>
                        <td class="action-cell"><?= htmlspecialchars($action) ?></td>
                        <td class="reason-cell"><?= htmlspecialchars((string)($row['Recommendation_Reason'] ?? '')) ?></td>
                        <td class="number-cell minmax-qty-col"><?= htmlspecialchars(minmaxFormatNumber($row['Recommended_Purchase_Quantity'] ?? 0)) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="17" style="text-align:center; padding:20px;">
                        No min/max recommendations found.
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>

    <div id="minmaxNoResultsMessage" class="no-results">
        No matching records found.
    </div>
</div>

<script>
let minmaxSortColumn = -1;
let minmaxSortDirection = 'asc';

function filterMinmaxTable() {
    const input = document.getElementById('minmaxTableSearch');
    const filter = input.value.toLowerCase();
    const rows = document.querySelectorAll('#minmaxTable tbody tr');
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

    document.getElementById('minmaxNoResultsMessage').style.display =
        visibleCount === 0 ? 'block' : 'none';
}

function sortMinmaxTable(col) {
    const tbody = document.querySelector('#minmaxTable tbody');
    const rows = Array.from(tbody.querySelectorAll('tr'));

    let dir = 'asc';

    if (minmaxSortColumn === col && minmaxSortDirection === 'asc') {
        dir = 'desc';
    }

    rows.sort((a, b) => {
        let A = a.children[col] ? a.children[col].innerText.trim() : '';
        let B = b.children[col] ? b.children[col].innerText.trim() : '';

        let numA = parseFloat(A.replace(/,/g, '').replace(/\$/g, ''));
        let numB = parseFloat(B.replace(/,/g, '').replace(/\$/g, ''));

        let result = 0;

        if (!isNaN(numA) && !isNaN(numB) && A !== '' && B !== '') {
            result = numA - numB;
        } else {
            result = A.localeCompare(B, undefined, { numeric: true, sensitivity: 'base' });
        }

        return dir === 'asc' ? result : -result;
    });

    tbody.innerHTML = '';
    rows.forEach(row => tbody.appendChild(row));

    minmaxSortColumn = col;
    minmaxSortDirection = dir;

    updateMinmaxSortIndicators(col, dir);
    syncMinmaxScrollWidths();
}

function updateMinmaxSortIndicators(col, dir) {
    document.querySelectorAll('#minmaxTable .sort-indicator').forEach(el => el.textContent = '');

    const arrows = document.querySelectorAll('#minmaxTable th .sort-indicator');
    if (arrows[col]) {
        arrows[col].textContent = dir === 'asc' ? '▲' : '▼';
    }
}

const minmaxTopScroll = document.getElementById('minmaxTopScroll');
const minmaxTableWrap = document.getElementById('minmaxTableWrap');
const minmaxTopScrollInner = document.getElementById('minmaxTopScrollInner');
const minmaxTable = document.getElementById('minmaxTable');

function syncMinmaxScrollWidths() {
    if (minmaxTable && minmaxTopScrollInner) {
        minmaxTopScrollInner.style.width = minmaxTable.scrollWidth + 'px';
    }
}

let minmaxSyncingTop = false;
let minmaxSyncingBottom = false;

if (minmaxTopScroll && minmaxTableWrap) {
    minmaxTopScroll.addEventListener('scroll', () => {
        if (minmaxSyncingBottom) return;
        minmaxSyncingTop = true;
        minmaxTableWrap.scrollLeft = minmaxTopScroll.scrollLeft;
        minmaxSyncingTop = false;
    });

    minmaxTableWrap.addEventListener('scroll', () => {
        if (minmaxSyncingTop) return;
        minmaxSyncingBottom = true;
        minmaxTopScroll.scrollLeft = minmaxTableWrap.scrollLeft;
        minmaxSyncingBottom = false;
    });
}

window.addEventListener('load', syncMinmaxScrollWidths);
window.addEventListener('resize', syncMinmaxScrollWidths);
syncMinmaxScrollWidths();
</script>
