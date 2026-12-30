<?php

require_once __DIR__ . '/bootstrap.php';
require_once APP_ROOT . '/vendor/autoload.php';
require_once APP_ROOT . '/bin/Model/CavRequisitions.php';
require_once APP_ROOT . '/bin/Model/Shipments.php';
require_once APP_ROOT . '/bin/Model/SYS_ProgramMapping.php';
require_once APP_ROOT . '/bin/Presentations/PowerPointBuilder.php';
require_once APP_ROOT . '/bin/Utilities/helpers.php';
require_once APP_ROOT . '/bin/Utilities/xlsx_helper.php';
require_once APP_ROOT . '/bin/Utilities/xlsx_styled_helper.php';

$selectedTab = $_GET['tab'] ?? ($_POST['tab'] ?? 'overview');
$allowedTabs = ['overview', 'shipment_data', 'program_niin', 'last_5_quarters', 'no_shipment_inventory', 'drmo', 'reportable_numbers', 'powerpoint_report'];

if (!in_array($selectedTab, $allowedTabs, true)) {
    $selectedTab = 'overview';
}

$selectedFiscalYear = isset($_GET['fy'])
? (int)$_GET['fy']
: (isset($_POST['fy']) ? (int)$_POST['fy'] : null);
$fyRange = helpers::getFiscalYearDateRange($selectedFiscalYear);

if (
    $selectedTab === 'shipment_data'
    && isset($_GET['export'])
    && $_GET['export'] === 'xlsx'
    ) {
        $shipmentsModel = new Shipments();

        $selectedNiinFilter = $_GET['niin'] ?? null;
        $selectedCogFilter = $_GET['cog'] ?? null;
        $isWeeklyExport = isset($_GET['view']) && $_GET['view'] === 'weekly';

        if ($isWeeklyExport) {
            $exportStart = date('Y-m-d', strtotime('-7 days'));
            $exportEnd   = date('Y-m-d');
            $filename    = 'shipment_weekly_' . date('Y-m-d') . '.xlsx';
        } else {
            $exportStart = $fyRange['start_date'];
            $exportEnd   = $fyRange['end_date'];
            $filename    = 'shipment_data_' . $fyRange['label'] . '.xlsx';
        }

        // Weekly ignores NIIN filter (aggregate view); COG is still applied
        $niinForQuery = $isWeeklyExport
            ? null
            : ($selectedNiinFilter !== '' ? $selectedNiinFilter : null);

        $shipmentData = $shipmentsModel->getShipmentsListByFiscalYear(
            $niinForQuery,
            $selectedCogFilter !== '' ? $selectedCogFilter : null,
            $exportStart,
            $exportEnd
            );

        if ($isWeeklyExport) {
            // Condensed weekly: Program | Condition | Qty
            $grouped = [];
            $grandTotal = 0;

            foreach ($shipmentData as $row) {
                $program   = trim((string)($row['Program'] ?? 'Unknown'));
                $condition = trim((string)($row['Condition'] ?? ''));
                $qty       = (float)($row['Qty'] ?? 0);
                $key       = $program . "\0" . $condition;

                if (!isset($grouped[$key])) {
                    $grouped[$key] = [
                        'Program'   => $program,
                        'Condition' => $condition,
                        'Qty'       => 0
                    ];
                }
                $grouped[$key]['Qty'] += $qty;
                $grandTotal += $qty;
            }

            uasort($grouped, function ($a, $b) {
                $cmp = strnatcasecmp($a['Program'], $b['Program']);
                if ($cmp !== 0) {
                    return $cmp;
                }
                return strnatcasecmp($a['Condition'], $b['Condition']);
            });

            $headers = ['Program', 'Condition', 'Qty'];
            $exportRows = [];

            // Date-range banner
            $exportRows[] = [
                '_row_type' => 'highlight_blue',
                'Program'   => 'Date range: ' . $exportStart . ' – ' . $exportEnd . ' (last 7 days)',
                'Condition' => '',
                'Qty'       => ''
            ];

            foreach ($grouped as $g) {
                $exportRows[] = [
                    '_row_type' => 'normal',
                    'Program'   => $g['Program'],
                    'Condition' => $g['Condition'],
                    'Qty'       => $g['Qty']
                ];
            }

            $exportRows[] = [
                '_row_type' => 'grand_total',
                'Program'   => 'Totals:',
                'Condition' => '',
                'Qty'       => $grandTotal
            ];

            xlsx_styled_helper::download(
                $filename,
                $headers,
                $exportRows,
                [
                    'sheetTitle' => 'Weekly (' . $exportStart . ' – ' . $exportEnd . ')',
                    'textColumns' => ['Program', 'Condition'],
                    'numberFormats' => [
                        'Qty' => '0'
                    ]
                ]
            );
        } else {
            $headers = [
                'Ship Date',
                'NIIN',
                'Part',
                'Nomen',
                'Qty',
                'Program',
                'Condition',
                'Issued To'
            ];

            $rows = [];
            foreach ($shipmentData as $row) {
                $rows[] = [
                    'Ship Date' => $row['Ship Date'],
                    'NIIN' => $row['NIIN'],
                    'Part' => $row['Part'],
                    'Nomen' => $row['Nomen'],
                    'Qty' => $row['Qty'],
                    'Program' => $row['Program'],
                    'Condition' => $row['Condition'],
                    'Issued To' => $row['Issued To']
                ];
            }

            xlsx_helper::download(
                $filename,
                $headers,
                $rows,
                ['NIIN', 'Part'],
                'Shipment Data'
            );
        }
    }

