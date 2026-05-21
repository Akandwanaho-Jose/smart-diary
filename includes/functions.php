<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function h($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function url($path = "")
{
    return BASE_URL . ltrim($path, "/");
}

function redirect_to($path)
{
    header("Location: " . url($path));
    exit;
}

function set_flash($type, $message)
{
    $_SESSION["flash"] = ["type" => $type, "message" => $message];
}

function show_flash()
{
    if (empty($_SESSION["flash"])) {
        return;
    }

    $flash = $_SESSION["flash"];
    unset($_SESSION["flash"]);
    echo '<div class="alert alert-' . h($flash["type"]) . '">' . h($flash["message"]) . '</div>';
}

function selected($left, $right)
{
    return (string)$left === (string)$right ? "selected" : "";
}

function checked($left, $right)
{
    return (string)$left === (string)$right ? "checked" : "";
}

function valid_date_or_today($date)
{
    return preg_match("/^\d{4}-\d{2}-\d{2}$/", (string)$date) ? $date : date("Y-m-d");
}

function dairy_period_bounds($date = null)
{
    $base = valid_date_or_today($date ?? date("Y-m-d"));
    $day = (int)date("d", strtotime($base));
    $monthStart = date("Y-m-01", strtotime($base));
    $monthEnd = date("Y-m-t", strtotime($base));

    if ($day <= 15) {
        return ["start" => $monthStart, "end" => date("Y-m-15", strtotime($base)), "name" => "First Period"];
    }

    return ["start" => date("Y-m-16", strtotime($base)), "end" => $monthEnd, "name" => "Second Period"];
}

function dairy_last_period_bounds($date = null)
{
    $base = valid_date_or_today($date ?? date("Y-m-d"));
    $day = (int)date("d", strtotime($base));

    if ($day <= 15) {
        $previousMonth = date("Y-m-01", strtotime($base . " -1 month"));
        return [
            "start" => date("Y-m-16", strtotime($previousMonth)),
            "end" => date("Y-m-t", strtotime($previousMonth)),
            "name" => "Second Period",
        ];
    }

    return [
        "start" => date("Y-m-01", strtotime($base)),
        "end" => date("Y-m-15", strtotime($base)),
        "name" => "First Period",
    ];
}

function reporting_range($range, $startDate = null, $endDate = null, $baseDate = null)
{
    $today = valid_date_or_today($baseDate ?? date("Y-m-d"));
    $range = in_array($range, ["today", "yesterday", "period", "last_period", "month", "last_month", "custom"], true) ? $range : "period";

    if ($range === "today") {
        return ["range" => $range, "start" => $today, "end" => $today, "label" => "Today"];
    }

    if ($range === "yesterday") {
        $date = date("Y-m-d", strtotime($today . " -1 day"));
        return ["range" => $range, "start" => $date, "end" => $date, "label" => "Yesterday"];
    }

    if ($range === "period") {
        $period = dairy_period_bounds($today);
        return ["range" => $range, "start" => $period["start"], "end" => $period["end"], "label" => "This Period"];
    }

    if ($range === "last_period") {
        $period = dairy_last_period_bounds($today);
        return ["range" => $range, "start" => $period["start"], "end" => $period["end"], "label" => "Last Period"];
    }

    if ($range === "month") {
        return ["range" => $range, "start" => date("Y-m-01", strtotime($today)), "end" => $today, "label" => "This Month"];
    }

    if ($range === "last_month") {
        $previousMonth = date("Y-m-01", strtotime($today . " -1 month"));
        return ["range" => $range, "start" => $previousMonth, "end" => date("Y-m-t", strtotime($previousMonth)), "label" => "Last Month"];
    }

    $start = valid_date_or_today($startDate ?? $today);
    $end = valid_date_or_today($endDate ?? $today);
    if ($start > $end) {
        [$start, $end] = [$end, $start];
    }

    return ["range" => $range, "start" => $start, "end" => $end, "label" => "Custom"];
}

function reporting_period_label($startDate, $endDate)
{
    return $startDate === $endDate ? date("d M Y", strtotime($startDate)) : date("d M Y", strtotime($startDate)) . " to " . date("d M Y", strtotime($endDate));
}

function money($amount)
{
    return number_format((float)$amount, 0);
}

function default_app_settings()
{
    return [
        "company_name" => "Nicoz Dairy",
        "app_name" => "Nicoz Dairy Management System",
        "tagline" => "Milk Supply System",
        "welcome_message" => "Welcome to Nicoz Dairy Management System",
        "phone" => "",
        "email" => "",
        "address" => "",
        "currency" => "UGX",
        "language" => "en",
        "default_buying_price" => "",
        "default_selling_price" => "",
    ];
}

function ensure_app_settings_schema($conn)
{
    static $done = false;
    if ($done) {
        return;
    }

    db_exec(
        $conn,
        "CREATE TABLE IF NOT EXISTS app_settings (
            setting_key VARCHAR(80) PRIMARY KEY,
            setting_value TEXT NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    foreach (default_app_settings() as $key => $value) {
        db_exec(
            $conn,
            "INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES (?, ?)",
            "ss",
            [$key, $value]
        );
    }

    $done = true;
}

function app_settings($conn = null)
{
    static $settings = null;

    if ($settings !== null) {
        return $settings;
    }

    $settings = default_app_settings();
    if ($conn) {
        ensure_app_settings_schema($conn);
        foreach (db_all($conn, "SELECT setting_key, setting_value FROM app_settings") as $row) {
            if (array_key_exists($row["setting_key"], $settings)) {
                $settings[$row["setting_key"]] = (string)$row["setting_value"];
            }
        }
    }

    return $settings;
}

function app_setting($key, $fallback = "", $conn = null)
{
    $settings = app_settings($conn);
    return $settings[$key] ?? $fallback;
}

function translate_text($text, $conn = null)
{
    $language = app_setting("language", "en", $conn);
    if ($language !== "rw") {
        return $text;
    }

    $translations = [
        "Dashboard" => "Ikibaho",
        "Dashboard Report" => "Raporo y'Ikibaho",
        "Project Settings" => "Igenamiterere rya Sisitemu",
        "Receive Milk" => "Kwakira Amata",
        "Received Records" => "Inyandiko z'Amata Yakiriwe",
        "Supply Milk" => "Kohereza Amata",
        "Supply Records" => "Inyandiko z'Amata Yoherejwe",
        "Expenses" => "Ibisohoka",
        "Daily Report" => "Raporo ya Buri Munsi",
        "Period Report" => "Raporo y'Igihe",
        "Monthly Report" => "Raporo y'Ukwezi",
        "Profit Report" => "Raporo y'Inyungu",
        "Milk Variation" => "Itandukaniro ry'Amata",
        "Collection Centres" => "Ibigo Bikusanya Amata",
        "Vehicles" => "Imodoka",
        "Companies" => "Amasosiyete",
        "Users" => "Abakoresha",
        "Logout" => "Sohoka",
        "Username" => "Izina ukoresha",
        "Password" => "Ijambo ry'ibanga",
        "Enter your username" => "Andika izina ukoresha",
        "Enter your password" => "Andika ijambo ry'ibanga",
        "Sign in" => "Injira",
        "Need help?" => "Ukeneye ubufasha?",
        "Today" => "Uyu munsi",
        "Yesterday" => "Ejo hashize",
        "This Period" => "Iki gihe",
        "Last Period" => "Igihe gishize",
        "This Month" => "Uku kwezi",
        "Last Month" => "Ukwezi gushize",
        "From" => "Kuva",
        "To" => "Kugeza",
        "Collection Centre" => "Ikigo gikusanya",
        "Company" => "Sosiyete",
        "Vehicle" => "Imodoka",
        "All" => "Byose",
        "Apply" => "Emeza",
        "Milk Received" => "Amata Yakiriwe",
        "Milk Supplied" => "Amata Yoherejwe",
        "Excess / Shortage" => "Ibirenze / Ibibuze",
        "Active Centres" => "Ibigo Bikora",
        "Sales" => "Ibyagurishijwe",
        "Profit" => "Inyungu",
        "Milk Movement" => "Urugendo rw'Amata",
        "Revenue Mix" => "Ibigize Amafaranga",
        "Top Collection Centres" => "Ibigo bya Mbere",
        "Buyer Performance" => "Imikorere y'Abaguzi",
        "Expense Distribution" => "Uko Ibisohoka Bigabanyije",
        "Operating Health" => "Uko Ubucuruzi Buhagaze",
        "Save Settings" => "Bika Igenamiterere",
        "Back to Dashboard" => "Subira ku Kibaho",
        "Current Display" => "Uko Bigaragara Ubu",
        "Report Contact" => "Aho Raporo Zibarizwa",
        "Language" => "Ururimi",
        "English" => "Icyongereza",
        "Kinyarwanda" => "Ikinyarwanda",
    ];

    return $translations[$text] ?? $text;
}

function t($text, $conn = null)
{
    return translate_text($text, $conn);
}

function save_app_settings($conn, $values)
{
    ensure_app_settings_schema($conn);
    foreach (default_app_settings() as $key => $default) {
        $value = trim($values[$key] ?? $default);
        db_exec(
            $conn,
            "INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)",
            "ss",
            [$key, $value]
        );
    }
}

function is_money_like_field($field)
{
    return preg_match("/(amount|price|total|cost|sales|expenses|profit|litres|capacity)/", $field) === 1;
}

function db_all($conn, $sql, $types = "", $params = [])
{
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        die("Query error: " . mysqli_error($conn));
    }
    if ($types !== "") {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    return mysqli_fetch_all($result, MYSQLI_ASSOC);
}

function db_one($conn, $sql, $types = "", $params = [])
{
    $rows = db_all($conn, $sql, $types, $params);
    return $rows[0] ?? null;
}

function db_exec($conn, $sql, $types = "", $params = [])
{
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        die("Query error: " . mysqli_error($conn));
    }
    if ($types !== "") {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    return mysqli_stmt_execute($stmt);
}

function ensure_collection_center_farmer($conn, $centreId)
{
    $centre = db_one($conn, "SELECT id, name FROM villages WHERE id = ?", "i", [(int)$centreId]);
    if (!$centre) {
        die("Collection centre was not found.");
    }

    $farmer = db_one(
        $conn,
        "SELECT id FROM farmers WHERE village_id = ? AND farmer_name = ? ORDER BY id LIMIT 1",
        "is",
        [(int)$centre["id"], $centre["name"]]
    );
    if ($farmer) {
        return (int)$farmer["id"];
    }

    db_exec(
        $conn,
        "INSERT INTO farmers (village_id, farmer_name) VALUES (?, ?)",
        "is",
        [(int)$centre["id"], $centre["name"]]
    );

    return (int)mysqli_insert_id($conn);
}

function get_options($conn, $sql, $valueField, $labelField)
{
    $rows = db_all($conn, $sql);
    $options = [];
    foreach ($rows as $row) {
        $options[$row[$valueField]] = $row[$labelField];
    }
    return $options;
}

function ensure_expense_categories_schema($conn)
{
    static $done = false;
    if ($done) {
        return;
    }

    db_exec(
        $conn,
        "CREATE TABLE IF NOT EXISTS expense_categories (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(120) NOT NULL UNIQUE,
            description TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    foreach (["Fuel", "Salaries", "Vehicle Repair", "Utilities", "Other"] as $category) {
        db_exec(
            $conn,
            "INSERT IGNORE INTO expense_categories (name) VALUES (?)",
            "s",
            [$category]
        );
    }

    $done = true;
}

function page_start($title)
{
    $pageTitle = $title;
    include __DIR__ . "/header.php";
    include __DIR__ . "/sidebar.php";
    include __DIR__ . "/topbar.php";
    echo '<main class="content">';
    show_flash();
}

function page_end()
{
    echo '</main>';
    include __DIR__ . "/footer.php";
}
?>
