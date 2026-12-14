<?php
defined( 'ABSPATH' ) || exit;

use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationStatus;

class PaySuite_GiveWP_Webhook {

    const ROUTE_NAMESPACE = 'paysuite-givewp/v1';
    const ROUTE_PATH      = '/webhook';

    public static function init(): void {
        add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
    }

    /**
     * URL que o PaySuite chama. Se PAYSUITE_GIVEWP_PUBLIC_URL estiver definida
     * (ex.: URL do ngrok), usa-a; senão usa o URL normal do site.
     */
    public static function callback_url(): string {
        $path = '/wp-json/' . self::ROUTE_NAMESPACE . self::ROUTE_PATH;

        if ( defined( 'PAYSUITE_GIVEWP_PUBLIC_URL' ) && PAYSUITE_GIVEWP_PUBLIC_URL ) {
            return untrailingslashit( PAYSUITE_GIVEWP_PUBLIC_URL ) . $path;
        }

        return rest_url( self::ROUTE_NAMESPACE . self::ROUTE_PATH );
    }

    /**
     * URL curto e sem query string para onde o PaySuite devolve o doador.
     * Redirecciona depois para o recibo completo do GiveWP.
     */
    public static function return_url( int $donation_id ): string {
        return rest_url( self::ROUTE_NAMESPACE . '/return/' . self::return_token( $donation_id ) );
    }

    private static function return_token( int $donation_id ): string {
        $hash = hash_hmac( 'sha256', 'paysuite-return|' . $donation_id, wp_salt( 'auth' ) );

        return $donation_id . '-' . substr( $hash, 0, 20 );
    }

    public static function register_routes(): void {
        register_rest_route( self::ROUTE_NAMESPACE, self::ROUTE_PATH, array(
            'methods'             => 'POST',
            'callback'            => array( __CLASS__, 'handle' ),
            'permission_callback' => '__return_true', // a autenticação é a assinatura HMAC
        ) );

        register_rest_route( self::ROUTE_NAMESPACE, '/return/(?P<token>[0-9]+-[a-f0-9]{20})', array(
            'methods'             => 'GET',
            'callback'            => array( __CLASS__, 'handle_return' ),
            'permission_callback' => '__return_true', // a autenticação é o token assinado
        ) );
    }

    /**
     * O doador volta do PaySuite: redirecciona para o recibo do GiveWP.
     */
    public static function handle_return( WP_REST_Request $request ) {
        $token = (string) $request->get_param( 'token' );
        $parts = explode( '-', $token, 2 );

        $donation_id = (int) $parts[0];
        $expected    = self::return_token( $donation_id );

        $target = home_url( '/' );

        if ( $donation_id > 0 && hash_equals( $expected, $token ) ) {
            $saved = (string) give_get_payment_meta( $donation_id, '_paysuite_success_url', true );

            if ( '' !== $saved && wp_http_validate_url( $saved ) ) {
                $target = $saved;
            }
        }

        wp_safe_redirect( $target );
        exit;
    }

    public static function handle( WP_REST_Request $request ) {
        $raw    = $request->get_body();
        $secret = PaySuite_GiveWP_Settings::webhook_secret();

        if ( '' === $secret ) {
            return new WP_REST_Response( array( 'message' => 'Segredo do webhook não configurado.' ), 500 );
        }

        // 1. Validar a assinatura sobre o corpo bruto.
        $signature = (string) $request->get_header( 'x_signature' );
        $signature = preg_replace( '/^sha256=/i', '', trim( $signature ) );
        $expected  = hash_hmac( 'sha256', $raw, $secret );

        if ( '' === $signature || ! hash_equals( $expected, $signature ) ) {
            return new WP_REST_Response( array( 'message' => 'Assinatura inválida.' ), 401 );
        }

        // 2. Ler o evento.
        $payload = json_decode( $raw, true );
        if ( ! is_array( $payload ) ) {
            return new WP_REST_Response( array( 'message' => 'Payload inválido.' ), 400 );
        }

        $event = (string) ( $payload['event'] ?? '' );
        $data  = isset( $payload['data'] ) && is_array( $payload['data'] ) ? $payload['data'] : $payload;

        $reference  = (string) ( $data['reference'] ?? '' );
        $payment_id = (string) ( $data['id'] ?? '' );

        // 3. Encontrar a doação pela referência (GIVE + id + X + 8 caracteres).
        if ( ! preg_match( '/^GIVE(\d+)X[A-Za-z0-9]{8}$/', $reference, $m ) ) {
            return new WP_REST_Response( array( 'message' => 'Referência desconhecida.' ), 200 );
        }

        $donation = Donation::find( (int) $m[1] );

        if ( ! $donation || 'paysuite' !== $donation->gatewayId ) {
            return new WP_REST_Response( array( 'message' => 'Doação não encontrada.' ), 200 );
        }

        // A referência recebida tem de ser a que guardámos nesta doação.
        $stored = (string) give_get_payment_meta( $donation->id, '_paysuite_reference', true );

        if ( '' === $stored || ! hash_equals( $stored, $reference ) ) {
            return new WP_REST_Response( array( 'message' => 'Referência não corresponde.' ), 200 );
        }

        // 4. Aplicar o evento (idempotente: repetir o webhook não faz mal).
        if ( 'payment.success' === $event ) {
            if ( ! $donation->status->isComplete() ) {
                $donation->status = DonationStatus::COMPLETE();
                if ( '' !== $payment_id ) {
                    $donation->gatewayTransactionId = $payment_id;
                }
                $donation->save();
                give_insert_payment_note( $donation->id, 'PaySuite: pagamento confirmado (' . $payment_id . ').' );
            }
        } elseif ( 'payment.failed' === $event ) {
            // Nunca baixar uma doação já concluída para falhada.
            if ( ! $donation->status->isComplete() && ! $donation->status->isFailed() ) {
                $donation->status = DonationStatus::FAILED();
                $donation->save();
                give_insert_payment_note( $donation->id, 'PaySuite: pagamento falhou (' . $payment_id . ').' );
            }
        }

        return new WP_REST_Response( array( 'message' => 'OK' ), 200 );
    }
}