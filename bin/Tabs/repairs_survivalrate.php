<?php
require_once APP_ROOT . "/bin/Model/Cog7Repairables.php";

$model = new Cog7Repairables();
$rows = $model->getReport();

$preselectedNiin = trim((string)($_GET['sr_search'] ?? $_GET['niin'] ?? ''));
$preselectedLrc = trim((string)($_GET['sr_lrc'] ?? ''));
$preselectedMin12 = (string)($_GET['sr_min12'] ?? '0');
$preselectedMinAll = (string)($_GET['sr_minAll'] ?? '0');

$lrcOptions = [];
foreach ($rows as $row) {
    if (!empty($row['lrc'])) {
        $lrcOptions[$row['lrc']] = true;
    }
}
$lrcOptions = array_keys($lrcOptions);
sort($lrcOptions);
?>

<div class="cog7-page">

<h2>Survival Report</h2>
<div class="subtext">
    Shows COG 7 NIINs shipped in the last 3 years, sorted by most recent ship date.
    Survival % = percent of repair actions that ended in A, D, or G condition.
</div>

<div class="controls">
    <div class="control-group">
        <label for="searchText">Search NIIN / LRC</label>
        <input
            type="text"
            id="searchText"
            placeholder="Type NIIN or LRC"
            value="<?= htmlspecialchars($preselectedNiin) ?>"
        >
    </div>

    <div class="control-group">
        <label for="lrcFilter">LRC</label>
        <select id="lrcFilter">
            <option value="">All</option>
            <?php foreach ($lrcOptions as $lrc): ?>
                <option value="<?= htmlspecialchars($lrc) ?>" <?= strcasecmp((string)$lrc, $preselectedLrc) === 0 ? 'selected' : '' ?>>
                    <?= htmlspecialchars($lrc) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="control-group">
        <label for="min12mActions">Min 12M Repair Actions</label>
        <input type="number" id="min12mActions" min="0" value="<?= htmlspecialchars($preselectedMin12) ?>">
    </div>

    <div class="control-group">
        <label for="minLifetimeActions">Min Lifetime Repair Actions</label>
        <input type="number" id="minLifetimeActions" min="0" value="<?= htmlspecialchars($preselectedMinAll) ?>">
    </div>

    <div class="control-group">
        <button type="button" id="resetFilters">Reset Filters</button>
    </div>
</div>

<div class="results-count">
    Showing <span id="visibleCount">0</span> rows
</div>

<div class="table-wrap">
<table id="survivalTable">
    <thead>
        <tr>
            <th class="sortable">NIIN</th>
            <th class="sortable">LRC</th>
            <th class="sortable">Std Price</th>
            <th class="sortable">Last Ship Date</th>
            <th class="sortable">12M Repair Actions</th>
            <th class="sortable">12M Survival %</th>
            <th class="sortable">Lifetime Repair Actions</th>
            <th class="sortable">Lifetime Survival %</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($rows as $r): ?>
            <?php
                $cls12 = '';
                if ($r['survival_12m'] !== null) {
                    if ($r['survival_12m'] < 0.50) {
                        $cls12 = 'bad';
                    } elseif ($r['survival_12m'] < 0.75) {
                        $cls12 = 'warn';
                    } else {
                        $cls12 = 'good';
                    }
                }

                $clsAll = '';
                if ($r['survival_all'] !== null) {
                    if ($r['survival_all'] < 0.50) {
                        $clsAll = 'bad';
                    } elseif ($r['survival_all'] < 0.75) {
                        $clsAll = 'warn';
                    } else {
                        $clsAll = 'good';
                    }
                }
            ?>
            <tr
                data-niin="<?= htmlspecialchars($r['niin']) ?>"
                data-lrc="<?= htmlspecialchars($r['lrc']) ?>"
                data-actions12="<?= (int)$r['repair_actions_12m'] ?>"
                data-actionsall="<?= (int)$r['repair_actions_all'] ?>"
            >
                <td><?= htmlspecialchars($r['niin']) ?></td>
                <td><?= htmlspecialchars($r['lrc']) ?></td>
                <td class="num"><?= number_format((float)$r['std_price'], 2) ?></td>
                <td class="center"><?= htmlspecialchars($r['last_ship_date']) ?></td>
                <td class="num"><?= (int)$r['repair_actions_12m'] ?></td>
                <td class="num <?= $cls12 ?>">
                    <?= $r['survival_12m'] !== null ? number_format($r['survival_12m'] * 100, 1) . '%' : 'N/A' ?>
                </td>
                <td class="num"><?= (int)$r['repair_actions_all'] ?></td>
                <td class="num <?= $clsAll ?>">
                    <?= $r['survival_all'] !== null ? number_format($r['survival_all'] * 100, 1) . '%' : 'N/A' ?>
                </td>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>
