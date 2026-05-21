<aside class="sidebar">
    <div class="sidebar-brand">
        <i class="fa-solid fa-cow"></i>
        <div>
            <h2><?php echo h(app_setting("company_name", "Nicoz Dairy", $conn ?? null)); ?></h2>
            <p><?php echo h(app_setting("tagline", "Milk Supply System", $conn ?? null)); ?></p>
        </div>
    </div>

    <nav class="sidebar-menu">
        <a href="/nicoz-dairy-system/dashboard.php">
            <i class="fa-solid fa-chart-line"></i>
            <span><?php echo h(t("Dashboard", $conn ?? null)); ?></span>
        </a>

        <a href="/nicoz-dairy-system/milk_received/add_received.php">
            <i class="fa-solid fa-truck-loading"></i>
            <span><?php echo h(t("Receive Milk", $conn ?? null)); ?></span>
        </a>

        <a href="/nicoz-dairy-system/milk_received/view_received.php">
            <i class="fa-solid fa-list"></i>
            <span><?php echo h(t("Received Records", $conn ?? null)); ?></span>
        </a>

        <a href="/nicoz-dairy-system/milk_supplied/add_supplied.php">
            <i class="fa-solid fa-truck-fast"></i>
            <span><?php echo h(t("Supply Milk", $conn ?? null)); ?></span>
        </a>

        <a href="/nicoz-dairy-system/milk_supplied/view_supplied.php">
            <i class="fa-solid fa-receipt"></i>
            <span><?php echo h(t("Supply Records", $conn ?? null)); ?></span>
        </a>

        <a href="/nicoz-dairy-system/expenses/add_expense.php">
            <i class="fa-solid fa-money-bill-wave"></i>
            <span><?php echo h(t("Expenses", $conn ?? null)); ?></span>
        </a>

        <a href="/nicoz-dairy-system/reports/daily_report.php">
            <i class="fa-solid fa-file-lines"></i>
            <span><?php echo h(t("Daily Report", $conn ?? null)); ?></span>
        </a>

        <a href="/nicoz-dairy-system/reports/weekly_report.php">
            <i class="fa-solid fa-calendar-week"></i>
            <span><?php echo h(t("Period Report", $conn ?? null)); ?></span>
        </a>

        <a href="/nicoz-dairy-system/reports/monthly_report.php">
            <i class="fa-solid fa-calendar-days"></i>
            <span><?php echo h(t("Monthly Report", $conn ?? null)); ?></span>
        </a>

        <a href="/nicoz-dairy-system/reports/profit_report.php">
            <i class="fa-solid fa-chart-pie"></i>
            <span><?php echo h(t("Profit Report", $conn ?? null)); ?></span>
        </a>

        <a href="/nicoz-dairy-system/reports/milk_variation_report.php">
            <i class="fa-solid fa-chart-simple"></i>
            <span><?php echo h(t("Milk Variation", $conn ?? null)); ?></span>
        </a>

        <a href="/nicoz-dairy-system/collection_centres/view_centres.php">
            <i class="fa-solid fa-map-location-dot"></i>
            <span><?php echo h(t("Collection Centres", $conn ?? null)); ?></span>
        </a>

        <a href="/nicoz-dairy-system/vehicles/view_vehicles.php">
            <i class="fa-solid fa-truck"></i>
            <span><?php echo h(t("Vehicles", $conn ?? null)); ?></span>
        </a>

        <a href="/nicoz-dairy-system/companies/view_companies.php">
            <i class="fa-solid fa-building"></i>
            <span><?php echo h(t("Companies", $conn ?? null)); ?></span>
        </a>

        <a href="/nicoz-dairy-system/users/view_users.php">
            <i class="fa-solid fa-user-gear"></i>
            <span><?php echo h(t("Users", $conn ?? null)); ?></span>
        </a>

        <a href="/nicoz-dairy-system/settings.php">
            <i class="fa-solid fa-sliders"></i>
            <span><?php echo h(t("Project Settings", $conn ?? null)); ?></span>
        </a>

        <a href="/nicoz-dairy-system/logout.php" class="logout-link">
            <i class="fa-solid fa-right-from-bracket"></i>
            <span><?php echo h(t("Logout", $conn ?? null)); ?></span>
        </a>
    </nav>
</aside>