if (
    $selectedTab === 'program_niin'
    && isset($_GET['export'])
    && $_GET['export'] === 'xlsx'
    ) {
        $shipmentsModel = new Shipments();
        
        $selectedProgramFilter = $_GET['program'] ?? '';
        $selectedCogFilter = $_GET['cog'] ?? '';
        
        $niinAnalysis = $shipmentsModel->getNiinShipmentAnalysis(
            $selectedProgramFilter !== '' ? $selectedProgramFilter : null,
            $selectedCogFilter !== '' ? $selectedCogFilter : null,
            $fyRange['start_date'],
            $fyRange['end_date']
            );
        
        $headers = [
            'NIIN',
            'Part',
            'Nomen',
            'Program',
            'Total Qty',
            'Total Reqs',
            'Last Ship Date'
        ];
        
        $rows = [];
        foreach ($niinAnalysis as $row) {
            $rows[] = [
                'NIIN' => $row['NIIN'],
                'Part' => $row['Part'],
                'Nomen' => $row['Nomen'],
                'Program' => $row['Program'],
                'Total Qty' => $row['Total Qty'],
                'Total Reqs' => $row['Total Reqs'],
                'Last Ship Date' => $row['Last Ship Date']
            ];
        }
        
        xlsx_helper::download(
            'program_niin_analysis_' . $fyRange['label'] . '.xlsx',
            $headers,
            $rows,
            ['NIIN', 'Part'],
            'Program NIIN'
            );
    }

if (
    $selectedTab === 'no_shipment_inventory'
    && isset($_GET['export'])
    && $_GET['export'] === 'xlsx'
    ) {
        require_once APP_ROOT . '/bin/Model/NoShipmentInventory.php';
        
        $model = new NoShipmentInventory();
        $data = $model->getReport();
        
        $headers = [
            'NIIN',
            'Nomen',
            'Part',
            'Program',
            'A OnHand',
            'D OnHand',
            'F OnHand',
            'G OnHand',
            'K OnHand',
            'Last Ship Date'
        ];
        
        $rows = [];
        
        foreach ($data as $row) {
            $rows[] = [
                'NIIN' => $row['NIIN'] ?? '',
                'Nomen' => $row['Nomen'] ?? '',
                'Part' => $row['Part'] ?? '',
                'Program' => $row['Program'] ?? '',
                'A OnHand' => (int)($row['A OnHand'] ?? 0),
                'D OnHand' => (int)($row['D OnHand'] ?? 0),
                'F OnHand' => (int)($row['F OnHand'] ?? 0),
                'G OnHand' => (int)($row['G OnHand'] ?? 0),
                'K OnHand' => (int)($row['K OnHand'] ?? 0),
                'Last Ship Date' => $row['LastShipDate'] ?? ''
            ];
        }
        
        xlsx_helper::download(
            'no_shipment_inventory_' . date('Y-m-d') . '.xlsx',
            $headers,
            $rows,
            ['NIIN', 'Part'],
            'No Shipment Inventory'
            );
    }
    
