<?php
/**
 * WooCommerce Payment Gateway for Pagar.me V5 Split (Pix)
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WC_Gateway_PlantaJa_Pagarme_Split_Pix extends WC_Payment_Gateway {

    public function __construct() {
        $this->id                 = 'plantaja_pagarme_split_pix';
        $this->icon               = '';
        $this->has_fields         = false;
        $this->method_title       = __( 'Pagar.me Pix (Split)', 'plantaja-pagarme-split' );
        $this->method_description = __( 'Processa pagamentos via Pix com Split automático para os vendedores do Dokan via Pagar.me V5.', 'plantaja-pagarme-split' );

        $this->init_form_fields();
        $this->init_settings();

        $this->title       = $this->get_option( 'title' );
        $this->description = $this->get_option( 'description' );

        add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
        
        // Hooks para exibir QR Code na tela de obrigado e nos e-mails
        add_action( 'woocommerce_thankyou_' . $this->id, array( $this, 'thankyou_page_content' ) );
        add_action( 'woocommerce_email_before_order_table', array( $this, 'email_content' ), 10, 4 );
    }

    public function init_form_fields() {
        $this->form_fields = array(
            'enabled' => array(
                'title'   => __( 'Ativar/Desativar', 'plantaja-pagarme-split' ),
                'type'    => 'checkbox',
                'label'   => __( 'Ativar Pagar.me Pix', 'plantaja-pagarme-split' ),
                'default' => 'yes'
            ),
            'title' => array(
                'title'       => __( 'Título', 'plantaja-pagarme-split' ),
                'type'        => 'text',
                'description' => __( 'O título que o usuário vê durante o checkout.', 'plantaja-pagarme-split' ),
                'default'     => __( 'Pix (Pagar.me)', 'plantaja-pagarme-split' ),
                'desc_tip'    => true,
            ),
            'description' => array(
                'title'       => __( 'Descrição', 'plantaja-pagarme-split' ),
                'type'        => 'textarea',
                'description' => __( 'Descrição do método de pagamento.', 'plantaja-pagarme-split' ),
                'default'     => __( 'Pague com Pix de forma instantânea e segura.', 'plantaja-pagarme-split' )
            ),
            'expires_in' => array(
                'title'       => __( 'Tempo de Expiração (Minutos)', 'plantaja-pagarme-split' ),
                'type'        => 'number',
                'description' => __( 'Tempo máximo para o cliente efetuar o pagamento do Pix antes de expirar.', 'plantaja-pagarme-split' ),
                'default'     => '30',
                'desc_tip'    => true
            )
        );
    }

    /**
     * Processamento do Pagamento e Regras do Split
     */
    public function process_payment( $order_id ) {
        $order  = wc_get_order( $order_id );
        $logger = wc_get_logger();
        $ctx    = array( 'source' => 'plantaja_pagarme_split_pix' );

        $logger->debug( '=== Iniciando Processamento de Pix Pagar.me V5 (#' . $order_id . ') ===', $ctx );

        // 1. Chave Secreta e Recebedor Padrão do Administrador
        $secret_key = trim( get_option( 'plantaja_pagarme_secret_key' ) );
        $admin_recipient_id = trim( get_option( 'plantaja_pagarme_admin_recipient_id' ) );

        if ( empty( $secret_key ) ) {
            $logger->error( 'Chave Secreta Pagar.me ausente nas configurações.', $ctx );
            wc_add_notice( 'Erro de configuração interna: Chave secreta ausente.', 'error' );
            return;
        }

        if ( empty( $admin_recipient_id ) ) {
            $logger->error( 'ID do Recebedor Padrão (Admin) ausente nas configurações.', $ctx );
            wc_add_notice( 'Erro de configuração interna: ID do Recebedor Admin ausente.', 'error' );
            return;
        }

        // 2. Resolução do Vendedor do Dokan e seu Recipient ID
        $seller_id = dokan_get_seller_id_by_order( $order_id );
        if ( ! $seller_id ) {
            $logger->error( 'Seller ID não encontrado para o pedido #' . $order_id, $ctx );
            wc_add_notice( 'Erro: Vendedor não identificado.', 'error' );
            return;
        }

        $seller_recipient_id = trim( get_user_meta( $seller_id, '_plantaja_pagarme_recipient_id', true ) );
        if ( ! $seller_recipient_id ) {
            $logger->error( 'ID de Recebedor Pagar.me não encontrado para o vendedor ID=' . $seller_id, $ctx );
            wc_add_notice( 'Erro: O vendedor deste produto não configurou sua conta Pagar.me para recebimento.', 'error' );
            return;
        }

        // 3. Cálculos do Split baseados no Dokan (valores em centavos)
        $total_cents = round( (float) $order->get_total() * 100 );
        $seller_earning = (float) dokan()->commission->get_earning_by_order( $order, 'seller' );
        $seller_cents = round( $seller_earning * 100 );
        $admin_cents = $total_cents - $seller_cents;

        $logger->debug( sprintf( 'Pix Valores Calculados: Total=%d cents | Vendedor=%d cents | Admin=%d cents', $total_cents, $seller_cents, $admin_cents ), $ctx );

        // 4. Montagem das Split Rules (Taxa de processamento paga pelo lojista)
        $split_rules = array();

        if ( $admin_cents > 0 ) {
            $split_rules[] = array(
                'recipient_id' => $admin_recipient_id,
                'amount'       => $admin_cents,
                'type'         => 'flat',
                'options'      => array(
                    'charge_processing_fee' => false,
                    'charge_remainder_fee'  => true,
                    'liable'                => true
                )
            );
        }

        if ( $seller_cents > 0 ) {
            $split_rules[] = array(
                'recipient_id' => $seller_recipient_id,
                'amount'       => $seller_cents,
                'type'         => 'flat',
                'options'      => array(
                    'charge_processing_fee' => true,
                    'charge_remainder_fee'  => ( $admin_cents > 0 ) ? false : true,
                    'liable'                => ( $admin_cents > 0 ) ? false : true
                )
            );
        }

        // 5. Dados do Comprador e CPF
        $billing_first_name = $order->get_billing_first_name();
        $billing_last_name  = $order->get_billing_last_name();
        $customer_name      = trim( $billing_first_name . ' ' . $billing_last_name );
        $customer_email     = $order->get_billing_email();

        $cpf = get_post_meta( $order_id, '_billing_cpf', true ) 
            ?: get_post_meta( $order_id, '_billing_document', true )
            ?: get_post_meta( $order_id, '_billing_cnpj', true )
            ?: get_post_meta( $order_id, '_cpf', true );
        
        $cpf = preg_replace( '/\D/', '', $cpf );
        if ( empty( $cpf ) ) {
            $cpf = '00000000000'; // Fallback
        }

        $billing_phone = preg_replace( '/\D/', '', $order->get_billing_phone() );
        $phones = array();
        if ( strlen( $billing_phone ) >= 10 ) {
            $area_code = substr( $billing_phone, 0, 2 );
            $number    = substr( $billing_phone, 2 );
            $phones = array(
                'home_phone' => array(
                    'country_code' => '55',
                    'area_code'    => $area_code,
                    'number'       => $number
                )
            );
        }

        // 6. Endereço estruturado
        $street       = $order->get_billing_address_1();
        $number       = get_post_meta( $order_id, '_billing_number', true ) ?: 'S/N';
        $neighborhood = get_post_meta( $order_id, '_billing_neighborhood', true ) ?: 'Bairro';
        $zip_code     = preg_replace( '/\D/', '', $order->get_billing_postcode() );
        $city         = $order->get_billing_city();
        $state        = $order->get_billing_state();

        $line_1 = trim( $street . ', ' . $number . ( ! empty( $neighborhood ) ? ' - ' . $neighborhood : '' ) );
        $line_2 = trim( $order->get_billing_address_2() );

        $billing_address = array(
            'street'        => substr( $street, 0, 64 ),
            'number'        => substr( $number, 0, 10 ),
            'street_number' => substr( $number, 0, 10 ),
            'complement'    => substr( $order->get_billing_address_2(), 0, 64 ),
            'zip_code'      => $zip_code,
            'zipcode'       => $zip_code,
            'neighborhood'  => substr( $neighborhood, 0, 64 ),
            'city'          => substr( $city, 0, 64 ),
            'state'         => substr( $state, 0, 2 ),
            'country'       => 'BR',
            'line_1'        => substr( $line_1, 0, 128 ),
            'line_2'        => substr( $line_2, 0, 128 )
        );

        $expires_in_minutes = absint( $this->get_option( 'expires_in', 30 ) );
        $expires_in_seconds = $expires_in_minutes * 60;

        // 7. Payload Completo para Pix
        $payload = array(
            'code'  => (string) $order_id,
            'items' => array(
                array(
                    'amount'      => $total_cents,
                    'description' => sprintf( 'Pedido %s', $order->get_order_number() ),
                    'quantity'    => 1,
                    'code'        => (string) $order_id
                )
            ),
            'customer' => array(
                'name'     => substr( $customer_name, 0, 64 ),
                'email'    => $customer_email,
                'type'     => strlen( $cpf ) > 11 ? 'corporation' : 'individual',
                'document' => $cpf,
                'address'  => $billing_address,
                'billing'  => array(
                    'name'    => $customer_name,
                    'address' => $billing_address
                )
            ),
            'billing' => array(
                'name'    => $customer_name,
                'address' => $billing_address
            ),
            'payments' => array(
                array(
                    'payment_method' => 'pix',
                    'pix' => array(
                        'expires_in' => $expires_in_seconds
                    ),
                    'split' => $split_rules
                )
            )
        );

        if ( ! empty( $phones ) ) {
            $payload['customer']['phones'] = $phones;
        }

        $logger->debug( 'Payload Pix Pagar.me V5: ' . print_r( $payload, true ), $ctx );

        // 8. Chamada POST para a API
        $response = wp_remote_post( 'https://api.pagar.me/core/v5/orders', array(
            'headers' => array(
                'Authorization' => 'Basic ' . base64_encode( $secret_key . ':' ),
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json'
            ),
            'body'    => wp_json_encode( $payload ),
            'timeout' => 30
        ) );

        if ( is_wp_error( $response ) ) {
            $logger->error( 'Erro na chamada wp_remote_post Pix: ' . $response->get_error_message(), $ctx );
            wc_add_notice( 'Erro ao conectar com processador de pagamentos: ' . $response->get_error_message(), 'error' );
            return;
        }

        $body = wp_remote_retrieve_body( $response );
        $code = wp_remote_retrieve_response_code( $response );
        $data = json_decode( $body, true );

        $logger->debug( 'Resposta Pix Pagar.me V5 (Code ' . $code . '): ' . $body, $ctx );

        if ( $code === 200 && isset( $data['status'] ) ) {
            $charge = isset( $data['charges'][0] ) ? $data['charges'][0] : null;
            $transaction = ($charge && isset( $charge['last_transaction'] )) ? $charge['last_transaction'] : null;

            if ( $transaction && isset( $transaction['qr_code'] ) && isset( $transaction['qr_code_url'] ) ) {
                
                // Salva os dados do Pix nos metadados do pedido
                update_post_meta( $order_id, '_pagarme_pix_qr_code', sanitize_text_field( $transaction['qr_code'] ) );
                update_post_meta( $order_id, '_pagarme_pix_qr_code_url', esc_url_raw( $transaction['qr_code_url'] ) );
                
                $order->update_status( 'pending', __( 'Aguardando pagamento do Pix via Pagar.me.', 'plantaja-pagarme-split' ) );
                
                WC()->cart->empty_cart();

                return array(
                    'result'   => 'success',
                    'redirect' => $this->get_return_url( $order )
                );
            } else {
                $failure_msg = '';
                if ( $charge && isset( $charge['status'] ) && $charge['status'] === 'failed' ) {
                    if ( isset( $charge['last_transaction']['gateway_response']['errors'][0]['message'] ) ) {
                        $failure_msg = $charge['last_transaction']['gateway_response']['errors'][0]['message'];
                    }
                }

                $logger->error( 'Transacao Pix nao retornou QR Code. ID do pedido: ' . $order_id . ( $failure_msg ? ' | Motivo: ' . $failure_msg : '' ), $ctx );

                if ( ! empty( $failure_msg ) ) {
                    wc_add_notice( 'Erro: O processador não gerou os dados do Pix (' . $failure_msg . '). Tente outro método.', 'error' );
                } else {
                    wc_add_notice( 'Erro: O processador não gerou os dados do Pix. Tente outro método.', 'error' );
                }
                return;
            }
        } else {
            $error_msg = isset( $data['message'] ) ? $data['message'] : 'Erro desconhecido ao processar pagamento via Pix.';
            $logger->error( 'Erro retornado pela API Pagar.me (Pix): ' . $error_msg, $ctx );
            wc_add_notice( 'Falha no processamento: ' . $error_msg, 'error' );
            return;
        }
    }

    /**
     * Renderiza o QR Code e Copia e Cola na tela de obrigado
     */
    public function thankyou_page_content( $order_id ) {
        $qr_code     = get_post_meta( $order_id, '_pagarme_pix_qr_code', true );
        $qr_code_url = get_post_meta( $order_id, '_pagarme_pix_qr_code_url', true );

        if ( ! $qr_code ) {
            return;
        }
        ?>
        <div class="pagarme-pix-details" style="text-align: center; margin: 30px 0; padding: 20px; border: 2px dashed #e5e5e5; border-radius: 8px; background: #fafafa;">
            <h2><?php _e( 'Pagamento via Pix', 'plantaja-pagarme-split' ); ?></h2>
            <p><?php _e( 'Escaneie o QR Code abaixo com o aplicativo do seu banco para finalizar a compra:', 'plantaja-pagarme-split' ); ?></p>
            
            <div style="margin: 20px 0;">
                <img src="<?php echo esc_url( $qr_code_url ); ?>" alt="QR Code Pix" style="max-width: 250px; border: 1px solid #ddd; padding: 5px; background: #fff;" />
            </div>

            <p><strong><?php _e( 'Ou utilize o Pix Copia e Cola:', 'plantaja-pagarme-split' ); ?></strong></p>
            <div style="display: flex; gap: 8px; max-width: 500px; margin: 0 auto;">
                <input type="text" id="pagarme-pix-payload" readonly value="<?php echo esc_attr( $qr_code ); ?>" style="width: 100%; padding: 10px; font-family: monospace; font-size: 12px; border: 1.5px solid #ccc; border-radius: 4px; background: #eee;" />
                <button type="button" onclick="navigator.clipboard.writeText(document.getElementById('pagarme-pix-payload').value); alert('Código Pix Copiado!');" style="padding: 10px 16px; background: #222; color: #fff; border: none; border-radius: 4px; cursor: pointer; font-weight: 600;">
                    <?php _e( 'Copiar', 'plantaja-pagarme-split' ); ?>
                </button>
            </div>
        </div>
        <?php
    }

    /**
     * Insere os dados de Pix no e-mail enviado ao cliente
     */
    public function email_content( $order, $sent_to_admin, $plain_text, $email ) {
        if ( $sent_to_admin ) {
            return;
        }

        $order_id = $order->get_id();
        if ( $order->get_payment_method() !== $this->id ) {
            return;
        }

        $qr_code     = get_post_meta( $order_id, '_pagarme_pix_qr_code', true );
        $qr_code_url = get_post_meta( $order_id, '_pagarme_pix_qr_code_url', true );

        if ( ! $qr_code ) {
            return;
        }

        if ( $plain_text ) {
            echo "\n" . __( 'PAGAMENTO VIA PIX', 'plantaja-pagarme-split' ) . "\n";
            echo __( 'Código Pix Copia e Cola:', 'plantaja-pagarme-split' ) . "\n";
            echo $qr_code . "\n\n";
        } else {
            ?>
            <div style="margin-bottom: 30px; padding: 15px; border: 1px dashed #e5e5e5; background: #fafafa; text-align: center;">
                <h3><?php _e( 'Pagamento via Pix', 'plantaja-pagarme-split' ); ?></h3>
                <p><?php _e( 'Efetue o pagamento utilizando o QR Code Pix ou copiando o código abaixo no seu banco:', 'plantaja-pagarme-split' ); ?></p>
                <div style="margin: 15px 0;">
                    <img src="<?php echo esc_url( $qr_code_url ); ?>" alt="QR Code Pix" style="max-width: 200px; display: inline-block;" />
                </div>
                <p><strong><?php _e( 'Pix Copia e Cola:', 'plantaja-pagarme-split' ); ?></strong></p>
                <p style="word-break: break-all; font-family: monospace; font-size: 11px; padding: 10px; border: 1px solid #ddd; background: #fff; max-width: 500px; margin: 0 auto;">
                    <?php echo esc_html( $qr_code ); ?>
                </p>
            </div>
            <?php
        }
    }
}
