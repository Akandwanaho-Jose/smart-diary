<?php
function report_filter_clause($filters, $fieldMap)
{
    $sql = "";
    $types = "";
    $params = [];

    foreach ($fieldMap as $filterKey => $fieldName) {
        if (!isset($filters[$filterKey]) || $filters[$filterKey] === "") {
            continue;
        }

        $sql .= " AND {$fieldName} = ?";
        if ($filterKey === "expense_category") {
            $types .= "s";
            $params[] = $filters[$filterKey];
        } else {
            $types .= "i";
            $params[] = (int)$filters[$filterKey];
        }
    }

    return ["sql" => $sql, "types" => $types, "params" => $params];
}

function report_totals($conn, $startDate, $endDate, $filters = [])
{
    $receivedFilter = report_filter_clause($filters, ["village_id" => "village_id", "vehicle_id" => "vehicle_id"]);
    $suppliedFilter = report_filter_clause($filters, ["company_id" => "company_id", "vehicle_id" => "vehicle_id"]);
    $expenseFilter = report_filter_clause($filters, ["expense_category" => "category"]);

    $received = db_one(
        $conn,
        "SELECT COALESCE(SUM(litres_received),0) AS litres, COALESCE(SUM(total_amount),0) AS cost FROM milk_received WHERE date_received BETWEEN ? AND ?" . $receivedFilter["sql"],
        "ss" . $receivedFilter["types"],
        array_merge([$startDate, $endDate], $receivedFilter["params"])
    );
    $supplied = db_one(
        $conn,
        "SELECT COALESCE(SUM(litres_supplied),0) AS litres, COALESCE(SUM(total_amount),0) AS sales FROM milk_supplied WHERE date_supplied BETWEEN ? AND ?" . $suppliedFilter["sql"],
        "ss" . $suppliedFilter["types"],
        array_merge([$startDate, $endDate], $suppliedFilter["params"])
    );
    $expenses = db_one(
        $conn,
        "SELECT COALESCE(SUM(amount),0) AS total FROM expenses WHERE expense_date BETWEEN ? AND ?" . $expenseFilter["sql"],
        "ss" . $expenseFilter["types"],
        array_merge([$startDate, $endDate], $expenseFilter["params"])
    );

    $variation = (float)$supplied["litres"] - (float)$received["litres"];

    return [
        "received_litres" => $received["litres"],
        "buying_cost" => $received["cost"],
        "supplied_litres" => $supplied["litres"],
        "sales" => $supplied["sales"],
        "expenses" => $expenses["total"],
        "profit" => $supplied["sales"] - $received["cost"] - $expenses["total"],
        "balance" => $variation,
        "variation_litres" => $variation,
        "excess_litres" => max($variation, 0),
        "shortage_litres" => max($variation * -1, 0),
    ];
}

function report_centre_breakdown($conn, $startDate, $endDate, $filters = [])
{
    $filter = report_filter_clause($filters, ["village_id" => "mr.village_id", "vehicle_id" => "mr.vehicle_id"]);

    return db_all(
        $conn,
        "SELECT v.name AS centre_name, COALESCE(SUM(mr.litres_received),0) AS litres, COALESCE(SUM(mr.total_amount),0) AS cost, COUNT(mr.id) AS records FROM milk_received mr LEFT JOIN villages v ON v.id = mr.village_id WHERE mr.date_received BETWEEN ? AND ?" . $filter["sql"] . " GROUP BY mr.village_id, v.name ORDER BY litres DESC, centre_name ASC",
        "ss" . $filter["types"],
        array_merge([$startDate, $endDate], $filter["params"])
    );
}

function report_company_breakdown($conn, $startDate, $endDate, $filters = [])
{
    $filter = report_filter_clause($filters, ["company_id" => "ms.company_id", "vehicle_id" => "ms.vehicle_id"]);

    return db_all(
        $conn,
        "SELECT c.company_name, COALESCE(SUM(ms.litres_supplied),0) AS litres, COALESCE(SUM(ms.total_amount),0) AS sales, COUNT(ms.id) AS records FROM milk_supplied ms LEFT JOIN companies c ON c.id = ms.company_id WHERE ms.date_supplied BETWEEN ? AND ?" . $filter["sql"] . " GROUP BY ms.company_id, c.company_name ORDER BY sales DESC, company_name ASC",
        "ss" . $filter["types"],
        array_merge([$startDate, $endDate], $filter["params"])
    );
}