if (
    $selectedTab === 'drmo'
    && isset($_GET['export'])
    && $_GET['export'] === 'xlsx'
    ) {
        require_once APP_ROOT . '/bin/Model/DRMO.php';
        
        $drmoModel = new DRMO();
        $selectedDrmoMonth = $_GET['drmo_month'] ?? '';
        
        $drmoData = $selectedDrmoMonth !== ''
            ? $drmoModel->getDRMOByMonth($selectedDrmoMonth)
            : [];
            
            $headers = !empty($drmoData) ? array_keys($drmoData[0]) : [
                'Transaction Date',
                'NIIN',
                'Part',
                'Nomen',
                'Program',
                'Qty',
                'Unit Price',
                'Document Number'
            ];
            
            xlsx_helper::download(
                'drmo_' . ($selectedDrmoMonth !== '' ? $selectedDrmoMonth : date('Y-m')) . '.xlsx',
                $headers,
                $drmoData,
                ['NIIN', 'Part', 'Document Number'],
                'DRMO'
                );
    }

if (
    $selectedTab === 'reportable_numbers'
    && isset($_GET['export'])
    && $_GET['export'] === 'xlsx'
    ) {
        require_once APP_ROOT . '/bin/Model/MonthlyReportableNumbers.php';
        
        $model = new MonthlyReportableNumbers();
        $selectedMonth = $_GET['report_month'] ?? '';
        
        $rows = $selectedMonth !== ''
            ? $model->getMonthlyReportableNumbers($selectedMonth)
            : [];
            
            $headers = !empty($rows) ? array_keys($rows[0]) : [
                'Program',
                'Shipment Count',
                'Shipped Qty',
                'Receipt Count',
                'Receipt Qty',
                'Canceled Reqs'
            ];
            
            xlsx_helper::download(
                'monthly_reportable_numbers_' . ($selectedMonth !== '' ? $selectedMonth : date('Y-m')) . '.xlsx',
                $headers,
                $rows,
                [],
                'Reportable Numbers'
                );
    }
    
