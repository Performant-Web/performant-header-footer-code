<?php
/**
 * Test-only fixture for tests/e2e/permissions.spec.ts (SPEC §12, F4). tests/ never ships (.distignore).
 *
 * The spec copies this file into the tests site's wp-content/mu-plugins and removes it in afterAll,
 * with its option. The option `perfhfc_e2e_permissions` picks one switch:
 *
 * - `read`: the perfhfc_capability filter returns `read`, so a subscriber may view the screen;
 * - `constant`: DISALLOW_UNFILTERED_HTML is defined as true, so nobody may add or change code.
 *
 * Any other value, or none, changes nothing.
 *
 * @package Performant\HeaderFooterCode
 */

$perfhfc_e2e_switch = get_option( 'perfhfc_e2e_permissions', '' );

if ( 'read' === $perfhfc_e2e_switch ) {
	add_filter(
		'perfhfc_capability',
		static function () {
			return 'read';
		}
	);
} elseif ( 'constant' === $perfhfc_e2e_switch && ! defined( 'DISALLOW_UNFILTERED_HTML' ) ) {
	define( 'DISALLOW_UNFILTERED_HTML', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own constant, on purpose.
}

unset( $perfhfc_e2e_switch );
