<?php
use PHPUnit\Framework\TestCase;

require_once PAYSUITE_GIVEWP_DIR . 'includes/class-paysuite-gateway.php';

class GatewayPhoneTest extends TestCase {

	private function normalize( string $phone ): string {
		$gateway = new PaySuite_GiveWP_Gateway();
		$m       = new ReflectionMethod( $gateway, 'normalize_phone' );
		$m->setAccessible( true );
		return $m->invoke( $gateway, $phone );
	}

	public function phones(): array {
		return array(
			'e164'                 => array( '+258 84 123 4567', '+258841234567' ),
			'prefixo 00'           => array( '00258841234567', '+258841234567' ),
			'nacional'             => array( '84 123 4567', '+258841234567' ),
			'invalido'             => array( '12345', '' ),
			'vazio'                => array( '', '' ),
			'fixo nao suportado'   => array( '21 123 456', '' ),
		);
	}

	/** @dataProvider phones */
	public function test_normalize_phone( string $in, string $out ): void {
		$this->assertSame( $out, $this->normalize( $in ) );
	}

	public function test_id_do_gateway(): void {
		$this->assertSame( 'paysuite', PaySuite_GiveWP_Gateway::id() );
	}
}
