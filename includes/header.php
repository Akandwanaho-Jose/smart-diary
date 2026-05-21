<?php if (session_status() === PHP_SESSION_NONE) { session_start(); } ?>
<?php $appName = app_setting("app_name", APP_NAME, $conn ?? null); ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?php echo isset($pageTitle) ? h(t($pageTitle, $conn ?? null)) . " | " : ""; ?><?php echo h($appName); ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="/nicoz-dairy-system/assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>
<body>
<div class="app-container">
