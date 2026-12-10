<?php
/**
 * Plugin Name:       PaySuite for GiveWP
 * Plugin URI:        https://paysuite.tech
 * Description:       Aceite doações via PaySuite (M-Pesa, e-Mola, Mkesh, cartão) no GiveWP.
 * Version:           0.0.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  give
 * Author:            PaySuite
 * Author URI:        https://paysuite.tech
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       paysuite-givewp
 */

defined( 'ABSPATH' ) || exit;

define( 'PAYSUITE_GIVEWP_DIR', plugin_dir_path( __FILE__ ) );

require_once PAYSUITE_GIVEWP_DIR . 'includes/class-paysuite-settings.php';
require_once PAYSUITE_GIVEWP_DIR . 'includes/class-paysuite-webhook.php';

PaySuite_GiveWP_Settings::init();
PaySuite_GiveWP_Webhook::init();

// Links junto ao nome do plugin (lado esquerdo, ao lado de Desativar).
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( array $links ): array {
	$settings_url = admin_url( 'edit.php?post_type=give_forms&page=give-settings&tab=gateways&section=paysuite' );

	array_unshift(
		$links,
		'<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Configurar', 'paysuite-givewp' ) . '</a>'
	);

	return $links;
} );

// Links junto à descrição (Versão | Autor | Visitar site | ...).
add_filter( 'plugin_row_meta', function ( array $links, string $file ): array {
	if ( plugin_basename( __FILE__ ) !== $file ) {
		return $links;
	}

	$links[] = '<a href="https://github.com/LazaroMagaia/paysuite-givewp" target="_blank" rel="noopener">' . esc_html__( 'Documentação', 'paysuite-givewp' ) . '</a>';

	return $links;
}, 10, 2 );

add_action( 'givewp_register_payment_gateway', function ( $registrar ) {
	require_once PAYSUITE_GIVEWP_DIR . 'includes/class-paysuite-gateway.php';
	$registrar->registerGateway( PaySuite_GiveWP_Gateway::class );
} );