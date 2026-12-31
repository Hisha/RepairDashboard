<?php
require_once __DIR__ . "/bootstrap.php";
require_once APP_ROOT . "/vendor/autoload.php";
require_once APP_ROOT . "/bin/Utilities/xlsx_helper.php";

$allowedTabs = ['inventory', 'minmax', 'canes'];
$selectedTab = $_GET['tab'] ?? 'inventory';

if (!in_array($selectedTab, $allowedTabs, true)) {
    $selectedTab = 'inventory';
}

/*
 * Export XLSX for Excel
 * Must run before ANY HTML output.
 */
if (isset($_GET['export']) && $_GET['export'] === 'xlsx') {
    if ($selectedTab === 'minmax') {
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
    } elseif ($selectedTab === 'canes') {
        require_once APP_ROOT . '/bin/Model/BackOrders.php';

        $headers = ['NIIN', 'Part Number', 'Nomen', 'Qty Needed', 'CANES Qty'];
        $backOrdersModel = new BackOrders();
        $rows = $backOrdersModel->getCanesAvailability();

        xlsx_helper::download(
            'inventory_canes_availability_' . date('Y-m-d') . '.xlsx',
            $headers,
            $rows,
            ['NIIN', 'Part Number', 'Nomen'],
            'CANES Availability'
        );
    } else {
        require_once APP_ROOT . "/bin/Model/Inventory.php";
        require_once APP_ROOT . "/bin/Model/Receipts.php";

        $view = (isset($_GET['view']) && $_GET['view'] === 'weekly') ? 'weekly' : 'inventory';

        if ($view === 'weekly') {
            $endDate   = date('Y-m-d');
            $startDate = date('Y-m-d', strtotime('-7 days'));

            $receiptsModel = new Receipts();
            $data = $receiptsModel->getReceiptsByDateRange($startDate, $endDate);

            $grandTotalReceived = 0;
            foreach ($data as $row) {
                $grandTotalReceived += (float)($row['Received'] ?? 0);
            }

            $headers = !empty($data) ? array_keys($data[0]) : [
                'Program',
                'Condition',
                'Received'
            ];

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
            $inventoryModel = new Inventory();
            $data = $inventoryModel->getInventory();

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
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="inventory-page">
<?php include 'menu.php'; ?>

<div class="page-wrap">
    <h1 class="page-title">Inventory</h1>

    <div class="tab-bar">
        <a class="tab-link <?= $selectedTab === 'inventory' ? 'active' : '' ?>"
           href="inventory.php?tab=inventory">Inventory</a>

        <a class="tab-link <?= $selectedTab === 'minmax' ? 'active' : '' ?>"
           href="inventory.php?tab=minmax">Inventory Min/Max</a>

        <a class="tab-link <?= $selectedTab === 'canes' ? 'active' : '' ?>"
           href="inventory.php?tab=canes">CANES Availability</a>
    </div>

    <div class="tab-content">
        <?php
        switch ($selectedTab) {
            case 'minmax':
                require_once APP_ROOT . '/bin/Tabs/inventory_minmax.php';
                break;
            case 'canes':
                require_once APP_ROOT . '/bin/Tabs/inventory_canesavailability.php';
                break;
            case 'inventory':
            default:
                require_once APP_ROOT . '/bin/Tabs/inventory_inventory.php';
                break;
        }
        ?>
    </div>
</div>

</body>
</html>
