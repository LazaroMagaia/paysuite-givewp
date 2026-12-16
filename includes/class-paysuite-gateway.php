<?php
defined( 'ABSPATH' ) || exit;

use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationStatus;
use Give\Framework\PaymentGateways\Commands\RedirectOffsite;
use Give\Framework\PaymentGateways\Exceptions\PaymentGatewayException;
use Give\Framework\PaymentGateways\PaymentGateway;

require_once PAYSUITE_GIVEWP_DIR . 'includes/class-paysuite-client.php';
require_once PAYSUITE_GIVEWP_DIR . 'includes/class-paysuite-payments.php';

class PaySuite_GiveWP_Gateway extends PaymentGateway {

	public static function id(): string {
		return 'paysuite';
	}

	public function getId(): string {
		return self::id();
	}

	public function getName(): string {
		return 'PaySuite';
	}

	public function getPaymentMethodLabel(): string {
		return 'PaySuite';
	}

	public function getLegacyFormFieldMarkup( int $formId, array $args ): string {
		return '<p>' . esc_html__( 'You will be redirected to PaySuite to complete the payment.', 'paysuite-givewp' ) . '</p>';
	}

	public function enqueueScript( int $formId ): void {
		wp_enqueue_script(
			'paysuite-givewp-gateway',
			plugin_dir_url( __DIR__ ) . 'assets/js/gateway.js',
			array( 'wp-element' ),
			PAYSUITE_GIVEWP_VERSION,
			true
		);
		wp_localize_script(
			'paysuite-givewp-gateway',
			'paysuiteGiveWP',
			array( 'message' => __( 'You will be redirected to PaySuite to complete the payment.', 'paysuite-givewp' ) )
		);
	}

	public function formSettings( int $formId ): array {
		return array();
	}

	/**
	 * Ponto de entrada do GiveWP. Apanha qualquer erro inesperado e mostra-o
	 * no formulário (e no debug.log) em vez de um "Server Error" genérico.
	 */
	public function createPayment( Donation $donation, $gatewayData ) {
		try {
			return $this->create_payment_request( $donation, $gatewayData );
		} catch ( PaymentGatewayException $e ) {
			error_log( 'PaySuite excepcao do gateway: ' . $e->getMessage() );
			throw $e;
		} catch ( \Throwable $e ) {
			error_log( 'PaySuite erro: ' . $e->getMessage() . ' em ' . $e->getFile() . ':' . $e->getLine() );

			// O detalhe fica no log; o doador não vê ficheiros nem linhas.
			throw new PaymentGatewayException( __( 'PaySuite could not start the payment. Please try again.', 'paysuite-givewp' ) );
		}
	}

	private function create_payment_request( Donation $donation, $gatewayData ) {
		$currency = $donation->amount->getCurrency()->getCode();

		if ( 'MZN' !== $currency ) {
			/* translators: %s: currency code of the form. */
			throw new PaymentGatewayException( sprintf( __( 'PaySuite only accepts donations in MZN. Form currency: %s', 'paysuite-givewp' ), $currency ) );
		}

		$client = new PaySuite_GiveWP_Client( PaySuite_GiveWP_Settings::token() );

		// Referência única na conta PaySuite (só alfanumérica): id da doação + sufixo aleatório.
		// O id sozinho repete-se entre sites e testes, e o PaySuite recusa referências repetidas.
		$reference = 'GIVE' . $donation->id . 'X' . wp_generate_password( 8, false, false );

		give_update_payment_meta( $donation->id, '_paysuite_reference', $reference );

		// Recibo completo do GiveWP: fica guardado e o doador é levado para lá no regresso.
		$success_url = ! empty( $gatewayData['successUrl'] ) ? $gatewayData['successUrl'] : give_get_success_page_uri();

		// O GiveWP entrega o successUrl codificado (http%3A%2F%2F...).
		$success_url = rawurldecode( (string) $success_url );

		if ( ! wp_http_validate_url( $success_url ) ) {
			$success_url = home_url( '/' );
		}

		give_update_payment_meta( $donation->id, '_paysuite_success_url', $success_url );

		$request = array(
			'amount'       => $donation->amount->formatToDecimal(),
			'reference'    => $reference,
			'description'  => sprintf( __( 'Donation #%d', 'paysuite-givewp' ), $donation->id ),
			// O PaySuite devolve erro 500 com o URL longo do GiveWP; enviamos um curto e sem query string.
			'return_url'   => PaySuite_GiveWP_Webhook::return_url( (int) $donation->id ),
			'webhook_url'  => PaySuite_GiveWP_Webhook::callback_url(),
		);

		// Contacto do doador: usa o existente (por email) ou cria um novo.
		$name = trim( $donation->firstName . ' ' . $donation->lastName );

		$phone = '';
		try {
			$phone = $this->normalize_phone( (string) $donation->phone );
		} catch ( \Throwable $e ) {
			$phone = '';
		}

		$contact_id = $client->get_or_create_contact(
			'' !== $name ? $name : __( 'Donor', 'paysuite-givewp' ),
			(string) $donation->email,
			$phone
		);

		if ( is_wp_error( $contact_id ) ) {
			// Sem contacto o checkout continua a funcionar: pede os dados ao doador.
			error_log( 'PaySuite contacto: ' . $contact_id->get_error_message() );
		} elseif ( '' !== $contact_id ) {
			$request['contact_id'] = $contact_id;
		}

		$payment = $client->create_payment( $request );

		if ( is_wp_error( $payment ) ) {
			error_log( 'PaySuite pagamento falhou: ' . $payment->get_error_message() . ' | referencia=' . $reference );

			throw new PaymentGatewayException( $payment->get_error_message() );
		}

		$checkout_url = $payment['checkout_url'] ?? '';

		if ( '' === $checkout_url ) {
			throw new PaymentGatewayException( __( 'PaySuite did not return a checkout link.', 'paysuite-givewp' ) );
		}

		give_update_payment_meta( $donation->id, '_paysuite_payment_id', $payment['id'] ?? '' );
		/* translators: 1: PaySuite payment ID, 2: payment reference. */
		give_insert_payment_note( $donation->id, sprintf( __( 'PaySuite: payment created (%1$s), reference %2$s.', 'paysuite-givewp' ), $payment['id'] ?? '', $reference ) );

		$donation->status = DonationStatus::PROCESSING();
		$donation->save();

		PaySuite_GiveWP_Payments::schedule_check( (int) $donation->id );

		return new RedirectOffsite( $checkout_url );
	}

	public function refundDonation( Donation $donation ) {
		throw new PaymentGatewayException( __( 'Refunds are not supported yet.', 'paysuite-givewp' ) );
	}

	/**
	 * Devolve o telefone em E.164 (+258...) ou '' se não der para garantir.
	 */
	private function normalize_phone( string $phone ): string {
		$phone = preg_replace( '/[^\d+]/', '', $phone );

		if ( preg_match( '/^\+\d{8,15}$/', $phone ) ) {
			return $phone;
		}

		if ( preg_match( '/^00(\d{8,15})$/', $phone, $m ) ) {
			return '+' . $m[1];
		}

		// Número moçambicano sem indicativo: 8X XXX XXXX.
		if ( preg_match( '/^8\d{8}$/', $phone ) ) {
			return '+258' . $phone;
		}

		return '';
	}
}