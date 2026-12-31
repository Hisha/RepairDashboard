<?php
require_once __DIR__ . '/bootstrap.php';
require_once APP_ROOT . '/vendor/autoload.php';
require_once APP_ROOT . '/bin/Utilities/xlsx_helper.php';
require_once APP_ROOT . '/bin/Model/CavRequisitions.php';
require_once APP_ROOT . '/bin/Model/SYS_ProgramMapping.php';

$programMapping = new SYS_ProgramMapping();
$cavRequisitions = new CavRequisitions();

$selectedProgram = trim((string) (
    $_POST['ddlDistinctNormalizedProgram']
    ?? $_GET['ddlDistinctNormalizedProgram']
    ?? ''
));

$error = '';
$oldShipTrack = [];
$reportGenerated = false;

$tableHeaders = [
    'DATE',
    'DOCUMENT #',
    'COMMAND',
    'MODE',
    'SHIPPING PRIORITY',
    'TCN #',
    'TMR #',
    'DIMS',
    'WEIGHT',
    'COST',
    'RCDN',
    'CAV DATE',
    'GTO CUSTODY',
    'SHIP DATE',
    'FINAL SHIP MODE',
    'TRACKING #',
    'DELIVERY DATE',
    'SIGNATURE',
    'NOTES',
];

$numericColumns = ['WEIGHT', 'COST'];
$dateColumns = ['DATE', 'CAV DATE', 'SHIP DATE', 'DELIVERY DATE'];
$wrapColumns = ['NOTES', 'SIGNATURE', 'DIMS'];
$textColumns = ['DOCUMENT #', 'TCN #', 'TMR #', 'TRACKING #', 'RCDN', 'COMMAND', 'NIIN'];

/**
 * Render the program pulldown, preferring SYS_ProgramMapping DDL helpers
 * so the control matches the rest of the site.
 */
function renderOldShipmentProgramDropdown(SYS_ProgramMapping $programMapping, string $selectedProgram): string
{
    $ddlMethods = [
        'getDDLDistinctNormalizedProgram',
        'getDDLNormalizedProgram',
        'getDistinctNormalizedProgramDDL',
        'getNormalizedProgramDropdown',
    ];

    foreach ($ddlMethods as $method) {
        if (method_exists($programMapping, $method)) {
            return (string) $programMapping->$method($selectedProgram);
        }
    }

    $programs = [];
    $listMethods = [
        'getDistinctNormalizedPrograms',
        'getNormalizedPrograms',
        'getPrograms',
    ];

    foreach ($listMethods as $method) {
        if (method_exists($programMapping, $method)) {
            $programs = $programMapping->$method();
            break;
        }
    }

    $html = "<select name='ddlDistinctNormalizedProgram' id='ddlDistinctNormalizedProgram'>";
    $html .= "<option value=''>Select a program.</option>";

    foreach ((array) $programs as $row) {
        if (is_string($row) || is_numeric($row)) {
            $value = (string) $row;
            $label = (string) $row;
        } else {
            $row = (array) $row;
            $value = (string) (
                $row['normalized_program']
                ?? $row['program']
                ?? $row['Program']
                ?? $row['value']
                ?? reset($row)
                ?? ''
            );
            $label = (string) ($row['label'] ?? $row['program_label'] ?? $value);
        }

        if ($value === '') {
            continue;
        }

        $selected = ($selectedProgram === $value) ? ' selected' : '';
        $html .= '<option value="' . htmlspecialchars($value) . '"' . $selected . '>'
            . htmlspecialchars($label) . '</option>';
    }

    $html .= '</select>';

    return $html;
}

function formatOldShipmentValue(string $column, $value, array $numericColumns, array $dateColumns): string
{
    if ($value === null || $value === '') {
        return '';
    }

    if ($column === 'COST' && is_numeric($value)) {
        return '$' . number_format((float) $value, 2);
    }

    if (in_array($column, $numericColumns, true) && is_numeric($value)) {
        return number_format((float) $value, 2);
    }

    if (in_array($column, $dateColumns, true)) {
        $raw = trim((string) $value);
        if ($raw === '' || str_starts_with($raw, '0000-00-00')) {
            return '';
        }
        $ts = strtotime($raw);
        if ($ts !== false) {
            return date('Y-m-d', $ts);
        }
    }

    return (string) $value;
}

$generateRequested = (
    ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['btnGenerateReport']))
    || isset($_GET['btnGenerateReport'])
    || isset($_GET['export'])
    || $selectedProgram !== ''
);

