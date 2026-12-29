<?php

require_once __DIR__ . '/bootstrap.php';
require_once APP_ROOT . '/vendor/autoload.php';
require_once APP_ROOT . '/bin/Charts/backorders_barchart.php';
require_once APP_ROOT . '/bin/Charts/shipped_piechart.php';
require_once APP_ROOT . '/bin/Charts/shipped_doughnutchart.php';
require_once APP_ROOT . '/bin/Charts/ytd_demand_misses_chart.php';
require_once APP_ROOT . '/bin/Charts/ytd_yearly_averages_by_month_chart.php';
require_once APP_ROOT . '/bin/Presentations/ListBuilder.php';
require_once APP_ROOT . '/bin/Presentations/TableBuilder.php';
require_once APP_ROOT . '/bin/Model/CavRequisitions.php';
require_once APP_ROOT . '/bin/Model/Shipments.php';
require_once APP_ROOT . '/bin/Model/SYS_PowerPointFiller.php';
require_once APP_ROOT . '/bin/Model/SYS_ProgramMapping.php';
require_once APP_ROOT . '/bin/Utilities/ChartRenderer.php';
require_once APP_ROOT . '/bin/Utilities/helpers.php';
require_once APP_ROOT . '/bin/Utilities/xlsx_helper.php';
require_once APP_ROOT . '/bin/Utilities/xlsx_styled_helper.php';

