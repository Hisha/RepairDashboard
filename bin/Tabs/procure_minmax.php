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
