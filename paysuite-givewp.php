<?php
/**
 * Plugin Name:       PaySuite for GiveWP
 * Plugin URI:        https://github.com/LazaroMagaia/paysuite-givewp
 * Description:       Aceite doações no GiveWP através do PaySuite (M-Pesa, e-Mola, Mkesh, cartão e referência).
 * Version:           1.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  give
 * Author:            PaySuite
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       paysuite-givewp
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'PAYSUITE_GIVEWP_VERSION', '1.1.0' );
define( 'PAYSUITE_GIVEWP_FILE', __FILE__ );
define( 'PAYSUITE_GIVEWP_DIR', plugin_dir_path( __FILE__ ) );

require_once PAYSUITE_GIVEWP_DIR . 'includes/class-paysuite-settings.php';
require_once PAYSUITE_GIVEWP_DIR . 'includes/class-paysuite-webhook.php';

/**
 * Arranque: só funciona se o GiveWP estiver ativo.
 */
add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'Give' ) ) {
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-error"><p>'
						. esc_html__( 'PaySuite for GiveWP precisa do GiveWP instalado e ativo.', 'paysuite-givewp' )
						. '</p></div>';
				}
			);
			return;
		}

		PaySuite_GiveWP_Settings::init();
		PaySuite_GiveWP_Webhook::init();
	},
	20
);

/**
 * Regista o gateway no GiveWP (carrega a classe só quando o GiveWP já existe).
 */
add_action(
	'givewp_register_payment_gateway',
	function ( $registrar ) {
		require_once PAYSUITE_GIVEWP_DIR . 'includes/class-paysuite-gateway.php';
		$registrar->registerGateway( PaySuite_GiveWP_Gateway::class );
	}
);

/**
 * Link "Definições" na lista de plugins.
 */
add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( array $links ): array {
		$url = admin_url( 'edit.php?post_type=give_forms&page=give-settings&tab=gateways&section=paysuite' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Definições', 'paysuite-givewp' ) . '</a>' );
		return $links;
	}
);
