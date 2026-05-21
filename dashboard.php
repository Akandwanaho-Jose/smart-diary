<?php
require_once __DIR__ . "/config/db.php";
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/includes/functions.php";

$settings = app_settings($conn);
$rangeData = reporting_range($_GET["range"] ?? "period", $_GET["start_date"] ?? null, $_GET["end_date"] ?? null);
$range = $rangeData["range"];
$startDate = $rangeData["start"];
$endDate = $rangeData["end"];
$detail = $_GET["detail"] ?? "received";
$detail = $detail === "balance" ? "variation" : $detail;
$allowedDetails = ["received", "supplied", "variation", "centres", "sales", "profit"];
if (!in_array($detail, $allowedDetails, true)) {
    $detail = "received";
}

$filters = [
    "village_id" => trim($_GET["village_id"] ?? ""),
    "company_id" => trim($_GET["company_id"] ?? ""),
    "vehicle_id" => trim($_GET["vehicle_id"] ?? ""),
];

function dashboard_filter_clause($filters, $fieldMap)
{
    $sql = "";
    $types = "";
    $params = [];

    foreach ($fieldMap as $filterKey => $fieldName) {
        if (!isset($filters[$filterKey]) || $filters[$filterKey] === "") {
            continue;
        }

        $sql .= " AND {$fieldName} = ?";
        $types .= "i";
        $params[] = (int)$filters[$filterKey];
    }

    return ["sql" => $sql, "types" => $types, "params" => $params];
}

$receivedFilter = dashboard_filter_clause($filters, ["village_id" => "village_id", "vehicle_id" => "vehicle_id"]);
$receivedJoinFilter = dashboard_filter_clause($filters, ["village_id" => "mr.village_id", "vehicle_id" => "mr.vehicle_id"]);
$suppliedFilter = dashboard_filter_clause($filters, ["company_id" => "company_id", "vehicle_id" => "vehicle_id"]);
$suppliedJoinFilter = dashboard_filter_clause($filters, ["company_id" => "ms.company_id", "vehicle_id" => "ms.vehicle_id"]);

$received = db_one(
    $conn,
    "SELECT COALESCE(SUM(litres_received), 0) AS litres, COALESCE(SUM(total_amount), 0) AS cost FROM milk_received WHERE date_received BETWEEN ? AND ?" . $receivedFilter["sql"],
    "ss" . $receivedFilter["types"],
    array_merge([$startDate, $endDate], $receivedFilter["params"])
);
$supplied = db_one(
    $conn,
    "SELECT COALESCE(SUM(litres_supplied), 0) AS litres, COALESCE(SUM(total_amount), 0) AS sales FROM milk_supplied WHERE date_supplied BETWEEN ? AND ?" . $suppliedFilter["sql"],
    "ss" . $suppliedFilter["types"],
    array_merge([$startDate, $endDate], $suppliedFilter["params"])
);
$expenses = db_one($conn, "SELECT COALESCE(SUM(amount), 0) AS total FROM expenses WHERE expense_date BETWEEN ? AND ?", "ss", [$startDate, $endDate])["total"];

$receivedLitres = (float)$received["litres"];
$buyingCost = (float)$received["cost"];
$suppliedLitres = (float)$supplied["litres"];
$sales = (float)$supplied["sales"];
$profit = $sales - $buyingCost - (float)$expenses;
$variation = $suppliedLitres - $receivedLitres;
$excessLitres = max($variation, 0);
$shortageLitres = max($variation * -1, 0);

$activeCentres = db_one(
    $conn,
    "SELECT COUNT(DISTINCT village_id) AS total FROM milk_received WHERE date_received BETWEEN ? AND ?" . $receivedFilter["sql"],
    "ss" . $receivedFilter["types"],
    array_merge([$startDate, $endDate], $receivedFilter["params"])
)["total"];
$centreRows = db_all(
    $conn,
    "SELECT v.name AS centre_name, COALESCE(SUM(mr.litres_received), 0) AS litres, COALESCE(SUM(mr.total_amount), 0) AS cost, COUNT(mr.id) AS records FROM milk_received mr LEFT JOIN villages v ON v.id = mr.village_id WHERE mr.date_received BETWEEN ? AND ?" . $receivedJoinFilter["sql"] . " GROUP BY mr.village_id, v.name ORDER BY litres DESC, centre_name ASC",
    "ss" . $receivedJoinFilter["types"],
    array_merge([$startDate, $endDate], $receivedJoinFilter["params"])
);
$companyRows = db_all(
    $conn,
    "SELECT c.company_name, COALESCE(SUM(ms.litres_supplied), 0) AS litres, COALESCE(SUM(ms.total_amount), 0) AS sales, COUNT(ms.id) AS records FROM milk_supplied ms LEFT JOIN companies c ON c.id = ms.company_id WHERE ms.date_supplied BETWEEN ? AND ?" . $suppliedJoinFilter["sql"] . " GROUP BY ms.company_id, c.company_name ORDER BY sales DESC, company_name ASC",
    "ss" . $suppliedJoinFilter["types"],
    array_merge([$startDate, $endDate], $suppliedJoinFilter["params"])
);
$expenseRows = db_all(
    $conn,
    "SELECT category, COALESCE(SUM(amount), 0) AS amount, COUNT(id) AS records FROM expenses WHERE expense_date BETWEEN ? AND ? GROUP BY category ORDER BY amount DESC, category ASC",
    "ss",
    [$startDate, $endDate]
);

