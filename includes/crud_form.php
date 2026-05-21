<?php
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/auth.php";
require_once __DIR__ . "/functions.php";
require_once __DIR__ . "/module_configs.php";

$config = module_config($moduleKey, $conn);
if (!$config) {
    die("Invalid module.");
}

$isEdit = isset($isEdit) && $isEdit;
$id = isset($_GET["id"]) ? (int)$_GET["id"] : 0;
$record = [];

if ($isEdit) {
    $record = db_one($conn, "SELECT * FROM {$config["table"]} WHERE {$config["id"]} = ?", "i", [$id]);
    if (!$record) {
        set_flash("error", "Record was not found.");
        redirect_to($config["view"]);
    }
}

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $data = [];
    foreach ($config["fields"] as $field) {
        $name = $field["name"];
        $value = trim($_POST[$name] ?? "");

        if ($field["type"] === "password" && $isEdit && $value === "") {
            continue;
        }

        if (!empty($field["required"]) && $value === "") {
            if (!($isEdit && !empty($field["edit_optional"]))) {
                $errors[] = $field["label"] . " is required.";
            }
        }

        if (($field["type"] ?? "text") === "number" && $value !== "" && !is_numeric($value)) {
            $errors[] = $field["label"] . " must be a valid number.";
        }

        if (($field["type"] ?? "text") === "number" && is_numeric($value) && (float)$value < 0) {
            $errors[] = $field["label"] . " cannot be negative.";
        }

        if ($field["type"] === "password" && $value !== "") {
            $value = password_hash($value, PASSWORD_DEFAULT);
        }

        if ($value === "" && in_array(($field["type"] ?? ""), ["select", "number"], true)) {
            $value = null;
        } elseif (($field["type"] ?? "") === "number") {
            $value = (float)$value;
        }

        $data[$name] = $value;
    }

    if (isset($config["computed_total"])) {
        [$totalField, $litresField, $priceField] = $config["computed_total"];
        $data[$totalField] = (float)($data[$litresField] ?? 0) * (float)($data[$priceField] ?? 0);
    }

    if (($config["table"] ?? "") === "milk_received" && !empty($data["village_id"]) && !isset($data["farmer_id"])) {
        $data["farmer_id"] = ensure_collection_center_farmer($conn, $data["village_id"]);
    }

    if (!$isEdit && in_array($config["table"], ["milk_received", "milk_supplied", "expenses"], true)) {
        $data["created_by"] = $_SESSION["user_id"] ?? null;
    }

    if (!$errors) {
        if ($isEdit) {
            $sets = [];
            $types = "";
            $params = [];
            foreach ($data as $name => $value) {
                $sets[] = "$name = ?";
                $types .= is_numeric($value) && $value !== null ? "d" : "s";
                $params[] = $value;
            }
            $types .= "i";
            $params[] = $id;
            if (db_exec($conn, "UPDATE {$config["table"]} SET " . implode(", ", $sets) . " WHERE {$config["id"]} = ?", $types, $params)) {
                foreach (($config["sync_updates"] ?? []) as $sync) {
                    $sourceField = $sync["source_field"];
                    $oldValue = $record[$sourceField] ?? "";
                    $newValue = $data[$sourceField] ?? "";
                    if ($oldValue !== "" && $newValue !== "" && (string)$oldValue !== (string)$newValue) {
                        db_exec(
                            $conn,
                            "UPDATE {$sync["table"]} SET {$sync["field"]} = ? WHERE {$sync["field"]} = ?",
                            "ss",
                            [$newValue, $oldValue]
                        );
                    }
                }
                set_flash("success", $config["title"] . " record updated successfully.");
            } else {
                set_flash("error", "Record could not be updated. Please check for duplicate or invalid values.");
            }
        } else {
            $columns = array_keys($data);
            $placeholders = array_fill(0, count($columns), "?");
            $types = "";
            $params = [];
            foreach ($data as $value) {
                $types .= is_numeric($value) && $value !== null ? "d" : "s";
                $params[] = $value;
            }
            if (db_exec($conn, "INSERT INTO {$config["table"]} (" . implode(", ", $columns) . ") VALUES (" . implode(", ", $placeholders) . ")", $types, $params)) {
                set_flash("success", $config["title"] . " record saved successfully.");
            } else {
                set_flash("error", "Record could not be saved. Please check for duplicate or invalid values.");
            }
        }
        redirect_to($config["view"]);
    }
}

