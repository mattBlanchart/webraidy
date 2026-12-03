<?php
/**
 * Uninstall script for rAidy plugin.
 */

defined('ABSPATH') || exit();
defined('WP_UNINSTALL_PLUGIN') || exit();

// Include install functions
require_once __DIR__ . '/install.php';

// Run uninstall
raidy_uninstall();