<?php
require_once __DIR__ . "/config/db.php";
require_once __DIR__ . "/includes/functions.php";

$settings = app_settings($conn);

if (!empty($_SESSION["user_id"])) {
    redirect_to("dashboard.php");
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $username = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($username === "" || $password === "") {
        $error = "Please enter both username and password.";
    } else {
        $user = db_one($conn, "SELECT * FROM users WHERE username = ? AND status = 'Active' LIMIT 1", "s", [$username]);
        if ($user && password_verify($password, $user["password"])) {
            session_regenerate_id(true);
            $_SESSION["user_id"] = $user["id"];
            $_SESSION["full_name"] = $user["full_name"];
            $_SESSION["role"] = $user["role"];
            redirect_to("dashboard.php");
        }
        $error = "Invalid username or password.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | <?php echo h($settings["app_name"]); ?></title>
    <link rel="stylesheet" href="/nicoz-dairy-system/assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>
<body class="login-page">
    <main class="login-shell">
        <section class="login-card" aria-label="Login form">
        <div class="login-brand">
            <div class="login-logo" aria-hidden="true">
                <span class="logo-badge"><i class="fa-solid fa-cow"></i></span>
                <span class="logo-drop"><i class="fa-solid fa-droplet"></i></span>
            </div>
            <h1><?php echo h($settings["company_name"]); ?></h1>
            <p><?php echo h($settings["tagline"]); ?></p>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo h($error); ?></div>
        <?php endif; ?>

        <form method="post" class="login-form">
            <label>
                <span><?php echo h(t("Username", $conn)); ?></span>
                <input type="text" name="username" placeholder="<?php echo h(t("Enter your username", $conn)); ?>" required autofocus>
            </label>
            <label>
                <span><?php echo h(t("Password", $conn)); ?></span>
                <input type="password" name="password" placeholder="<?php echo h(t("Enter your password", $conn)); ?>" required>
            </label>
            <button class="btn btn-primary full" type="submit"><?php echo h(t("Sign in", $conn)); ?></button>
        </form>
        </section>

        <footer class="login-footer">
            <span>&copy; <?php echo date("Y"); ?> <?php echo h($settings["company_name"]); ?></span>
            <?php if (!empty($settings["phone"])): ?>
                <span><?php echo h(t("Need help?", $conn)); ?> <a href="tel:<?php echo h($settings["phone"]); ?>"><?php echo h($settings["phone"]); ?></a></span>
            <?php endif; ?>
        </footer>
    </main>
</body>
</html>
