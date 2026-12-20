<?php
/**
 * Plugin Name:       Performant Header Footer Code
 * Description:       Add tracking and verification tags to your site's head, body or footer. Never runs PHP. Every change is logged and can be undone.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Author:            Performant
 * Author URI:        https://performantweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       performant-header-footer-code
 *
 * @package Performant\HeaderFooterCode
 */

// This file must parse on old PHP so the requirement check can run: no PHP 8 syntax here.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERFHFC_VERSION', '0.1.0' );
define( 'PERFHFC_FILE', __FILE__ );
define( 'PERFHFC_DIR', __DIR__ );

require_once __DIR__ . '/src/Requirements.php';

if ( ! Performant\HeaderFooterCode\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	// The message is translated at display time (translations can't load this early), on the Plugins screen only.
	add_action( 'admin_notices', array( 'Performant\\HeaderFooterCode\\Requirements', 'render_notice' ) );
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\HeaderFooterCode\Autoloader::register( __DIR__ . '/src' );

add_action( 'plugins_loaded', array( Performant\HeaderFooterCode\Plugin::class, 'boot' ) );

register_activation_hook( __FILE__, array( 'Performant\\HeaderFooterCode\\Lifecycle', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Performant\\HeaderFooterCode\\Lifecycle', 'deactivate' ) );
