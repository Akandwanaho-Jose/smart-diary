<?php
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/auth.php";
require_once __DIR__ . "/functions.php";
require_once __DIR__ . "/module_configs.php";

$config = module_config($moduleKey, $conn);
if (!$config) {
    die("Invalid module.");
}

$sql = $config["list_sql"];
$types = "";
$params = [];

foreach (($config["filters"] ?? []) as $filter) {
    $value = trim($_GET[$filter["name"]] ?? "");
    if ($value !== "") {
        $sql .= $filter["sql"];
        $types .= $filter["bind"];
        $params[] = $filter["bind"] === "i" ? (int)$value : $value;
    }
}

if (!empty($config["search"]) && trim($_GET["q"] ?? "") !== "") {
    $q = "%" . trim($_GET["q"]) . "%";
    $sql .= $config["search"]["sql"];
    $count = substr_count($config["search"]["sql"], "?");
    $types .= str_repeat("s", $count);
    for ($i = 0; $i < $count; $i++) {
        $params[] = $q;
    }
}

$sql .= " ORDER BY id DESC";
$rows = db_all($conn, $sql, $types, $params);
$totals = [];
foreach (($config["totals"] ?? []) as $field => $suffix) {
    $totals[$field] = 0;
    foreach ($rows as $row) {
        $totals[$field] += (float)($row[$field] ?? 0);
    }
}

page_start($config["title"]);
?>
<section class="panel">
    <div class="panel-header">
        <h2><?php echo h($config["title"]); ?></h2>
        <div class="header-actions">
            <?php foreach (($config["header_actions"] ?? []) as $action): ?>
                <a class="btn <?php echo h($action["class"] ?? "btn-light"); ?>" href="<?php echo url($action["url"]); ?>"><i class="fa-solid <?php echo h($action["icon"] ?? "fa-link"); ?>"></i> <?php echo h($action["label"]); ?></a>
            <?php endforeach; ?>
            <a class="btn btn-primary" href="<?php echo url($config["add"]); ?>"><i class="fa-solid fa-plus"></i> Add New</a>
        </div>
    </div>

    <?php if (!empty($config["filters"]) || !empty($config["search"])): ?>
        <form method="get" class="filter-form">
            <?php foreach (($config["filters"] ?? []) as $filter): ?>
                <label>
                    <span><?php echo h($filter["label"]); ?></span>
                    <?php if (($filter["type"] ?? "") === "select"): ?>
                        <select name="<?php echo h($filter["name"]); ?>">
                            <option value="">All</option>
                            <?php foreach (($filter["options"] ?? []) as $optionValue => $optionLabel): ?>
                                <option value="<?php echo h($optionValue); ?>" <?php echo selected($_GET[$filter["name"]] ?? "", $optionValue); ?>><?php echo h($optionLabel); ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php else: ?>
                        <input type="<?php echo h($filter["type"] ?? "text"); ?>" name="<?php echo h($filter["name"]); ?>" value="<?php echo h($_GET[$filter["name"]] ?? ""); ?>">
                    <?php endif; ?>
                </label>
            <?php endforeach; ?>

            <?php if (!empty($config["search"])): ?>
                <label>
                    <span>Search</span>
                    <input type="search" name="q" placeholder="<?php echo h($config["search"]["placeholder"]); ?>" value="<?php echo h($_GET["q"] ?? ""); ?>">
                </label>
            <?php endif; ?>
            <button class="btn btn-light" type="submit"><i class="fa-solid fa-filter"></i> Filter</button>
            <a class="btn btn-ghost" href="<?php echo url($config["view"]); ?>">Reset</a>
        </form>
    <?php endif; ?>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <?php foreach ($config["columns"] as $label): ?>
                        <th><?php echo h($label); ?></th>
                    <?php endforeach; ?>
                    <th class="actions-col">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$rows): ?>
                    <tr><td colspan="<?php echo count($config["columns"]) + 1; ?>" class="empty">No records found.</td></tr>
                <?php endif; ?>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <?php foreach ($config["columns"] as $field => $label): ?>
                            <td><?php echo h(is_money_like_field($field) ? money($row[$field] ?? 0) : ($row[$field] ?? "")); ?></td>
                        <?php endforeach; ?>
                        <td class="actions">
                            <a class="icon-btn" title="Edit" href="<?php echo url($config["edit"] . "?id=" . (int)$row["id"]); ?>"><i class="fa-solid fa-pen"></i></a>
                            <a class="icon-btn danger delete-link" title="Delete" href="<?php echo url($config["delete"] . "?id=" . (int)$row["id"]); ?>"><i class="fa-solid fa-trash"></i></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <?php if ($rows && !empty($totals)): ?>
                <tfoot>
                    <tr class="total-row">
                        <?php $isFirstColumn = true; ?>
                        <?php foreach ($config["columns"] as $field => $label): ?>
                            <?php if (array_key_exists($field, $totals)): ?>
                                <td><?php echo h(money($totals[$field]) . ($config["totals"][$field] ?? "")); ?></td>
                            <?php elseif ($isFirstColumn): ?>
                                <td>Totals</td>
                            <?php else: ?>
                                <td></td>
                            <?php endif; ?>
                            <?php $isFirstColumn = false; ?>
                        <?php endforeach; ?>
                        <td></td>
                    </tr>
                </tfoot>
            <?php endif; ?>
        </table>
    </div>
</section>
<?php page_end(); ?>
