<?php
require_once __DIR__ . '/bootstrap.php';
include 'menu.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>MESC Dashboard</title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <div class="dashboard-wrap">
        <div class="chart-grid">
            <?php require_once APP_ROOT . '/bin/Charts/backorders_piechart.php'; ?>
            <?php require_once APP_ROOT . '/bin/Charts/repairs_by_program_fy_chart.php'; ?>
            
            <?php $cog = '1'; require APP_ROOT . '/bin/Charts/top10_shipments_by_cog_chart.php'; ?>
    		<?php $cog = '7'; require APP_ROOT . '/bin/Charts/top10_shipments_by_cog_chart.php'; ?>
    		
    		<?php require_once APP_ROOT . '/bin/Charts/cog7_survival_panels.php'; ?>
    	</div>
    </div>
</body>
</html>