$receivedTrendRows = db_all(
    $conn,
    "SELECT date_received AS report_date, SUM(litres_received) AS received FROM milk_received WHERE date_received BETWEEN ? AND ?" . $receivedFilter["sql"] . " GROUP BY date_received",
    "ss" . $receivedFilter["types"],
    array_merge([$startDate, $endDate], $receivedFilter["params"])
);
$suppliedTrendRows = db_all(
    $conn,
    "SELECT date_supplied AS report_date, SUM(litres_supplied) AS supplied FROM milk_supplied WHERE date_supplied BETWEEN ? AND ?" . $suppliedFilter["sql"] . " GROUP BY date_supplied",
    "ss" . $suppliedFilter["types"],
    array_merge([$startDate, $endDate], $suppliedFilter["params"])
);
$trendByDate = [];
foreach ($receivedTrendRows as $row) {
    $trendByDate[$row["report_date"]]["received"] = (float)$row["received"];
    $trendByDate[$row["report_date"]]["supplied"] = $trendByDate[$row["report_date"]]["supplied"] ?? 0;
}
foreach ($suppliedTrendRows as $row) {
    $trendByDate[$row["report_date"]]["received"] = $trendByDate[$row["report_date"]]["received"] ?? 0;
    $trendByDate[$row["report_date"]]["supplied"] = (float)$row["supplied"];
}
ksort($trendByDate);
$trendRows = [];
foreach ($trendByDate as $date => $values) {
    $trendRows[] = ["report_date" => $date, "received" => $values["received"], "supplied" => $values["supplied"]];
}

$recentReceived = db_all(
    $conn,
    "SELECT mr.date_received, v.name AS centre_name, mr.litres_received, mr.total_amount FROM milk_received mr LEFT JOIN villages v ON v.id = mr.village_id WHERE mr.date_received BETWEEN ? AND ?" . $receivedJoinFilter["sql"] . " ORDER BY mr.id DESC LIMIT 6",
    "ss" . $receivedJoinFilter["types"],
    array_merge([$startDate, $endDate], $receivedJoinFilter["params"])
);
$recentSupplied = db_all(
    $conn,
    "SELECT ms.date_supplied, c.company_name, ms.litres_supplied, ms.total_amount FROM milk_supplied ms LEFT JOIN companies c ON c.id = ms.company_id WHERE ms.date_supplied BETWEEN ? AND ?" . $suppliedJoinFilter["sql"] . " ORDER BY ms.id DESC LIMIT 6",
    "ss" . $suppliedJoinFilter["types"],
    array_merge([$startDate, $endDate], $suppliedJoinFilter["params"])
);

$chartMax = 1;
foreach ($trendRows as $row) {
    $chartMax = max($chartMax, (float)$row["received"], (float)$row["supplied"]);
}
$centreMax = 1;
foreach ($centreRows as $row) {
    $centreMax = max($centreMax, (float)$row["litres"]);
}
$companyMax = 1;
foreach ($companyRows as $row) {
    $companyMax = max($companyMax, (float)$row["sales"]);
}
$expenseMax = 1;
foreach ($expenseRows as $row) {
    $expenseMax = max($expenseMax, (float)$row["amount"]);
}
$movementTotal = max($receivedLitres + $suppliedLitres, 1);
$receivedShare = ($receivedLitres / $movementTotal) * 100;
$suppliedShare = ($suppliedLitres / $movementTotal) * 100;
$salesCostTotal = max($sales + $buyingCost + (float)$expenses, 1);
$salesShare = ($sales / $salesCostTotal) * 100;
$buyingCostShare = ($buyingCost / $salesCostTotal) * 100;
$expensesShare = ((float)$expenses / $salesCostTotal) * 100;
$fulfillmentRate = $receivedLitres > 0 ? ($suppliedLitres / $receivedLitres) * 100 : 0;

