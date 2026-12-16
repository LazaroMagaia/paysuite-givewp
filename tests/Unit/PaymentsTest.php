<?php
use Give\Donations\Models\Amount;
use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationStatus;
use PHPUnit\Framework\TestCase;

require_once PAYSUITE_GIVEWP_DIR . 'includes/class-paysuite-settings.php';
require_once PAYSUITE_GIVEWP_DIR . 'includes/class-paysuite-payments.php';

class PaymentsTest extends TestCase {

	private $donation;

	protected function setUp(): void {
		$GLOBALS['paysuite_options'] = array( 'paysuite_token' => 'tok' );
		$GLOBALS['paysuite_meta']    = array( 7 => array( '_paysuite_payment_id' => 'p7' ) );
		$GLOBALS['paysuite_notes']   = array();
		$GLOBALS['paysuite_events']  = array();

		$this->donation         = new Donation();
		$this->donation->id     = 7;
		$this->donation->status = new DonationStatus( 'processing' );
		$this->donation->amount = new Amount();
		Donation::$items        = array( 7 => $this->donation );
	}

	private function check( string $status, int $attempt = 0, float $amount = 100.5 ): void {
		$GLOBALS['paysuite_http'] = function () use ( $status, $amount ) {
			return array(
				'code' => 200,
				'body' => json_encode( array( 'status' => 'success', 'data' => array( 'status' => $status, 'amount' => $amount ) ) ),
			);
		};
		PaySuite_GiveWP_Payments::check( 7, $attempt );
	}

	public function test_completed_conclui(): void {
		$this->check( 'completed' );
		$this->assertSame( 'complete', $this->donation->status->value );
	}

	public function test_completed_com_valor_diferente_nao_conclui(): void {
		$this->check( 'completed', 0, 1.0 );
		$this->assertSame( 'processing', $this->donation->status->value );
	}

	public function test_failed_marca_falhada(): void {
		$this->check( 'failed' );
		$this->assertSame( 'failed', $this->donation->status->value );
	}

	public function test_expired_marca_cancelada(): void {
		$this->check( 'expired' );
		$this->assertSame( 'cancelled', $this->donation->status->value );
	}

	public function test_pending_volta_a_verificar(): void {
		$this->check( 'pending' );
		$this->assertSame( array( array( 7, 1 ) ), $GLOBALS['paysuite_events'] );
	}

	public function test_pending_na_ultima_tentativa_marca_abandonada(): void {
		$this->check( 'pending', 3 );
		$this->assertSame( 'abandoned', $this->donation->status->value );
	}
}