function report_expense_breakdown($conn, $startDate, $endDate, $filters = [])
{
    $filter = report_filter_clause($filters, ["expense_category" => "category"]);

    return db_all(
        $conn,
        "SELECT category, COALESCE(SUM(amount),0) AS amount, COUNT(id) AS records FROM expenses WHERE expense_date BETWEEN ? AND ?" . $filter["sql"] . " GROUP BY category ORDER BY amount DESC, category ASC",
        "ss" . $filter["types"],
        array_merge([$startDate, $endDate], $filter["params"])
    );
}

function render_report_document_header($title, $rangeLabel, $startDate, $endDate)
{
    $preparedBy = $_SESSION["full_name"] ?? "System User";
    global $conn;
    $settings = app_settings($conn ?? null);
    ?>
    <section class="report-cover panel">
        <div>
            <span><?php echo h($settings["app_name"]); ?></span>
            <h2><?php echo h($title); ?></h2>
            <p><?php echo h($rangeLabel . " - " . reporting_period_label($startDate, $endDate)); ?></p>
            <?php if ($settings["phone"] || $settings["email"] || $settings["address"]): ?>
                <p class="report-contact"><?php echo h(implode(" | ", array_filter([$settings["phone"], $settings["email"], $settings["address"]]))); ?></p>
            <?php endif; ?>
        </div>
        <div class="report-meta">
            <div><span>Prepared By</span><strong><?php echo h($preparedBy); ?></strong></div>
            <div><span>Printed On</span><strong><?php echo h(date("d M Y")); ?></strong></div>
        </div>
    </section>
    <?php
}

function render_reporting_filter($range, $startDate, $endDate, $extraFilters = [])
{
    $preservedFilters = [];
    foreach ($extraFilters as $filter) {
        $value = trim($_GET[$filter["name"]] ?? "");
        if ($value !== "") {
            $preservedFilters[$filter["name"]] = $value;
        }
    }

    $quickRangeUrl = function ($quickRange) use ($preservedFilters) {
        return "?" . http_build_query(array_merge(["range" => $quickRange], $preservedFilters));
    };
    ?>
    <form class="filter-form smart-period-form" method="get">
        <div class="quick-ranges" aria-label="Report date shortcuts">
            <a class="<?php echo $range === "today" ? "active" : ""; ?>" href="<?php echo h($quickRangeUrl("today")); ?>">Today</a>
            <a class="<?php echo $range === "yesterday" ? "active" : ""; ?>" href="<?php echo h($quickRangeUrl("yesterday")); ?>">Yesterday</a>
            <a class="<?php echo $range === "period" ? "active" : ""; ?>" href="<?php echo h($quickRangeUrl("period")); ?>">This Period</a>
            <a class="<?php echo $range === "last_period" ? "active" : ""; ?>" href="<?php echo h($quickRangeUrl("last_period")); ?>">Last Period</a>
            <a class="<?php echo $range === "month" ? "active" : ""; ?>" href="<?php echo h($quickRangeUrl("month")); ?>">This Month</a>
            <a class="<?php echo $range === "last_month" ? "active" : ""; ?>" href="<?php echo h($quickRangeUrl("last_month")); ?>">Last Month</a>
        </div>
        <input type="hidden" name="range" value="custom">
        <label><span>Start Date</span><input type="date" name="start_date" value="<?php echo h($startDate); ?>"></label>
        <label><span>End Date</span><input type="date" name="end_date" value="<?php echo h($endDate); ?>"></label>
        <?php foreach ($extraFilters as $filter): ?>
            <label>
                <span><?php echo h($filter["label"]); ?></span>
                <select name="<?php echo h($filter["name"]); ?>">
                    <option value="">All</option>
                    <?php foreach (($filter["options"] ?? []) as $optionValue => $optionLabel): ?>
                        <option value="<?php echo h($optionValue); ?>" <?php echo selected($_GET[$filter["name"]] ?? "", $optionValue); ?>><?php echo h($optionLabel); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        <?php endforeach; ?>
        <button class="btn btn-primary" type="submit">Generate</button>
    </form>
    <?php
}

