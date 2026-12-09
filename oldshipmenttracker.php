<?php
require_once __DIR__ . '/bootstrap.php';
require_once APP_ROOT . '/vendor/autoload.php';
require_once APP_ROOT . '/bin/Model/CavRequisitions.php';
require_once APP_ROOT . '/bin/Model/SYS_ProgramMapping.php';

$programMapping = new SYS_ProgramMapping();
$cavRequisitions = new CavRequisitions();
$selectedProgram = trim((string) ($_POST['ddlDistinctNormalizedProgram'] ?? ''));
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['btnGenerateReport'])) {
    if ($selectedProgram === '') {
        $error = 'Please select a program and reporting month.';
    } else {
        try {
            $oldShipTrack = $cavRequisitions->getOldShipmentTracking($selectedProgram);
        } catch (Throwable $e) {
            error_log('numbersInternal report error: ' . $e->getMessage());
            
            $error = 'Report Error: ' . $e->getMessage() . ' in ' . $e->getFile() . ' on line ' . $e->getLine();
        }
    }
}
include 'menu.php';
?>