<header class="topbar">
    <button type="button" class="menu-toggle" aria-label="Open menu">
        <i class="fa-solid fa-bars"></i>
    </button>
    <div>
        <h1><?php echo isset($pageTitle) ? h(t($pageTitle, $conn ?? null)) : h(t("Dashboard", $conn ?? null)); ?></h1>
        <p><?php echo h(app_setting("welcome_message", "Welcome to Nicoz Dairy Management System", $conn ?? null)); ?></p>
    </div>

    <div class="topbar-right">
        <div class="date-box">
            <i class="fa-solid fa-calendar-days"></i>
            <span><?php echo date("l, d M Y"); ?></span>
        </div>

        <div class="user-box">
            <i class="fa-solid fa-user-circle"></i>
            <span><?php echo h($_SESSION["full_name"] ?? "Admin"); ?></span>
        </div>
    </div>
</header>