$periodLabel = $rangeData["label"] . " - " . reporting_period_label($startDate, $endDate);
$recentReceivedLitres = 0;
$recentReceivedCost = 0;
foreach ($recentReceived as $row) {
    $recentReceivedLitres += (float)$row["litres_received"];
    $recentReceivedCost += (float)$row["total_amount"];
}
$recentSuppliedLitres = 0;
$recentSuppliedSales = 0;
foreach ($recentSupplied as $row) {
    $recentSuppliedLitres += (float)$row["litres_supplied"];
    $recentSuppliedSales += (float)$row["total_amount"];
}

function dashboard_query_url($range, $startDate, $endDate, $detail, $filters, $fragment = "")
{
    $query = ["range" => $range, "detail" => $detail];
    if ($range === "custom") {
        $query["start_date"] = $startDate;
        $query["end_date"] = $endDate;
    }
    foreach ($filters as $key => $value) {
        if ($value !== "") {
            $query[$key] = $value;
        }
    }
    return url("dashboard.php?" . http_build_query($query) . $fragment);
}

$filterOptions = [
    "village_id" => get_options($conn, "SELECT id, name FROM villages ORDER BY name", "id", "name"),
    "company_id" => get_options($conn, "SELECT id, company_name FROM companies ORDER BY company_name", "id", "company_name"),
    "vehicle_id" => get_options($conn, "SELECT id, vehicle_number FROM vehicles ORDER BY vehicle_number", "id", "vehicle_number"),
];

page_start("Dashboard");
?>
<section class="dashboard-toolbar dashboard-hero panel">
    <div>
        <span class="eyebrow"><?php echo h($settings["company_name"]); ?></span>
        <h2><?php echo h(t("Dashboard Report", $conn)); ?></h2>
        <p><?php echo h($periodLabel); ?></p>
    </div>
    <form method="get" class="dashboard-filter">
        <div class="quick-ranges" aria-label="Dashboard date shortcuts">
            <a class="<?php echo $range === "today" ? "active" : ""; ?>" href="<?php echo h(dashboard_query_url("today", $startDate, $endDate, $detail, $filters)); ?>"><?php echo h(t("Today", $conn)); ?></a>
            <a class="<?php echo $range === "yesterday" ? "active" : ""; ?>" href="<?php echo h(dashboard_query_url("yesterday", $startDate, $endDate, $detail, $filters)); ?>"><?php echo h(t("Yesterday", $conn)); ?></a>
            <a class="<?php echo $range === "period" ? "active" : ""; ?>" href="<?php echo h(dashboard_query_url("period", $startDate, $endDate, $detail, $filters)); ?>"><?php echo h(t("This Period", $conn)); ?></a>
            <a class="<?php echo $range === "last_period" ? "active" : ""; ?>" href="<?php echo h(dashboard_query_url("last_period", $startDate, $endDate, $detail, $filters)); ?>"><?php echo h(t("Last Period", $conn)); ?></a>
            <a class="<?php echo $range === "month" ? "active" : ""; ?>" href="<?php echo h(dashboard_query_url("month", $startDate, $endDate, $detail, $filters)); ?>"><?php echo h(t("This Month", $conn)); ?></a>
            <a class="<?php echo $range === "last_month" ? "active" : ""; ?>" href="<?php echo h(dashboard_query_url("last_month", $startDate, $endDate, $detail, $filters)); ?>"><?php echo h(t("Last Month", $conn)); ?></a>
        </div>
        <input type="hidden" name="range" value="custom">
        <input type="hidden" name="detail" value="<?php echo h($detail); ?>">
        <label>
            <span><?php echo h(t("From", $conn)); ?></span>
            <input type="date" name="start_date" value="<?php echo h($startDate); ?>">
        </label>
        <label>
            <span><?php echo h(t("To", $conn)); ?></span>
            <input type="date" name="end_date" value="<?php echo h($endDate); ?>">
        </label>
        <label>
            <span><?php echo h(t("Collection Centre", $conn)); ?></span>
            <select name="village_id">
                <option value=""><?php echo h(t("All", $conn)); ?></option>
                <?php foreach ($filterOptions["village_id"] as $optionValue => $optionLabel): ?>
                    <option value="<?php echo h($optionValue); ?>" <?php echo selected($filters["village_id"], $optionValue); ?>><?php echo h($optionLabel); ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>
            <span><?php echo h(t("Company", $conn)); ?></span>
            <select name="company_id">
                <option value=""><?php echo h(t("All", $conn)); ?></option>
                <?php foreach ($filterOptions["company_id"] as $optionValue => $optionLabel): ?>
                    <option value="<?php echo h($optionValue); ?>" <?php echo selected($filters["company_id"], $optionValue); ?>><?php echo h($optionLabel); ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>
            <span><?php echo h(t("Vehicle", $conn)); ?></span>
            <select name="vehicle_id">
                <option value=""><?php echo h(t("All", $conn)); ?></option>
                <?php foreach ($filterOptions["vehicle_id"] as $optionValue => $optionLabel): ?>
                    <option value="<?php echo h($optionValue); ?>" <?php echo selected($filters["vehicle_id"], $optionValue); ?>><?php echo h($optionLabel); ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button class="btn btn-primary" type="submit"><i class="fa-solid fa-filter"></i> <?php echo h(t("Apply", $conn)); ?></button>
    </form>