if ($generateRequested) {
    if ($selectedProgram === '') {
        $error = 'Please select a program.';
    } else {
        try {
            $oldShipTrack = $cavRequisitions->getOldShipmentTracking($selectedProgram);
            $reportGenerated = true;
        } catch (Throwable $e) {
            error_log('oldshipmenttracker report error: ' . $e->getMessage());
            $error = 'Report Error: ' . $e->getMessage() . ' in ' . $e->getFile() . ' on line ' . $e->getLine();
        }
    }
}

if (isset($_GET['export']) && $_GET['export'] === 'xlsx' && $reportGenerated && $error === '') {
    $headers = !empty($oldShipTrack) ? array_keys($oldShipTrack[0]) : $tableHeaders;
    $safeProgram = preg_replace('/[^A-Za-z0-9_-]+/', '_', $selectedProgram);
    $safeProgram = trim($safeProgram, '_') ?: 'program';

    xlsx_helper::download(
        'old_shipment_tracking_' . $safeProgram . '_' . date('Y-m-d') . '.xlsx',
        $headers,
        $oldShipTrack,
        $textColumns,
        'Shipment Tracking'
    );
    exit;
}

$exportUrl = 'oldshipmenttracker.php?' . http_build_query([
    'ddlDistinctNormalizedProgram' => $selectedProgram,
    'export' => 'xlsx',
]);