page_start(($isEdit ? "Edit " : "Add ") . rtrim($config["title"], "s"));
?>
<section class="panel">
    <div class="panel-header">
        <h2><?php echo h(($isEdit ? "Edit " : "Add ") . rtrim($config["title"], "s")); ?></h2>
        <div class="header-actions">
            <?php foreach (($config["header_actions"] ?? []) as $action): ?>
                <a class="btn <?php echo h($action["class"] ?? "btn-light"); ?>" href="<?php echo url($action["url"]); ?>"><i class="fa-solid <?php echo h($action["icon"] ?? "fa-link"); ?>"></i> <?php echo h($action["label"]); ?></a>
            <?php endforeach; ?>
            <a class="btn btn-light" href="<?php echo url($config["view"]); ?>"><i class="fa-solid fa-arrow-left"></i> Back</a>
        </div>
    </div>

    <?php if ($errors): ?>
        <div class="alert alert-error"><?php echo h(implode(" ", $errors)); ?></div>
    <?php endif; ?>

    <form method="post" class="form-grid">
        <?php foreach ($config["fields"] as $field): ?>
            <?php
                $name = $field["name"];
                $type = $field["type"] ?? "text";
                $value = $_POST[$name] ?? ($record[$name] ?? "");
                if (!$isEdit && $_SERVER["REQUEST_METHOD"] !== "POST" && $value === "" && !empty($field["default_setting"])) {
                    $value = app_setting($field["default_setting"], "", $conn);
                }
                if ($type === "password") {
                    $value = "";
                }
            ?>
            <label class="form-field <?php echo $type === "textarea" ? "span-2" : ""; ?>">
                <span><?php echo h($field["label"]); ?><?php echo !empty($field["required"]) ? " *" : ""; ?></span>
                <?php if ($type === "select"): ?>
                    <select name="<?php echo h($name); ?>" <?php echo !empty($field["required"]) ? "required" : ""; ?>>
                        <option value="">Choose...</option>
                        <?php foreach (($field["options"] ?? []) as $optionValue => $optionLabel): ?>
                            <option value="<?php echo h($optionValue); ?>" <?php echo selected($value, $optionValue); ?>><?php echo h($optionLabel); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (!empty($field["helper_link"])): ?>
                        <a class="field-helper-link" href="<?php echo url($field["helper_link"]["url"]); ?>"><i class="fa-solid fa-plus"></i> <?php echo h($field["helper_link"]["label"]); ?></a>
                    <?php endif; ?>
                <?php elseif ($type === "textarea"): ?>
                    <textarea name="<?php echo h($name); ?>" rows="4" <?php echo !empty($field["required"]) ? "required" : ""; ?>><?php echo h($value); ?></textarea>
                <?php else: ?>
                    <input type="<?php echo h($type); ?>" name="<?php echo h($name); ?>" value="<?php echo h($value); ?>" step="<?php echo h($field["step"] ?? ""); ?>" <?php echo !empty($field["required"]) && !($isEdit && !empty($field["edit_optional"])) ? "required" : ""; ?>>
                <?php endif; ?>
            </label>
        <?php endforeach; ?>

        <div class="form-actions span-2">
            <button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk"></i> Save</button>
            <a class="btn btn-light" href="<?php echo url($config["view"]); ?>">Cancel</a>
        </div>
    </form>
</section>
<?php page_end(); ?>