</section>

<section class="stats-grid executive-stats">
    <a class="stat-card clickable <?php echo $detail === "received" ? "active" : ""; ?>" href="<?php echo h(dashboard_query_url($range, $startDate, $endDate, "received", $filters, "#detail-panel")); ?>"><i class="fa-solid fa-arrow-down"></i><span><?php echo h(t("Milk Received", $conn)); ?></span><strong><?php echo money($receivedLitres); ?> L</strong><small>Buying cost <?php echo h($settings["currency"]); ?> <?php echo money($buyingCost); ?></small><em>View centre details</em></a>
    <a class="stat-card clickable <?php echo $detail === "supplied" ? "active" : ""; ?>" href="<?php echo h(dashboard_query_url($range, $startDate, $endDate, "supplied", $filters, "#detail-panel")); ?>"><i class="fa-solid fa-arrow-up"></i><span><?php echo h(t("Milk Supplied", $conn)); ?></span><strong><?php echo money($suppliedLitres); ?> L</strong><small><?php echo money($fulfillmentRate); ?>% of received milk</small><em>View company details</em></a>
    <a class="stat-card clickable <?php echo $detail === "variation" ? "active" : ""; ?> <?php echo $variation >= 0 ? "positive" : "negative"; ?>" href="<?php echo h(dashboard_query_url($range, $startDate, $endDate, "variation", $filters, "#detail-panel")); ?>"><i class="fa-solid fa-scale-balanced"></i><span><?php echo h(t("Excess / Shortage", $conn)); ?></span><strong><?php echo money($variation); ?> L</strong><small>Excess <?php echo money($excessLitres); ?> L, shortage <?php echo money($shortageLitres); ?> L</small><em>Compare measurements</em></a>
    <a class="stat-card clickable <?php echo $detail === "centres" ? "active" : ""; ?>" href="<?php echo h(dashboard_query_url($range, $startDate, $endDate, "centres", $filters, "#detail-panel")); ?>"><i class="fa-solid fa-map-location-dot"></i><span><?php echo h(t("Active Centres", $conn)); ?></span><strong><?php echo money($activeCentres); ?></strong><small>Top: <?php echo h($centreRows[0]["centre_name"] ?? "None"); ?></small><em>Rank centres</em></a>
    <a class="stat-card clickable <?php echo $detail === "sales" ? "active" : ""; ?>" href="<?php echo h(dashboard_query_url($range, $startDate, $endDate, "sales", $filters, "#detail-panel")); ?>"><i class="fa-solid fa-coins"></i><span><?php echo h(t("Sales", $conn)); ?></span><strong><?php echo h($settings["currency"]); ?> <?php echo money($sales); ?></strong><small>Avg <?php echo $suppliedLitres > 0 ? money($sales / $suppliedLitres) : "0"; ?> per litre</small><em>View buyers</em></a>
    <a class="stat-card clickable <?php echo $detail === "profit" ? "active" : ""; ?> <?php echo $profit < 0 ? "negative" : "positive"; ?>" href="<?php echo h(dashboard_query_url($range, $startDate, $endDate, "profit", $filters, "#detail-panel")); ?>"><i class="fa-solid fa-chart-line"></i><span><?php echo h(t("Profit", $conn)); ?></span><strong><?php echo h($settings["currency"]); ?> <?php echo money($profit); ?></strong><small>Expenses <?php echo h($settings["currency"]); ?> <?php echo money($expenses); ?></small><em>View breakdown</em></a>
</section>

