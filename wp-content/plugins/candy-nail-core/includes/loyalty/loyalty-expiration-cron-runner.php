<?php
/**
 * Hostinger server-cron entry point for Candy Nail Loyalty expiration.
 * Place this file in the candy-nail-core plugin root.
 */

if (PHP_SAPI !== 'cli') {
    exit("CLI only.\\n");
}

$wp_load = dirname(__FILE__, 6) . '/wp-load.php';

if (!file_exists($wp_load)) {
    fwrite(STDERR, "Could not find wp-load.php at: {$wp_load}\\n");
    exit(1);
}

require_once $wp_load;

if (!class_exists('CN_Loyalty_Expiration')) {
    fwrite(STDERR, "CN_Loyalty_Expiration class not loaded. Check plugin activation/includes.\\n");
    exit(1);
}

$result = CN_Loyalty_Expiration::run();

if ($result !== true) {
    fwrite(STDERR, "Loyalty expiration did not complete successfully. Check PHP/WP logs.\\n");
    exit(1);
}

echo "Candy Nail Loyalty expiration completed or already processed.\\n";
exit(0);