function render_report_cards($totals)
{
    ?>
    <section class="stats-grid compact">
        <div class="stat-card"><span>Milk Received</span><strong><?php echo money($totals["received_litres"]); ?> L</strong></div>
        <div class="stat-card"><span>Milk Supplied</span><strong><?php echo money($totals["supplied_litres"]); ?> L</strong></div>
        <div class="stat-card <?php echo $totals["variation_litres"] >= 0 ? "positive" : "negative"; ?>"><span>Net Variation</span><strong><?php echo money($totals["variation_litres"]); ?> L</strong></div>
        <div class="stat-card positive"><span>Excess</span><strong><?php echo money($totals["excess_litres"]); ?> L</strong></div>
        <div class="stat-card negative"><span>Shortage</span><strong><?php echo money($totals["shortage_litres"]); ?> L</strong></div>
        <div class="stat-card"><span>Sales</span><strong><?php echo money($totals["sales"]); ?></strong></div>
        <div class="stat-card"><span>Expenses</span><strong><?php echo money($totals["expenses"]); ?></strong></div>
        <div class="stat-card <?php echo $totals["profit"] < 0 ? "negative" : "positive"; ?>"><span>Profit</span><strong><?php echo money($totals["profit"]); ?></strong></div>
    </section>
    <?php
}

function render_centre_breakdown($rows, $totals)
{
    ?>
    <section class="panel report-section">
        <div class="panel-header">
            <h2>Collection Centre Breakdown</h2>
            <span class="panel-note">Milk received and buying cost</span>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Centre</th><th>Litres</th><th>Buying Cost</th><th>Records</th></tr></thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr><td><?php echo h($row["centre_name"]); ?></td><td><?php echo money($row["litres"]); ?> L</td><td><?php echo money($row["cost"]); ?></td><td><?php echo money($row["records"]); ?></td></tr>
                    <?php endforeach; ?>
                    <?php if (!$rows): ?><tr><td colspan="4" class="empty">No received milk for this period.</td></tr><?php endif; ?>
                </tbody>
                <?php if ($rows): ?>
                    <tfoot><tr class="total-row"><td>Totals</td><td><?php echo money($totals["received_litres"]); ?> L</td><td><?php echo money($totals["buying_cost"]); ?></td><td><?php echo money(array_sum(array_column($rows, "records"))); ?></td></tr></tfoot>
                <?php endif; ?>
            </table>
        </div>
    </section>
    <?php
}

function render_company_breakdown($rows, $totals)
{
    ?>
    <section class="panel report-section">
        <div class="panel-header">
            <h2>Company Supply Breakdown</h2>
            <span class="panel-note">Milk supplied and sales</span>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Company</th><th>Litres</th><th>Sales</th><th>Records</th></tr></thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr><td><?php echo h($row["company_name"]); ?></td><td><?php echo money($row["litres"]); ?> L</td><td><?php echo money($row["sales"]); ?></td><td><?php echo money($row["records"]); ?></td></tr>
                    <?php endforeach; ?>
                    <?php if (!$rows): ?><tr><td colspan="4" class="empty">No supplied milk for this period.</td></tr><?php endif; ?>
                </tbody>
                <?php if ($rows): ?>
                    <tfoot><tr class="total-row"><td>Totals</td><td><?php echo money($totals["supplied_litres"]); ?> L</td><td><?php echo money($totals["sales"]); ?></td><td><?php echo money(array_sum(array_column($rows, "records"))); ?></td></tr></tfoot>
                <?php endif; ?>
            </table>
        </div>
    </section>
    <?php
}

function render_expense_breakdown($rows, $totals)
{
    ?>
    <section class="panel report-section">
        <div class="panel-header">
            <h2>Expense Breakdown</h2>
            <span class="panel-note">Grouped by category</span>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Category</th><th>Amount</th><th>Records</th></tr></thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr><td><?php echo h($row["category"]); ?></td><td><?php echo money($row["amount"]); ?></td><td><?php echo money($row["records"]); ?></td></tr>
                    <?php endforeach; ?>
                    <?php if (!$rows): ?><tr><td colspan="3" class="empty">No expenses for this period.</td></tr><?php endif; ?>
                </tbody>
                <?php if ($rows): ?>
                    <tfoot><tr class="total-row"><td>Totals</td><td><?php echo money($totals["expenses"]); ?></td><td><?php echo money(array_sum(array_column($rows, "records"))); ?></td></tr></tfoot>
                <?php endif; ?>
            </table>
        </div>
    </section>
    <?php
}

function render_report_signature()
{
    ?>
    <section class="report-signatures">
        <div><span>Prepared By</span></div>
        <div><span>Checked By</span></div>
        <div><span>Approved By</span></div>
    </section>
    <?php
}
?>