<section class="dashboard-visuals">
    <div class="panel chart-panel">
        <div class="panel-header">
            <div>
                <h2><?php echo h(t("Milk Movement", $conn)); ?></h2>
                <span class="panel-note">Received compared with supplied litres</span>
            </div>
        </div>
        <div class="split-meter" aria-label="Milk movement shares">
            <span class="received" style="width: <?php echo h($receivedShare); ?>%;"></span>
            <span class="supplied" style="width: <?php echo h($suppliedShare); ?>%;"></span>
        </div>
        <div class="metric-pair">
            <div><span>Received</span><strong><?php echo money($receivedLitres); ?> L</strong></div>
            <div><span>Supplied</span><strong><?php echo money($suppliedLitres); ?> L</strong></div>
        </div>
        <div class="chart-legend">
            <span><i class="legend-dot received"></i> Received <?php echo money($receivedShare); ?>%</span>
            <span><i class="legend-dot supplied"></i> Supplied <?php echo money($suppliedShare); ?>%</span>
        </div>
    </div>

    <div class="panel chart-panel">
        <div class="panel-header">
            <div>
                <h2><?php echo h(t("Revenue Mix", $conn)); ?></h2>
                <span class="panel-note">Sales, buying cost, and expenses</span>
            </div>
        </div>
        <div class="donut-chart" style="--sales: <?php echo h($salesShare); ?>%; --cost: <?php echo h($buyingCostShare); ?>%; --expenses: <?php echo h($expensesShare); ?>%;">
            <span><?php echo h($settings["currency"]); ?></span>
            <strong><?php echo money($profit); ?></strong>
        </div>
        <div class="chart-legend stacked">
            <span><i class="legend-dot sales"></i> Sales <?php echo money($salesShare); ?>%</span>
            <span><i class="legend-dot cost"></i> Buying cost <?php echo money($buyingCostShare); ?>%</span>
            <span><i class="legend-dot expenses"></i> Expenses <?php echo money($expensesShare); ?>%</span>
        </div>
    </div>

    <div class="panel chart-panel">
        <div class="panel-header">
            <div>
                <h2><?php echo h(t("Top Collection Centres", $conn)); ?></h2>
                <span class="panel-note">Contribution by litres received</span>
            </div>
        </div>
        <div class="ranked-bars">
            <?php foreach (array_slice($centreRows, 0, 5) as $row): ?>
                <?php $barWidth = ((float)$row["litres"] / $centreMax) * 100; ?>
                <div class="rank-row">
                    <div><span><?php echo h($row["centre_name"]); ?></span><strong><?php echo money($row["litres"]); ?> L</strong></div>
                    <i><b style="width: <?php echo h($barWidth); ?>%;"></b></i>
                </div>
            <?php endforeach; ?>
            <?php if (!$centreRows): ?><div class="empty">No centre data for this period.</div><?php endif; ?>
        </div>
    </div>

    <div class="panel chart-panel">
        <div class="panel-header">
            <div>
                <h2><?php echo h(t("Buyer Performance", $conn)); ?></h2>
                <span class="panel-note">Company sales contribution</span>
            </div>
        </div>
        <div class="ranked-bars sales-bars">
            <?php foreach (array_slice($companyRows, 0, 5) as $row): ?>
                <?php $barWidth = ((float)$row["sales"] / $companyMax) * 100; ?>
                <div class="rank-row">
                    <div><span><?php echo h($row["company_name"]); ?></span><strong><?php echo h($settings["currency"]); ?> <?php echo money($row["sales"]); ?></strong></div>
                    <i><b style="width: <?php echo h($barWidth); ?>%;"></b></i>
                </div>
            <?php endforeach; ?>
            <?php if (!$companyRows): ?><div class="empty">No buyer data for this period.</div><?php endif; ?>
        </div>
    </div>

    <div class="panel chart-panel">
        <div class="panel-header">
            <div>
                <h2><?php echo h(t("Expense Distribution", $conn)); ?></h2>
                <span class="panel-note">Grouped by category</span>
            </div>
        </div>
        <div class="ranked-bars expense-bars">
            <?php foreach (array_slice($expenseRows, 0, 5) as $row): ?>
                <?php $barWidth = ((float)$row["amount"] / $expenseMax) * 100; ?>
                <div class="rank-row">
                    <div><span><?php echo h($row["category"]); ?></span><strong><?php echo h($settings["currency"]); ?> <?php echo money($row["amount"]); ?></strong></div>
                    <i><b style="width: <?php echo h($barWidth); ?>%;"></b></i>
                </div>
            <?php endforeach; ?>
            <?php if (!$expenseRows): ?><div class="empty">No expenses for this period.</div><?php endif; ?>
        </div>
    </div>

    <div class="panel chart-panel">
        <div class="panel-header">
            <div>
                <h2><?php echo h(t("Operating Health", $conn)); ?></h2>
                <span class="panel-note">Quick finance and stock signals</span>
            </div>
        </div>
        <div class="health-grid">
            <div><span>Fulfillment</span><strong><?php echo money($fulfillmentRate); ?>%</strong></div>
            <div><span>Gross Margin</span><strong><?php echo $sales > 0 ? money((($sales - $buyingCost) / $sales) * 100) : "0"; ?>%</strong></div>
            <div><span>Expense Ratio</span><strong><?php echo $sales > 0 ? money(((float)$expenses / $sales) * 100) : "0"; ?>%</strong></div>
            <div><span>Net Variation</span><strong><?php echo money($variation); ?> L</strong></div>
        </div>
    </div>
