<?php
/**
 * Plugin Name: Tomorrow Forms
 * Description: Front-end forms built from Advanced Custom Fields field groups, with entries, notifications and integrations.
 * Version: 0.10.0
 * Author: Tomorrow Studio
 * Author URI: https://tomorrowstudio.co.nz
 * Requires PHP: 8.4
 * License: GPL-2.0-or-later
 * Text Domain: tomorrow-forms
 */

use Tomorrow\Forms\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/src/Autoloader.php';

Tomorrow\Forms\Autoloader::register();

add_action( 'plugins_loaded', [ Forms::class, 'init' ] );
