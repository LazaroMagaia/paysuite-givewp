<?php
/**
 * Estados das doações: validação, transições e verificação de pagamentos pendentes.
 */

defined( 'ABSPATH' ) || exit;

use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationStatus;

require_once PAYSUITE_GIVEWP_DIR . 'includes/class-paysuite-client.php';

class PaySuite_GiveWP_Payments {

	const CHECK_HOOK = 'paysuite_givewp_check_payment';

	/**
	 * Espera (em segundos) antes de cada verificação. O cartão pode demorar 1 a 2 dias úteis.
	 */
	const CHECK_DELAYS = array( 3600, 21600, 86400, 172800 );

	public static function init(): void {
		add_action( self::CHECK_HOOK, array( __CLASS__, 'check' ), 10, 2 );
	}

	/**
	 * O valor e a moeda confirmados pelo PaySuite têm de corresponder aos da doação.
	 * O webhook não envia a moeda (o PaySuite só opera em MZN); se vier, é validada.
	 */
	public static function matches( Donation $donation, array $data ): bool {
		if ( 'MZN' !== $donation->amount->getCurrency()->getCode() ) {
			return false;
		}

		if ( isset( $data['currency'] ) && 'MZN' !== strtoupper( (string) $data['currency'] ) ) {
			return false;
		}

		if ( ! isset( $data['amount'] ) || ! is_numeric( $data['amount'] ) ) {
			return false;
		}

		$expected = (float) $donation->amount->formatToDecimal();

		return (int) round( $expected * 100 ) === (int) round( (float) $data['amount'] * 100 );
	}

	public static function complete( Donation $donation, string $payment_id ): void {
		// Repetições não fazem nada; um reembolso nunca volta a "concluída".
		if ( $donation->status->isComplete() || $donation->status->isRefunded() ) {
			return;
		}

		$donation->status = DonationStatus::COMPLETE();

		if ( '' !== $payment_id ) {
			$donation->gatewayTransactionId = $payment_id;
		}

		$donation->save();

		/* translators: %s: PaySuite payment ID. */
		give_insert_payment_note( $donation->id, sprintf( __( 'PaySuite: payment confirmed (%s).', 'paysuite-givewp' ), $payment_id ) );
	}

	/**
	 * Fecha uma doação ainda em aberto como falhada, cancelada ou abandonada.
	 */
	public static function close( Donation $donation, string $outcome, string $payment_id ): void {
		if ( ! self::is_open( $donation ) ) {
			return;
		}

		if ( 'failed' === $outcome ) {
			$donation->status = DonationStatus::FAILED();
			/* translators: %s: PaySuite payment ID. */
			$note = __( 'PaySuite: payment failed (%s).', 'paysuite-givewp' );
		} elseif ( 'cancelled' === $outcome ) {
			$donation->status = DonationStatus::CANCELLED();
			/* translators: %s: PaySuite payment ID. */
			$note = __( 'PaySuite: payment cancelled or expired (%s).', 'paysuite-givewp' );
		} else {
			$donation->status = DonationStatus::ABANDONED();
			/* translators: %s: PaySuite payment ID. */
			$note = __( 'PaySuite: payment not confirmed in time (%s).', 'paysuite-givewp' );
		}

		$donation->save();
		give_insert_payment_note( $donation->id, sprintf( $note, $payment_id ) );
	}

	public static function schedule_check( int $donation_id, int $attempt = 0 ): void {
		if ( ! isset( self::CHECK_DELAYS[ $attempt ] ) ) {
			return;
		}

		wp_schedule_single_event( time() + self::CHECK_DELAYS[ $attempt ], self::CHECK_HOOK, array( $donation_id, $attempt ) );
	}

	/**
	 * Consulta o PaySuite quando o webhook não chegou ou o pagamento expirou.
	 */
	public static function check( $donation_id, $attempt = 0 ): void {
		$donation = Donation::find( (int) $donation_id );

		if ( ! $donation || 'paysuite' !== $donation->gatewayId || ! self::is_open( $donation ) ) {
			return;
		}

		$payment_id = (string) give_get_payment_meta( $donation->id, '_paysuite_payment_id', true );

		if ( '' === $payment_id ) {
			return;
		}

		$client  = new PaySuite_GiveWP_Client( PaySuite_GiveWP_Settings::token() );
		$payment = $client->get_payment( $payment_id );
		$next    = (int) $attempt + 1;

		if ( is_wp_error( $payment ) ) {
			// Sem resposta não se conclui nada: tenta mais tarde.
			self::schedule_check( $donation->id, $next );
			return;
		}

		$status = strtolower( (string) ( $payment['status'] ?? '' ) );

		if ( 'completed' === $status || 'paid' === $status ) {
			if ( self::matches( $donation, $payment ) ) {
				self::complete( $donation, $payment_id );
			} else {
				give_insert_payment_note( $donation->id, __( 'PaySuite: amount or currency mismatch. Donation not completed; please review.', 'paysuite-givewp' ) );
			}
		} elseif ( 'failed' === $status ) {
			self::close( $donation, 'failed', $payment_id );
		} elseif ( 'cancelled' === $status || 'expired' === $status ) {
			self::close( $donation, 'cancelled', $payment_id );
		} elseif ( isset( self::CHECK_DELAYS[ $next ] ) ) {
			self::schedule_check( $donation->id, $next );
		} else {
			self::close( $donation, 'abandoned', $payment_id );
		}
	}

	private static function is_open( Donation $donation ): bool {
		return $donation->status->isPending() || $donation->status->isProcessing();
	}
}
