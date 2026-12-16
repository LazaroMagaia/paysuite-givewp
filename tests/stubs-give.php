<?php
/**
 * Stubs mínimos de classes do GiveWP (com namespaces) para os testes unitários.
 */

namespace Give\Donations\ValueObjects;

class DonationStatus {
	public $value;
	public function __construct( string $value ) { $this->value = $value; }
	public static function __callStatic( $name, $args ) { return new self( strtolower( $name ) ); }
	public function isComplete(): bool { return 'complete' === $this->value; }
	public function isFailed(): bool { return 'failed' === $this->value; }
	public function isPending(): bool { return 'pending' === $this->value; }
	public function isProcessing(): bool { return 'processing' === $this->value; }
	public function isRefunded(): bool { return 'refunded' === $this->value; }
}

namespace Give\Donations\Models;

use Give\Donations\ValueObjects\DonationStatus;

class Amount {
	private $value;
	private $currency;
	public function __construct( string $value = '100.50', string $currency = 'MZN' ) { $this->value = $value; $this->currency = $currency; }
	public function formatToDecimal() { return $this->value; }
	public function getCurrency() { return $this; }
	public function getCode() { return $this->currency; }
}

class Donation {
	public $amount;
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