<?php
defined( 'ABSPATH' ) || exit;

class PaySuite_GiveWP_Client {

	const BASE_URL = 'https://paysuite.tech/api/v1';

	private $token;

	public function __construct( string $token ) {
		$this->token = $token;
	}

	/**
	 * Cria um pagamento e devolve os dados (incluindo checkout_url).
	 *
	 * @param array $data amount, reference, description, return_url, callback_url, contact_id
	 * @return array|WP_Error
	 */
	public function create_payment( array $data ) {
		return $this->request( 'POST', '/payments', $data );
	}

	/**
	 * Consulta um pagamento pelo id.
	 *
	 * @return array|WP_Error
	 */
	public function get_payment( string $id ) {
		return $this->request( 'GET', '/payments/' . rawurlencode( $id ) );
	}

	/**
	 * Procura um contacto pelo email (comparação exacta).
	 *
	 * @return string|null|WP_Error id do contacto, null se não existir
	 */
	public function find_contact_by_email( string $email ) {
		$list = $this->request( 'GET', '/contacts?limit=20&email=' . rawurlencode( $email ) );

		if ( is_wp_error( $list ) ) {
			return $list;
		}

		foreach ( $list as $contact ) {
			if ( is_array( $contact ) && strtolower( (string) ( $contact['email'] ?? '' ) ) === strtolower( $email ) ) {
				return (string) $contact['id'];
			}
		}

		return null;
	}

	/**
	 * @return string|WP_Error id do contacto criado
	 */
	public function create_contact( array $data ) {
		$contact = $this->request( 'POST', '/contacts', $data );

		if ( is_wp_error( $contact ) ) {
			return $contact;
		}

		return (string) ( $contact['id'] ?? '' );
	}

	/**
	 * Usa o contacto existente (por email) ou cria um novo.
	 *
	 * @return string|WP_Error
	 */
	public function get_or_create_contact( string $name, string $email, string $phone = '' ) {
		if ( '' !== $email ) {
			$existing = $this->find_contact_by_email( $email );

			if ( is_wp_error( $existing ) ) {
				return $existing;
			}

			if ( $existing ) {
				return $existing;
			}
		}

		$data = array( 'name' => $name );

		if ( '' !== $email ) {
			$data['email'] = $email;
		}

		if ( '' !== $phone ) {
			$data['phone'] = $phone;
		}

		return $this->create_contact( $data );
	}

	private function request( string $method, string $path, array $body = array() ) {
		if ( '' === $this->token ) {
			return new WP_Error( 'paysuite_no_token', __( 'PaySuite API token is not configured.', 'paysuite-givewp' ) );
		}

		$args = array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => array(
				'Authorization' => 'Bearer ' . $this->token,
				'Accept'        => 'application/json',
				'Content-Type'  => 'application/json',
			),
		);

		if ( 'GET' !== $method ) {
			$args['body'] = wp_json_encode( $body );
		}

		$response = wp_remote_request( self::BASE_URL . $path, $args );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code     = wp_remote_retrieve_response_code( $response );
		$raw_body = wp_remote_retrieve_body( $response );
		$json     = json_decode( $raw_body, true );

		if ( $code < 200 || $code >= 300 ) {
			// Sem corpo do pedido nem da resposta: contêm dados pessoais do doador.
			error_log( 'PaySuite API ' . $method . ' ' . strtok( $path, '?' ) . ' -> HTTP ' . $code );
		}

		if ( ! is_array( $json ) ) {
			/* translators: %d: HTTP status code. */
			return new WP_Error( 'paysuite_bad_response', sprintf( __( 'Invalid response from PaySuite (HTTP %d).', 'paysuite-givewp' ), $code ) );
		}

		// O PaySuite distingue o estado do pedido (envelope "status") do estado do pagamento.
		$ok = $code >= 200 && $code < 300 && ( $json['status'] ?? '' ) !== 'error';

		if ( ! $ok ) {
			/* translators: %d: HTTP status code. */
			$message = $json['message'] ?? sprintf( __( 'Unknown error (HTTP %d).', 'paysuite-givewp' ), $code );
			return new WP_Error( 'paysuite_api_error', $message, $json );
		}

		return isset( $json['data'] ) && is_array( $json['data'] ) ? $json['data'] : $json;
	}
}