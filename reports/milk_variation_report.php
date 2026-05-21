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

$receivedFilter = report_filter_clause($filters, ["village_id" => "village_id", "vehicle_id" => "vehicle_id"]);
$suppliedFilter = report_filter_clause($filters, ["company_id" => "company_id", "vehicle_id" => "vehicle_id"]);
$receivedRows = db_all(
    $conn,
    "SELECT date_received AS report_date, SUM(litres_received) AS received FROM milk_received WHERE date_received BETWEEN ? AND ?" . $receivedFilter["sql"] . " GROUP BY date_received",
    "ss" . $receivedFilter["types"],
    array_merge([$start, $end], $receivedFilter["params"])
);
$suppliedRows = db_all(
    $conn,
    "SELECT date_supplied AS report_date, SUM(litres_supplied) AS supplied FROM milk_supplied WHERE date_supplied BETWEEN ? AND ?" . $suppliedFilter["sql"] . " GROUP BY date_supplied",
    "ss" . $suppliedFilter["types"],
    array_merge([$start, $end], $suppliedFilter["params"])
);

$rowsByDate = [];
foreach ($receivedRows as $row) {
    $rowsByDate[$row["report_date"]]["received"] = (float)$row["received"];
    $rowsByDate[$row["report_date"]]["supplied"] = $rowsByDate[$row["report_date"]]["supplied"] ?? 0;
}
foreach ($suppliedRows as $row) {
    $rowsByDate[$row["report_date"]]["received"] = $rowsByDate[$row["report_date"]]["received"] ?? 0;
    $rowsByDate[$row["report_date"]]["supplied"] = (float)$row["supplied"];
}
ksort($rowsByDate);

$rows = [];
$totalReceived = 0;
$totalSupplied = 0;
$totalVariation = 0;
$totalExcess = 0;
$totalShortage = 0;
foreach ($rowsByDate as $date => $values) {
    $variation = $values["supplied"] - $values["received"];
    $excess = max($variation, 0);
    $shortage = max($variation * -1, 0);
    $rows[] = [
        "report_date" => $date,
        "received" => $values["received"],
        "supplied" => $values["supplied"],
        "variation" => $variation,
        "excess" => $excess,
        "shortage" => $shortage,
    ];
    $totalReceived += $values["received"];
    $totalSupplied += $values["supplied"];
    $totalVariation += $variation;
    $totalExcess += $excess;
    $totalShortage += $shortage;
}

page_start("Milk Variation Report");
?>
<section class="panel">
    <div class="panel-header"><h2>Milk Variation Report</h2><button class="btn btn-light print-btn"><i class="fa-solid fa-print"></i> Print</button></div>
    <p class="panel-note"><?php echo h($rangeData["label"] . " - " . reporting_period_label($start, $end)); ?></p>
    <?php render_reporting_filter($range, $start, $end, $extraFilters); ?>
</section>

<section class="stats-grid compact">
    <div class="stat-card"><span>Received</span><strong><?php echo money($totalReceived); ?> L</strong></div>
    <div class="stat-card"><span>Supplied</span><strong><?php echo money($totalSupplied); ?> L</strong></div>
    <div class="stat-card <?php echo $totalVariation >= 0 ? "positive" : "negative"; ?>"><span>Net Variation</span><strong><?php echo money($totalVariation); ?> L</strong></div>
    <div class="stat-card positive"><span>Excess</span><strong><?php echo money($totalExcess); ?> L</strong></div>
    <div class="stat-card negative"><span>Shortage</span><strong><?php echo money($totalShortage); ?> L</strong></div>
</section>

<section class="panel report-section">
    <div class="panel-header">
        <h2>Daily Excess / Shortage</h2>
        <span class="panel-note">Supplied litres compared with received litres</span>
    </div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Date</th><th>Received (L)</th><th>Supplied (L)</th><th>Excess (L)</th><th>Shortage (L)</th><th>Net Variation (L)</th></tr></thead>
            <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><?php echo h($row["report_date"]); ?></td>
                        <td><?php echo money($row["received"]); ?></td>
                        <td><?php echo money($row["supplied"]); ?></td>
                        <td><?php echo money($row["excess"]); ?></td>
                        <td><?php echo money($row["shortage"]); ?></td>
                        <td><?php echo money($row["variation"]); ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$rows): ?><tr><td colspan="6" class="empty">No records found.</td></tr><?php endif; ?>
            </tbody>
            <?php if ($rows): ?>
                <tfoot><tr class="total-row"><td>Totals</td><td><?php echo money($totalReceived); ?></td><td><?php echo money($totalSupplied); ?></td><td><?php echo money($totalExcess); ?></td><td><?php echo money($totalShortage); ?></td><td><?php echo money($totalVariation); ?></td></tr></tfoot>
            <?php endif; ?>
        </table>
    </div>
</section>
<?php page_end(); ?>
