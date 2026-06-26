<?php
/**
 * Pagar.me V5 Webhooks Handler
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PlantaJa_Pagarme_Webhooks {

    public function __construct() {
        add_action( 'rest_api_init', array( $this, 'register_webhook_routes' ) );
    }

    /**
     * Registra a rota WP REST API
     */
    public function register_webhook_routes() {
        // Rota: /wp-json/plantaja-pagarme/v1/webhook
        register_rest_route( 'plantaja-pagarme/v1', '/webhook', array(
            'methods'             => WP_REST_Server::ALLMETHODS,
            'callback'            => array( $this, 'handle_webhook' ),
            'permission_callback' => '__return_true', // Aberta para receber do Pagar.me
        ) );
    }

    /**
     * Recebe e processa as notificações do Pagar.me
     */
    public function handle_webhook( WP_REST_Request $request ) {
        $logger = wc_get_logger();
        $ctx    = array( 'source' => 'plantaja_pagarme_webhooks' );
        
        $params = $request->get_json_params();
        
        if ( empty( $params ) ) {
            return new WP_REST_Response( array( 'message' => 'Nenhum corpo de requisicao enviado.' ), 200 );
        }

        $logger->debug( 'Webhook Recebido: ' . print_r( $params, true ), $ctx );

        $event_type = isset( $params['type'] ) ? sanitize_text_field( $params['type'] ) : '';
        $data       = isset( $params['data'] ) ? $params['data'] : array();

        // 1. Resolve o ID do Pedido do WooCommerce
        $order_id = '';
        if ( isset( $data['order']['code'] ) ) {
            $order_id = absint( $data['order']['code'] );
        } elseif ( isset( $data['code'] ) ) {
            $order_id = absint( $data['code'] );
        }

        if ( ! $order_id ) {
            // Se for ping de teste do painel do Pagar.me, apenas retorna 200
            return new WP_REST_Response( array( 'message' => 'Ping de teste recebido com sucesso.' ), 200 );
        }

        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            $logger->error( 'Webhook ignorado: Pedido #' . $order_id . ' nao encontrado no WooCommerce.', $ctx );
            return new WP_REST_Response( array( 'message' => 'Pedido nao encontrado.' ), 200 );
        }

        $charge_id = isset( $data['id'] ) ? sanitize_text_field( $data['id'] ) : '';

        // 2. Trata os tipos de eventos principais
        switch ( $event_type ) {
            case 'charge.paid':
                if ( ! $order->is_paid() ) {
                    $order->payment_complete( $charge_id );
                    $order->add_order_note( sprintf( 'Pagamento aprovado via Webhook Pagar.me. ID: %s', $charge_id ) );
                    $logger->debug( 'Pedido #' . $order_id . ' marcado como Pago via webhook.', $ctx );
                }
                break;

            case 'charge.refunded':
                if ( $order->get_status() !== 'refunded' ) {
                    $order->update_status( 'refunded', sprintf( 'Pagamento estornado via Webhook Pagar.me. ID: %s', $charge_id ) );
                    $logger->debug( 'Pedido #' . $order_id . ' marcado como Reembolsado via webhook.', $ctx );
                }
                break;

            case 'charge.failed':
            case 'charge.payment_failed':
                if ( ! $order->is_paid() && $order->get_status() !== 'failed' && $order->get_status() !== 'cancelled' ) {
                    $order->update_status( 'failed', sprintf( 'Pagamento recusado via Webhook Pagar.me. ID: %s', $charge_id ) );
                    $logger->debug( 'Pedido #' . $order_id . ' marcado como Falhado via webhook.', $ctx );
                }
                break;

            default:
                $logger->debug( 'Webhook com evento nao tratado recebido: ' . $event_type, $ctx );
                break;
        }

        return new WP_REST_Response( array( 'success' => true ), 200 );
    }
}
