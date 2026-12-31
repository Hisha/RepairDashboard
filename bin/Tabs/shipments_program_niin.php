<?php
require_once APP_ROOT . '/bin/Model/Shipments.php';
require_once APP_ROOT . '/bin/Utilities/helpers.php';

$shipmentsModel = new Shipments();

$selectedFiscalYear = isset($_GET['fy']) ? (int)$_GET['fy'] : null;
$selectedProgram = $_GET['program'] ?? '';
$selectedCog = $_GET['cog'] ?? '';

$fyRange = helpers::getFiscalYearDateRange($selectedFiscalYear);

$programOptions = $shipmentsModel->getDistinctShipmentPrograms(
    $fyRange['start_date'],
    $fyRange['end_date']
);

$programSummary = $shipmentsModel->getProgramShipmentSummary(
    $selectedCog !== '' ? $selectedCog : null,
    $fyRange['start_date'],
    $fyRange['end_date']
);

$niinAnalysis = $shipmentsModel->getNiinShipmentAnalysis(
    $selectedProgram !== '' ? $selectedProgram : null,
    $selectedCog !== '' ? $selectedCog : null,
    $fyRange['start_date'],
    $fyRange['end_date']
);

$chartLabels = [];
$chartValues = [];

foreach ($programSummary as $row) {
    $chartLabels[] = $row['Program'] ?? 'Unknown';
    $chartValues[] = (int)($row['Total Qty'] ?? 0);
}

$exportUrl = 'shipments.php?tab=program_niin'
    . '&fy=' . urlencode((string)$fyRange['fiscal_year'])
    . ($selectedProgram !== '' ? '&program=' . urlencode($selectedProgram) : '')
    . ($selectedCog !== '' ? '&cog=' . urlencode($selectedCog) : '')
    . '&export=xlsx';
?>

<h2><?= htmlspecialchars($fyRange['label']) ?> Program / NIIN Analysis</h2>

<div class="analysis-filter-wrap">
    <form class="analysis-filter-form" method="get" action="shipments.php">
        <input type="hidden" name="tab" value="program_niin">
        <input type="hidden" name="fy" value="<?= htmlspecialchars((string)$fyRange['fiscal_year']) ?>">

        <div class="analysis-filter-group">
            <label for="program">Program</label>
            <select name="program" id="program">
                <option value="">All Programs</option>
                <?php foreach ($programOptions as $option): ?>
                    <option value="<?= htmlspecialchars($option['Program']) ?>"
                        <?= $selectedProgram === $option['Program'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($option['Program']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="analysis-filter-group">
            <label for="cog">COG</label>
            <select name="cog" id="cog">
                <option value="">All COGs</option>
                <option value="1" <?= $selectedCog === '1' ? 'selected' : '' ?>>1 COG</option>
                <option value="7" <?= $selectedCog === '7' ? 'selected' : '' ?>>7 COG</option>
            </select>
        </div>

        <div class="analysis-filter-group">
            <button type="submit">Apply</button>
        </div>

        <div class="analysis-filter-group">
            <a class="analysis-export-link" href="<?= htmlspecialchars($exportUrl) ?>">Export Excel</a>
        </div>
    </form>
</div>

<div class="analysis-summary">
    <strong>Filters:</strong>
    FY = <?= htmlspecialchars($fyRange['label']) ?>
    | Program = <?= $selectedProgram !== '' ? htmlspecialchars($selectedProgram) : 'All Programs' ?>
    | COG = <?= $selectedCog !== '' ? htmlspecialchars($selectedCog) : 'All COGs' ?>
</div>

<?php if ($selectedProgram === ''): ?>
    <?php if (empty($chartLabels)): ?>
        <p>No program shipment summary data found.</p>
    <?php else: ?>
        <div class="analysis-chart-wrap">
            <canvas id="programShipmentSummaryChart"></canvas>
        </div>

        <script>
        (() => {
            const labels = <?= json_encode($chartLabels) ?>;
            const values = <?= json_encode($chartValues) ?>;
            const fiscalYear = <?= json_encode((string)$fyRange['fiscal_year']) ?>;
            const selectedCog = <?= json_encode($selectedCog) ?>;

            const canvas = document.getElementById('programShipmentSummaryChart');
            if (!canvas) {
                return;
            }

            canvas.style.cursor = 'pointer';

            new Chart(canvas, {
                type: 'bar',
                data: {
                    labels: labels,
                    datasets: [{
                        label: 'Total Reqs',
                        data: values
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    indexAxis: 'y',
                    plugins: {
                        legend: {
                            display: false
                        },
                        title: {
                            display: true,
                            text: 'Top Programs by Total Reqs'
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    return 'Total Reqs: ' + Number(context.parsed.x || 0).toLocaleString();
                                }
                            }
                        }
                    },
                    onClick: (event, elements) => {
                        if (!elements.length) {
                            return;
                        }

                        const index = elements[0].index;
                        const program = labels[index];

                        let url = 'shipments.php?tab=program_niin'
                            + '&fy=' + encodeURIComponent(fiscalYear)
                            + '&program=' + encodeURIComponent(program);

                        if (selectedCog !== '') {
                            url += '&cog=' + encodeURIComponent(selectedCog);
                        }

                        window.location.href = url;
                    }
                }
            });
        })();
        </script>
    <?php endif; ?>
<?php endif; ?>

<h3 class="analysis-table-title">
    <?= $selectedProgram !== '' ? htmlspecialchars($selectedProgram) . ' NIIN Breakdown' : 'Top NIINs Overall' ?>
</h3>

<?php if (empty($niinAnalysis)): ?>
    <p>No NIIN shipment analysis data found.</p>
<?php else: ?>
<div class="analysis-table-wrap">
    <table class="analysis-table">
        <thead>
        <tr>
            <th>NIIN</th>
            <th>Part</th>
            <th>Nomen</th>
            <th>Program</th>
            <th>Total Qty</th>
            <th>Total Reqs</th>
            <th>Last Ship Date</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($niinAnalysis as $row): ?>
            <tr>
                <td><?= htmlspecialchars($row['NIIN']) ?></td>
                <td><?= htmlspecialchars($row['Part']) ?></td>
                <td><?= htmlspecialchars($row['Nomen']) ?></td>
                <td><?= htmlspecialchars($row['Program']) ?></td>
                <td class="number-cell"><?= number_format((float)$row['Total Qty'], 0) ?></td>
                <td class="number-cell"><?= number_format((float)$row['Total Reqs'], 0) ?></td>
                <td><?= htmlspecialchars($row['Last Ship Date']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>