</div>

</div>

<script>
(function () {
    const searchText = document.getElementById('searchText');
    const lrcFilter = document.getElementById('lrcFilter');
    const min12mActions = document.getElementById('min12mActions');
    const resetFilters = document.getElementById('resetFilters');
    const minLifetimeActions = document.getElementById('minLifetimeActions');
    const visibleCount = document.getElementById('visibleCount');
    const table = document.getElementById('survivalTable');
    const rows = Array.from(table.querySelectorAll('tbody tr'));

    function updateUrlAndExportLink() {
        const url = new URL(window.location.href);

        url.searchParams.set('tab', 'survivalrate');
        url.searchParams.set('fy', '<?= htmlspecialchars((string)$fyRange['fiscal_year']) ?>');
        url.searchParams.set('sr_search', searchText.value.trim());
        url.searchParams.set('sr_lrc', lrcFilter.value.trim());
        url.searchParams.set('sr_min12', min12mActions.value || '0');
        url.searchParams.set('sr_minAll', minLifetimeActions.value || '0');
        url.searchParams.delete('niin');
        url.searchParams.delete('export');

        history.replaceState({}, '', url.toString());

        const exportLink = document.querySelector('.page-controls .export-link');
        if (exportLink) {
            const exportUrl = new URL(url.toString());
            exportUrl.searchParams.set('export', 'xlsx');
            exportLink.href = exportUrl.toString();
        }
    }

    function applyFilters() {
        const search = searchText.value.trim().toLowerCase();
        const lrc = lrcFilter.value.trim().toLowerCase();
        const min12 = parseInt(min12mActions.value || '0', 10);
        const minAll = parseInt(minLifetimeActions.value || '0', 10);

        let shown = 0;

        rows.forEach(row => {
            const niin = (row.dataset.niin || '').toLowerCase();
            const rowLrc = (row.dataset.lrc || '').toLowerCase();
            const actions12 = parseInt(row.dataset.actions12 || '0', 10);
            const actionsAll = parseInt(row.dataset.actionsall || '0', 10);

            let matches = true;

            if (search && !(niin.includes(search) || rowLrc.includes(search))) {
                matches = false;
            }

            if (lrc && rowLrc !== lrc) {
                matches = false;
            }

            if (actions12 < min12) {
                matches = false;
            }

            if (actionsAll < minAll) {
                matches = false;
            }

            row.classList.toggle('hidden-row', !matches);

            if (matches) {
                shown++;
            }
        });

        visibleCount.textContent = shown;
        updateUrlAndExportLink();
    }

    searchText.addEventListener('input', applyFilters);
    lrcFilter.addEventListener('change', applyFilters);
    min12mActions.addEventListener('input', applyFilters);
    minLifetimeActions.addEventListener('input', applyFilters);

    resetFilters.addEventListener('click', function () {
        searchText.value = '';
        lrcFilter.value = '';
        min12mActions.value = '0';
        minLifetimeActions.value = '0';
        applyFilters();
    });

    applyFilters();
})();

// COLUMN SORTING
(function () {
    const table = document.getElementById('survivalTable');
    const headers = table.querySelectorAll('thead th.sortable');
    const tbody = table.querySelector('tbody');
    const directions = {};

    headers.forEach((header, index) => {
        directions[index] = 1;
        header.style.cursor = 'pointer';

        header.addEventListener('click', () => {
            const rows = Array.from(tbody.querySelectorAll('tr'));
            const dir = directions[index];

            headers.forEach(h => {
                h.textContent = h.textContent.replace(/[▲▼]/g, '').trim();
            });

            rows.sort((a, b) => {
                let A = a.children[index].textContent.trim();
                let B = b.children[index].textContent.trim();

                // Handle N/A
                if (A === 'N/A') A = '';
                if (B === 'N/A') B = '';

                // Remove percent signs and commas
                const cleanA = A.replace('%', '').replace(/,/g, '');
                const cleanB = B.replace('%', '').replace(/,/g, '');

                const numA = parseFloat(cleanA);
                const numB = parseFloat(cleanB);

                if (!isNaN(numA) && !isNaN(numB)) {
                    return (numA - numB) * dir;
                }

                const dateA = Date.parse(A);
                const dateB = Date.parse(B);

                if (!isNaN(dateA) && !isNaN(dateB)) {
                    return (dateA - dateB) * dir;
                }

                return A.localeCompare(B) * dir;
            });

            rows.forEach(row => tbody.appendChild(row));

            header.textContent = header.textContent.replace(/[▲▼]/g, '').trim() + (dir === 1 ? ' ▲' : ' ▼');
            directions[index] *= -1;
        });
    });
})();
</script>
