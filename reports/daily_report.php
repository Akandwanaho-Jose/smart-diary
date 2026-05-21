<?php
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../includes/auth.php";
require_once __DIR__ . "/../includes/functions.php";
require_once __DIR__ . "/../includes/report_functions.php";

$rangeData = reporting_range($_GET["range"] ?? "today", $_GET["start_date"] ?? null, $_GET["end_date"] ?? null);
$range = $rangeData["range"];
$start = $rangeData["start"];
$end = $rangeData["end"];
$totals = report_totals($conn, $start, $end);
page_start("Daily Report");
?>
<section class="panel">
    <div class="panel-header"><h2>Daily Report</h2><button class="btn btn-light print-btn"><i class="fa-solid fa-print"></i> Print</button></div>
    <p class="panel-note"><?php echo h($rangeData["label"] . " - " . reporting_period_label($start, $end)); ?></p>
    <?php render_reporting_filter($range, $start, $end); ?>
</section>
<?php render_report_cards($totals); page_end(); ?>