</section>

<section class="panel detail-panel" id="detail-panel">
    <div class="panel-header">
        <h2>Informed Details</h2>
        <span class="panel-note"><?php echo h($periodLabel); ?></span>
    </div>

    <?php if ($detail === "received"): ?>
        <div class="detail-summary">
            <div><span>Total Received</span><strong><?php echo money($receivedLitres); ?> L</strong></div>
            <div><span>Buying Cost</span><strong><?php echo money($buyingCost); ?></strong></div>
            <div><span>Average Cost/L</span><strong><?php echo $receivedLitres > 0 ? money($buyingCost / $receivedLitres) : "0"; ?></strong></div>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Centre</th><th>Litres</th><th>Cost</th><th>Records</th></tr></thead>
                <tbody>
                    <?php foreach ($centreRows as $row): ?>
                        <tr><td><?php echo h($row["centre_name"]); ?></td><td><?php echo money($row["litres"]); ?> L</td><td><?php echo money($row["cost"]); ?></td><td><?php echo money($row["records"]); ?></td></tr>
                    <?php endforeach; ?>
                    <?php if (!$centreRows): ?><tr><td colspan="4" class="empty">No received milk for this period.</td></tr><?php endif; ?>
                </tbody>
                <?php if ($centreRows): ?>
                    <tfoot><tr class="total-row"><td>Totals</td><td><?php echo money($receivedLitres); ?> L</td><td><?php echo money($buyingCost); ?></td><td><?php echo money(array_sum(array_column($centreRows, "records"))); ?></td></tr></tfoot>
                <?php endif; ?>
            </table>
        </div>
    <?php elseif ($detail === "supplied"): ?>
        <div class="detail-summary">
            <div><span>Total Supplied</span><strong><?php echo money($suppliedLitres); ?> L</strong></div>
            <div><span>Sales</span><strong><?php echo money($sales); ?></strong></div>
            <div><span>Average Sales/L</span><strong><?php echo $suppliedLitres > 0 ? money($sales / $suppliedLitres) : "0"; ?></strong></div>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Company</th><th>Litres</th><th>Sales</th><th>Records</th></tr></thead>
                <tbody>
                    <?php foreach ($companyRows as $row): ?>
                        <tr><td><?php echo h($row["company_name"]); ?></td><td><?php echo money($row["litres"]); ?> L</td><td><?php echo money($row["sales"]); ?></td><td><?php echo money($row["records"]); ?></td></tr>
                    <?php endforeach; ?>
                    <?php if (!$companyRows): ?><tr><td colspan="4" class="empty">No supplied milk for this period.</td></tr><?php endif; ?>
                </tbody>
                <?php if ($companyRows): ?>
                    <tfoot><tr class="total-row"><td>Totals</td><td><?php echo money($suppliedLitres); ?> L</td><td><?php echo money($sales); ?></td><td><?php echo money(array_sum(array_column($companyRows, "records"))); ?></td></tr></tfoot>
                <?php endif; ?>
            </table>
        </div>
    <?php elseif ($detail === "variation"): ?>
        <div class="detail-summary">
            <div><span>Received</span><strong><?php echo money($receivedLitres); ?> L</strong></div>
            <div><span>Supplied</span><strong><?php echo money($suppliedLitres); ?> L</strong></div>
            <div><span>Excess</span><strong><?php echo money($excessLitres); ?> L</strong></div>
            <div><span>Shortage</span><strong><?php echo money($shortageLitres); ?> L</strong></div>
            <div><span>Net Variation</span><strong><?php echo money($variation); ?> L</strong></div>
        </div>
        <p class="detail-note"><?php echo $variation > 0 ? "The supply point measured more litres than were recorded as received for this period." : ($variation < 0 ? "The supply point measured fewer litres than were recorded as received for this period." : "Received and supplied measurements match for this period."); ?></p>
    <?php elseif ($detail === "centres"): ?>
        <div class="detail-summary">
            <div><span>Active Centres</span><strong><?php echo money($activeCentres); ?></strong></div>
            <div><span>Top Centre</span><strong><?php echo h($centreRows[0]["centre_name"] ?? "None"); ?></strong></div>
            <div><span>Top Litres</span><strong><?php echo isset($centreRows[0]) ? money($centreRows[0]["litres"]) . " L" : "0 L"; ?></strong></div>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Rank</th><th>Centre</th><th>Litres</th><th>Share</th></tr></thead>
                <tbody>
                    <?php foreach ($centreRows as $index => $row): ?>
                        <?php $share = $receivedLitres > 0 ? ((float)$row["litres"] / $receivedLitres) * 100 : 0; ?>
                        <tr><td><?php echo $index + 1; ?></td><td><?php echo h($row["centre_name"]); ?></td><td><?php echo money($row["litres"]); ?> L</td><td><?php echo money($share); ?>%</td></tr>
                    <?php endforeach; ?>
                    <?php if (!$centreRows): ?><tr><td colspan="4" class="empty">No active centres for this period.</td></tr><?php endif; ?>
                </tbody>
                <?php if ($centreRows): ?>
                    <tfoot><tr class="total-row"><td></td><td>Totals</td><td><?php echo money($receivedLitres); ?> L</td><td>100%</td></tr></tfoot>
                <?php endif; ?>
            </table>
        </div>
    <?php elseif ($detail === "sales"): ?>
        <div class="detail-summary">
            <div><span>Total Sales</span><strong><?php echo money($sales); ?></strong></div>
            <div><span>Litres Sold</span><strong><?php echo money($suppliedLitres); ?> L</strong></div>
            <div><span>Average Price/L</span><strong><?php echo $suppliedLitres > 0 ? money($sales / $suppliedLitres) : "0"; ?></strong></div>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Company</th><th>Sales</th><th>Litres</th><th>Records</th></tr></thead>
                <tbody>
                    <?php foreach ($companyRows as $row): ?>
                        <tr><td><?php echo h($row["company_name"]); ?></td><td><?php echo money($row["sales"]); ?></td><td><?php echo money($row["litres"]); ?> L</td><td><?php echo money($row["records"]); ?></td></tr>
                    <?php endforeach; ?>
                    <?php if (!$companyRows): ?><tr><td colspan="4" class="empty">No sales for this period.</td></tr><?php endif; ?>
                </tbody>
                <?php if ($companyRows): ?>
                    <tfoot><tr class="total-row"><td>Totals</td><td><?php echo money($sales); ?></td><td><?php echo money($suppliedLitres); ?> L</td><td><?php echo money(array_sum(array_column($companyRows, "records"))); ?></td></tr></tfoot>
                <?php endif; ?>
            </table>
        </div>
    <?php else: ?>
        <div class="detail-summary">
            <div><span>Sales</span><strong><?php echo money($sales); ?></strong></div>
            <div><span>Buying Cost</span><strong><?php echo money($buyingCost); ?></strong></div>
            <div><span>Expenses</span><strong><?php echo money($expenses); ?></strong></div>
            <div><span>Net Variation</span><strong><?php echo money($variation); ?> L</strong></div>
            <div><span>Profit</span><strong><?php echo money($profit); ?></strong></div>
        </div>
        <p class="detail-note"><?php echo $profit < 0 ? "This period is making a loss. Review buying costs, expenses, and selling price per litre." : "This period is profitable based on sales minus buying cost and expenses."; ?></p>
    <?php endif; ?>
