<?php
require_once __DIR__ . "/bootstrap.php";
require_once APP_ROOT . "/vendor/autoload.php";
require_once APP_ROOT . "/bin/Utilities/xlsx_helper.php";
require_once APP_ROOT . "/bin/Model/Procurements.php";

/*
 * Inventory Min/Max moved to inventory.php. Preserve old bookmarks.
 */
if (isset($_GET['tab']) && $_GET['tab'] === 'minmax') {
    $query = $_GET;
    $query['tab'] = 'minmax';
    header('Location: inventory.php?' . http_build_query($query));
    exit;
}

$allowedTabs = ['procurements', 'backorder_procurements'];
$selectedTab = $_GET['tab'] ?? 'procurements';

if (!in_array($selectedTab, $allowedTabs, true)) {
    $selectedTab = 'procurements';
}

/*
 * Export XLSX for Excel
 * Must run before ANY HTML output.
 */
if (isset($_GET['export']) && $_GET['export'] === 'xlsx') {
    $procure = new Procurements();

    if ($selectedTab === 'backorder_procurements') {
        $rows = $procure->getBackOrderProcurements();

        $headers = !empty($rows) ? array_keys($rows[0]) : [
            'NIIN',
            'Support Qty',
            'I.O. Qty',
            'Requested Qty',
            'On Order Qty',
            'Purchase Vehicle',
            'Contract Info'
        ];

        xlsx_helper::download(
            'backorder_procurements_' . date('Y-m-d') . '.xlsx',
            $headers,
            $rows,
            ['NIIN', 'Purchase Vehicle', 'Contract Info'],
            'Backorder Procurements'
        );
    } else {
        $rows = $procure->getProcurements();

        $headers = !empty($rows) ? array_keys($rows[0]) : [
            'Folder',
            'Program',
            'Request Date',
            'NIIN',
            'Part',
            'Nomen',
            'Purchase Type',
            'Qty Requested',
            'Requested By',
            'Status',
            'Purchase Vehicle',
            'Item Cost (each)',
            'Extended Cost',
            'Quote Request Date',
            'Date Submitted',
            'Contract Number',
            'Clin Number',
            'Quote Number',
            'PO Number',
            'Qty Ordered',
            'Award Date',
            'EDD Date',
            'Receive Date',
            'Comments'
        ];

        xlsx_helper::download(
            'procurements_' . date('Y-m-d') . '.xlsx',
            $headers,
            $rows,
            ['NIIN', 'Part', 'Contract Number', 'Quote Number', 'PO Number'],
            'Procurements'
        );
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Procurements</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="procure-page">
<?php include 'menu.php'; ?>

<div class="page-wrap">
    <h1 class="page-title">Procurements</h1>

    <div class="tab-bar">
        <a class="tab-link <?= $selectedTab === 'procurements' ? 'active' : '' ?>"
           href="procurements.php?tab=procurements">Procurements</a>

        <a class="tab-link <?= $selectedTab === 'backorder_procurements' ? 'active' : '' ?>"
           href="procurements.php?tab=backorder_procurements">Backorder Procurements</a>
    </div>

    <div class="tab-content">
        <?php
        switch ($selectedTab) {
            case 'backorder_procurements':
                require_once APP_ROOT . '/bin/Tabs/procure_backorderprocurements.php';
                break;
            case 'procurements':
            default:
                require_once APP_ROOT . '/bin/Tabs/procure_procurements.php';
                break;
        }
        ?>
    </div>
</div>

</body>
</html>
