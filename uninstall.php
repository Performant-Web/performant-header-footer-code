<?php
/**
 * Uninstall. Lifecycle::uninstall() removes the tables and options; a component that stores more data adds its cleanup there (SPEC §14).
 *
 * @package Performant\HeaderFooterCode
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\HeaderFooterCode\Autoloader::register( __DIR__ . '/src' );

Performant\HeaderFooterCode\Lifecycle::uninstall();
