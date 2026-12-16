<?php
use Give\Donations\Models\Amount;
use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationStatus;
use PHPUnit\Framework\TestCase;

require_once PAYSUITE_GIVEWP_DIR . 'includes/class-paysuite-settings.php';
require_once PAYSUITE_GIVEWP_DIR . 'includes/class-paysuite-webhook.php';
require_once PAYSUITE_GIVEWP_DIR . 'includes/class-paysuite-payments.php';

class WebhookTest extends TestCase {

	const SECRET = 'segredo';
	const REF    = 'GIVE12Xab12CD34';

	protected function setUp(): void {
		$GLOBALS['paysuite_options'] = array( 'paysuite_webhook_secret' => self::SECRET );
		$GLOBALS['paysuite_meta']    = array( 12 => array( '_paysuite_reference' => self::REF ) );
		$GLOBALS['paysuite_notes']   = array();
		Donation::$items             = array();
	}

	private function donation( string $status = 'processing' ): Donation {
		$d         = new Donation();
		$d->id     = 12;
		$d->amount = new Amount();
		$d->status = new DonationStatus( $status );
		Donation::$items[12] = $d;
		return $d;
	}

	private function send( array $payload, ?string $secret = self::SECRET ) {
		$raw = json_encode( $payload );
		$sig = hash_hmac( 'sha256', $raw, (string) $secret );
		return PaySuite_GiveWP_Webhook::handle( new WP_REST_Request( $raw, array( 'X-Signature' => $sig ) ) );
	}

	private function event( string $event, string $ref = self::REF ): array {
		return array( 'event' => $event, 'data' => array( 'id' => 'pay_1', 'amount' => 100.5, 'reference' => $ref ) );
	}

	public function test_sem_segredo_configurado_devolve_500(): void {
		$GLOBALS['paysuite_options'] = array();
		$this->donation();
		$this->assertSame( 500, $this->send( $this->event( 'payment.success' ) )->get_status() );
	}

	public function test_assinatura_invalida_devolve_401_e_nao_altera_doacao(): void {
		$d = $this->donation();
		$r = $this->send( $this->event( 'payment.success' ), 'segredo-errado' );
		$this->assertSame( 401, $r->get_status() );
		$this->assertFalse( $d->status->isComplete() );
	}

	public function test_assinatura_com_prefixo_sha256_e_aceite(): void {
		$d   = $this->donation();
		$raw = json_encode( $this->event( 'payment.success' ) );
		$sig = 'sha256=' . hash_hmac( 'sha256', $raw, self::SECRET );
		$r   = PaySuite_GiveWP_Webhook::handle( new WP_REST_Request( $raw, array( 'X-Signature' => $sig ) ) );
		$this->assertSame( 200, $r->get_status() );
		$this->assertTrue( $d->status->isComplete() );
	}

	public function test_payload_invalido_devolve_400(): void {
		$raw = 'nao-e-json';
		$sig = hash_hmac( 'sha256', $raw, self::SECRET );
		$r   = PaySuite_GiveWP_Webhook::handle( new WP_REST_Request( $raw, array( 'X-Signature' => $sig ) ) );
		$this->assertSame( 400, $r->get_status() );
	}

	public function test_payment_success_conclui_doacao_e_guarda_transaction_id(): void {
		$d = $this->donation();
		$this->send( $this->event( 'payment.success' ) );
		$this->assertTrue( $d->status->isComplete() );
		$this->assertSame( 'pay_1', $d->gatewayTransactionId );
		$this->assertSame( 1, $d->saves );
	}

	public function test_webhook_repetido_e_idempotente(): void {
		$d = $this->donation();
		$this->send( $this->event( 'payment.success' ) );
		$this->send( $this->event( 'payment.success' ) );
		$this->assertSame( 1, $d->saves );
		$this->assertCount( 1, $GLOBALS['paysuite_notes'][12] );
	}

	public function test_payment_failed_marca_falhada(): void {
		$d = $this->donation();
		$this->send( $this->event( 'payment.failed' ) );
		$this->assertTrue( $d->status->isFailed() );
	}

	public function test_failed_nunca_baixa_doacao_concluida(): void {
		$d = $this->donation( 'complete' );
		$this->send( $this->event( 'payment.failed' ) );
		$this->assertTrue( $d->status->isComplete() );
		$this->assertSame( 0, $d->saves );
	}

	public function test_referencia_diferente_da_guardada_nao_altera_doacao(): void {
		$d = $this->donation();
		$this->send( $this->event( 'payment.success', 'GIVE12XZZZZZZZZ' ) );
		$this->assertFalse( $d->status->isComplete() );
	}

	public function test_referencia_em_formato_desconhecido_e_ignorada(): void {
		$d = $this->donation();
		$r = $this->send( $this->event( 'payment.success', 'OUTRA-REF' ) );
		$this->assertSame( 200, $r->get_status() );
		$this->assertFalse( $d->status->isComplete() );
	}

	public function test_doacao_de_outro_gateway_e_ignorada(): void {
		$d            = $this->donation();
		$d->gatewayId = 'stripe';
		$this->send( $this->event( 'payment.success' ) );
		$this->assertFalse( $d->status->isComplete() );
	}

	public function test_return_url_e_curto_sem_query_e_com_token_assinado(): void {
		$url = PaySuite_GiveWP_Webhook::return_url( 12 );
		$this->assertStringNotContainsString( '?', $url );
		$this->assertMatchesRegularExpression( '#/return/12-[a-f0-9]{20}$#', $url );
	}

	public function test_callback_url_por_defeito_usa_o_url_do_site(): void {
		$this->assertSame(
			'https://example.test/wp-json/paysuite-givewp/v1/webhook',
			PaySuite_GiveWP_Webhook::callback_url()
		);
	}

	public function test_valor_diferente_nao_conclui_doacao(): void {
		$d       = $this->donation();
		$payload = $this->event( 'payment.success' );

		$payload['data']['amount'] = 1;
		$this->send( $payload );
		$this->assertFalse( $d->status->isComplete() );
	}

	public function test_moeda_diferente_nao_conclui_doacao(): void {
		$d         = $this->donation();
		$d->amount = new Amount( '100.50', 'USD' );
		$this->send( $this->event( 'payment.success' ) );
		$this->assertFalse( $d->status->isComplete() );
	}

	public function test_doacao_reembolsada_nao_volta_a_concluida(): void {
		$d = $this->donation( 'refunded' );
		$this->send( $this->event( 'payment.success' ) );
		$this->assertSame( 0, $d->saves );
	}
}
