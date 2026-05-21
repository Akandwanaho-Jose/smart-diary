<?php
require_once __DIR__ . "/config/db.php";
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/includes/functions.php";

ensure_app_settings_schema($conn);

$fields = [
    "company_name" => ["label" => "Company Name", "type" => "text", "required" => true, "span" => false],
    "app_name" => ["label" => "System Name", "type" => "text", "required" => true, "span" => false],
    "tagline" => ["label" => "Sidebar Tagline", "type" => "text", "required" => false, "span" => false],
    "welcome_message" => ["label" => "Welcome Message", "type" => "text", "required" => false, "span" => false],
    "phone" => ["label" => "Phone", "type" => "text", "required" => false, "span" => false],
    "email" => ["label" => "Email", "type" => "email", "required" => false, "span" => false],
    "address" => ["label" => "Address", "type" => "textarea", "required" => false, "span" => true],
    "currency" => ["label" => "Currency", "type" => "text", "required" => false, "span" => false],
    "language" => ["label" => "Language", "type" => "select", "required" => true, "span" => false, "options" => ["en" => "English", "rw" => "Kinyarwanda"]],
    "default_buying_price" => ["label" => "Default Buying Price Per Litre", "type" => "number", "required" => false, "span" => false],
    "default_selling_price" => ["label" => "Default Selling Price Per Litre", "type" => "number", "required" => false, "span" => false],
];

$settings = app_settings($conn);
$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $posted = [];
    foreach ($fields as $key => $field) {
        $value = trim($_POST[$key] ?? "");
        if (!empty($field["required"]) && $value === "") {
            $errors[] = $field["label"] . " is required.";
        }
        if (($field["type"] ?? "") === "email" && $value !== "" && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            $errors[] = $field["label"] . " must be a valid email address.";
        }
        if (($field["type"] ?? "") === "number" && $value !== "" && (!is_numeric($value) || (float)$value < 0)) {
            $errors[] = $field["label"] . " must be a valid positive number.";
        }
        $posted[$key] = $value;
    }

    if (!$errors) {
        save_app_settings($conn, $posted);
        set_flash("success", "Project settings updated successfully.");
        redirect_to("settings.php");
    }

    $settings = array_merge($settings, $posted);
}

page_start("Project Settings");
?>
<section class="panel">
    <div class="panel-header">
        <div>
            <h2><?php echo h(t("Project Settings", $conn)); ?></h2>
            <p class="panel-note">Update the details shown across the system, login screen, and reports.</p>
        </div>
    </div>

    <?php if ($errors): ?>
        <div class="alert alert-error"><?php echo h(implode(" ", $errors)); ?></div>
    <?php endif; ?>

    <form method="post" class="form-grid">
        <?php foreach ($fields as $key => $field): ?>
            <label class="form-field <?php echo !empty($field["span"]) ? "span-2" : ""; ?>">
                <span><?php echo h(t($field["label"], $conn)); ?><?php echo !empty($field["required"]) ? " *" : ""; ?></span>
                <?php if ($field["type"] === "textarea"): ?>
                    <textarea name="<?php echo h($key); ?>" rows="4"><?php echo h($settings[$key] ?? ""); ?></textarea>
                <?php elseif ($field["type"] === "select"): ?>
                    <select name="<?php echo h($key); ?>" <?php echo !empty($field["required"]) ? "required" : ""; ?>>
                        <?php foreach (($field["options"] ?? []) as $optionValue => $optionLabel): ?>
                            <option value="<?php echo h($optionValue); ?>" <?php echo selected($settings[$key] ?? "", $optionValue); ?>><?php echo h(t($optionLabel, $conn)); ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php else: ?>
                    <input type="<?php echo h($field["type"]); ?>" name="<?php echo h($key); ?>" value="<?php echo h($settings[$key] ?? ""); ?>" <?php echo $field["type"] === "number" ? 'step="1"' : ""; ?> <?php echo !empty($field["required"]) ? "required" : ""; ?>>
                <?php endif; ?>
            </label>
        <?php endforeach; ?>

        <div class="settings-preview span-2">
            <div>
                <span><?php echo h(t("Current Display", $conn)); ?></span>
                <strong><?php echo h($settings["company_name"]); ?></strong>
                <p><?php echo h($settings["app_name"]); ?></p>
            </div>
            <div>
                <span><?php echo h(t("Report Contact", $conn)); ?></span>
                <strong><?php echo h($settings["phone"] ?: "No phone set"); ?></strong>
                <p><?php echo h(implode(" | ", array_filter([$settings["email"], $settings["address"]])) ?: "No email or address set"); ?></p>
            </div>
        </div>

        <div class="form-actions span-2">
            <button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk"></i> <?php echo h(t("Save Settings", $conn)); ?></button>
            <a class="btn btn-light" href="<?php echo url("dashboard.php"); ?>"><?php echo h(t("Back to Dashboard", $conn)); ?></a>
        </div>
    </form>
</section>
<?php page_end(); ?>
