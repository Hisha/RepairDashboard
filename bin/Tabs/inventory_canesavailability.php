<?php
require_once APP_ROOT . '/bin/Model/BackOrders.php';

$tableHeaders = ['NIIN', 'Part Number', 'Nomen', 'Qty Needed', 'CANES Qty'];
$numericColumns = ['Qty Needed', 'CANES Qty'];

$backOrdersModel = new BackOrders();
$rows = $backOrdersModel->getCanesAvailability();
$rowCount = count($rows);

$exportUrl = 'inventory.php?tab=canes&export=xlsx';
?>

<h2>CANES Availability</h2>

<p class="aging-info">
    Showing distinct backordered NIINs that have matching on-hand quantity in CANES inventory.
    NIINs with no CANES stock are omitted.
    Qty Needed is the total backordered quantity; CANES Qty is the summed on-hand quantity from CANES.
</p>

<div class="toolbar">
    <div class="toolbar-left">
        <div class="search-box">
            <input
                type="text"
                id="tableSearch"
                placeholder="Search CANES availability..."
                oninput="filterTable()"
            >
        </div>
        <div class="legend">
            <span class="legend-chip can-fill-chip"></span> CANES can fully fill
            <span class="legend-chip partial-fill-chip"></span> Partial fill (CANES Qty &lt; Qty Needed)
        </div>
        <span class="count"><?= number_format($rowCount) ?> records</span>
    </div>
    <div>
        <a class="export-btn" href="<?= htmlspecialchars($exportUrl) ?>">Export to Excel</a>
    </div>
</div>

<div class="table-wrap">
    <table id="canesAvailabilityTable">
        <thead>
            <tr>
                <?php foreach ($tableHeaders as $i => $header): ?>
                    <th onclick="sortTable(<?= $i ?>)"><?= htmlspecialchars($header) ?><span class="sort-indicator"></span></th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($rows as $row): ?>
                <?php
                $qtyNeeded = (int)($row['Qty Needed'] ?? 0);
                $canesQty = (int)($row['CANES Qty'] ?? 0);
                $rowClass = ($canesQty >= $qtyNeeded && $qtyNeeded > 0) ? 'can-fill' : 'partial-fill';
                ?>
                <tr class="<?= $rowClass ?>">
                    <?php foreach ($tableHeaders as $column): ?>
                        <?php
                        $isNumeric = in_array($column, $numericColumns, true);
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

<script>
document.addEventListener('DOMContentLoaded', filterTable);
let currentSortColumn = -1;
let currentSortDirection = 'asc';

function filterTable() {
    const input = document.getElementById('tableSearch');
    const filter = input.value.toLowerCase();
    const rows = document.querySelectorAll('#canesAvailabilityTable tbody tr');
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
    const tbody = document.querySelector('#canesAvailabilityTable tbody');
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
    document.querySelectorAll('#canesAvailabilityTable .sort-indicator').forEach(el => el.textContent = '');

    const arrows = document.querySelectorAll('#canesAvailabilityTable th .sort-indicator');
    if (arrows[col]) {
        arrows[col].textContent = dir === 'asc' ? '▲' : '▼';
    }
}
</script>
