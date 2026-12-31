<?php
require_once __DIR__ . "/bootstrap.php";
require_once APP_ROOT . "/vendor/autoload.php";
require_once APP_ROOT . "/bin/Utilities/xlsx_helper.php";
require_once APP_ROOT . "/bin/Model/Procurements.php";

$allowedTabs = ['procurements', 'backorder_procurements', 'minmax'];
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
    } elseif ($selectedTab === 'minmax') {
        require_once APP_ROOT . "/bin/Model/MinMax.php";
        $view = strtolower((string)($_GET['view'] ?? MinMax::RANK_CAV));
        if (!in_array($view, [MinMax::RANK_CAV, MinMax::RANK_MESC, MinMax::RANK_ALL], true)) {
            $view = MinMax::RANK_CAV;
        }
        $minmax = new MinMax();
        $rows = $minmax->getMinMaxData(null, $view);

        $headers = !empty($rows) ? array_keys($rows[0]) : [
            'NIIN',
            'NOMEN',
            'Inventory_Part_Numbers',
            'COG',
            'CAV_QTRDEMAND',
            'Avg_Quarterly_Demand_5qtr',
            'Planning_Quarterly_Demand',
            'A OnHand',
            'D OnHand',
            'G OnHand',
            'F OnHand',
            'Outstanding_Backorders',
            'Recommended_Minimum',
            'Recommended_Maximum',
            'Estimated_Recovery',
            'Projected_A_Inventory',
            'Purchase_Target',
            'Recommended_Action',
            'Recommendation_Reason',
            'Recommended_Purchase_Quantity'
        ];

        $topN = MinMax::TOP_N_DEMAND_DRIVERS;
        if ($view === MinMax::RANK_ALL) {
            $filename = 'inventory_minmax_all_' . date('Y-m-d') . '.xlsx';
            $sheetName = 'Inventory MinMax All';
        } elseif ($view === MinMax::RANK_MESC) {
            $filename = 'inventory_minmax_mesc_top' . $topN . '_' . date('Y-m-d') . '.xlsx';
            $sheetName = 'Inventory MinMax MESC Top ' . $topN;
        } else {
            $filename = 'inventory_minmax_cav_top' . $topN . '_' . date('Y-m-d') . '.xlsx';
            $sheetName = 'Inventory MinMax CAV Top ' . $topN;
        }

        xlsx_helper::download(
            $filename,
            $headers,
            $rows,
            [
                'NIIN',
                'NOMEN',
                'Inventory_Part_Numbers',
                'COG',
                'Purchase_Target',
                'Last_Shipment_Date',
                'Demand_History_Status',
                'Inventory_Status',
                'Planning_Rate_Window',
                'Repair_Confidence_Flag',
                'Rate_Deterioration',
                'Last_Repair_Date',
                'Last_Successful_Repair_Date',
                'Recommended_Action',
                'Recommendation_Reason',
                'Data_Limitations',
                'DG_Review_Recommended'
            ],
            $sheetName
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

        <a class="tab-link <?= $selectedTab === 'minmax' ? 'active' : '' ?>"
           href="procurements.php?tab=minmax">Inventory Min/Max</a>
    </div>

    <div class="tab-content">
        <?php
        switch ($selectedTab) {
            case 'backorder_procurements':
                require_once APP_ROOT . '/bin/Tabs/procure_backorderprocurements.php';
                break;
            case 'minmax':
                require_once APP_ROOT . '/bin/Tabs/procure_minmax.php';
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
