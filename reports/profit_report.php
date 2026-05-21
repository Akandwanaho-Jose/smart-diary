<?php
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../includes/auth.php";
require_once __DIR__ . "/../includes/functions.php";
require_once __DIR__ . "/../includes/report_functions.php";

$rangeData = reporting_range($_GET["range"] ?? "period", $_GET["start_date"] ?? null, $_GET["end_date"] ?? null);
$range = $rangeData["range"];
$start = $rangeData["start"];
$end = $rangeData["end"];
ensure_expense_categories_schema($conn);
$filters = [
    "expense_category" => trim($_GET["expense_category"] ?? ""),
];
$extraFilters = [
    [
        "name" => "expense_category",
        "label" => "Expense Category",
        "options" => get_options($conn, "SELECT name, name AS label FROM expense_categories ORDER BY name", "name", "label"),
    ],
];
$totals = report_totals($conn, $start, $end, $filters);
$centreRows = report_centre_breakdown($conn, $start, $end);
$companyRows = report_company_breakdown($conn, $start, $end);
$expenseRows = report_expense_breakdown($conn, $start, $end, $filters);
page_start("Profit Report");
?>
<?php render_report_document_header("Profit Report", $rangeData["label"], $start, $end); ?>
<section class="panel">
    <div class="panel-header"><h2>Profit Report</h2><button class="btn btn-light print-btn"><i class="fa-solid fa-print"></i> Print</button></div>
    <p class="panel-note"><?php echo h($rangeData["label"] . " - " . reporting_period_label($start, $end)); ?></p>
    <?php render_reporting_filter($range, $start, $end, $extraFilters); ?>
</section>
<?php
render_report_cards($totals);
render_company_breakdown($companyRows, $totals);
render_centre_breakdown($centreRows, $totals);
render_expense_breakdown($expenseRows, $totals);
render_report_signature();
page_end();
?>
