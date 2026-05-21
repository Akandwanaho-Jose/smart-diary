<?php
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../includes/auth.php";
require_once __DIR__ . "/../includes/functions.php";
require_once __DIR__ . "/../includes/report_functions.php";

$rangeData = reporting_range($_GET["range"] ?? "period", $_GET["start_date"] ?? null, $_GET["end_date"] ?? null);
$range = $rangeData["range"];
$start = $rangeData["start"];
$end = $rangeData["end"];
$filters = [
    "village_id" => trim($_GET["village_id"] ?? ""),
    "company_id" => trim($_GET["company_id"] ?? ""),
    "vehicle_id" => trim($_GET["vehicle_id"] ?? ""),
];
$extraFilters = [
    [
        "name" => "village_id",
        "label" => "Collection Centre",
        "options" => get_options($conn, "SELECT id, name FROM villages ORDER BY name", "id", "name"),
    ],
    [
        "name" => "company_id",
        "label" => "Company",
        "options" => get_options($conn, "SELECT id, company_name FROM companies ORDER BY company_name", "id", "company_name"),
    ],
    [
        "name" => "vehicle_id",
        "label" => "Vehicle",
        "options" => get_options($conn, "SELECT id, vehicle_number FROM vehicles ORDER BY vehicle_number", "id", "vehicle_number"),
    ],
];
$totals = report_totals($conn, $start, $end, $filters);
$centreRows = report_centre_breakdown($conn, $start, $end, $filters);
$companyRows = report_company_breakdown($conn, $start, $end, $filters);
page_start("Period Report");
?>
<?php render_report_document_header("Period Report", $rangeData["label"], $start, $end); ?>
<section class="panel">
    <div class="panel-header"><h2>Period Report</h2><button class="btn btn-light print-btn"><i class="fa-solid fa-print"></i> Print</button></div>
    <p class="panel-note"><?php echo h($rangeData["label"] . " - " . reporting_period_label($start, $end)); ?></p>
    <?php render_reporting_filter($range, $start, $end, $extraFilters); ?>
</section>
<?php
render_report_cards($totals);
render_centre_breakdown($centreRows, $totals);
render_company_breakdown($companyRows, $totals);
render_report_signature();
page_end();
?>
