<?php
/**
 * WooCommerce Payment Gateway for Pagar.me V5 Split (Credit Card)
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WC_Gateway_PlantaJa_Pagarme_Split extends WC_Payment_Gateway {

    public function __construct() {
        $this->id                 = 'plantaja_pagarme_split';
        $this->icon               = '';
        $this->has_fields         = true;
        $this->method_title       = __( 'Pagar.me Cartão de Crédito (Split)', 'plantaja-pagarme-split' );
        $this->method_description = __( 'Processa pagamentos via Cartão de Crédito com Split automático e parcelas para os vendedores do Dokan via Pagar.me V5.', 'plantaja-pagarme-split' );

        $this->init_form_fields();
        $this->init_settings();

        $this->title       = $this->get_option( 'title' );
        $this->description = $this->get_option( 'description' );

        add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
    }

    public function init_form_fields() {
        $this->form_fields = array(
            'enabled' => array(
                'title'   => __( 'Ativar/Desativar', 'plantaja-pagarme-split' ),
                'type'    => 'checkbox',
                'label'   => __( 'Ativar Pagar.me Cartão de Crédito', 'plantaja-pagarme-split' ),
                'default' => 'yes'
            ),
            'title' => array(
                'title'       => __( 'Título', 'plantaja-pagarme-split' ),
                'type'        => 'text',
                'description' => __( 'O título que o usuário vê durante o checkout.', 'plantaja-pagarme-split' ),
                'default'     => __( 'Cartão de Crédito (Pagar.me)', 'plantaja-pagarme-split' ),
                'desc_tip'    => true,
            ),
            'description' => array(
                'title'       => __( 'Descrição', 'plantaja-pagarme-split' ),
                'type'        => 'textarea',
                'description' => __( 'Descrição do método de pagamento.', 'plantaja-pagarme-split' ),
                'default'     => __( 'Pague com segurança utilizando seu cartão de crédito.', 'plantaja-pagarme-split' )
            ),
            'max_installments' => array(
                'title'       => __( 'Número Máximo de Parcelas', 'plantaja-pagarme-split' ),
                'type'        => 'select',
                'description' => __( 'Limite máximo de parcelas permitidas no checkout.', 'plantaja-pagarme-split' ),
                'default'     => '12',
                'options'     => array(
                    '1'  => '1x',
                    '2'  => '2x',
                    '3'  => '3x',
                    '4'  => '4x',
                    '5'  => '5x',
                    '6'  => '6x',
                    '7'  => '7x',
                    '8'  => '8x',
                    '9'  => '9x',
                    '10' => '10x',
                    '11' => '11x',
                    '12' => '12x',
                )
            ),
            'free_installments' => array(
                'title'       => __( 'Parcelas sem Juros', 'plantaja-pagarme-split' ),
                'type'        => 'select',
                'description' => __( 'Até quantas parcelas não terão juros aplicados.', 'plantaja-pagarme-split' ),
                'default'     => '3',
                'options'     => array(
                    '1'  => '1x',
                    '2'  => '2x',
                    '3'  => '3x',
                    '4'  => '4x',
                    '5'  => '5x',
                    '6'  => '6x',
                    '7'  => '7x',
                    '8'  => '8x',
                    '9'  => '9x',
                    '10' => '10x',
                    '11' => '11x',
                    '12' => '12x',
                )
            ),
            'interest_rate' => array(
                'title'       => __( 'Taxa de Juros Mensal (%)', 'plantaja-pagarme-split' ),
                'type'        => 'text',
                'description' => __( 'Taxa de juros simples aplicada por parcela após o limite de parcelas sem juros.', 'plantaja-pagarme-split' ),
                'default'     => '1.99',
                'desc_tip'    => true
            )
        );
    }

    /**
     * Renderiza o formulário de cartão no frontend
     */
    public function payment_fields() {
        if ( $this->description ) {
            echo wpautop( wptexturize( $this->description ) );
        }

        $public_key = trim( get_option( 'plantaja_pagarme_public_key' ) );

        if ( empty( $public_key ) ) {
            echo '<p style="color:red;">O Pagar.me Split não está configurado corretamente (Chave Pública ausente nas configurações de admin do WooCommerce).</p>';
            return;
        }

        // Calcula as opções de parcelamento
        $max_installments  = absint( $this->get_option( 'max_installments', 12 ) );
        $free_installments = absint( $this->get_option( 'free_installments', 3 ) );
        $interest_rate     = (float) $this->get_option( 'interest_rate', 1.99 );

        $cart_total = (float) WC()->cart->get_total( 'edit' );
        $installment_options = array();

        for ( $i = 1; $i <= $max_installments; $i++ ) {
            if ( $i <= $free_installments ) {
                $inst_amount = $cart_total / $i;
                $installment_options[$i] = sprintf( '%dx de %s (Sem Juros)', $i, wp_strip_all_tags( wc_price( $inst_amount ) ) );
            } else {
                $interest_pct = ($interest_rate / 100) * $i;
                $inst_total = $cart_total * (1 + $interest_pct);
                $inst_amount = $inst_total / $i;
                $installment_options[$i] = sprintf( '%dx de %s (Com Juros de %s%% a.m.)', $i, wp_strip_all_tags( wc_price( $inst_amount ) ), $interest_rate );
            }
        }
        ?>
        <style>
            #plantaja-pagarme-form {
                display: flex;
                flex-direction: column;
                gap: 12px;
                margin-bottom: 20px;
                font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            }
            .pagarme-field-label {
                font-size: 12px;
                font-weight: 600;
                color: #555;
                margin-bottom: 4px;
                display: block;
            }
            .pagarme-input {
                border: 1.5px solid #d3ccd3;
                padding: 10px 12px;
                border-radius: 6px;
                background: #fff;
                height: 44px;
                width: 100%;
                box-sizing: border-box;
                font-size: 14px;
                transition: border-color 0.2s;
                outline: none;
            }
            .pagarme-input:focus {
                border-color: #3f51b5;
                box-shadow: 0 0 0 3px rgba(63,81,181,0.12);
            }
            .pagarme-row { display: flex; gap: 12px; }
            .pagarme-row > * { flex: 1; }

            /* Bandeiras do Cartão */
            .pagarme-card-brands {
                display: flex;
                gap: 8px;
                margin-top: 6px;
                margin-bottom: 6px;
            }
            .pagarme-brand-icon {
                opacity: 0.25;
                transition: all 0.2s ease-in-out;
                font-weight: 700;
                font-family: sans-serif;
                font-size: 10px;
                padding: 4px 8px;
                border-radius: 4px;
                color: #fff;
                text-transform: uppercase;
                letter-spacing: 0.5px;
                border: 1px solid rgba(0,0,0,0.1);
            }
            .pagarme-brand-icon.active {
                opacity: 1;
                transform: scale(1.08);
                box-shadow: 0 2px 4px rgba(0,0,0,0.15);
            }
            .pagarme-brand-icon.visa { background: #1a1f71; }
            .pagarme-brand-icon.mastercard { background: #eb001b; }
            .pagarme-brand-icon.amex { background: #016fd0; }
            .pagarme-brand-icon.elo { background: #f9a01b; }
            .pagarme-brand-icon.hipercard { background: #af1c24; }
        </style>

        <fieldset id="wc-plantaja-pagarme-cc-form" class="wc-credit-card-form wc-payment-form">
            <div id="plantaja-pagarme-form">
                
                <!-- Número do cartão -->
                <div>
                    <span class="pagarme-field-label">Número do cartão</span>
                    <input type="text" id="pagarme-card-number" class="pagarme-input" placeholder="0000 0000 0000 0000" maxlength="19" autocomplete="cc-number" />
                    
                    <!-- Bandeiras de Realce -->
                    <div class="pagarme-card-brands">
                        <div class="pagarme-brand-icon visa" data-brand="visa">Visa</div>
                        <div class="pagarme-brand-icon mastercard" data-brand="mastercard">Master</div>
                        <div class="pagarme-brand-icon amex" data-brand="amex">Amex</div>
                        <div class="pagarme-brand-icon elo" data-brand="elo">Elo</div>
                        <div class="pagarme-brand-icon hipercard" data-brand="hipercard">Hipercard</div>
                    </div>
                </div>

                <!-- Nome do titular -->
                <div>
                    <span class="pagarme-field-label">Nome do titular (como no cartão)</span>
                    <input type="text" id="pagarme-card-holder" class="pagarme-input" placeholder="Ex: JOÃO A SILVA" autocomplete="cc-name" />
                </div>

                <!-- Validade + CVV -->
                <div class="pagarme-row">
                    <div>
                        <span class="pagarme-field-label">Validade (MM/AAAA)</span>
                        <input type="text" id="pagarme-card-expiry" class="pagarme-input" placeholder="MM/AAAA" maxlength="7" />
                    </div>
                    <div>
                        <span class="pagarme-field-label">CVV</span>
                        <input type="text" id="pagarme-card-cvv" class="pagarme-input" placeholder="Ex: 123" maxlength="4" autocomplete="cc-csc" />
                    </div>
                </div>

                <!-- CPF do Titular -->
                <div>
                    <span class="pagarme-field-label">CPF/CNPJ do Titular</span>
                    <input type="text" id="pagarme-card-cpf" name="pagarme_cpf" class="pagarme-input" placeholder="Apenas números" maxlength="14" />
                </div>

                <!-- Opções de Parcelamento -->
                <div>
                    <span class="pagarme-field-label">Opções de Parcelamento</span>
                    <select id="pagarme-card-installments" name="pagarme_installments" class="pagarme-input">
                        <?php foreach ( $installment_options as $value => $label ) : ?>
                            <option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <input type="hidden" name="pagarme_card_token" id="pagarme_card_token" value="" />
        </fieldset>

        <script>
        (function($) {
            $(function() {
                var PUBLIC_KEY = '<?php echo esc_js( $public_key ); ?>';

                // Formatar número do cartão com espaços
                $('#pagarme-card-number').on('input', function() {
                    var val = $(this).val().replace(/\D/g, '');
                    var formatted = '';
                    for (var i = 0; i < val.length; i++) {
                        if (i > 0 && i % 4 === 0) {
                            formatted += ' ';
                        }
                        formatted += val.charAt(i);
                    }
                    $(this).val(formatted);

                    // Detecção e realce de bandeiras em tempo real
                    var cardVal = val.replace(/\s+/g, '');
                    var brand = 'unknown';

                    if (/^4/.test(cardVal)) {
                        brand = 'visa';
                    } else if (/^(5[1-5]|222[1-9]|22[3-9]|2[3-6]|27[0-1]|2720)/.test(cardVal)) {
                        brand = 'mastercard';
                    } else if (/^3[47]/.test(cardVal)) {
                        brand = 'amex';
                    } else if (/^(606282|3841)/.test(cardVal)) {
                        brand = 'hipercard';
                    } else if (/^(4011|438935|451416|504175|506699|5090|627892|636297|636368|650|6516|6550)/.test(cardVal)) {
                        brand = 'elo';
                    }

                    $('.pagarme-brand-icon').removeClass('active');
                    if (brand !== 'unknown') {
                        $('.pagarme-brand-icon.' + brand).addClass('active');
                    }
                });

                // Formatar validade MM/AAAA
                $('#pagarme-card-expiry').on('input', function() {
                    var val = $(this).val().replace(/\D/g, '');
                    if (val.length >= 2) {
                        $(this).val(val.substring(0,2) + '/' + val.substring(2,6));
                    } else {
                        $(this).val(val);
                    }
                });

                // Interceptar o clique de submit do checkout
                var $form = $('form.checkout');
                
                $form.on('checkout_place_order_plantaja_pagarme_split', function() {
                    if ($form.data('pagarme-token-ready') === true) {
                        return true;
                    }

                    var cardNumber = $('#pagarme-card-number').val().replace(/\s+/g, '');
                    var cardholderName = $('#pagarme-card-holder').val().trim();
                    var cardExpiry = $('#pagarme-card-expiry').val().trim().split('/');
                    var cvv = $('#pagarme-card-cvv').val().trim();
                    var cpf = $('#pagarme-card-cpf').val().trim();

                    if (!cardNumber || !cardholderName || cardExpiry.length !== 2 || !cvv || !cpf) {
                        alert('Por favor, preencha todos os dados do cartão de crédito.');
                        return false;
                    }

                    var expMonth = cardExpiry[0];
                    var expYear = cardExpiry[1];

                    if (expYear.length === 2) {
                        expYear = '20' + expYear;
                    }

                    $form.find('button[type="submit"]').prop('disabled', true).text('Criptografando cartão...');

                    // Chama API do Pagar.me V5 para tokenizar os dados do cartão
                    fetch('https://api.pagar.me/core/v5/tokens?appId=' + PUBLIC_KEY, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json'
                        },
                        body: JSON.stringify({
                            type: 'card',
                            card: {
                                number: cardNumber,
                                holder_name: cardholderName,
                                holder_document: cpf.replace(/\D/g, ''),
                                exp_month: parseInt(expMonth, 10),
                                exp_year: parseInt(expYear, 10),
                                cvv: cvv
                            }
                        })
                    })
                    .then(function(res) {
                        return res.json();
                    })
                    .then(function(data) {
                        if (data && data.id) {
                            $('#pagarme_card_token').val(data.id);
                            $form.data('pagarme-token-ready', true);
                            $form.find('button[type="submit"]').prop('disabled', false);
                            setTimeout(function() {
                                $form.find('button[type="submit"]').trigger('click');
                            }, 50);
                        } else {
                            var errMsg = 'Erro na tokenização do cartão.';
                            if (data && data.message) {
                                errMsg = data.message;
                            }
                            alert('Erro ao processar cartão: ' + errMsg);
                            $form.find('button[type="submit"]').prop('disabled', false).text('Finalizar Pedido');
                        }
                    })
                    .catch(function(err) {
                        alert('Falha de conexão ao validar cartão: ' + err.message);
                        $form.find('button[type="submit"]').prop('disabled', false).text('Finalizar Pedido');
                    });

                    return false; // Bloqueia o WooCommerce
                });

                $(document.body).on('checkout_error', function() {
                    $('#pagarme_card_token').val('');
                    $form.removeData('pagarme-token-ready');
                    $form.find('button[type="submit"]').prop('disabled', false);
                });
            });
        }(jQuery));
        </script>
        <?php
    }

    /**
     * Processamento do Pagamento e Regras do Split com juros simples proporcional
     */
    public function process_payment( $order_id ) {
        $order  = wc_get_order( $order_id );
        $logger = wc_get_logger();
        $ctx    = array( 'source' => 'plantaja_pagarme_split' );

        $logger->debug( '=== Iniciando Processamento de Pedido Pagar.me V5 (#' . $order_id . ') ===', $ctx );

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

        // 2. Token do cartão gerado no frontend
        $token = isset( $_POST['pagarme_card_token'] ) ? sanitize_text_field( $_POST['pagarme_card_token'] ) : '';
        if ( empty( $token ) ) {
            $logger->error( 'Token do cartão (pagarme_card_token) não recebido no POST.', $ctx );
            wc_add_notice( 'Erro: Token de pagamento não gerado. Verifique os dados do cartão.', 'error' );
            return;
        }

        // 3. Resolução do Vendedor do Dokan e seu Recipient ID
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

        // 4. Configurações de Parcelamento e Juros
        $installments      = isset( $_POST['pagarme_installments'] ) ? absint( $_POST['pagarme_installments'] ) : 1;
        $max_installments  = absint( $this->get_option( 'max_installments', 12 ) );
        $free_installments = absint( $this->get_option( 'free_installments', 3 ) );
        $interest_rate     = (float) $this->get_option( 'interest_rate', 1.99 );

        $total_base = (float) $order->get_total();
        $total_cents = round( $total_base * 100 );
        $interest_amount = 0.0;

        // Se houver juros, adiciona como taxa de juros simples no WooCommerce
        if ( $installments > $free_installments ) {
            $interest_pct = ($interest_rate / 100) * $installments;
            $interest_amount = $total_base * $interest_pct;

            // Adiciona a taxa no pedido do WooCommerce para que os totais fiquem sincronizados
            $item_fee = new WC_Order_Item_Fee();
            $item_fee->set_name( __( 'Juros de Parcelamento', 'plantaja-pagarme-split' ) );
            $item_fee->set_amount( $interest_amount );
            $item_fee->set_total( $interest_amount );
            $order->add_item( $item_fee );
            $order->calculate_totals();
            $order->save();
        }

        $total_with_interest = (float) $order->get_total();
        $total_with_interest_cents = round( $total_with_interest * 100 );

        // 5. Cálculos do Split baseados no Dokan (valores em centavos)
        $seller_earning = (float) dokan()->commission->get_earning_by_order( $order, 'seller' );
        // Nota: O Dokan calcula a comissão em cima do valor base (sem os juros).
        // Vamos extrair a proporção (ratio) original para dividir os juros proporcionalmente.
        $seller_ratio = $seller_earning / $total_base;
        $admin_ratio  = 1.0 - $seller_ratio;

        // Divide os juros proporcionalmente
        $seller_interest = $interest_amount * $seller_ratio;
        $admin_interest  = $interest_amount * $admin_ratio;

        $final_seller_amount = $seller_earning + $seller_interest;
        $final_admin_amount  = ($total_base - $seller_earning) + $admin_interest;

        $seller_cents = round( $final_seller_amount * 100 );
        $admin_cents  = $total_with_interest_cents - $seller_cents; // Garante que a soma é exata

        $logger->debug( sprintf( 'Valores Calculados (Cartão): Base=%f | Juros=%f | Total Final=%d cents | Vendedor Split=%d cents | Admin Split=%d cents', $total_base, $interest_amount, $total_with_interest_cents, $seller_cents, $admin_cents ), $ctx );

        // 6. Montagem das Split Rules (Taxa de processamento assumida 100% pelo lojista)
        $split_rules = array();

        if ( $admin_cents > 0 ) {
            $split_rules[] = array(
                'recipient_id' => $admin_recipient_id,
                'amount'       => $admin_cents,
                'type'         => 'flat',
                'options'      => array(
                    'charge_processing_fee' => false,
                    'charge_remainder_fee'  => false,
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
                    'charge_remainder_fee'  => true,
                    'liable'                => ( $admin_cents > 0 ) ? false : true
                )
            );
        }

        // 7. Dados do Comprador e CPF
        $billing_first_name = $order->get_billing_first_name();
        $billing_last_name  = $order->get_billing_last_name();
        $customer_name      = trim( $billing_first_name . ' ' . $billing_last_name );
        $customer_email     = $order->get_billing_email();

        $cpf = get_post_meta( $order_id, '_billing_cpf', true ) 
            ?: get_post_meta( $order_id, '_billing_document', true )
            ?: get_post_meta( $order_id, '_billing_cnpj', true )
            ?: get_post_meta( $order_id, '_cpf', true );
        
        $cpf = preg_replace( '/\D/', '', $cpf );
        if ( empty( $cpf ) && isset( $_POST['pagarme_cpf'] ) ) {
            $cpf = preg_replace( '/\D/', '', $_POST['pagarme_cpf'] );
        }
        if ( empty( $cpf ) ) {
            $cpf = '00000000000';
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

        // 8. Endereço de cobrança do cartão (obrigatório para V5)
        $street = $order->get_billing_address_1();
        $number = get_post_meta( $order_id, '_billing_number', true ) 
            ?: get_post_meta( $order_id, '_billing_address_1_number', true ) 
            ?: 'S/N';
        $neighborhood = get_post_meta( $order_id, '_billing_neighborhood', true ) 
            ?: get_post_meta( $order_id, '_billing_address_2_neighborhood', true ) 
            ?: 'Bairro';
        $zip_code = preg_replace( '/\D/', '', $order->get_billing_postcode() );
        $city     = $order->get_billing_city();
        $state    = $order->get_billing_state();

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

        // 9. Payload Completo para a API Pagar.me V5 (Orders)
        $payload = array(
            'code'  => (string) $order_id,
            'items' => array(
                array(
                    'amount'      => $total_with_interest_cents,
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
                    'payment_method' => 'credit_card',
                    'credit_card'    => array(
                        'recurrence'           => false,
                        'installments'         => $installments,
                        'statement_descriptor' => 'PLANTAJA',
                        'card_token'           => $token,
                        'card'                 => array(
                            'billing_address' => $billing_address
                        ),
                        'billing'              => array(
                            'name'    => $customer_name,
                            'address' => $billing_address
                        ),
                        'billing_address'      => $billing_address
                    ),
                    'split' => $split_rules
                )
            )
        );

        if ( ! empty( $phones ) ) {
            $payload['customer']['phones'] = $phones;
        }

        $logger->debug( 'Payload Pagar.me V5: ' . print_r( $payload, true ), $ctx );

        // 10. Chamada de API via POST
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
            $logger->error( 'Erro na chamada wp_remote_post: ' . $response->get_error_message(), $ctx );
            wc_add_notice( 'Erro ao conectar com processador de pagamentos: ' . $response->get_error_message(), 'error' );
            return;
        }

        $body = wp_remote_retrieve_body( $response );
        $code = wp_remote_retrieve_response_code( $response );
        $data = json_decode( $body, true );

        $logger->debug( 'Resposta Pagar.me V5 (Code ' . $code . '): ' . $body, $ctx );

        if ( $code === 200 && isset( $data['status'] ) ) {
            $charge = isset( $data['charges'][0] ) ? $data['charges'][0] : null;
            $charge_status = $charge ? $charge['status'] : 'failed';
            $charge_id     = $charge ? $charge['id'] : '';

            if ( $charge_status === 'paid' ) {
                $order->payment_complete( $charge_id );
                $order->add_order_note( sprintf( 'Pagamento Pagar.me aprovado via Split. ID Cobranca: %s', $charge_id ) );
                WC()->cart->empty_cart();
                return array(
                    'result'   => 'success',
                    'redirect' => $this->get_return_url( $order )
                );
            } elseif ( $charge_status === 'pending' || $charge_status === 'processing' ) {
                $order->update_status( 'on-hold', sprintf( 'Pagamento em análise ou pendente no Pagar.me. ID: %s', $charge_id ) );
                WC()->cart->empty_cart();
                return array(
                    'result'   => 'success',
                    'redirect' => $this->get_return_url( $order )
                );
            } else {
                $failure_msg = 'Pagamento recusado.';
                if ( isset( $charge['last_transaction']['gateway_response']['errors'][0]['message'] ) ) {
                    $failure_msg = $charge['last_transaction']['gateway_response']['errors'][0]['message'];
                }
                $logger->error( 'Transacao recusada. ID: ' . $charge_id . ' | Motivo: ' . $failure_msg, $ctx );
                wc_add_notice( 'Transação Recusada: ' . $failure_msg . ' Por favor, utilize outro cartão.', 'error' );
                return;
            }
        } else {
            $error_msg = isset( $data['message'] ) ? $data['message'] : 'Erro desconhecido ao processar pagamento.';
            if ( isset( $data['errors'] ) && is_array( $data['errors'] ) ) {
                $errors_list = array();
                foreach ( $data['errors'] as $field => $messages ) {
                    $errors_list[] = is_array( $messages ) ? implode( ', ', $messages ) : $messages;
                }
                $error_msg .= ' (' . implode( ' | ', $errors_list ) . ')';
            }
            $logger->error( 'Erro retornado pela API Pagar.me: ' . $error_msg, $ctx );
            wc_add_notice( 'Falha no processamento: ' . $error_msg, 'error' );
            return;
        }
    }
}
