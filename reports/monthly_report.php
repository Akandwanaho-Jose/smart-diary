<?php
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../includes/auth.php";
require_once __DIR__ . "/../includes/functions.php";
require_once __DIR__ . "/../includes/report_functions.php";

$rangeData = reporting_range($_GET["range"] ?? "month", $_GET["start_date"] ?? null, $_GET["end_date"] ?? null);
$range = $rangeData["range"];
$start = $rangeData["start"];
$end = $rangeData["end"];
$totals = report_totals($conn, $start, $end);
$centreRows = report_centre_breakdown($conn, $start, $end);
$companyRows = report_company_breakdown($conn, $start, $end);
page_start("Monthly Report");
?>
<?php render_report_document_header("Monthly Report", $rangeData["label"], $start, $end); ?>
<section class="panel">
    <div class="panel-header"><h2>Monthly Report</h2><button class="btn btn-light print-btn"><i class="fa-solid fa-print"></i> Print</button></div>
    <p class="panel-note"><?php echo h($rangeData["label"] . " - " . reporting_period_label($start, $end)); ?></p>
    <?php render_reporting_filter($range, $start, $end); ?>
</section>
<?php
render_report_cards($totals);
render_centre_breakdown($centreRows, $totals);
render_company_breakdown($companyRows, $totals);
render_report_signature();
page_end();
?>
