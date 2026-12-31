<?php
require_once APP_ROOT . '/bin/Model/SYS_LastUpdate.php';
require_once APP_ROOT . '/bin/Model/LMS21Data.php';
require_once APP_ROOT . '/bin/Utilities/helpers.php';

$lastUpdateModel = new SYS_LastUpdate();
$lms21Model = new LMS21Data();

$missingNiinCount = $lms21Model->getMissingNiinsCount();
$lastCavsUpdate = $lastUpdateModel->getLastUpdate('CAVS');
$lastCMProUpdate = $lastUpdateModel->getLastUpdate('CMPro');
$lastProcurementUpdate = $lastUpdateModel->getLastUpdate('Procurement');

$lastCavsUpdateFormatted = $lastCavsUpdate
    ? date('M d, Y g:i A', strtotime($lastCavsUpdate))
    : 'Never';

$lastCMProUpdateFormatted = $lastCMProUpdate
    ? date('M d, Y g:i A', strtotime($lastCMProUpdate))
    : 'Never';

$lastProcurementUpdateFormatted = $lastProcurementUpdate
    ? date('M d, Y g:i A', strtotime($lastProcurementUpdate))
    : 'Never';
?>

<div class="menu-bar">

  <div class="menu-links">
    <a href="index.php">Home</a>
    <a href="backorders.php">Back Orders</a>
    <a href="drive_destruction.php">Drive Destruction</a>
    <a href="inventory.php">Inventory</a>
    <a href="procurements.php">Procurements</a>
    <a href="repairs.php">Repairs</a>
    <a href="shipments.php">Shipments</a>
    <a href="cog7_repairables.php">Survival Rates</a>
    <a href="upload_excel.php">Upload Link</a>
    <a href="oldshipmenttracker.php">Shipment Tracker</a>
    <a href="numbersInternal.php">Internal Numbers</a>
  </div>
  
  <?php
    $currentNorthSouthFilter = helpers::getNorthSouthFilter();
    ?>
    
    <form method="post" action="set_location_filter.php" class="location-filter">
        <input type="hidden" name="redirect" value="<?= htmlspecialchars($_SERVER['REQUEST_URI']) ?>">
    
        <label for="north_south_filter">Location</label>
    
        <select name="north_south_filter" id="north_south_filter" onchange="this.form.submit()">
            <option value="all" <?= $currentNorthSouthFilter === 'all' ? 'selected' : '' ?>>
                All
            </option>
    
            <option value="north" <?= $currentNorthSouthFilter === 'north' ? 'selected' : '' ?>>
                Chesapeake
            </option>
    
            <option value="south" <?= $currentNorthSouthFilter === 'south' ? 'selected' : '' ?>>
                Charleston
            </option>
        </select>
    </form>

  <div class="menu-updates">
    Last CAVs Update: <?= htmlspecialchars($lastCavsUpdateFormatted ?? 'N/A') ?><br>
    Last CMPro Update: <?= htmlspecialchars($lastCMProUpdateFormatted ?? 'N/A') ?><br>
    Last Procurement Update: <?= htmlspecialchars($lastProcurementUpdateFormatted ?? 'N/A') ?>
  </div>

</div>