if (
    $selectedTab === 'last_5_quarters'
    && isset($_GET['export'])
    && $_GET['export'] === 'xlsx'
    ) {
        $shipmentsModel = new Shipments();
        $data = $shipmentsModel->getLast5QuartersPriorityReport();
        
        $search = trim((string)($_GET['l5q_search'] ?? ''));
        $programFilter = trim((string)($_GET['l5q_program'] ?? ''));
        $statusFilter = trim((string)($_GET['l5q_status'] ?? ''));
        $minDemandFilter = (float)($_GET['l5q_min_demand'] ?? 0);
        
        $filteredData = array_filter($data, function ($row) use ($search, $programFilter, $statusFilter, $minDemandFilter) {
            $niin = strtolower(trim((string)($row['NIIN'] ?? '')));
            $program = strtolower(trim((string)($row['Program'] ?? '')));
            
            $aOnHand = (float)($row['A OnHand'] ?? 0);
            $dOnHand = (float)($row['D OnHand'] ?? 0);
            $gOnHand = (float)($row['G OnHand'] ?? 0);
            $quarterlyDemand = (float)($row['Quarterly Demand'] ?? 0);
            
            if ($aOnHand > $quarterlyDemand) {
                $rowStatus = 'status-green';
            } elseif ($aOnHand == $quarterlyDemand) {
                $rowStatus = 'status-yellow';
            } elseif (($aOnHand + $dOnHand + $gOnHand) > $quarterlyDemand) {
                $rowStatus = 'status-purple';
            } else {
                $rowStatus = 'status-red';
            }
            
            if ($search !== '' && !str_contains($niin, strtolower($search)) && !str_contains($program, strtolower($search))) {
                return false;
            }
            
            if ($programFilter !== '' && $program !== strtolower($programFilter)) {
                return false;
            }
            
            if ($statusFilter !== '' && $rowStatus !== $statusFilter) {
                return false;
            }
            
            if ($quarterlyDemand < $minDemandFilter) {
                return false;
            }
            
            return true;
        });
            
            $headers = [
                'NIIN',
                'Quarterly Demand',
                'A OnHand',
                'D OnHand',
                'G OnHand',
                'F OnHand',
                'F Awaiting Vendor',
                'Last Ship Date',
                'Program'
            ];
            
            $exportRows = [];
            
            foreach ($filteredData as $row) {
                $aOnHand = (float)($row['A OnHand'] ?? 0);
                $dOnHand = (float)($row['D OnHand'] ?? 0);
                $gOnHand = (float)($row['G OnHand'] ?? 0);
                $quarterlyDemand = (float)($row['Quarterly Demand'] ?? 0);
                
                if ($aOnHand > $quarterlyDemand) {
                    $rowType = 'highlight_green';
                } elseif ($aOnHand == $quarterlyDemand) {
                    $rowType = 'highlight_yellow';
                } elseif (($aOnHand + $dOnHand + $gOnHand) > $quarterlyDemand) {
                    $rowType = 'highlight_purple';
                } else {
                    $rowType = 'highlight_red';
                }
                
                $exportRows[] = [
                    '_row_type' => $rowType,
                    'NIIN' => $row['NIIN'] ?? '',
                    'Quarterly Demand' => $quarterlyDemand,
                    'A OnHand' => $aOnHand,
                    'D OnHand' => $dOnHand,
                    'G OnHand' => $gOnHand,
                    'F OnHand' => (float)($row['F OnHand'] ?? 0),
                    'F Awaiting Vendor' => (float)($row['F Awaiting Vendor'] ?? 0),
                    'Last Ship Date' => $row['LastShipDate'] ?? '',
                    'Program' => $row['Program'] ?? ''
                ];
            }
            
            xlsx_styled_helper::download(
                'last_5_quarters_' . date('Y-m-d') . '.xlsx',
                $headers,
                $exportRows,
                [
                    'sheetTitle' => 'Last 5 Quarters',
                    'textColumns' => ['NIIN'],
                    'numberFormats' => [
                        'Quarterly Demand' => '0.00',
                        'A OnHand' => '0',
                        'D OnHand' => '0',
                        'G OnHand' => '0',
                        'F OnHand' => '0',
                        'F Awaiting Vendor' => '0'
                    ]
                ]
                );
    }
    
$shipmentsModel = new Shipments();
$programMapping = new SYS_ProgramMapping();
$cavRequisitions = new CavRequisitions();

$message = '';
$error = '';

