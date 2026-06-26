<?php
/**
 * WooCommerce Payment Gateway for Pagar.me V5 Split (Boleto)
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WC_Gateway_PlantaJa_Pagarme_Split_Boleto extends WC_Payment_Gateway {

    public function __construct() {
        $this->id                 = 'plantaja_pagarme_split_boleto';
        $this->icon               = '';
        $this->has_fields         = false;
        $this->method_title       = __( 'Pagar.me Boleto (Split)', 'plantaja-pagarme-split' );
        $this->method_description = __( 'Processa pagamentos via Boleto Bancário com Split automático para os vendedores do Dokan via Pagar.me V5.', 'plantaja-pagarme-split' );

        $this->init_form_fields();
        $this->init_settings();

        $this->title       = $this->get_option( 'title' );
        $this->description = $this->get_option( 'description' );

        add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
        
        // Hooks para exibir Boleto na tela de obrigado e nos e-mails
        add_action( 'woocommerce_thankyou_' . $this->id, array( $this, 'thankyou_page_content' ) );
        add_action( 'woocommerce_email_before_order_table', array( $this, 'email_content' ), 10, 4 );
    }

    public function init_form_fields() {
        $this->form_fields = array(
            'enabled' => array(
                'title'   => __( 'Ativar/Desativar', 'plantaja-pagarme-split' ),
                'type'    => 'checkbox',
                'label'   => __( 'Ativar Pagar.me Boleto', 'plantaja-pagarme-split' ),
                'default' => 'yes'
            ),
            'title' => array(
                'title'       => __( 'Título', 'plantaja-pagarme-split' ),
                'type'        => 'text',
                'description' => __( 'O título que o usuário vê durante o checkout.', 'plantaja-pagarme-split' ),
                'default'     => __( 'Boleto Bancário (Pagar.me)', 'plantaja-pagarme-split' ),
                'desc_tip'    => true,
            ),
            'description' => array(
                'title'       => __( 'Descrição', 'plantaja-pagarme-split' ),
                'type'        => 'textarea',
                'description' => __( 'Descrição do método de pagamento.', 'plantaja-pagarme-split' ),
                'default'     => __( 'Pague com boleto bancário em qualquer banco ou casa lotérica.', 'plantaja-pagarme-split' )
            ),
            'due_days' => array(
                'title'       => __( 'Dias para Vencimento', 'plantaja-pagarme-split' ),
                'type'        => 'number',
                'description' => __( 'Quantidade de dias úteis para o vencimento do boleto.', 'plantaja-pagarme-split' ),
                'default'     => '3',
                'desc_tip'    => true
            ),
            'instructions' => array(
                'title'       => __( 'Instruções do Boleto', 'plantaja-pagarme-split' ),
                'type'        => 'textarea',
                'description' => __( 'Mensagem de instrução impressa no corpo do boleto (máximo 256 caracteres).', 'plantaja-pagarme-split' ),
                'default'     => __( 'Pagar até o vencimento. Não receber após a data de vencimento.', 'plantaja-pagarme-split' )
            ),
            'boleto_fee' => array(
                'title'       => __( 'Taxa do Boleto (R$)', 'plantaja-pagarme-split' ),
                'type'        => 'text',
                'description' => __( 'Valor fixo da taxa de emissão do boleto (cobrada pelo Pagar.me) que será descontada integralmente do Administrador no Split.', 'plantaja-pagarme-split' ),
                'default'     => '2.00',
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
        $ctx    = array( 'source' => 'plantaja_pagarme_split_boleto' );

        $logger->debug( '=== Iniciando Processamento de Boleto Pagar.me V5 (#' . $order_id . ') ===', $ctx );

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

        // Deduz a taxa fixa do boleto da cota de split do Administrador
        $boleto_fee = (float) $this->get_option( 'boleto_fee', '2.00' );
        $boleto_fee_cents = round( $boleto_fee * 100 );

        $final_admin_cents = $admin_cents - $boleto_fee_cents;
        $final_seller_cents = $seller_cents;

        // Se o valor do admin for menor que a taxa, o administrador absorve o prejuízo até zerar,
        // e o resto do split é preenchido para somar o valor total correto da transação
        if ( $final_admin_cents < 0 ) {
            $final_admin_cents = 0;
            $final_seller_cents = $total_cents; // Seller fica com o total restante
        }

        $logger->debug( sprintf( 'Boleto Valores Calculados: Total=%d | Vendedor=%d | Admin=%d (Taxa deduzida: %d)', $total_cents, $final_seller_cents, $final_admin_cents, $boleto_fee_cents ), $ctx );

        // 4. Montagem das Split Rules (Taxas percentuais/processamento pagas pelo lojista)
        $split_rules = array();

        if ( $final_admin_cents > 0 ) {
            $split_rules[] = array(
                'recipient_id' => $admin_recipient_id,
                'amount'       => $final_admin_cents,
                'type'         => 'flat',
                'options'      => array(
                    'charge_processing_fee' => false,
                    'charge_remainder_fee'  => true,
                    'liable'                => true
                )
            );
        }

        if ( $final_seller_cents > 0 ) {
            $split_rules[] = array(
                'recipient_id' => $seller_recipient_id,
                'amount'       => $final_seller_cents,
                'type'         => 'flat',
                'options'      => array(
                    'charge_processing_fee' => true,
                    'charge_remainder_fee'  => ( $final_admin_cents > 0 ) ? false : true,
                    'liable'                => ( $final_admin_cents > 0 ) ? false : true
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

        // Calcula a data de vencimento
        $due_days = absint( $this->get_option( 'due_days', 3 ) );
        $due_date = date( 'Y-m-d\TH:i:s', time() + ($due_days * 24 * 60 * 60) );

        $instructions = substr( $this->get_option( 'instructions', 'Pagar ate o vencimento.' ), 0, 250 );

        // 7. Payload Completo para Boleto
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
                    'payment_method' => 'boleto',
                    'boleto' => array(
                        'instructions' => $instructions,
                        'due_at'       => $due_date
                    ),
                    'split' => $split_rules
                )
            )
        );

        if ( ! empty( $phones ) ) {
            $payload['customer']['phones'] = $phones;
        }

        $logger->debug( 'Payload Boleto Pagar.me V5: ' . print_r( $payload, true ), $ctx );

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
            $logger->error( 'Erro na chamada wp_remote_post Boleto: ' . $response->get_error_message(), $ctx );
            wc_add_notice( 'Erro ao conectar com processador de pagamentos: ' . $response->get_error_message(), 'error' );
            return;
        }

        $body = wp_remote_retrieve_body( $response );
        $code = wp_remote_retrieve_response_code( $response );
        $data = json_decode( $body, true );

        $logger->debug( 'Resposta Boleto Pagar.me V5 (Code ' . $code . '): ' . $body, $ctx );

        if ( $code === 200 && isset( $data['status'] ) ) {
            $charge = isset( $data['charges'][0] ) ? $data['charges'][0] : null;
            $transaction = ($charge && isset( $charge['last_transaction'] )) ? $charge['last_transaction'] : null;

            if ( $transaction && isset( $transaction['pdf'] ) && isset( $transaction['line'] ) ) {
                
                // Salva os dados do Boleto nos metadados do pedido
                update_post_meta( $order_id, '_pagarme_boleto_pdf', esc_url_raw( $transaction['pdf'] ) );
                update_post_meta( $order_id, '_pagarme_boleto_line', sanitize_text_field( $transaction['line'] ) );
                
                $order->update_status( 'pending', __( 'Aguardando pagamento do Boleto via Pagar.me.', 'plantaja-pagarme-split' ) );
                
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

                $logger->error( 'Transacao Boleto nao retornou PDF/Linha. ID do pedido: ' . $order_id . ( $failure_msg ? ' | Motivo: ' . $failure_msg : '' ), $ctx );

                if ( ! empty( $failure_msg ) ) {
                    wc_add_notice( 'Erro: O processador não gerou o boleto bancário (' . $failure_msg . '). Tente outro método.', 'error' );
                } else {
                    wc_add_notice( 'Erro: O processador não gerou o boleto bancário. Tente outro método.', 'error' );
                }
                return;
            }
        } else {
            $error_msg = isset( $data['message'] ) ? $data['message'] : 'Erro desconhecido ao processar pagamento via Boleto.';
            $logger->error( 'Erro retornado pela API Pagar.me (Boleto): ' . $error_msg, $ctx );
            wc_add_notice( 'Falha no processamento: ' . $error_msg, 'error' );
            return;
        }
    }

    /**
     * Exibe o boleto para impressão/cópia da linha digitável na tela de obrigado
     */
    public function thankyou_page_content( $order_id ) {
        $pdf  = get_post_meta( $order_id, '_pagarme_boleto_pdf', true );
        $line = get_post_meta( $order_id, '_pagarme_boleto_line', true );

        if ( ! $pdf ) {
            return;
        }
        ?>
        <div class="pagarme-boleto-details" style="text-align: center; margin: 30px 0; padding: 20px; border: 2px dashed #e5e5e5; border-radius: 8px; background: #fafafa;">
            <h2><?php _e( 'Boleto Bancário Gerado', 'plantaja-pagarme-split' ); ?></h2>
            <p><?php _e( 'Clique no botão abaixo para visualizar ou imprimir seu boleto bancário:', 'plantaja-pagarme-split' ); ?></p>
            
            <div style="margin: 20px 0;">
                <a href="<?php echo esc_url( $pdf ); ?>" target="_blank" style="display: inline-block; padding: 12px 24px; background: #0073aa; color: #fff; text-decoration: none; border-radius: 4px; font-weight: bold; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
                    <?php _e( 'Visualizar / Imprimir Boleto', 'plantaja-pagarme-split' ); ?>
                </a>
            </div>

            <p><strong><?php _e( 'Ou copie a linha digitável do boleto:', 'plantaja-pagarme-split' ); ?></strong></p>
            <div style="display: flex; gap: 8px; max-width: 500px; margin: 0 auto;">
                <input type="text" id="pagarme-boleto-line-code" readonly value="<?php echo esc_attr( $line ); ?>" style="width: 100%; padding: 10px; font-family: monospace; font-size: 12px; border: 1.5px solid #ccc; border-radius: 4px; background: #eee;" />
                <button type="button" onclick="navigator.clipboard.writeText(document.getElementById('pagarme-boleto-line-code').value); alert('Linha digitável copiada!');" style="padding: 10px 16px; background: #222; color: #fff; border: none; border-radius: 4px; cursor: pointer; font-weight: 600;">
                    <?php _e( 'Copiar', 'plantaja-pagarme-split' ); ?>
                </button>
            </div>
        </div>
        <?php
    }

    /**
     * Insere os dados do boleto no e-mail enviado ao cliente
     */
    public function email_content( $order, $sent_to_admin, $plain_text, $email ) {
        if ( $sent_to_admin ) {
            return;
        }

        $order_id = $order->get_id();
        if ( $order->get_payment_method() !== $this->id ) {
            return;
        }

        $pdf  = get_post_meta( $order_id, '_pagarme_boleto_pdf', true );
        $line = get_post_meta( $order_id, '_pagarme_boleto_line', true );

        if ( ! $pdf ) {
            return;
        }

        if ( $plain_text ) {
            echo "\n" . __( 'PAGAMENTO VIA BOLETO BANCÁRIO', 'plantaja-pagarme-split' ) . "\n";
            echo __( 'Código de Linha Digitável:', 'plantaja-pagarme-split' ) . "\n";
            echo $line . "\n";
            echo __( 'Link do PDF do Boleto:', 'plantaja-pagarme-split' ) . "\n";
            echo $pdf . "\n\n";
        } else {
            ?>
            <div style="margin-bottom: 30px; padding: 15px; border: 1px dashed #e5e5e5; background: #fafafa; text-align: center;">
                <h3><?php _e( 'Pagamento via Boleto Bancário', 'plantaja-pagarme-split' ); ?></h3>
                <p><?php _e( 'Clique no link abaixo para baixar seu boleto ou utilize a linha digitável para pagamento:', 'plantaja-pagarme-split' ); ?></p>
                <div style="margin: 15px 0;">
                    <a href="<?php echo esc_url( $pdf ); ?>" target="_blank" style="display: inline-block; padding: 10px 20px; background: #0073aa; color: #fff; text-decoration: none; border-radius: 4px; font-weight: bold;">
                        <?php _e( 'Baixar Boleto PDF', 'plantaja-pagarme-split' ); ?>
                    </a>
                </div>
                <p><strong><?php _e( 'Linha Digitável:', 'plantaja-pagarme-split' ); ?></strong></p>
                <p style="word-break: break-all; font-family: monospace; font-size: 11px; padding: 10px; border: 1px solid #ddd; background: #fff; max-width: 500px; margin: 0 auto;">
                    <?php echo esc_html( $line ); ?>
                </p>
            </div>
            <?php
        }
    }
}