$rowCount = count($oldShipTrack);
$undeliveredCount = 0;
foreach ($oldShipTrack as $row) {
    $delivery = trim((string) ($row['DELIVERY DATE'] ?? ''));
    if ($delivery === '' || str_starts_with($delivery, '0000-00-00')) {
        $undeliveredCount++;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Old Shipment Tracker</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<?php include 'menu.php'; ?>

<div class="page-wrap">
    <div class="page-header">
        <h1 class="page-title">Old Shipment Tracker</h1>
        <?php if ($reportGenerated): ?>
            <span class="count"><?= number_format($rowCount) ?> records</span>
        <?php endif; ?>
    </div>

    <div class="form-block">
        <form method="get" action="oldshipmenttracker.php" id="programForm">
            <div class="form-row">
                <label for="ddlDistinctNormalizedProgram">Program</label>
                <?= renderOldShipmentProgramDropdown($programMapping, $selectedProgram) ?>
            </div>
            <div class="form-row form-actions">
                <button type="submit" class="generate-btn" name="btnGenerateReport" value="1">Generate Report</button>
            </div>
        </form>
    </div>

    <?php if ($error !== ''): ?>
        <div class="error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <?php if ($reportGenerated && $error === ''): ?>
        <div class="info-banner">
            Showing shipment tracking for <strong><?= htmlspecialchars($selectedProgram) ?></strong>
            &nbsp;|&nbsp; <?= number_format($rowCount) ?> records
            &nbsp;|&nbsp; <?= number_format($undeliveredCount) ?> without a delivery date
        </div>

        <div class="toolbar">
            <div class="toolbar-left">
                <div class="search-box">
                    <input
                        type="text"
                        id="tableSearch"
                        placeholder="Search shipment tracking..."
                        onkeyup="filterTable()"
                    >
                </div>
                <div class="view-toggle" role="group" aria-label="Delivery filter">
                    <button type="button" class="view-btn active" data-filter="all" onclick="setDeliveryFilter('all')">All</button>
                    <button type="button" class="view-btn" data-filter="undelivered" onclick="setDeliveryFilter('undelivered')">Undelivered</button>
                    <button type="button" class="view-btn" data-filter="delivered" onclick="setDeliveryFilter('delivered')">Delivered</button>
                </div>
                <div class="legend">
                    <span class="legend-chip pending-chip"></span> No delivery date
                </div>
            </div>
            <div>
                <a class="export-btn" href="<?= htmlspecialchars($exportUrl) ?>">Export to Excel</a>
            </div>
        </div>

        <div class="top-scroll" id="topScroll">
            <div class="top-scroll-inner" id="topScrollInner"></div>
        </div>

        <div class="table-wrap" id="tableWrap">
            <table id="shipmentTable">
                <thead>
                    <tr>
                        <?php foreach ($tableHeaders as $i => $header): ?>
                            <th onclick="sortTable(<?= (int) $i ?>)"><?= htmlspecialchars($header) ?><span class="sort-indicator"></span></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($oldShipTrack)): ?>
                        <?php foreach ($oldShipTrack as $row): ?>
                            <?php
                            $deliveryRaw = trim((string) ($row['DELIVERY DATE'] ?? ''));
                            $isPending = ($deliveryRaw === '' || str_starts_with($deliveryRaw, '0000-00-00'));
                            $rowClass = $isPending ? 'pending-row' : '';
                            ?>
                            <tr class="<?= $rowClass ?>" data-delivered="<?= $isPending ? '0' : '1' ?>">
                                <?php foreach ($tableHeaders as $column): ?>
                                    <?php
                                    $rawValue = $row[$column] ?? '';
                                    $displayValue = formatOldShipmentValue(
                                        $column,
                                        $rawValue,
                                        $numericColumns,
                                        $dateColumns
                                    );
                                    $classes = [];
                                    if (in_array($column, $numericColumns, true) || $column === 'COST') {
                                        $classes[] = 'number-cell';
                                    }
                                    if (in_array($column, $wrapColumns, true)) {
                                        $classes[] = 'comments-cell';
                                    }
                                    $classAttr = $classes ? ' class="' . implode(' ', $classes) . '"' : '';
                                    ?>
                                    <td<?= $classAttr ?>><?= htmlspecialchars($displayValue) ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
            <div id="noResultsMessage" class="no-results">No matching records found.</div>
            <?php if (empty($oldShipTrack)): ?>
                <div class="empty-state">No shipment tracking records found for this program.</div>
            <?php endif; ?>
        </div>
    <?php elseif ($error === ''): ?>
        <div class="empty-prompt">
            Select a program from the pulldown and click <strong>Generate Report</strong> to view shipment tracking data.
        </div>
    <?php endif; ?>
</div>

<script>
let currentSortColumn = -1;
let currentSortDirection = 'asc';
let deliveryFilter = 'all';

function setDeliveryFilter(filter) {
    deliveryFilter = filter;
    document.querySelectorAll('.view-toggle .view-btn').forEach(btn => {
        btn.classList.toggle('active', btn.getAttribute('data-filter') === filter);
    });
    filterTable();
}

function filterTable() {
    const input = document.getElementById('tableSearch');
    if (!input) {
        return;
    }

    const filter = input.value.toLowerCase();
    const rows = document.querySelectorAll('#shipmentTable tbody tr');
    let visibleCount = 0;

    rows.forEach(row => {
        const delivered = row.getAttribute('data-delivered') === '1';
        const matchesDelivery =
            deliveryFilter === 'all'
            || (deliveryFilter === 'delivered' && delivered)
            || (deliveryFilter === 'undelivered' && !delivered);
        const text = row.innerText.toLowerCase();
        const matchesSearch = filter === '' || text.includes(filter);

        if (matchesDelivery && matchesSearch) {
            row.style.display = '';
            visibleCount++;
        } else {
            row.style.display = 'none';
        }
    });

    const noResults = document.getElementById('noResultsMessage');
    if (noResults) {
        noResults.style.display = visibleCount === 0 ? 'block' : 'none';
    }
}

function sortTable(col) {
    const tbody = document.querySelector('#shipmentTable tbody');
    if (!tbody) {
        return;
    }

    const rows = Array.from(tbody.querySelectorAll('tr'));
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

        if (!isNaN(dateA) && !isNaN(dateB) && /[\/\-]/.test(A) && /[\/\-]/.test(B)) {
            result = dateA - dateB;
        } else if (A !== '' && B !== '' && !isNaN(numA) && !isNaN(numB)) {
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
    syncScrollWidths();
}

function updateSortIndicators(col, dir) {
    document.querySelectorAll('#shipmentTable .sort-indicator').forEach(el => el.textContent = '');
    const arrows = document.querySelectorAll('#shipmentTable th .sort-indicator');
    if (arrows[col]) {
        arrows[col].textContent = dir === 'asc' ? '▲' : '▼';
    }
}

const topScroll = document.getElementById('topScroll');
const tableWrap = document.getElementById('tableWrap');
const topScrollInner = document.getElementById('topScrollInner');
const shipmentTable = document.getElementById('shipmentTable');

function syncScrollWidths() {
    if (shipmentTable && topScrollInner) {
        topScrollInner.style.width = shipmentTable.scrollWidth + 'px';
    }
}

let syncingTop = false;
let syncingBottom = false;

if (topScroll && tableWrap) {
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
}

const programSelect = document.getElementById('ddlDistinctNormalizedProgram')
    || document.querySelector('#programForm select');
if (programSelect) {
    if (!programSelect.id) {
        programSelect.id = 'ddlDistinctNormalizedProgram';
    }
    if (!programSelect.name) {
        programSelect.name = 'ddlDistinctNormalizedProgram';
    }
    programSelect.addEventListener('change', () => {
        const form = document.getElementById('programForm');
        if (form) {
            form.submit();
        }
    });
}

window.addEventListener('load', syncScrollWidths);
window.addEventListener('resize', syncScrollWidths);
syncScrollWidths();
</script>

</body>
</html>