</section>

<section class="dashboard-grid wide-left">
    <div class="panel">
        <div class="panel-header">
            <h2>Milk Trend</h2>
            <span class="panel-note">Received vs supplied</span>
        </div>
        <?php if (!$trendRows): ?>
            <div class="empty">No trend data for this period.</div>
        <?php else: ?>
            <div class="trend-chart">
                <?php foreach ($trendRows as $row): ?>
                    <?php
                        $receivedHeight = max(3, ((float)$row["received"] / $chartMax) * 100);
                        $suppliedHeight = max(3, ((float)$row["supplied"] / $chartMax) * 100);
                    ?>
                    <div class="trend-day">
                        <div class="trend-bars">
                            <span class="bar received" style="height: <?php echo h($receivedHeight); ?>%;" title="Received: <?php echo h(money($row["received"])); ?> L"></span>
                            <span class="bar supplied" style="height: <?php echo h($suppliedHeight); ?>%;" title="Supplied: <?php echo h(money($row["supplied"])); ?> L"></span>
                        </div>
                        <small><?php echo h(date("d M", strtotime($row["report_date"]))); ?></small>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="chart-legend">
                <span><i class="legend-dot received"></i> Received</span>
                <span><i class="legend-dot supplied"></i> Supplied</span>
            </div>
        <?php endif; ?>
    </div>

    <div class="panel">
        <div class="panel-header">
            <h2>Profit Breakdown</h2>
            <span class="panel-note"><?php echo h($periodLabel); ?></span>
        </div>
        <div class="breakdown-list">
            <div><span>Sales</span><strong><?php echo money($sales); ?></strong></div>
            <div><span>Buying Cost</span><strong><?php echo money($buyingCost); ?></strong></div>
            <div><span>Expenses</span><strong><?php echo money($expenses); ?></strong></div>
            <div class="total <?php echo $profit < 0 ? "negative" : "positive"; ?>"><span>Profit</span><strong><?php echo money($profit); ?></strong></div>
        </div>
    </div>
