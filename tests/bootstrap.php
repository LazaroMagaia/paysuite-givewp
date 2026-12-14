<?php
/**
 * Bootstrap dos testes unitários: não precisa de WordPress nem GiveWP.
 * Define stubs mínimos das funções/classes usadas pelo plugin.
 */

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

define( 'ABSPATH', __DIR__ . '/' );
define( 'PAYSUITE_GIVEWP_DIR', dirname( __DIR__ ) . '/' );

ini_set( 'error_log', sys_get_temp_dir() . '/paysuite-tests.log' );

// ---------- WordPress ----------
class WP_Error {
	public $code;
	public $message;
	public $data;
	public function __construct( $code = '', $message = '', $data = '' ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}

class WP_REST_Request {
	private $body;
	private $headers = array();
	private $params = array();
	public function __construct( string $body = '', array $headers = array(), array $params = array() ) {
		$this->body = $body;
		foreach ( $headers as $k => $v ) {
			$this->headers[ strtolower( str_replace( '-', '_', $k ) ) ] = $v;
		}
		$this->params = $params;
	}
	public function get_body() { return $this->body; }
	public function get_header( $key ) { return $this->headers[ strtolower( str_replace( '-', '_', $key ) ) ] ?? null; }
	public function get_param( $key ) { return $this->params[ $key ] ?? null; }
}

class WP_REST_Response {
	public $data;
	public $status;
	public function __construct( $data = null, $status = 200 ) {
		$this->data   = $data;
		$this->status = $status;
	}
	public function get_data() { return $this->data; }
	public function get_status() { return $this->status; }
}

function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function wp_json_encode( $data ) { return json_encode( $data ); }
function wp_remote_retrieve_response_code( $r ) { return $r['code'] ?? 0; }
function wp_remote_retrieve_body( $r ) { return $r['body'] ?? ''; }
function untrailingslashit( $s ) { return rtrim( $s, '/\\' ); }
function rest_url( $path = '' ) { return 'https://example.test/wp-json/' . ltrim( $path, '/' ); }
function home_url( $path = '' ) { return 'https://example.test' . $path; }
function wp_salt( $scheme = 'auth' ) { return 'test-salt'; }
function wp_http_validate_url( $url ) { return (bool) filter_var( $url, FILTER_VALIDATE_URL ); }
function add_action() {}
function register_rest_route() {}

/** Simula wp_remote_request: o teste define $GLOBALS['paysuite_http'] = callable( url, args ). */
function wp_remote_request( $url, $args = array() ) {
	$GLOBALS['paysuite_http_calls'][] = array( 'url' => $url, 'args' => $args );
	return call_user_func( $GLOBALS['paysuite_http'], $url, $args );
}

// ---------- GiveWP (funções) ----------
function give_get_option( $key, $default = '' ) { return $GLOBALS['paysuite_options'][ $key ] ?? $default; }
function give_get_payment_meta( $id, $key, $single = true ) { return $GLOBALS['paysuite_meta'][ $id ][ $key ] ?? ''; }
function give_update_payment_meta( $id, $key, $value ) { $GLOBALS['paysuite_meta'][ $id ][ $key ] = $value; }
function give_insert_payment_note( $id, $note ) { $GLOBALS['paysuite_notes'][ $id ][] = $note; }

// ---------- GiveWP (classes) ----------
namespace Give\Donations\ValueObjects;

class DonationStatus {
	public $value;
	public function __construct( string $value ) { $this->value = $value; }
	public static function __callStatic( $name, $args ) { return new self( strtolower( $name ) ); }
	public function isComplete(): bool { return 'complete' === $this->value; }
	public function isFailed(): bool { return 'failed' === $this->value; }
}

namespace Give\Donations\Models;

use Give\Donations\ValueObjects\DonationStatus;

class Donation {
	public static $items = array();
	public $id;
	public $gatewayId = 'paysuite';
	public $gatewayTransactionId = '';
	/** @var DonationStatus */
	public $status;
	public $saves = 0;
	public static function find( $id ) { return self::$items[ $id ] ?? null; }
	public function save() { $this->saves++; }
}

namespace Give\Framework\PaymentGateways\Commands;

class RedirectOffsite {
	public $url;
	public function __construct( $url ) { $this->url = $url; }
}

namespace Give\Framework\PaymentGateways\Exceptions;

class PaymentGatewayException extends \Exception {}

namespace Give\Framework\PaymentGateways;

abstract class PaymentGateway {}