$availableFiscalYears = $shipmentsModel->getAvailableFiscalYearsDetailed();
$selectedProgram = $_POST['ddlDistinctNormalizedProgram'] ?? '';
$selectedMonth = $_POST['ddlRecvMonth'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['btnGenerateReport'])) {
    $selectedProgram = trim($selectedProgram);
    $selectedMonth = trim($selectedMonth);
    
    if ($selectedProgram === '') {
        $error = 'Please select a program.';
    } elseif ($selectedMonth === '') {
        $error = 'Please select a reporting month.';
    } else {
        try {
            $report = (new PowerPointBuilder())->buildMonthlyReport($selectedProgram, $selectedMonth);
            
            if (ob_get_length()) {
                ob_end_clean();
            }
            
            $reportName = str_replace('/', '-', $selectedProgram) . " - " . $report['monthLabel'] . " - Monthly Report";
            
            header('Content-Type: application/vnd.openxmlformats-officedocument.presentationml.presentation');
            header('Content-Disposition: attachment; filename="' . $reportName . '.pptx"');
            header('Content-Length: ' . filesize($report['path']));
            
            readfile($report['path']);
            exit;
            
            /* $message = 'Selections accepted and shipped pie chart generated successfully.'; */
        } catch (Exception $e) {
            $error = $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Shipments</title>
    <style>
        body {
            font-family: Arial, Helvetica, sans-serif;
            margin: 20px;
            background: #f8f9fa;
            color: #212529;
        }

        .page-wrap {
            width: 100%;
            max-width: 1400px;
            margin: 0 auto;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            margin-bottom: 15px;
            flex-wrap: wrap;
        }

        .page-title {
            margin: 0;
        }

        .page-controls {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }

        .page-controls label {
            font-weight: bold;
        }

        .page-controls select {
            padding: 8px 10px;
            font-size: 14px;
            border: 1px solid #ced4da;
            border-radius: 6px;
            background: #fff;
        }

        .tab-bar {
            display: flex;
            gap: 6px;
            align-items: flex-end;
            margin-bottom: 0;
        }

        .tab-link {
            display: inline-block;
            padding: 12px 20px;
            text-decoration: none;
            color: #212529;
            background: #d9dee3;
            border: 1px solid #bfc7cf;
            border-bottom: none;
            border-radius: 10px 10px 0 0;
            font-weight: bold;
        }

        .tab-link:hover {
            background: #e7ebef;
        }

        .tab-link.active {
            background: #ffffff;
            position: relative;
            top: 1px;
            z-index: 2;
        }

        .tab-content {
            background: #ffffff;
            border: 1px solid #bfc7cf;
            border-radius: 0 8px 8px 8px;
            padding: 20px;
            min-height: 500px;
            box-sizing: border-box;
        }

        .form-block {
            max-width: 500px;
            background: #f8f9fa;
            border: 1px solid #dee2e6;
            border-radius: 8px;
            padding: 20px;
        }

        .form-row {
            margin-bottom: 16px;
        }

        .form-row label {
            display: block;
            font-weight: bold;
            margin-bottom: 6px;
        }

        .form-row select {
            width: 100%;
            max-width: 400px;
            padding: 10px 12px;
            border: 1px solid #ced4da;
            border-radius: 6px;
            background: #fff;
            font-size: 14px;
            box-sizing: border-box;
        }

        .form-row button {
            padding: 10px 16px;
            border: none;
            border-radius: 6px;
            background: #0d6efd;
            color: #fff;
            font-size: 14px;
            font-weight: bold;
            cursor: pointer;
        }

        .form-row button:hover {
            background: #0b5ed7;
        }

        .success,
        .error {
            max-width: 700px;
            padding: 12px 14px;
            border-radius: 6px;
            margin-bottom: 15px;
            font-weight: bold;
        }

        .success {
            background: #d1e7dd;
            border: 1px solid #badbcc;
            color: #0f5132;
        }

        .error {
            background: #f8d7da;
            border: 1px solid #f5c2c7;
            color: #842029;
        }
    </style>
    
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
</head>
<body>
<?php include 'menu.php'; ?>

<div class="page-wrap">
    <h1 class="page-title">Shipments</h1>

	<div class="page-controls">
        <form method="get" action="shipments.php">
        	<input type="hidden" name="tab" value="<?= htmlspecialchars($selectedTab) ?>">
        	<input type="hidden" name="fy" value="<?= htmlspecialchars((string)$fyRange['fiscal_year']) ?>">

            <?php if (!empty($_GET['niin'])): ?>
                <input type="hidden" name="niin" value="<?= htmlspecialchars($_GET['niin']) ?>">
            <?php endif; ?>

            <?php if (!empty($_GET['cog'])): ?>
                <input type="hidden" name="cog" value="<?= htmlspecialchars($_GET['cog']) ?>">
            <?php endif; ?>

			<?php if ($selectedTab !== 'drmo'): ?>
                <label for="fy">Fiscal Year:</label>
                <select name="fy" id="fy" onchange="this.form.submit()">
                    <?php foreach ($availableFiscalYears as $fy): ?>
                    	<option value="<?= htmlspecialchars((string)$fy['fiscal_year']) ?>"
                            <?= $fy['fiscal_year'] === $fyRange['fiscal_year'] ? 'selected' : '' ?>>
                        	<?= htmlspecialchars($fy['label']) ?>
                        </option>
                	<?php endforeach; ?>
                </select>
            <?php endif; ?>
		</form>
    </div>

    <div class="tab-bar">
    		<a class="tab-link <?= $selectedTab === 'overview' ? 'active' : '' ?>"
       			href="shipments.php?tab=overview&fy=<?= urlencode((string)$fyRange['fiscal_year']) ?>">Overview</a>

    		<a class="tab-link <?= $selectedTab === 'shipment_data' ? 'active' : '' ?>"
       			href="shipments.php?tab=shipment_data&fy=<?= urlencode((string)$fyRange['fiscal_year']) ?>">Shipment Data</a>

    		<a class="tab-link <?= $selectedTab === 'program_niin' ? 'active' : '' ?>"
       			href="shipments.php?tab=program_niin&fy=<?= urlencode((string)$fyRange['fiscal_year']) ?>">Program / NIIN Analysis</a>
       			
       		<a class="tab-link <?= $selectedTab === 'last_5_quarters' ? 'active' : '' ?>"
   				href="shipments.php?tab=last_5_quarters&fy=<?= urlencode((string)$fyRange['fiscal_year']) ?>">Last 5 Quarters</a>
       		
       		<a class="tab-link <?= $selectedTab === 'no_shipment_inventory' ? 'active' : '' ?>"
               href="shipments.php?tab=no_shipment_inventory&fy=<?= urlencode((string)$fyRange['fiscal_year']) ?>">No Shipment Inventory</a>
       			
       		<a class="tab-link <?= $selectedTab === 'drmo' ? 'active' : '' ?>"
   				href="shipments.php?tab=drmo&fy=<?= urlencode((string)$fyRange['fiscal_year']) ?>">DRMO</a>

			<a class="tab-link <?= $selectedTab === 'reportable_numbers' ? 'active' : '' ?>"
   				href="shipments.php?tab=reportable_numbers&fy=<?= urlencode((string)$fyRange['fiscal_year']) ?>">Monthly Reportable Numbers</a>
   				
    		<a class="tab-link <?= $selectedTab === 'powerpoint_report' ? 'active' : '' ?>"
       			href="shipments.php?tab=powerpoint_report&fy=<?= urlencode((string)$fyRange['fiscal_year']) ?>">PowerPoint Report</a>
	</div>

    <div class="tab-content">
        <?php
        switch ($selectedTab) {
            case 'overview':
                require_once APP_ROOT . '/bin/Tabs/shipments_overview.php';
                break;
            case 'shipment_data':
                require_once APP_ROOT . '/bin/Tabs/shipments_shipment_data.php';
                break;
            case 'program_niin':
                require_once APP_ROOT . '/bin/Tabs/shipments_program_niin.php';
                break;
            case 'last_5_quarters':
                require_once APP_ROOT . '/bin/Tabs/shipments_last_5_quarters.php';
                break;
            case 'no_shipment_inventory':
                require_once APP_ROOT . '/bin/Tabs/shipments_no_shipment_inventory.php';
                break;
            case 'drmo':
                require_once APP_ROOT . '/bin/Tabs/shipments_drmo.php';
                break;
            case 'reportable_numbers':
                require_once APP_ROOT . '/bin/Tabs/shipments_reportable_numbers.php';
                break;
            case 'powerpoint_report':
            default:
                require_once APP_ROOT . '/bin/Tabs/shipments_powerpoint_report.php';
                break;
        }
        ?>
    </div>
</div>
</body>
</html>
