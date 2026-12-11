<?php
/**
 * Plugin Name: Tomorrow Forms
 * Description: Front-end forms built from Advanced Custom Fields field groups, with entries, notifications and integrations.
 * Version: 0.17.1
 * Author: Tomorrow Studio
 * Author URI: https://tomorrowstudio.co.nz
 * Requires PHP: 8.4
 * License: GPL-2.0-or-later
 * Text Domain: tomorrow-forms
 */

use Tomorrow\Forms\Forms;
use Tomorrow\Forms\Retention\Retention;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/src/Autoloader.php';

Tomorrow\Forms\Autoloader::register();

add_action( 'plugins_loaded', [ Forms::class, 'init' ] );

register_deactivation_hook( __FILE__, [ Retention::class, 'unschedule' ] );