</section>

<section class="dashboard-grid">
    <div class="panel">
        <div class="panel-header">
            <h2>Collection Centre Performance</h2>
            <span class="panel-note"><?php echo money($activeCentres); ?> active</span>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Centre</th><th>Litres</th><th>Cost</th><th>Records</th></tr></thead>
                <tbody>
                    <?php foreach ($centreRows as $row): ?>
                        <tr>
                            <td><?php echo h($row["centre_name"]); ?></td>
                            <td><?php echo money($row["litres"]); ?> L</td>
                            <td><?php echo money($row["cost"]); ?></td>
                            <td><?php echo money($row["records"]); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$centreRows): ?><tr><td colspan="4" class="empty">No centre activity for this period.</td></tr><?php endif; ?>
                </tbody>
                <?php if ($centreRows): ?>
                    <tfoot><tr class="total-row"><td>Totals</td><td><?php echo money($receivedLitres); ?> L</td><td><?php echo money($buyingCost); ?></td><td><?php echo money(array_sum(array_column($centreRows, "records"))); ?></td></tr></tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>

    <div class="panel">
        <div class="panel-header"><h2>Recent Milk Received</h2><a href="<?php echo url("milk_received/view_received.php"); ?>">View all</a></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Date</th><th>Centre</th><th>Litres</th><th>Cost</th></tr></thead>
                <tbody>
                    <?php foreach ($recentReceived as $row): ?>
                        <tr><td><?php echo h($row["date_received"]); ?></td><td><?php echo h($row["centre_name"]); ?></td><td><?php echo money($row["litres_received"]); ?> L</td><td><?php echo money($row["total_amount"]); ?></td></tr>
                    <?php endforeach; ?>
                    <?php if (!$recentReceived): ?><tr><td colspan="4" class="empty">No recent records for this period.</td></tr><?php endif; ?>
                </tbody>
                <?php if ($recentReceived): ?>
                    <tfoot><tr class="total-row"><td colspan="2">Shown Total</td><td><?php echo money($recentReceivedLitres); ?> L</td><td><?php echo money($recentReceivedCost); ?></td></tr></tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
</section>

<section class="panel">
    <div class="panel-header"><h2>Recent Milk Supplied</h2><a href="<?php echo url("milk_supplied/view_supplied.php"); ?>">View all</a></div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Date</th><th>Company</th><th>Litres</th><th>Sales</th></tr></thead>
            <tbody>
                <?php foreach ($recentSupplied as $row): ?>
                    <tr><td><?php echo h($row["date_supplied"]); ?></td><td><?php echo h($row["company_name"]); ?></td><td><?php echo money($row["litres_supplied"]); ?> L</td><td><?php echo money($row["total_amount"]); ?></td></tr>
                <?php endforeach; ?>
                <?php if (!$recentSupplied): ?><tr><td colspan="4" class="empty">No supply records for this period.</td></tr><?php endif; ?>
            </tbody>
            <?php if ($recentSupplied): ?>
                <tfoot><tr class="total-row"><td colspan="2">Shown Total</td><td><?php echo money($recentSuppliedLitres); ?> L</td><td><?php echo money($recentSuppliedSales); ?></td></tr></tfoot>
            <?php endif; ?>
        </table>
    </div>
</section>
<?php page_end(); ?>