use PhpOffice\PhpPresentation\IOFactory;
use PhpOffice\PhpPresentation\Shape\Drawing\File;
use PhpOffice\PhpPresentation\Style\Alignment;
use PhpOffice\PhpPresentation\Style\Fill;
use PhpOffice\PhpPresentation\Style\Color;
use PhpOffice\PhpPresentation\Style\Font;
use PhpOffice\PhpPresentation\Style\Border;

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
$powerPointFiller = new SYS_PowerPointFiller();
$renderer = new ChartRenderer();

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
            $dateRanges = $cavRequisitions->getReportDateRanges($selectedMonth);
            $fillerData = $powerPointFiller->getPPFiller($selectedProgram);
            
            // If getPPFiller() returns fetchAll(), use the first row
            if (isset($fillerData[0]) && is_array($fillerData[0])) {
                $fillerData = $fillerData[0];
            }
            
            $pieData_Shipped = $cavRequisitions->getPieData_Shipped($selectedProgram, $dateRanges['month_start'], $dateRanges['month_end']);
            $pieData_BOShipped = $cavRequisitions->getPieData_BOShipped($selectedProgram, $dateRanges['month_start'], $dateRanges['month_end']);
            
           $doughnutData = $cavRequisitions->getShippedDoughnutData(
                $selectedProgram,
                $dateRanges['month_start'],
                $dateRanges['month_end'],
                );
            
            $ytdTotalReqsRecvd = $cavRequisitions->getYTDReqsRecvd($selectedProgram, $dateRanges['ytd_start'], $dateRanges['ytd_end']);
            $ytdUniqueNiins = $cavRequisitions->getYTDUniqueNiins($selectedProgram, $dateRanges['ytd_start'], $dateRanges['ytd_end']);
            $ytdTotalNiins = $cavRequisitions->getYTDTotalNiins($selectedProgram, $dateRanges['ytd_start'], $dateRanges['ytd_end']);
            
            $ytdTwoSeventyReqs = $cavRequisitions->getYTDTwoSeventyReqs($selectedProgram, $dateRanges['ytd_start'], $dateRanges['ytd_end']);
            $ytdFillRateGood = (int)$cavRequisitions->getYTDFillRateGood($selectedProgram, $dateRanges['ytd_start'], $dateRanges['ytd_end']);
            $ytdFillRateMissed = (int)$cavRequisitions->getYTDFillRateMissed($selectedProgram, $dateRanges['ytd_start'], $dateRanges['ytd_end']);
            $ytdFillRateTotal = $ytdFillRateGood + $ytdFillRateMissed;
            $ytdFillRate = round(($ytdFillRateGood/ $ytdFillRateTotal) *100,2);
            $ytdCasrepRT = $cavRequisitions->getYTDCasrepRT($selectedProgram, $dateRanges['ytd_start'], $dateRanges['ytd_end']);
            $ytdAllRT = $cavRequisitions->getYTDAllRT($selectedProgram, $dateRanges['ytd_start'], $dateRanges['ytd_end']);
            
            $mthlyNiinChanges = $cavRequisitions->getNiinChangeReqs($selectedProgram, $dateRanges['month_start'], $dateRanges['month_end']);
            $mthlyCanceledReqs = $cavRequisitions->getCanceledReqs($selectedProgram, $dateRanges['month_start'], $dateRanges['month_end']);
            $mthlyPendingReqs = $cavRequisitions->getPendingReqs($selectedProgram, $dateRanges['month_start'], $dateRanges['month_end']);
            $mthlyDISReqs = $cavRequisitions->getDISReqs($selectedProgram, $dateRanges['month_start'], $dateRanges['month_end']);
            $mthlyESRSReqs = $cavRequisitions->getESRSReqs($selectedProgram, $dateRanges['month_start'], $dateRanges['month_end']);
            $mthlyBackOrderReqs = $cavRequisitions->getBackorderReqs($selectedProgram, $dateRanges['month_start'], $dateRanges['month_end']);
            
            $allBackOrderReqs = $cavRequisitions->getAllBackorderReqs($selectedProgram);
            
            $chartOutput = APP_ROOT . '/reports/tmp/shipped_pie_' . uniqid() . '.png';
            
            $chartConfig = ShippedPieChart::build(
                $chartOutput,
                $pieData_Shipped,
                $pieData_BOShipped
                );
            
            $shipped = (int)$pieData_Shipped;
            $shippedBO = (int)$pieData_BOShipped;
            
            $total = $shipped + $shippedBO;
            
            if ($total > 0) {
                $shippedPct = round(($shipped / $total) * 100, 1);
                $shippedBOPct = round(($shippedBO / $total) * 100, 1);
            } else {
                $shippedPct = 0;
                $shippedBOPct = 0;
            }
            
            $chartJsonName = 'shipped_pie_' . uniqid() . '.json';
            $shippedPiePath = $renderer->render($chartConfig, $chartJsonName);
            
            $doughnutOutput = APP_ROOT . '/reports/tmp/shipped_doughnut_' . uniqid() . '.png';
            
            $doughnutConfig = ShippedDoughnutChart::build(
                $doughnutOutput,
                $doughnutData['fleetFailure'],
                $doughnutData['nineNineNine'],
                $doughnutData['spare'],
                $doughnutData['anors'],
                $doughnutData['casrep']
                );
            
            $shippedFleeteFailure = (int)$doughnutData['fleetFailure'];
            $shippedNineNineNine = (int)$doughnutData['nineNineNine'];
            $shippedSpare = (int)$doughnutData['spare'];
            $shippedANORS = (int)$doughnutData['anors'];
            $shippedCASREP = (int)$doughnutData['casrep'];
            
            $totalShipped = $shippedFleeteFailure + $shippedNineNineNine + $shippedSpare + $shippedANORS + $shippedCASREP;
            
            if ($totalShipped > 0){
                $shippedFleeteFailurePct = round(($shippedFleeteFailure / $totalShipped) * 100, 1);
                $shippedNineNineNinePct = round(($shippedNineNineNine / $totalShipped) * 100, 1);
                $shippedSparePct = round(($shippedSpare / $totalShipped) * 100, 1);
                $shippedANORSPct = round(($shippedANORS / $totalShipped) * 100, 1);
                $shippedCASREPPct = round(($shippedCASREP / $totalShipped) * 100, 1);
            }else{
                $shippedFleeteFailurePct = 0;
                $shippedNineNineNinePct = 0;
                $shippedSparePct = 0;
                $shippedANORSPct = 0;
                $shippedCASREPPct = 0;
            }
            
            $doughnutJsonName = 'shipped_doughnut_' . uniqid() . '.json';
            $shippedDoughnutPath = $renderer->render($doughnutConfig, $doughnutJsonName);
            
            $template = APP_ROOT . '/templates/MonthlyReqsTemplate.pptx';
            
            $reader = IOFactory::createReader('PowerPoint2007');
            $ppt = $reader->load($template);
            
            $slide = $ppt->getSlide(0);
            $slide2 = $ppt->getSlide(1);
            $slide3 = $ppt->getSlide(2);
            $slide4 = $ppt->getSlide(3);
            $slide5 = $ppt->getSlide(4);
            
            /*********************************************************************************************
             * Slide 1 Filler                                                                            *
             *********************************************************************************************/
            
            $chartShape = new File();
            $chartShape->setPath($shippedPiePath)
            ->setWidth(350)
            ->setOffsetX(300)
            ->setOffsetY(200);
            
            $slide->addShape($chartShape);
                        
            $doughnutShape = new File();
            $doughnutShape->setName('Shipped Doughnut')
            ->setDescription('Shipped doughnut chart')
            ->setPath($shippedDoughnutPath)
            ->setWidth(300)
            ->setOffsetX(325)
            ->setOffsetY(220);
            
            $slide->addShape($doughnutShape);
            
            $lblBOShip = $slide->createRichTextShape()
            ->setHeight(60)
            ->setWidth(95)
            ->setOffsetX(485)
            ->setOffsetY(145);
            $lblBOShip->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $lblBOShip->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FFFFFFFF'));
            $lblBOShip->getBorder()->setLineStyle(\PhpOffice\PhpPresentation\Style\Border::LINE_SINGLE)->setLineWidth(1.5)->setColor(new Color('FF2F5597'));
            $lblBOShip->createTextRun("B/O Shipped")->getFont()->setName('Calibri')->setSize(11);
            $lblBOShip->createBreak();
            $lblBOShip->createTextRun($pieData_BOShipped . " Reqs")->getFont()->setName('Calibri')->setSize(11);
            $lblBOShip->createBreak();
            $lblBOShip->createTextRun($shippedBOPct . "%")->getFont()->setName('Calibri')->setSize(11);
                        
            $lblShipped = $slide->createRichTextShape()
            ->setHeight(60)
            ->setWidth(85)
            ->setOffsetX(385)
            ->setOffsetY(445);
            $lblShipped->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $lblShipped->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FFFFFFFF'));
            $lblShipped->getBorder()->setLineStyle(\PhpOffice\PhpPresentation\Style\Border::LINE_SINGLE)->setLineWidth(1.5)->setColor(new Color('FF2F5597'));
            $lblShipped->createTextRun("Shipped ")->getFont()->setName('Calibri')->setSize(11);
            $lblShipped->createBreak();
            $lblShipped->createTextRun($pieData_Shipped . " Reqs")->getFont()->setName('Calibri')->setSize(11);
            $lblShipped->createBreak();
            $lblShipped->createTextRun($shippedPct . "%")->getFont()->setName('Calibri')->setSize(11);
            
            $totalReqsShipped = $pieData_Shipped + $pieData_BOShipped;
            
            $lblReqsShipped = $slide->createRichTextShape()
            ->setHeight(50)
            ->setWidth(150)
            ->setOffsetX(400)
            ->setOffsetY(325);
            $lblReqsShipped->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $lblReqsShipped->createTextRun("Reqs Shipped")->getFont()->setName('Aptos Narrow')->setColor(new Color('FF00008B'))->setSize(16);
            $lblReqsShipped->createBreak();
            $lblReqsShipped->createTextRun($totalReqsShipped)->getFont()->setName('Aptos Narrow')->setColor(new Color('FF00008B'))->setSize(16);
            
            $lblSlide1Title = $slide->createRichTextShape()
            ->setHeight(50)
            ->setWidth(500)
            ->setOffsetX(455)
            ->setOffsetY(30);
            $lblSlide1Title->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $lblSlide1Title->createTextRun($fillerData['title'])->getFont()->setName('Helvetica')->setBold(true)->setColor(new Color('FFFFFFFF'))->setSize(32);
            
            $lblSlide1PM = $slide->createRichTextShape()
            ->setHeight(50)
            ->setWidth(575)
            ->setOffsetX(390)
            ->setOffsetY(80);
            $lblSlide1PM->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $lblSlide1PM->createTextRun("{$fillerData['pm']}  {$fillerData['programname']}")->getFont()->setName('Helvetica')->setBold(true)->setColor(new Color('FFFFFFFF'))->setSize(32);
            
            $monthStart = date('M d, Y', strtotime($dateRanges['month_start']));
            $monthEnd   = date('M d, Y', strtotime($dateRanges['month_end']));
            $ytdStart   = date('M d, Y', strtotime($dateRanges['ytd_start']));
            $ytdEnd     = date('M d, Y', strtotime($dateRanges['ytd_end']));
            
            $lblReportPeriod = $slide->createRichTextShape()
            ->setHeight(120)
            ->setWidth(375)
            ->setOffsetX(575)
            ->setOffsetY(140);
            $lblReportPeriod->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $lblReportPeriod->createTextRun("Report Period")->getFont()->setName('Calibri')->setBold(true)->setUnderline(Font::UNDERLINE_SINGLE)->setColor(new Color('FF000000'))->setSize(16);
            $lblReportPeriod->createBreak();
            $lblReportPeriod->createTextRun("Month: " . $monthStart . " to " . $monthEnd)->getFont()->setName('Calibri')->setBold(true)->setColor(new Color('FFFF991C'))->setSize(16);
            $lblReportPeriod->createBreak();
            $lblReportPeriod->createTextRun("YTD: " . $ytdStart . " to " . $ytdEnd)->getFont()->setName('Calibri')->setBold(true)->setColor(new Color('FF00008B'))->setSize(16);
            
            $lblMOARequirements = $slide->createRichTextShape()
            ->setHeight(130)
            ->setWidth(190)
            ->setOffsetX(700)
            ->setOffsetY(270);
            $lblMOARequirements->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $lblMOARequirements->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FFE4E8D3'));
            $lblMOARequirements->getBorder()->setLineStyle(\PhpOffice\PhpPresentation\Style\Border::LINE_SINGLE)->setLineWidth(1.5)->setColor(new Color('FF9BBB59'));
            $lblMOARequirements->createTextRun("MOA Requirements")->getFont()->setName('Calibri')->setBold(true)->setColor(new Color('FF000000'))->setSize(12);
            $lblMOARequirements->createBreak();
            $lblMOARequirements->createTextRun("0 >= 270 Days")->getFont()->setName('Calibri')->setColor(new Color('FF000000'))->setSize(12);
            $lblMOARequirements->createBreak();
            $lblMOARequirements->createTextRun("85% - % Fill Rate")->getFont()->setName('Calibri')->setColor(new Color('FF000000'))->setSize(12);
            $lblMOARequirements->createBreak();
            $lblMOARequirements->createTextRun("1 - Day RT CAREPs")->getFont()->setName('Calibri')->setColor(new Color('FF000000'))->setSize(12);
            $lblMOARequirements->createBreak();
            $lblMOARequirements->createTextRun("3 - Day RT (Non-CASREP)")->getFont()->setName('Calibri')->setColor(new Color('FF000000'))->setSize(12);
            $lblMOARequirements->createBreak();
            $lblMOARequirements->createTextRun("90 - Day RT Backorders")->getFont()->setName('Calibri')->setColor(new Color('FF000000'))->setSize(12);
            
            $lblFleetFailure = $slide->createRichTextShape()
            ->setHeight(60)
            ->setWidth(100)
            ->setOffsetX(585)
            ->setOffsetY(365);
            $lblFleetFailure->getActiveParagraph()
            ->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $lblFleetFailure->createTextRun("Fleet Failure ")->getFont()->setName('Calibri')->setBold(true)->setColor(new Color('FF0B6E6E'))->setSize(11);
            $lblFleetFailure->createBreak();
            $lblFleetFailure->createTextRun($doughnutData['fleetFailure'] . " Reqs")->getFont()->setName('Calibri')->setBold(true)->setColor(new Color('FF0B6E6E'))->setSize(11);
            $lblFleetFailure->createBreak();
            $lblFleetFailure->createTextRun($shippedFleeteFailurePct . "%")->getFont()->setName('Calibri')->setBold(true)->setColor(new Color('FF0B6E6E'))->setSize(11);
            
            $lblCASREP = $slide->createRichTextShape()
            ->setHeight(60)
            ->setWidth(85)
            ->setOffsetX(350)
            ->setOffsetY(150);
            $lblCASREP->getActiveParagraph()
            ->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $lblCASREP->createTextRun("CASREP")->getFont()->setName('Calibri')->setBold(true)->setColor(new Color('FFC0392B'))->setSize(11);
            $lblCASREP->createBreak();
            $lblCASREP->createTextRun($doughnutData['casrep'] . " Reqs")->getFont()->setName('Calibri')->setBold(true)->setColor(new Color('FFC0392B'))->setSize(11);
            $lblCASREP->createBreak();
            $lblCASREP->createTextRun($shippedCASREPPct . "%")->getFont()->setName('Calibri')->setBold(true)->setColor(new Color('FFC0392B'))->setSize(11);
            
            $lblANORS = $slide->createRichTextShape()
            ->setHeight(60)
            ->setWidth(85)
            ->setOffsetX(290)
            ->setOffsetY(200);
            $lblANORS->getActiveParagraph()
            ->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $lblANORS->createTextRun("ANORS")->getFont()->setName('Calibri')->setBold(true)->setColor(new Color('FFF2A541'))->setSize(11);
            $lblANORS->createBreak();
            $lblANORS->createTextRun($doughnutData['anors'] . " Reqs")->getFont()->setName('Calibri')->setBold(true)->setColor(new Color('FFF2A541'))->setSize(11);
            $lblANORS->createBreak();
            $lblANORS->createTextRun($shippedANORSPct . "%")->getFont()->setName('Calibri')->setBold(true)->setColor(new Color('FFF2A541'))->setSize(11);
            
            $lblSpare = $slide->createRichTextShape()
            ->setHeight(60)
            ->setWidth(85)
            ->setOffsetX(275)
            ->setOffsetY(280);
            $lblSpare->getActiveParagraph()
            ->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $lblSpare->createTextRun("Spare")->getFont()->setName('Calibri')->setBold(true)->setColor(new Color('FF4CAF50'))->setSize(11);
            $lblSpare->createBreak();
            $lblSpare->createTextRun($doughnutData['spare'] . " Reqs")->getFont()->setName('Calibri')->setBold(true)->setColor(new Color('FF4CAF50'))->setSize(11);
            $lblSpare->createBreak();
            $lblSpare->createTextRun($shippedSparePct . "%")->getFont()->setName('Calibri')->setBold(true)->setColor(new Color('FF4CAF50'))->setSize(11);
            
            $lblNineNineNine = $slide->createRichTextShape()
            ->setHeight(60)
            ->setWidth(85)
            ->setOffsetX(280)
            ->setOffsetY(350);
            $lblNineNineNine->getActiveParagraph()
            ->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $lblNineNineNine->createTextRun("999")->getFont()->setName('Calibri')->setBold(true)->setColor(new Color('FF3B6FB6'))->setSize(11);
            $lblNineNineNine->createBreak();
            $lblNineNineNine->createTextRun($doughnutData['nineNineNine'] . " Reqs")->getFont()->setName('Calibri')->setBold(true)->setColor(new Color('FF3B6FB6'))->setSize(11);
            $lblNineNineNine->createBreak();
            $lblNineNineNine->createTextRun($shippedNineNineNinePct . "%")->getFont()->setName('Calibri')->setBold(true)->setColor(new Color('FF3B6FB6'))->setSize(11);
            
            $lblTotalReqsRecvd = $slide->createRichTextShape()
            ->setHeight(80)
            ->setWidth(250)
            ->setOffsetX(30)
            ->setOffsetY(160);
            $lblTotalReqsRecvd->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $lblTotalReqsRecvd->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FF4472C4'));
            $lblTotalReqsRecvd->getBorder()->setLineStyle(\PhpOffice\PhpPresentation\Style\Border::LINE_SINGLE)->setLineWidth(1.5)->setColor(new Color('FF385D8A'));
            $lblTotalReqsRecvd->createTextRun("Total Reqs Received YTD")->getFont()->setName('Calibri')->setColor(new Color('FFFFFFFF'))->setSize(16);
            $lblTotalReqsRecvd->createBreak();
            $lblTotalReqsRecvd->createTextRun($ytdTotalReqsRecvd)->getFont()->setName('Calibri')->setColor(new Color('FFFFFFFF'))->setSize(24);
            
            $lblUniqueNiins = $slide->createRichTextShape()
            ->setHeight(80)
            ->setWidth(200)
            ->setOffsetX(30)
            ->setOffsetY(260);
            $lblUniqueNiins->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $lblUniqueNiins->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FF4472C4'));
            $lblUniqueNiins->getBorder()->setLineStyle(\PhpOffice\PhpPresentation\Style\Border::LINE_SINGLE)->setLineWidth(1.5)->setColor(new Color('FF385D8A'));
            $lblUniqueNiins->createTextRun("Unique NIINs YTD")->getFont()->setName('Calibri')->setColor(new Color('FFFFFFFF'))->setSize(16);
            $lblUniqueNiins->createBreak();
            $lblUniqueNiins->createTextRun($ytdUniqueNiins)->getFont()->setName('Calibri')->setColor(new Color('FFFFFFFF'))->setSize(24);
            
            $lblTotalNiins = $slide->createRichTextShape()
            ->setHeight(80)
            ->setWidth(200)
            ->setOffsetX(30)
            ->setOffsetY(360);
            $lblTotalNiins->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $lblTotalNiins->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FF4472C4'));
            $lblTotalNiins->getBorder()->setLineStyle(\PhpOffice\PhpPresentation\Style\Border::LINE_SINGLE)->setLineWidth(1.5)->setColor(new Color('FF385D8A'));
            $lblTotalNiins->createTextRun("Total NIINs YTD")->getFont()->setName('Calibri')->setColor(new Color('FFFFFFFF'))->setSize(16);
            $lblTotalNiins->createBreak();
            $lblTotalNiins->createTextRun($ytdTotalNiins)->getFont()->setName('Calibri')->setColor(new Color('FFFFFFFF'))->setSize(24);
            
            $lblYTDMetrics = $slide->createRichTextShape()
            ->setHeight(30)
            ->setWidth(400)
            ->setOffsetX(30)
            ->setOffsetY(490);
            $lblYTDMetrics->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $lblYTDMetrics->createTextRun("YTD Metrics (Last 12 Month Avg)")->getFont()->setName('Calibri')->setBold(true)->setUnderline(Font::UNDERLINE_SINGLE)->setColor(new Color('FF000000'))->setSize(14);
            
            $lblTwoSeventy = $slide->createRichTextShape()
            ->setHeight(30)
            ->setWidth(400)
            ->setOffsetX(30)
            ->setOffsetY(520);
            $lblTwoSeventy->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $lblTwoSeventy->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FF385D8A'));
            $lblTwoSeventy->createTextRun("Number of Requisitions Exceeding 270 Days")->getFont()->setName('Calibri')->setColor(new Color('FFFFFFFF'))->setSize(16);
            
            $lblTwoSeventyData = $slide->createRichTextShape()
            ->setHeight(30)
            ->setWidth(80)
            ->setOffsetX(430)
            ->setOffsetY(520);
            $lblTwoSeventyData->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $lblTwoSeventyData->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FF385D8A'));
            $lblTwoSeventyData->createTextRun($ytdTwoSeventyReqs)->getFont()->setName('Calibri')->setColor(new Color('FFFFFFFF'))->setSize(14);
            
            $lblFillRate = $slide->createRichTextShape()
            ->setHeight(30)
            ->setWidth(400)
            ->setOffsetX(30)
            ->setOffsetY(550);
            $lblFillRate->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $lblFillRate->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FF4472C4'));
            $lblFillRate->createTextRun("Fill Rate")->getFont()->setName('Calibri')->setColor(new Color('FFFFFFFF'))->setSize(16);
            
            $lblFillRateData = $slide->createRichTextShape()
            ->setHeight(30)
            ->setWidth(80)
            ->setOffsetX(430)
            ->setOffsetY(550);
            $lblFillRateData->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $lblFillRateData->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FF4472C4'));
            $lblFillRateData->createTextRun($ytdFillRate . "%")->getFont()->setName('Calibri')->setColor(new Color('FFFFFFFF'))->setSize(14);
            
            $lblCasrepRT = $slide->createRichTextShape()
            ->setHeight(30)
            ->setWidth(400)
            ->setOffsetX(30)
            ->setOffsetY(580);
            $lblCasrepRT->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $lblCasrepRT->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FF385D8A'));
            $lblCasrepRT->createTextRun("CASREP RT Avg (ACasRT)*")->getFont()->setName('Calibri')->setColor(new Color('FFFFFFFF'))->setSize(16);
            
            $lblCasrepRTData = $slide->createRichTextShape()
            ->setHeight(30)
            ->setWidth(80)
            ->setOffsetX(430)
            ->setOffsetY(580);
            $lblCasrepRTData->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $lblCasrepRTData->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FF385D8A'));
            $lblCasrepRTData->createTextRun($ytdCasrepRT)->getFont()->setName('Calibri')->setColor(new Color('FFFFFFFF'))->setSize(14);
            
            $lblAllRT = $slide->createRichTextShape()
            ->setHeight(30)
            ->setWidth(400)
            ->setOffsetX(30)
            ->setOffsetY(610);
            $lblAllRT->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $lblAllRT->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FF4472C4'));
            $lblAllRT->createTextRun("All RT Avg (AlRT)*")->getFont()->setName('Calibri')->setColor(new Color('FFFFFFFF'))->setSize(16);
            
            $lblAllRTData = $slide->createRichTextShape()
            ->setHeight(30)
            ->setWidth(80)
            ->setOffsetX(430)
            ->setOffsetY(610);
            $lblAllRTData->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $lblAllRTData->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FF4472C4'));
            $lblAllRTData->createTextRun($ytdAllRT)->getFont()->setName('Calibri')->setColor(new Color('FFFFFFFF'))->setSize(16);
            
            $lblMonthlyMetrics = $slide->createRichTextShape()
            ->setHeight(30)
            ->setWidth(400)
            ->setOffsetX(540)
            ->setOffsetY(430);
            $lblMonthlyMetrics->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $lblMonthlyMetrics->createTextRun("Monthly Metrics Exception Snapshot")->getFont()->setName('Calibri')->setBold(true)->setUnderline(Font::UNDERLINE_SINGLE)->setColor(new Color('FF000000'))->setSize(14);
            
            $lblNiinChange = $slide->createRichTextShape()
            ->setHeight(30)
            ->setWidth(300)
            ->setOffsetX(520)
            ->setOffsetY(460);
            $lblNiinChange->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $lblNiinChange->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FFFFC000'));
            $lblNiinChange->createTextRun("NIIN Changes")->getFont()->setName('Calibri')->setColor(new Color('FF000000'))->setSize(16);
            
            $lblNiinChangeData = $slide->createRichTextShape()
            ->setHeight(30)
            ->setWidth(110)
            ->setOffsetX(820)
            ->setOffsetY(460);
            $lblNiinChangeData->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $lblNiinChangeData->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FFFFC000'));
            $lblNiinChangeData->createTextRun($mthlyNiinChanges)->getFont()->setName('Calibri')->setColor(new Color('FF000000'))->setSize(16);
            
            $lblCanceledReqs = $slide->createRichTextShape()
            ->setHeight(30)
            ->setWidth(300)
            ->setOffsetX(520)
            ->setOffsetY(490);
            $lblCanceledReqs->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $lblCanceledReqs->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FFFFFF00'));
            $lblCanceledReqs->createTextRun("Canceled Reqs")->getFont()->setName('Calibri')->setColor(new Color('FF000000'))->setSize(16);
            
            $lblCanceledReqsData = $slide->createRichTextShape()
            ->setHeight(30)
            ->setWidth(110)
            ->setOffsetX(820)
            ->setOffsetY(490);
            $lblCanceledReqsData->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $lblCanceledReqsData->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FFFFFF00'));
            $lblCanceledReqsData->createTextRun($mthlyCanceledReqs)->getFont()->setName('Calibri')->setColor(new Color('FF000000'))->setSize(16);
            
            $lblPendingReqs = $slide->createRichTextShape()
            ->setHeight(30)
            ->setWidth(300)
            ->setOffsetX(520)
            ->setOffsetY(520);
            $lblPendingReqs->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $lblPendingReqs->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FFFFC000'));
            $lblPendingReqs->createTextRun("Pending Reqs")->getFont()->setName('Calibri')->setColor(new Color('FF000000'))->setSize(16);
            
            $lblPendingReqsData = $slide->createRichTextShape()
            ->setHeight(30)
            ->setWidth(110)
            ->setOffsetX(820)
            ->setOffsetY(520);
            $lblPendingReqsData->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $lblPendingReqsData->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FFFFC000'));
            $lblPendingReqsData->createTextRun($mthlyPendingReqs)->getFont()->setName('Calibri')->setColor(new Color('FF000000'))->setSize(16);
            
            $lblDISReqs = $slide->createRichTextShape()
            ->setHeight(30)
            ->setWidth(300)
            ->setOffsetX(520)
            ->setOffsetY(550);
            $lblDISReqs->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $lblDISReqs->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FFFFFF00'));
            $lblDISReqs->createTextRun("DRMO, I.O, Surge Buy Reqs")->getFont()->setName('Calibri')->setColor(new Color('FF000000'))->setSize(16);
            
            $lblDISReqsData = $slide->createRichTextShape()
            ->setHeight(30)
            ->setWidth(110)
            ->setOffsetX(820)
            ->setOffsetY(550);
            $lblDISReqsData->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $lblDISReqsData->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FFFFFF00'));
            $lblDISReqsData->createTextRun($mthlyDISReqs)->getFont()->setName('Calibri')->setColor(new Color('FF000000'))->setSize(16);
            
            $lblESRSReqs = $slide->createRichTextShape()
            ->setHeight(30)
            ->setWidth(300)
            ->setOffsetX(520)
            ->setOffsetY(580);
            $lblESRSReqs->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $lblESRSReqs->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FFFFC000'));
            $lblESRSReqs->createTextRun("ESRS Case Reqs")->getFont()->setName('Calibri')->setColor(new Color('FF000000'))->setSize(16);
            
            $lblESRSReqsData = $slide->createRichTextShape()
            ->setHeight(30)
            ->setWidth(110)
            ->setOffsetX(820)
            ->setOffsetY(580);
            $lblESRSReqsData->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $lblESRSReqsData->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FFFFC000'));
            $lblESRSReqsData->createTextRun($mthlyESRSReqs)->getFont()->setName('Calibri')->setColor(new Color('FF000000'))->setSize(16);
            
            $lblBackOrderReqs = $slide->createRichTextShape()
            ->setHeight(30)
            ->setWidth(300)
            ->setOffsetX(520)
            ->setOffsetY(610);
            $lblBackOrderReqs->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $lblBackOrderReqs->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FFFFFF00'));
            $lblBackOrderReqs->createTextRun("New reqs on Back Order (Total)")->getFont()->setName('Calibri')->setColor(new Color('FF000000'))->setSize(16);
            
            $lblBackOrderReqsData = $slide->createRichTextShape()
            ->setHeight(30)
            ->setWidth(110)
            ->setOffsetX(820)
            ->setOffsetY(610);
            $lblBackOrderReqsData->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $lblBackOrderReqsData->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FFFFFF00'));
            $lblBackOrderReqsData->createTextRun($mthlyBackOrderReqs . " (" . $allBackOrderReqs . ")")->getFont()->setName('Calibri')->setColor(new Color('FF000000'))->setSize(16);
            
            $lblSlide1Disclaimer = $slide->createRichTextShape()
            ->setHeight(30)
            ->setWidth(800)
            ->setOffsetX(80)
            ->setOffsetY(640);
            $lblSlide1Disclaimer->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $lblSlide1Disclaimer->createTextRun("Metrics do not include Requisitions with: Status of Back Ordered, Canceled, Pending; Priorities of DRMO, I.O, Surge Buy.")->getFont()->setName('Helvetica')->setBold(true)->setColor(new Color('FF385D8A'))->setSize(10);
            $lblSlide1Disclaimer->createBreak();
            $lblSlide1Disclaimer->createTextRun("*Does not ")->getFont()->setName('Helvetica')->setBold(true)->setColor(new Color('FF385D8A'))->setSize(10);
            $lblSlide1Disclaimer->createTextRun("include: ")->getFont()->setName('Helvetica')->setBold(true)->setUnderline(Font::UNDERLINE_DOUBLE)->setColor(new Color('FF385D8A'))->setSize(10);
            $lblSlide1Disclaimer->createTextRun("Status of Back Order Shipped")->getFont()->setName('Helvetica')->setBold(true)->setColor(new Color('FF385D8A'))->setSize(10);
            
            /*********************************************************************************************
             * Slide 1 Filler                                                                            *
             *********************************************************************************************/
            
            /*********************************************************************************************
             * Slide 2 Filler                                                                            *
             *********************************************************************************************/
            
            $ytdData = $cavRequisitions->getYTDDemandMisses(
                $selectedProgram,
                $dateRanges['ytd_start'],
                $dateRanges['ytd_end']
                );
            
            $ytdChartOutput = APP_ROOT . '/reports/tmp/ytd_demand_misses_' . uniqid() . '.png';
            
            $ytdChartConfig = YTDDemandMissesChart::build(
                $ytdChartOutput,
                $ytdData['labels'],
                $ytdData['demand'],
                $ytdData['misses'],
                $ytdData['fillRate'],
                $ytdData['goal']
                );
            
            $ytdChartJsonName = 'ytd_demand_misses_' . uniqid() . '.json';
            $ytdChartPath = $renderer->render($ytdChartConfig, $ytdChartJsonName);
            
            $ytdShape = new File();
            $ytdShape->setName('YTD Demand Misses Fill Rate')
            ->setDescription('YTD demand, misses, fill rate combo chart')
            ->setPath($ytdChartPath)
            ->setWidth(800)
            ->setOffsetX(80)
            ->setOffsetY(150);
            
            $slide2->addShape($ytdShape);
            
            $tableData = [
                'Demand' => $ytdData['demand'],
                'Misses' => $ytdData['misses'],
                'Fill Rate %' => $ytdData['fillRate']
            ];
            
            $labelColors = [
                'Demand' => 'FF3B6FB6',
                'Misses' => 'FFC0392B',
                'Fill Rate %' => 'FF2E8B57'
            ];
            
            TableBuilder::renderMonthlyDataTable(
                $slide2,
                $tableData,
                123,  // xStart
                600,  // yStart
                59,   // colWidth
                20,   // rowHeight
                120,   // labelWidth
                $labelColors
                );
            
            $lblSlide2Title = $slide2->createRichTextShape()
            ->setHeight(50)
            ->setWidth(500)
            ->setOffsetX(455)
            ->setOffsetY(30);
            $lblSlide2Title->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $lblSlide2Title->createTextRun($fillerData['title'])->getFont()->setName('Helvetica')->setBold(true)->setColor(new Color('FFFFFFFF'))->setSize(32);
            
            $lblSlide2PM = $slide2->createRichTextShape()
            ->setHeight(50)
            ->setWidth(575)
            ->setOffsetX(390)
            ->setOffsetY(80);
            $lblSlide2PM->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $lblSlide2PM->createTextRun("{$fillerData['pm']}  {$fillerData['programname']}")->getFont()->setName('Helvetica')->setBold(true)->setColor(new Color('FFFFFFFF'))->setSize(32);
            
            $lblFillRateAvg = $slide2->createRichTextShape()
            ->setHeight(70)
            ->setWidth(160)
            ->setOffsetX(110)
            ->setOffsetY(150);
            $lblFillRateAvg->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $lblFillRateAvg->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FF2E8B57'));
            $lblFillRateAvg->createTextRun("12 Mnth Avg")->getFont()->setName('Calibri')->setBold(true)->setUnderline(Font::UNDERLINE_SINGLE)->setColor(new Color('FF000000'))->setSize(11);
            $lblFillRateAvg->createBreak();
            $lblFillRateAvg->createTextRun("Fill Rate")->getFont()->setName('Calibri')->setBold(true)->setUnderline(Font::UNDERLINE_SINGLE)->setColor(new Color('FF000000'))->setSize(11);
            $lblFillRateAvg->createBreak();
            $lblFillRateAvg->createTextRun($ytdFillRate . "% (AFR)")->getFont()->setName('Calibri')->setBold(true)->setColor(new Color('FF000000'))->setSize(18);
            
            $lblAFRGoal = $slide2->createRichTextShape()
            ->setHeight(60)
            ->setWidth(130)
            ->setOffsetX(800)
            ->setOffsetY(190);
            $lblAFRGoal->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $lblAFRGoal->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FFD62728'));
            $lblAFRGoal->createTextRun("Goal")->getFont()->setName('Calibri')->setBold(true)->setUnderline(Font::UNDERLINE_SINGLE)->setColor(new Color('FFFFFFFF'))->setSize(11);
            $lblAFRGoal->createBreak();
            $lblAFRGoal->createTextRun("85% (AFR)")->getFont()->setName('Calibri')->setBold(true)->setColor(new Color('FFFFFFFF'))->setSize(18);
            
            $lblSlide2Disclaimer = $slide2->createRichTextShape()
            ->setHeight(30)
            ->setWidth(800)
            ->setOffsetX(80)
            ->setOffsetY(655);
            $lblSlide2Disclaimer->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $lblSlide2Disclaimer->createTextRun("Metrics do not include Requisitions with: Status of Back Ordered, Canceled, Pending; Priorities of DRMO, I.O, Surge Buy.")->getFont()->setName('Helvetica')->setBold(true)->setColor(new Color('FF385D8A'))->setSize(10);
            
            /*********************************************************************************************
             * Slide 2 Filler                                                                            *
             *********************************************************************************************/
            
            /*********************************************************************************************
             * Slide 3 Filler                                                                            *
             *********************************************************************************************/
            
            $ytdAverageData = $cavRequisitions->getYTDYearlyAverages(
                $selectedProgram,
                $dateRanges['ytd_start'],
                $dateRanges['ytd_end']
                );
            
            $ytdAverageChartOutput = APP_ROOT . '/reports/tmp/ytd_yearly_averages_by_month_' . uniqid() . '.png';
            
            $ytdAverageChartConfig = YTDYearlyAveragesChart::build(
                $ytdAverageChartOutput,
                $ytdAverageData['labels'],
                $ytdAverageData['boshipped'],
                $ytdAverageData['casreprt'],
                $ytdAverageData['noncasreprt'],
                $ytdAverageData['allrt'],
                $ytdAverageData['noncasrepgoal'],
                $ytdAverageData['casrepgoal']
                );
            
            $ytdAverageChartJsonName = 'ytd_yearly_averages_by_month_' . uniqid() . '.json';
            $ytdAverageChartPath = $renderer->render($ytdAverageChartConfig, $ytdAverageChartJsonName);
            
            $ytdAverageShape = new File();
            $ytdAverageShape->setName('YTD Yearly Averages By Month')
            ->setDescription('YTD yearly averages by month')
            ->setPath($ytdAverageChartPath)
            ->setWidth(730)
            ->setOffsetX(200)
            ->setOffsetY(150);
            
            $slide3->addShape($ytdAverageShape);
            
            $tableAverageData = [
                'UCORT Avg (AUCORT)^' => $ytdAverageData['boshipped'],
                'CASREP RT Avg (ACasRT)*' => $ytdAverageData['casreprt'],
                'RT Avg NON CASREP*' => $ytdAverageData['noncasreprt'],
                'RT Avg All (AlRT)*' => $ytdAverageData['allrt']
            ];
            
            $labelAverageColors = [
                'UCORT Avg (AUCORT)^' => 'FF3B6FB6',
                'CASREP RT Avg (ACasRT)*' => 'FF6F42C1',
                'RT Avg NON CASREP*' => 'FFF2A541',
                'RT Avg All (AlRT)*' => 'FF2E8B57'
            ];
            
            TableBuilder::renderMonthlyDataTable(
                $slide3,
                $tableAverageData,
                200,  // xStart
                560,  // yStart
                60,   // colWidth
                20,   // rowHeight
                195,   // labelWidth
                $labelAverageColors
                );
            
            $lblSlide3Title = $slide3->createRichTextShape()
            ->setHeight(50)
            ->setWidth(500)
            ->setOffsetX(455)
            ->setOffsetY(30);
            $lblSlide3Title->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $lblSlide3Title->createTextRun($fillerData['title'])->getFont()->setName('Helvetica')->setBold(true)->setColor(new Color('FFFFFFFF'))->setSize(32);
            
            $lblSlide3PM = $slide3->createRichTextShape()
            ->setHeight(50)
            ->setWidth(575)
            ->setOffsetX(390)
            ->setOffsetY(80);
            $lblSlide3PM->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $lblSlide3PM->createTextRun("{$fillerData['pm']}  {$fillerData['programname']}")->getFont()->setName('Helvetica')->setBold(true)->setColor(new Color('FFFFFFFF'))->setSize(32);
            
            $lblCasrepGoal = $slide3->createRichTextShape()
            ->setHeight(50)
            ->setWidth(110)
            ->setOffsetX(55)
            ->setOffsetY(475);
            $lblCasrepGoal->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $lblCasrepGoal->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FF6F42C1'));
            $lblCasrepGoal->createTextRun("CASREP RT")->getFont()->setName('Calibri')->setBold(true)->setColor(new Color('FFFFFFFF'))->setSize(11);
            $lblCasrepGoal->createBreak();
            $lblCasrepGoal->createTextRun("Goal < 1 Day")->getFont()->setName('Calibri')->setBold(true)->setColor(new Color('FFFFFFFF'))->setSize(11);
            
            $lblNonCasrepGoal = $slide3->createRichTextShape()
            ->setHeight(50)
            ->setWidth(120)
            ->setOffsetX(50)
            ->setOffsetY(360);
            $lblNonCasrepGoal->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $lblNonCasrepGoal->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FFF2A541'));
            $lblNonCasrepGoal->createTextRun("NON CASREP RT")->getFont()->setName('Calibri')->setBold(true)->setColor(new Color('FFFFFFFF'))->setSize(11);
            $lblNonCasrepGoal->createBreak();
            $lblNonCasrepGoal->createTextRun("Goal < 3 Day")->getFont()->setName('Calibri')->setBold(true)->setColor(new Color('FFFFFFFF'))->setSize(11);
            
            $lblUCOGoal = $slide3->createRichTextShape()
            ->setHeight(50)
            ->setWidth(110)
            ->setOffsetX(700)
            ->setOffsetY(150);
            $lblUCOGoal->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $lblUCOGoal->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FF3B6FB6'));
            $lblUCOGoal->createTextRun("AUCORT")->getFont()->setName('Calibri')->setBold(true)->setColor(new Color('FFFFFFFF'))->setSize(11);
            $lblUCOGoal->createBreak();
            $lblUCOGoal->createTextRun("Goal < 90 Day")->getFont()->setName('Calibri')->setBold(true)->setColor(new Color('FFFFFFFF'))->setSize(11);            
            
            $lblSlide3Disclaimer = $slide3->createRichTextShape()
            ->setHeight(30)
            ->setWidth(800)
            ->setOffsetX(80)
            ->setOffsetY(640);
            $lblSlide3Disclaimer->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $lblSlide3Disclaimer->createTextRun("Metrics do not include Requisitions with: Status of Back Ordered, Canceled, Pending; Priorities of DRMO, I.O, Surge Buy.")->getFont()->setName('Helvetica')->setBold(true)->setColor(new Color('FF385D8A'))->setSize(10);
            $lblSlide3Disclaimer->createBreak();
            $lblSlide3Disclaimer->createTextRun("^Includes Status of Back Order, Pending; *Does not ")->getFont()->setName('Helvetica')->setBold(true)->setColor(new Color('FF385D8A'))->setSize(10);
            $lblSlide3Disclaimer->createTextRun("include: ")->getFont()->setName('Helvetica')->setBold(true)->setUnderline(Font::UNDERLINE_DOUBLE)->setColor(new Color('FF385D8A'))->setSize(10);
            $lblSlide3Disclaimer->createTextRun("Status of Back Order Shipped")->getFont()->setName('Helvetica')->setBold(true)->setColor(new Color('FF385D8A'))->setSize(10);
            
            /*********************************************************************************************
             * Slide 3 Filler                                                                            *
             *********************************************************************************************/
            
            /*********************************************************************************************
             * Slide 4 Filler                                                                            *
             *********************************************************************************************/
            
            $lblSlide4Title = $slide4->createRichTextShape()
            ->setHeight(50)
            ->setWidth(500)
            ->setOffsetX(455)
            ->setOffsetY(30);
            $lblSlide4Title->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $lblSlide4Title->createTextRun($fillerData['title'])->getFont()->setName('Helvetica')->setBold(true)->setColor(new Color('FFFFFFFF'))->setSize(32);
            
            $boxPriority = $slide4->createRichTextShape()
            ->setHeight(500)
            ->setWidth(420)
            ->setOffsetX(50)
            ->setOffsetY(145);
            $boxPriority->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FFB7DEEB'));
            
            $boxStatus = $slide4->createRichTextShape()
            ->setHeight(500)
            ->setWidth(420)
            ->setOffsetX(495)
            ->setOffsetY(145);
            $boxStatus->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FFFECB00'));
            
            $lbltop5PriorityTitle = $slide4->createRichTextShape()
            ->setWidth(420)
            ->setHeight(30)
            ->setOffsetX(80)
            ->setOffsetY(145);
            $lbltop5PriorityTitle->createTextRun('Most Requested Parts by')->getFont()->setName('Calibri')->setSize(12)->setColor(new Color('FF000000'));
            $lbltop5PriorityTitle->createBreak();
            $lbltop5PriorityTitle->createTextRun('Priority')->getFont()->setName('Calibri')->setSize(12)->setBold(true)->setColor(new Color('FF000000'));
            
            $lbltop5CasrepTitle = $slide4->createRichTextShape()
            ->setWidth(420)
            ->setHeight(30)
            ->setOffsetX(80)
            ->setOffsetY(190);
            $lbltop5CasrepTitle->createTextRun('CASREPS')->getFont()->setName('Calibri')->setSize(12)->setBold(true)->setColor(new Color('FF000000'));
            
            $top5Casrep = $cavRequisitions->getTop5ByPriority(
                $selectedProgram,
                $dateRanges['month_start'],
                $dateRanges['month_end'],
                'CASREP'
                );
            
            ListBuilder::renderNiinNomenList(
                $slide4,
                $top5Casrep,
                80,   // x
                210,  // y
                500,  // width
                180,  // height
                'Calibri',
                12,
                'FF000000',
                false
                );
            
            $lbltop5Anors999Title = $slide4->createRichTextShape()
            ->setWidth(420)
            ->setHeight(30)
            ->setOffsetX(80)
            ->setOffsetY(320);
            $lbltop5Anors999Title->createTextRun('ANORS/999')->getFont()->setName('Calibri')->setSize(12)->setBold(true)->setColor(new Color('FF000000'));
            
            $top5Anors999 = $cavRequisitions->getTop5ByPriority(
                $selectedProgram,
                $dateRanges['month_start'],
                $dateRanges['month_end'],
                ['999', 'ANORS']
                );
            
            ListBuilder::renderNiinNomenList(
                $slide4,
                $top5Anors999,
                80,   // x
                340,  // y
                500,  // width
                180,  // height
                'Calibri',
                12,
                'FF000000',
                false,
                Alignment::HORIZONTAL_LEFT
                );
            
            $lbltop5FleetFailureTitle = $slide4->createRichTextShape()
            ->setWidth(420)
            ->setHeight(30)
            ->setOffsetX(80)
            ->setOffsetY(450);
            $lbltop5FleetFailureTitle->createTextRun('Fleet Failure')->getFont()->setName('Calibri')->setSize(12)->setBold(true)->setColor(new Color('FF000000'));
            
            $top5FleetFailure = $cavRequisitions->getTop5ByPriority(
                $selectedProgram,
                $dateRanges['month_start'],
                $dateRanges['month_end'],
                'Fleet Failure'
                );
            
            ListBuilder::renderNiinNomenList(
                $slide4,
                $top5FleetFailure,
                80,   // x
                470,  // y
                500,  // width
                180,  // height
                'Calibri',
                12,
                'FF000000',
                false,
                Alignment::HORIZONTAL_LEFT
                );
            
            $lbltop5StatusTitle = $slide4->createRichTextShape()
            ->setWidth(420)
            ->setHeight(30)
            ->setOffsetX(490)
            ->setOffsetY(145);
            $lbltop5StatusTitle->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $lbltop5StatusTitle->createTextRun('Most Requested Parts by')->getFont()->setName('Calibri')->setSize(12)->setColor(new Color('FF000000'));
            $lbltop5StatusTitle->createBreak();
            $lbltop5StatusTitle->createTextRun('Disposition')->getFont()->setName('Calibri')->setSize(12)->setBold(true)->setColor(new Color('FF000000'));
            
            $lbltop5BackordersTitle = $slide4->createRichTextShape()
            ->setWidth(420)
            ->setHeight(30)
            ->setOffsetX(490)
            ->setOffsetY(190);
            $lbltop5BackordersTitle->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $lbltop5BackordersTitle->createTextRun('Backorders')->getFont()->setName('Calibri')->setSize(12)->setBold(true)->setColor(new Color('FF000000'));
            
            $top5Backorders = $cavRequisitions->getTop5ByStatusByDate_Recv(
                $selectedProgram,
                $dateRanges['month_start'],
                $dateRanges['month_end'],
                'BACKORDERED'
                );
            
            ListBuilder::renderNiinNomenList(
                $slide4,
                $top5Backorders,
                410,   // x
                210,  // y
                500,  // width
                180,  // height
                'Calibri',
                12,
                'FF000000',
                false,
                Alignment::HORIZONTAL_RIGHT
                );
            
            $lbltop5BOShippedTitle = $slide4->createRichTextShape()
            ->setWidth(420)
            ->setHeight(30)
            ->setOffsetX(490)
            ->setOffsetY(320);
            $lbltop5BOShippedTitle->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $lbltop5BOShippedTitle->createTextRun('B/O Shipped')->getFont()->setName('Calibri')->setSize(12)->setBold(true)->setColor(new Color('FF000000'));
            
            $top5BOShipped = $cavRequisitions->getTop5ByStatusByDate_Shipped(
                $selectedProgram,
                $dateRanges['month_start'],
                $dateRanges['month_end'],
                'B/O SHIPPED'
                );
            
            ListBuilder::renderNiinNomenList(
                $slide4,
                $top5BOShipped,
                410,   // x
                340,  // y
                500,  // width
                180,  // height
                'Calibri',
                12,
                'FF000000',
                false,
                Alignment::HORIZONTAL_RIGHT
                );
            
            $lbltop5ShipPickTitle = $slide4->createRichTextShape()
            ->setWidth(420)
            ->setHeight(30)
            ->setOffsetX(490)
            ->setOffsetY(450);
            $lbltop5ShipPickTitle->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $lbltop5ShipPickTitle->createTextRun('Shipped/Pick Up')->getFont()->setName('Calibri')->setSize(12)->setBold(true)->setColor(new Color('FF000000'));
            
            $top5ShipPick = $cavRequisitions->getTop5ByStatusByDate_Shipped(
                $selectedProgram,
                $dateRanges['month_start'],
                $dateRanges['month_end'],
                ['SHIPPED','PICK UP']
                );
            
            ListBuilder::renderNiinNomenList(
                $slide4,
                $top5ShipPick,
                410,   // x
                470,  // y
                500,  // width
                180,  // height
                'Calibri',
                12,
                'FF000000',
                false,
                Alignment::HORIZONTAL_RIGHT
                );
            
            $lblSlide4PM = $slide4->createRichTextShape()
            ->setHeight(50)
            ->setWidth(575)
            ->setOffsetX(390)
            ->setOffsetY(80);
            $lblSlide4PM->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $lblSlide4PM->createTextRun("{$fillerData['pm']}  {$fillerData['programname']}")->getFont()->setName('Helvetica')->setBold(true)->setColor(new Color('FFFFFFFF'))->setSize(32);
            
            $lblSlide4Disclaimer = $slide4->createRichTextShape()
            ->setHeight(30)
            ->setWidth(800)
            ->setOffsetX(80)
            ->setOffsetY(640);
            $lblSlide4Disclaimer->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $lblSlide4Disclaimer->createTextRun("Metrics do not include Requisitions with: Status of Back Ordered, Canceled, Pending; Priorities of DRMO, I.O, Surge Buy.")->getFont()->setName('Helvetica')->setBold(true)->setColor(new Color('FF385D8A'))->setSize(10);
            $lblSlide4Disclaimer->createBreak();
            $lblSlide4Disclaimer->createTextRun("^Includes Status of Back Order, Pending ")->getFont()->setName('Helvetica')->setBold(true)->setColor(new Color('FF385D8A'))->setSize(10);
            
            /*********************************************************************************************
             * Slide 4 Filler                                                                            *
             *********************************************************************************************/
            
            /*********************************************************************************************
             * Slide 5 Filler (Backorders) + overflow continuation slides                                *
             *                                                                                           *
             * The template only has room for 14 backorder bars between the PM line and the CUI          *
             * disclaimer. Rows 1-14 stay on slide 5. Each additional block of 14 rows gets a copy of    *
             * slide 5 appended after it (slide 6, 7, ... ) with the same chrome and the next chunk.     *
             *********************************************************************************************/
            
            $boRows = $cavRequisitions->getBackOrderListByDate_Recv(
                $selectedProgram,
                $dateRanges['month_start'],
                $dateRanges['month_end']
                );
            
            $boRowsPerSlide = 14;
            $boChunks = array_chunk(array_values($boRows), $boRowsPerSlide);
            if ($boChunks === []) {
                $boChunks = [[]];
            }
            $boChunkCount = count($boChunks);
            
            /*
             * Duplicate slide 5's template chrome onto a new trailing slide.
             *
             * MUST run before dynamic content is added to $slide5, otherwise the
             * first page's chart/title would be copied onto the continuation.
             *
             * Do NOT `clone $sourceSlide`. PHP clone is shallow, so the new
             * object keeps the same ShapeCollection as slide 5. Every chunk's
             * title/chart/disclaimer then gets appended to that shared list and
             * every backorder slide renders with all pages stacked on top of
             * each other. createSlide() gives each page its own collection.
             */
            $cloneBackorderTemplateSlide = static function ($ppt, $sourceSlide) {
                if (!method_exists($ppt, 'createSlide')) {
                    throw new Exception('PhpPresentation createSlide() is required to paginate backorder slides.');
                }
                
                $newSlide = $ppt->createSlide();
                
                if (method_exists($sourceSlide, 'getSlideLayout') && method_exists($newSlide, 'setSlideLayout')) {
                    $layout = $sourceSlide->getSlideLayout();
                    if ($layout !== null) {
                        $newSlide->setSlideLayout($layout);
                    }
                }
                
                if (method_exists($sourceSlide, 'getSlideMaster') && method_exists($newSlide, 'setSlideMaster')) {
                    $master = $sourceSlide->getSlideMaster();
                    if ($master !== null) {
                        $newSlide->setSlideMaster($master);
                    }
                }
                
                if (method_exists($sourceSlide, 'getBackground') && method_exists($newSlide, 'setBackground')) {
                    $bg = $sourceSlide->getBackground();
                    if ($bg !== null) {
                        $newSlide->setBackground(clone $bg);
                    }
                }
                
                /*
                 * Copy chrome that lives on the slide itself (background image,
                 * CUI text boxes, etc.) into the NEW shape collection.
                 */
                if (method_exists($sourceSlide, 'getShapeCollection') && method_exists($newSlide, 'addShape')) {
                    foreach ($sourceSlide->getShapeCollection() as $shape) {
                        $clonedShape = clone $shape;
                        try {
                            $newSlide->addShape($clonedShape);
                        } catch (Exception $e) {
                            if (method_exists($clonedShape, 'setContainer')) {
                                $clonedShape->setContainer($newSlide, true);
                            }
                        }
                    }
                }
                
                return $newSlide;
            };
            
            $backorderSlides = [$slide5];
            for ($i = 1; $i < $boChunkCount; $i++) {
                $backorderSlides[] = $cloneBackorderTemplateSlide($ppt, $slide5);
            }
            
            /*
             * Backorder + purchase/repair detail slides (after the bar-chart pages).
             *
             * Clone from $slide5 NOW, before chart/title shapes are added to it.
             * purchase_details is either "No procurement entries" or one-or-more
             * "Folder … has a PURCHASE/REPAIR entry for …." lines, so rows vary
             * in height and we pack by estimated height rather than a fixed 14.
             */
            $wrapPurchaseLine = static function (string $line, int $maxChars): array {
                $line = trim($line);
                if ($line === '') {
                    return [];
                }
                if (strlen($line) <= $maxChars) {
                    return [$line];
                }
                $wrapped = [];
                while (strlen($line) > $maxChars) {
                    $window = substr($line, 0, $maxChars + 1);
                    $breakAt = strrpos($window, ' ');
                    if ($breakAt === false || $breakAt < 20) {
                        $breakAt = $maxChars;
                    }
                    $wrapped[] = rtrim(substr($line, 0, $breakAt));
                    $line = ltrim(substr($line, $breakAt));
                }
                if ($line !== '') {
                    $wrapped[] = $line;
                }
                return $wrapped;
            };
            
            $splitPurchaseDetailLines = static function ($details) use ($wrapPurchaseLine): array {
                $text = trim((string)$details);
                if ($text === '') {
                    return ['No procurement entries'];
                }
                $text = str_replace(["\r\n", "\r", '\\n'], "\n", $text);
                $rawLines = preg_split("/\n+/", $text);
                if ($rawLines === false) {
                    $rawLines = [$text];
                }
                $lines = [];
                foreach ($rawLines as $raw) {
                    $raw = trim((string)$raw);
                    if ($raw === '') {
                        continue;
                    }
                    foreach ($wrapPurchaseLine($raw, 82) as $wrapped) {
                        $lines[] = $wrapped;
                    }
                }
                return $lines === [] ? ['No procurement entries'] : $lines;
            };
            
            $estimatePurchaseRowHeight = static function (array $lines): int {
                $lineCount = max(1, count($lines));
                return max(22, ($lineCount * 16) + 8);
            };
            
            $stylePurchaseCell = static function ($cell, int $width, string $fillArgb, string $hAlign, string $vAlign): void {
                if (method_exists($cell, 'setWidth')) {
                    $cell->setWidth($width);
                }
                $cell->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color($fillArgb));
                $cell->getActiveParagraph()->getAlignment()
                    ->setHorizontal($hAlign)
                    ->setVertical($vAlign);
                $borderColor = new Color('FF2F5597');
                $cell->getBorders()->getLeft()->setLineStyle(Border::LINE_SINGLE)->setLineWidth(1)->setColor($borderColor);
                $cell->getBorders()->getRight()->setLineStyle(Border::LINE_SINGLE)->setLineWidth(1)->setColor($borderColor);
                $cell->getBorders()->getTop()->setLineStyle(Border::LINE_SINGLE)->setLineWidth(1)->setColor($borderColor);
                $cell->getBorders()->getBottom()->setLineStyle(Border::LINE_SINGLE)->setLineWidth(1)->setColor($borderColor);
                if (method_exists($cell, 'setMarginLeft')) {
                    $cell->setMarginLeft(6);
                    $cell->setMarginRight(6);
                    $cell->setMarginTop(3);
                    $cell->setMarginBottom(3);
                }
            };
            
            $purchaseRows = $cavRequisitions->getBackOrderListwithPurchases(
                $selectedProgram,
                $dateRanges['month_start'],
                $dateRanges['month_end']
                );
            if (!is_array($purchaseRows)) {
                $purchaseRows = [];
            }
            $purchaseRows = array_values($purchaseRows);
            
            $purchHeaderHeight = 26;
            $purchMaxTableHeight = 460;
            $purchMaxRows = 10;
            $purchaseChunks = [];
            $currentPurchaseChunk = [];
            $usedPurchaseHeight = $purchHeaderHeight;
            
            foreach ($purchaseRows as $prow) {
                $detailLines = $splitPurchaseDetailLines($prow['purchase_details'] ?? '');
                $nomenText = trim((string)($prow['nomen'] ?? $prow['Nomen'] ?? ''));
                $nomenLines = $nomenText === '' ? [] : $wrapPurchaseLine($nomenText, 24);
                $niinLineCount = 1 + count($nomenLines);
                $rowH = $estimatePurchaseRowHeight(array_fill(0, max(count($detailLines), $niinLineCount), 'x'));
                $wouldExceed = ($currentPurchaseChunk !== [] && (
                    ($usedPurchaseHeight + $rowH) > $purchMaxTableHeight
                    || count($currentPurchaseChunk) >= $purchMaxRows
                    ));
                if ($wouldExceed) {
                    $purchaseChunks[] = $currentPurchaseChunk;
                    $currentPurchaseChunk = [];
                    $usedPurchaseHeight = $purchHeaderHeight;
                }
                $currentPurchaseChunk[] = $prow;
                $usedPurchaseHeight += $rowH;
            }
            if ($currentPurchaseChunk === [] && $purchaseChunks === []) {
                $purchaseChunks = [[]];
            } elseif ($currentPurchaseChunk !== []) {
                $purchaseChunks[] = $currentPurchaseChunk;
            }
            $purchaseChunkCount = count($purchaseChunks);
            
            $purchaseSlides = [];
            for ($i = 0; $i < $purchaseChunkCount; $i++) {
                $purchaseSlides[] = $cloneBackorderTemplateSlide($ppt, $slide5);
            }
            
            foreach ($boChunks as $chunkIndex => $chunkRows) {
                $currentSlide = $backorderSlides[$chunkIndex];
                $isContinuation = ($chunkIndex > 0);
                
                $lblSlide5Title = $currentSlide->createRichTextShape()
                ->setHeight(50)
                ->setWidth(500)
                ->setOffsetX(455)
                ->setOffsetY(30);
                $lblSlide5Title->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $slide5TitleText = $fillerData['title'];
                if ($isContinuation) {
                    $slide5TitleText .= ' (cont.)';
                }
                $lblSlide5Title->createTextRun($slide5TitleText)->getFont()->setName('Helvetica')->setBold(true)->setColor(new Color('FFFFFFFF'))->setSize(32);
                
                $bolabels = [];
                $bodata = [];
                
                foreach ($chunkRows as $row) {
                    $bolabels[] = $row['label'];
                    $bodata[] = (int)$row['total'];
                }
                
                $rowCount = count($bolabels);
                $chartHeight = max(350, $rowCount * 38);
                
                if ($rowCount <= 8) {
                    $chartFontSize = 13;
                } else {
                    $chartFontSize = 11;
                }
                
                $boChartOutput = APP_ROOT . '/reports/tmp/backorder_bar_' . uniqid() . '.png';
                
                $boChartConfig = BackOrderChart::build(
                    $boChartOutput,
                    $bolabels,
                    $bodata,
                    $chartHeight,
                    $chartFontSize
                    );
                
                $boChartJson = 'backorder_bar_' . uniqid() . '.json';
                $boChartPath = $renderer->render($boChartConfig, $boChartJson);
                
                /*
                 * Fit rendered chart into the area between the PM line (y≈130)
                 * and the disclaimer (y=655) so it cannot cover the CUI footer.
                 */
                $chartAreaX = 70;
                $chartAreaY = 150;
                $chartAreaWidth = 820;
                $chartAreaHeight = 490;
                
                $imgInfo = getimagesize($boChartPath);
                
                if ($imgInfo === false) {
                    throw new Exception('Unable to read generated backorder chart dimensions.');
                }
                
                $imgWidth = $imgInfo[0];
                $imgHeight = $imgInfo[1];
                
                $widthRatio = $chartAreaWidth / $imgWidth;
                $heightRatio = $chartAreaHeight / $imgHeight;
                $scale = min($widthRatio, $heightRatio);
                
                $displayWidth = (int) round($imgWidth * $scale);
                $displayHeight = (int) round($imgHeight * $scale);
                
                $offsetX = $chartAreaX + (int)(($chartAreaWidth - $displayWidth) / 2);
                $offsetY = $chartAreaY;
                
                $boShape = new File();
                $boShapeName = $isContinuation
                    ? 'Backorder List (continued ' . ($chunkIndex + 1) . ')'
                    : 'Backorder List';
                $boShape->setName($boShapeName)
                ->setDescription('Backorder quantities by NIIN')
                ->setPath($boChartPath)
                ->setWidth($displayWidth)
                ->setHeight($displayHeight)
                ->setOffsetX($offsetX)
                ->setOffsetY($offsetY);
                
                $currentSlide->addShape($boShape);
                
                $lblSlide5PM = $currentSlide->createRichTextShape()
                ->setHeight(50)
                ->setWidth(575)
                ->setOffsetX(390)
                ->setOffsetY(80);
                $lblSlide5PM->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $lblSlide5PM->createTextRun("{$fillerData['pm']}  {$fillerData['programname']}")->getFont()->setName('Helvetica')->setBold(true)->setColor(new Color('FFFFFFFF'))->setSize(32);
                
                $lblSlide5Disclaimer = $currentSlide->createRichTextShape()
                ->setHeight(30)
                ->setWidth(800)
                ->setOffsetX(80)
                ->setOffsetY(655);
                $lblSlide5Disclaimer->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $disclaimerText = 'Metrics include Requisitions only with Status of Back Ordered.';
                if ($boChunkCount > 1) {
                    $disclaimerText .= '  Page ' . ($chunkIndex + 1) . ' of ' . $boChunkCount . '.';
                }
                $lblSlide5Disclaimer->createTextRun($disclaimerText)->getFont()->setName('Helvetica')->setBold(true)->setColor(new Color('FF385D8A'))->setSize(10);
            }
            
            /*********************************************************************************************
             * Slide 5 Filler                                                                            *
             *********************************************************************************************/
            
            /*********************************************************************************************
             * Slide 6+ Filler (Backorders with Purchase/Repair status) + overflow continuation slides   *
             *                                                                                           *
             * Follows the slide-5 bar charts. Same header / PM / CUI chrome. purchase_details newlines  *
             * (and long lines) are rendered as in-cell line breaks so the column does not blow out.     *
             *********************************************************************************************/
            
            $purchColNiin = 140;
            $purchColQty = 70;
            $purchColDetails = 650;
            $purchTableWidth = $purchColNiin + $purchColQty + $purchColDetails;
            $purchTableX = 50;
            $purchTableY = 170;
            
            foreach ($purchaseChunks as $chunkIndex => $chunkRows) {
                $currentSlide = $purchaseSlides[$chunkIndex];
                $isContinuation = ($chunkIndex > 0);
                
                $lblPurchTitle = $currentSlide->createRichTextShape()
                ->setHeight(50)
                ->setWidth(500)
                ->setOffsetX(455)
                ->setOffsetY(30);
                $lblPurchTitle->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $purchTitleText = $fillerData['title'];
                if ($isContinuation) {
                    $purchTitleText .= ' (cont.)';
                }
                $lblPurchTitle->createTextRun($purchTitleText)->getFont()->setName('Helvetica')->setBold(true)->setColor(new Color('FFFFFFFF'))->setSize(32);
                
                $lblPurchPM = $currentSlide->createRichTextShape()
                ->setHeight(50)
                ->setWidth(575)
                ->setOffsetX(390)
                ->setOffsetY(80);
                $lblPurchPM->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $lblPurchPM->createTextRun("{$fillerData['pm']}  {$fillerData['programname']}")->getFont()->setName('Helvetica')->setBold(true)->setColor(new Color('FFFFFFFF'))->setSize(32);
                
                $lblPurchSubtitle = $currentSlide->createRichTextShape()
                ->setHeight(22)
                ->setWidth(820)
                ->setOffsetX(50)
                ->setOffsetY(145);
                $lblPurchSubtitle->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
                $purchSubtitle = 'Backorders with Purchase / Repair Status';
                $purchTotalCount = count($purchaseRows);
                if ($purchTotalCount > 0) {
                    $purchSubtitle .= '  (' . $purchTotalCount . ' NIIN' . ($purchTotalCount === 1 ? '' : 's') . ')';
                }
                $lblPurchSubtitle->createTextRun($purchSubtitle)->getFont()->setName('Calibri')->setBold(true)->setUnderline(Font::UNDERLINE_SINGLE)->setColor(new Color('FF000000'))->setSize(14);
                
                $tableShape = $currentSlide->createTableShape(3);
                $tableShape->setWidth($purchTableWidth);
                $tableShape->setOffsetX($purchTableX);
                $tableShape->setOffsetY($purchTableY);
                
                $headerRow = $tableShape->createRow();
                $headerRow->setHeight($purchHeaderHeight);
                $headerFill = 'FF385D8A';
                $headerLabels = [
                    0 => ['text' => 'NIIN', 'width' => $purchColNiin, 'align' => Alignment::HORIZONTAL_CENTER],
                    1 => ['text' => 'Qty', 'width' => $purchColQty, 'align' => Alignment::HORIZONTAL_CENTER],
                    2 => ['text' => 'Purchase / Repair Details', 'width' => $purchColDetails, 'align' => Alignment::HORIZONTAL_LEFT]
                ];
                foreach ($headerLabels as $colIdx => $colMeta) {
                    $cell = $headerRow->getCell($colIdx);
                    $stylePurchaseCell(
                        $cell,
                        $colMeta['width'],
                        $headerFill,
                        $colMeta['align'],
                        Alignment::VERTICAL_CENTER
                        );
                    $cell->createTextRun($colMeta['text'])->getFont()
                    ->setName('Calibri')
                    ->setBold(true)
                    ->setSize(12)
                    ->setColor(new Color('FFFFFFFF'));
                }
                
                $tableHeight = $purchHeaderHeight;
                
                if ($chunkRows === []) {
                    $emptyRow = $tableShape->createRow();
                    $emptyRow->setHeight(36);
                    $tableHeight += 36;
                    $emptyCell = $emptyRow->getCell(0);
                    if (method_exists($emptyCell, 'setColSpan')) {
                        $emptyCell->setColSpan(3);
                    }
                    $stylePurchaseCell(
                        $emptyCell,
                        $purchTableWidth,
                        'FFF2F2F2',
                        Alignment::HORIZONTAL_CENTER,
                        Alignment::VERTICAL_CENTER
                        );
                    $emptyCell->createTextRun('No backordered requisitions for this reporting month.')->getFont()
                    ->setName('Calibri')
                    ->setItalic(true)
                    ->setSize(12)
                    ->setColor(new Color('FF666666'));
                    $stylePurchaseCell($emptyRow->getCell(1), $purchColQty, 'FFF2F2F2', Alignment::HORIZONTAL_CENTER, Alignment::VERTICAL_CENTER);
                    $stylePurchaseCell($emptyRow->getCell(2), $purchColDetails, 'FFF2F2F2', Alignment::HORIZONTAL_LEFT, Alignment::VERTICAL_CENTER);
                } else {
                    foreach ($chunkRows as $rowIdx => $prow) {
                        $detailLines = $splitPurchaseDetailLines($prow['purchase_details'] ?? '');
                        $nomenText = trim((string)($prow['nomen'] ?? $prow['Nomen'] ?? ''));
                        $nomenLines = $nomenText === '' ? [] : $wrapPurchaseLine($nomenText, 24);
                        $niinLineCount = 1 + count($nomenLines);
                        $rowH = $estimatePurchaseRowHeight(array_fill(0, max(count($detailLines), $niinLineCount), 'x'));
                        $tableHeight += $rowH;
                        
                        $isNone = (count($detailLines) === 1 && strcasecmp($detailLines[0], 'No procurement entries') === 0);
                        $fillArgb = ($rowIdx % 2 === 0) ? 'FFFFFFFF' : 'FFD6E3F0';
                        $vAlign = (max(count($detailLines), $niinLineCount) > 1) ? Alignment::VERTICAL_TOP : Alignment::VERTICAL_CENTER;
                        
                        $dataRow = $tableShape->createRow();
                        $dataRow->setHeight($rowH);
                        
                        $niinCell = $dataRow->getCell(0);
                        $stylePurchaseCell($niinCell, $purchColNiin, $fillArgb, Alignment::HORIZONTAL_CENTER, $vAlign);
                        $niinValue = (string)($prow['niin'] ?? $prow['NIIN'] ?? '');
                        $niinCell->createTextRun($niinValue)->getFont()
                        ->setName('Calibri')
                        ->setBold(true)
                        ->setSize(11)
                        ->setColor(new Color('FF000000'));
                        foreach ($nomenLines as $nomenLine) {
                            $niinCell->createBreak();
                            $niinCell->createTextRun($nomenLine)->getFont()
                            ->setName('Calibri')
                            ->setSize(8)
                            ->setColor(new Color('FF5C5C5C'));
                        }
                        
                        $qtyCell = $dataRow->getCell(1);
                        $stylePurchaseCell($qtyCell, $purchColQty, $fillArgb, Alignment::HORIZONTAL_CENTER, $vAlign);
                        $qtyValue = $prow['total'] ?? $prow['Total'] ?? 0;
                        $qtyCell->createTextRun((string)(int)$qtyValue)->getFont()
                        ->setName('Calibri')
                        ->setBold(true)
                        ->setSize(11)
                        ->setColor(new Color('FF000000'));
                        
                        $detailsCell = $dataRow->getCell(2);
                        $stylePurchaseCell($detailsCell, $purchColDetails, $fillArgb, Alignment::HORIZONTAL_LEFT, $vAlign);
                        foreach ($detailLines as $lineIdx => $line) {
                            if ($lineIdx > 0) {
                                $detailsCell->createBreak();
                            }
                            $run = $detailsCell->createTextRun($line);
                            $font = $run->getFont()->setName('Calibri')->setSize(10);
                            if ($isNone) {
                                $font->setItalic(true)->setColor(new Color('FF666666'));
                            } elseif (stripos($line, 'REPAIR') !== false && stripos($line, 'PURCHASE') === false) {
                                $font->setColor(new Color('FF0B6E6E'));
                            } elseif (stripos($line, 'PURCHASE') !== false) {
                                $font->setColor(new Color('FF1F4E79'));
                            } else {
                                $font->setColor(new Color('FF000000'));
                            }
                        }
                    }
                }
                
                $tableShape->setHeight($tableHeight);
                
                $lblPurchDisclaimer = $currentSlide->createRichTextShape()
                ->setHeight(30)
                ->setWidth(800)
                ->setOffsetX(80)
                ->setOffsetY(655);
                $lblPurchDisclaimer->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $purchDisclaimer = 'Backordered requisitions received this month with associated PURCHASE/REPAIR folder entries.';
                if ($purchaseChunkCount > 1) {
                    $purchDisclaimer .= '  Page ' . ($chunkIndex + 1) . ' of ' . $purchaseChunkCount . '.';
                }
                $lblPurchDisclaimer->createTextRun($purchDisclaimer)->getFont()->setName('Helvetica')->setBold(true)->setColor(new Color('FF385D8A'))->setSize(10);
            }
            
            /*********************************************************************************************
             * Slide 6+ Filler                                                                           *
             *********************************************************************************************/
            
            $output = APP_ROOT . '/reports/tmp/monthly_report_' . uniqid() . '.pptx';
            
            $writer = IOFactory::createWriter($ppt, 'PowerPoint2007');
            $writer->save($output);
            
            if (ob_get_length()) {
                ob_end_clean();
            }
            
            $reportName = str_replace('/', '-', $selectedProgram) . " - " . $dateRanges['month_label'] . " - Monthly Report";
            
            header('Content-Type: application/vnd.openxmlformats-officedocument.presentationml.presentation');
            header('Content-Disposition: attachment; filename="' . $reportName . '.pptx"');
            header('Content-Length: ' . filesize($output));
            
            readfile($output);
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
        <form method="get" action="monthly_reqs.php">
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
       			href="monthly_reqs.php?tab=overview&fy=<?= urlencode((string)$fyRange['fiscal_year']) ?>">Overview</a>

    		<a class="tab-link <?= $selectedTab === 'shipment_data' ? 'active' : '' ?>"
       			href="monthly_reqs.php?tab=shipment_data&fy=<?= urlencode((string)$fyRange['fiscal_year']) ?>">Shipment Data</a>

    		<a class="tab-link <?= $selectedTab === 'program_niin' ? 'active' : '' ?>"
       			href="monthly_reqs.php?tab=program_niin&fy=<?= urlencode((string)$fyRange['fiscal_year']) ?>">Program / NIIN Analysis</a>
       			
       		<a class="tab-link <?= $selectedTab === 'last_5_quarters' ? 'active' : '' ?>"
   				href="monthly_reqs.php?tab=last_5_quarters&fy=<?= urlencode((string)$fyRange['fiscal_year']) ?>">Last 5 Quarters</a>
       		
       		<a class="tab-link <?= $selectedTab === 'no_shipment_inventory' ? 'active' : '' ?>"
               href="monthly_reqs.php?tab=no_shipment_inventory&fy=<?= urlencode((string)$fyRange['fiscal_year']) ?>">No Shipment Inventory</a>
       			
       		<a class="tab-link <?= $selectedTab === 'drmo' ? 'active' : '' ?>"
   				href="monthly_reqs.php?tab=drmo&fy=<?= urlencode((string)$fyRange['fiscal_year']) ?>">DRMO</a>

			<a class="tab-link <?= $selectedTab === 'reportable_numbers' ? 'active' : '' ?>"
   				href="monthly_reqs.php?tab=reportable_numbers&fy=<?= urlencode((string)$fyRange['fiscal_year']) ?>">Monthly Reportable Numbers</a>
   				
    		<a class="tab-link <?= $selectedTab === 'powerpoint_report' ? 'active' : '' ?>"
       			href="monthly_reqs.php?tab=powerpoint_report&fy=<?= urlencode((string)$fyRange['fiscal_year']) ?>">PowerPoint Report</a>
	</div>

    <div class="tab-content">
        <?php
        switch ($selectedTab) {
            case 'overview':
                require_once APP_ROOT . '/bin/Tabs/monthly_reqs_overview.php';
                break;
            case 'shipment_data':
                require_once APP_ROOT . '/bin/Tabs/monthly_reqs_shipment_data.php';
                break;
            case 'program_niin':
                require_once APP_ROOT . '/bin/Tabs/monthly_reqs_program_niin.php';
                break;
            case 'last_5_quarters':
                require_once APP_ROOT . '/bin/Tabs/monthly_reqs_last_5_quarters.php';
                break;
            case 'no_shipment_inventory':
                require_once APP_ROOT . '/bin/Tabs/monthly_reqs_no_shipment_inventory.php';
                break;
            case 'drmo':
                require_once APP_ROOT . '/bin/Tabs/monthly_reqs_drmo.php';
                break;
            case 'reportable_numbers':
                require_once APP_ROOT . '/bin/Tabs/monthly_reqs_reportable_numbers.php';
                break;
            case 'powerpoint_report':
            default:
                require_once APP_ROOT . '/bin/Tabs/monthly_reqs_powerpoint_report.php';
                break;
        }
        ?>
    </div>
</div>
</body>
</html>
