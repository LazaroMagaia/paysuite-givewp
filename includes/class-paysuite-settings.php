<?php
defined( 'ABSPATH' ) || exit;

class PaySuite_GiveWP_Settings {

	const SECTION = 'paysuite';

	public static function init(): void {
		add_filter( 'give_get_sections_gateways', array( __CLASS__, 'add_section' ) );
		add_filter( 'give_get_settings_gateways', array( __CLASS__, 'add_fields' ) );
	}

	public static function add_section( array $sections ): array {
		$sections[ self::SECTION ] = 'PaySuite';
		return $sections;
	}

	public static function add_fields( array $settings ): array {
		if ( give_get_current_setting_section() !== self::SECTION ) {
			return $settings;
		}

		return array(
			array(
				'id'   => 'give_title_gateway_paysuite',
				'type' => 'title',
			),
			array(
				'id'   => 'paysuite_token',
				'name' => esc_html__( 'Token da API', 'paysuite-givewp' ),
				'desc' => esc_html__( 'Token de acesso obtido no painel do PaySuite.', 'paysuite-givewp' ),
				'type' => 'api_key',
			),
			array(
				'id'   => 'paysuite_webhook_secret',
				'name' => esc_html__( 'Segredo do webhook', 'paysuite-givewp' ),
				'desc' => esc_html__( 'Usado para validar a assinatura X-Signature dos webhooks.', 'paysuite-givewp' ),
				'type' => 'api_key',
			),
			array(
				'id'   => 'give_title_gateway_paysuite',
				'type' => 'sectionend',
			),
		);
	}

	public static function token(): string {
		return trim( (string) give_get_option( 'paysuite_token', '' ) );
	}

	public static function webhook_secret(): string {
		return trim( (string) give_get_option( 'paysuite_webhook_secret', '' ) );
	}
}