<?php
/**
 * Header Layout
 */
include_once __DIR__ . '/auth.php';

// Check if page title exists
if (!isset($pageTitle)) {
    $pageTitle = 'SmartAttend';
}

$baseUrl = get_base_url();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle); ?></title>
    
    <!-- PWA Config -->
    <link rel="manifest" href="<?php echo $baseUrl; ?>/manifest.json">
    <meta name="theme-color" content="#1e3a8a">
    <link rel="apple-touch-icon" href="<?php echo $baseUrl; ?>/assets/images/icons/icon-192x192.png">

    <!-- Local Stylesheets -->
    <link rel="stylesheet" href="<?php echo $baseUrl; ?>/assets/css/bootstrap.min.css">
    <link rel="stylesheet" href="<?php echo $baseUrl; ?>/assets/css/bootstrap-icons.css">
    <link rel="stylesheet" href="<?php echo $baseUrl; ?>/assets/css/style.css">
</head>
<body>

<?php
// Show Navbar if logged in
if (is_logged_in() && basename($_SERVER['PHP_SELF']) !== 'install.php') {
    include_once __DIR__ . '/nav.php';
}
?>

<div class="main-wrapper container">
    <div class="row">
        <div class="col-12">
            <!-- Flash Messages -->
            <?php display_flash_messages(); ?>
        </div>
    </div>
