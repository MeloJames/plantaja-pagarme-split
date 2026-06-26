<?php
/**
 * Dokan Seller Dashboard Pagar.me Recipient Integration
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PlantaJa_Pagarme_Seller_Recipient {

    public function __construct() {
        // Adiciona aba no dashboard do Dokan
        add_filter( 'dokan_get_dashboard_nav', array( $this, 'add_dashboard_nav' ), 20 );
        
        // Renderiza o conteúdo da aba
        add_action( 'dokan_load_custom_template', array( $this, 'load_pagarme_template' ) );
        
        // Define a query var
        add_filter( 'dokan_query_var_filter', array( $this, 'register_query_var' ) );
        
        // Intercepta envio de formulários
        add_action( 'template_redirect', array( $this, 'handle_recipient_submission' ) );
        add_action( 'template_redirect', array( $this, 'handle_recipient_disconnect' ) );
    }

    /**
     * Adiciona a aba no dashboard Dokan
     */
    public function add_dashboard_nav( $urls ) {
        $urls['pagarme'] = array(
            'title' => __( 'Pagar.me', 'plantaja-pagarme-split' ),
            'icon'  => '<i class="fas fa-credit-card"></i>',
            'url'   => dokan_get_navigation_url( 'pagarme' ),
            'pos'   => 55
        );
        return $urls;
    }

    /**
     * Registra a variável de consulta para a rota
     */
    public function register_query_var( $query_vars ) {
        $query_vars[] = 'pagarme';
        return $query_vars;
    }

    /**
     * Carrega o template correspondente
     */
    public function load_pagarme_template( $query_vars ) {
        if ( isset( $query_vars['pagarme'] ) ) {
            $this->render_recipient_page();
        }
    }

    /**
     * Renderiza a página
     */
    public function render_recipient_page() {
        $seller_id = get_current_user_id();
        if ( ! $seller_id || ! dokan_is_user_seller( $seller_id ) ) {
            return;
        }

        $recipient_id = get_user_meta( $seller_id, '_plantaja_pagarme_recipient_id', true );
        $disconnect_url = add_query_arg( 'plantaja_pagarme_disconnect', '1', dokan_get_navigation_url( 'pagarme' ) );

        ?>
        <div class="dokan-dashboard-wrap">
            <?php dokan_get_template_part( 'global/dashboard-nav' ); ?>
            <div class="dokan-dashboard-content">
                <article class="dokan-pagarme-area">
                    <header class="dokan-dashboard-header">
                        <h1 class="entry-title"><?php _e( 'Integração Pagar.me V5', 'plantaja-pagarme-split' ); ?></h1>
                    </header>
                    
                    <div class="dokan-panel dokan-panel-default">
                        <div class="dokan-panel-heading"><strong><?php _e( 'Recebimentos via Split', 'plantaja-pagarme-split' ); ?></strong></div>
                        <div class="dokan-panel-body">
                            
                            <?php if ( isset( $_GET['success'] ) ) : ?>
                                <div class="dokan-alert dokan-alert-success">
                                    <p><?php _e( 'Conta Pagar.me configurada com sucesso!', 'plantaja-pagarme-split' ); ?></p>
                                </div>
                            <?php endif; ?>

                            <?php if ( isset( $_GET['disconnected'] ) ) : ?>
                                <div class="dokan-alert dokan-alert-danger">
                                    <p><?php _e( 'Chave Pagar.me desconectada com sucesso.', 'plantaja-pagarme-split' ); ?></p>
                                </div>
                            <?php endif; ?>

                            <?php if ( isset( $_GET['pagarme_error'] ) ) : ?>
                                <div class="dokan-alert dokan-alert-danger">
                                    <p><strong><?php _e( 'Erro na API Pagar.me:', 'plantaja-pagarme-split' ); ?></strong> <?php echo esc_html( urldecode( $_GET['pagarme_error'] ) ); ?></p>
                                </div>
                            <?php endif; ?>

                            <?php if ( $recipient_id ) : ?>
                                <div class="dokan-alert dokan-alert-success">
                                    <p><?php _e( 'Seu ID de Recebedor está configurado:', 'plantaja-pagarme-split' ); ?> <strong><code><?php echo esc_html( $recipient_id ); ?></code></strong></p>
                                </div>
                                <p style="margin-top:20px;">
                                    <a href="<?php echo esc_url( $disconnect_url ); ?>" class="dokan-btn dokan-btn-danger" style="background-color: #d9534f; border-color: #d43f3a; color: #fff;"><?php _e( 'Desconectar Conta', 'plantaja-pagarme-split' ); ?></a>
                                </p>
                            <?php else : ?>
                                <p><?php _e( 'Para receber o repasse automático de suas vendas, você precisa associar sua conta Pagar.me como Recebedor. Escolha uma das opções abaixo:', 'plantaja-pagarme-split' ); ?></p>
                                
                                <hr />
                                
                                <!-- Opção 1: Já possuo um ID de Recebedor -->
                                <h3>1. Já possuo um ID de Recebedor (re_...)</h3>
                                <form method="post" action="" class="dokan-form-horizontal" style="margin-bottom: 30px; background: #fafafa; padding: 15px; border-radius: 4px; border: 1px solid #eee;">
                                    <?php wp_nonce_field( 'plantaja_pagarme_save_id', 'pagarme_nonce' ); ?>
                                    <input type="hidden" name="action_type" value="save_existing_id" />
                                    
                                    <div class="dokan-form-group">
                                        <label class="dokan-w3 control-label" for="existing_recipient_id"><?php _e( 'ID do Recebedor', 'plantaja-pagarme-split' ); ?></label>
                                        <div class="dokan-w5">
                                            <input type="text" id="existing_recipient_id" name="existing_recipient_id" placeholder="re_xxxxxxxxxxxxxxxxx" class="dokan-form-control" required />
                                            <span class="help-block"><?php _e( 'Insira o ID de recebedor criado no painel da Pagar.me sob esta plataforma.', 'plantaja-pagarme-split' ); ?></span>
                                        </div>
                                    </div>
                                    
                                    <div class="dokan-form-group">
                                        <div class="dokan-w5 dokan-offset-3">
                                            <button type="submit" class="dokan-btn dokan-btn-theme"><?php _e( 'Vincular ID', 'plantaja-pagarme-split' ); ?></button>
                                        </div>
                                    </div>
                                </form>

                                <!-- Opção 2: Cadastro de Novos Dados Bancários -->
                                <h3>2. Criar Novo Recebedor (Cadastrar Conta Bancária)</h3>
                                <form method="post" action="" class="dokan-form-horizontal" style="background: #fafafa; padding: 15px; border-radius: 4px; border: 1px solid #eee;">
                                    <?php wp_nonce_field( 'plantaja_pagarme_create_recipient', 'pagarme_nonce' ); ?>
                                    <input type="hidden" name="action_type" value="create_new_recipient" />

                                    <h4><?php _e( 'Dados Cadastrais', 'plantaja-pagarme-split' ); ?></h4>
                                    
                                    <div class="dokan-form-group">
                                        <label class="dokan-w3 control-label" for="holder_type"><?php _e( 'Tipo de Pessoa', 'plantaja-pagarme-split' ); ?></label>
                                        <div class="dokan-w5">
                                            <select id="holder_type" name="holder_type" class="dokan-form-control">
                                                <option value="individual"><?php _e( 'Pessoa Física (CPF)', 'plantaja-pagarme-split' ); ?></option>
                                                <option value="corporation"><?php _e( 'Pessoa Jurídica (CNPJ)', 'plantaja-pagarme-split' ); ?></option>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="dokan-form-group">
                                        <label class="dokan-w3 control-label" for="holder_name"><?php _e( 'Nome do Titular / Razão Social', 'plantaja-pagarme-split' ); ?></label>
                                        <div class="dokan-w5">
                                            <input type="text" id="holder_name" name="holder_name" class="dokan-form-control" required />
                                        </div>
                                    </div>

                                    <div class="dokan-form-group">
                                        <label class="dokan-w3 control-label" for="holder_document"><?php _e( 'CPF ou CNPJ', 'plantaja-pagarme-split' ); ?></label>
                                        <div class="dokan-w5">
                                            <input type="text" id="holder_document" name="holder_document" placeholder="Apenas números" class="dokan-form-control" required />
                                        </div>
                                    </div>

                                    <div class="dokan-form-group">
                                        <label class="dokan-w3 control-label" for="holder_email"><?php _e( 'E-mail do Titular', 'plantaja-pagarme-split' ); ?></label>
                                        <div class="dokan-w5">
                                            <input type="email" id="holder_email" name="holder_email" class="dokan-form-control" required />
                                        </div>
                                    </div>

                                    <div class="dokan-form-group">
                                        <label class="dokan-w3 control-label" for="holder_phone"><?php _e( 'Telefone com DDD', 'plantaja-pagarme-split' ); ?></label>
                                        <div class="dokan-w5">
                                            <input type="text" id="holder_phone" name="holder_phone" placeholder="Ex: 11999999999" class="dokan-form-control" required />
                                        </div>
                                    </div>

                                    <div class="dokan-form-group">
                                        <label class="dokan-w3 control-label" for="holder_birthdate"><?php _e( 'Data de Nascimento', 'plantaja-pagarme-split' ); ?></label>
                                        <div class="dokan-w5">
                                            <input type="text" id="holder_birthdate" name="holder_birthdate" placeholder="DD/MM/AAAA" class="dokan-form-control" required />
                                        </div>
                                    </div>

                                    <div class="dokan-form-group">
                                        <label class="dokan-w3 control-label" for="holder_mother_name"><?php _e( 'Nome da Mãe', 'plantaja-pagarme-split' ); ?></label>
                                        <div class="dokan-w5">
                                            <input type="text" id="holder_mother_name" name="holder_mother_name" placeholder="Nome completo da mãe" class="dokan-form-control" required />
                                        </div>
                                    </div>

                                    <div class="dokan-form-group">
                                        <label class="dokan-w3 control-label" for="holder_monthly_income"><?php _e( 'Renda/Faturamento Mensal (R$)', 'plantaja-pagarme-split' ); ?></label>
                                        <div class="dokan-w5">
                                            <input type="number" id="holder_monthly_income" name="holder_monthly_income" placeholder="Ex: 5000" class="dokan-form-control" required />
                                        </div>
                                    </div>

                                    <div class="dokan-form-group">
                                        <label class="dokan-w3 control-label" for="holder_professional_occupation"><?php _e( 'Profissão / Área de Atuação', 'plantaja-pagarme-split' ); ?></label>
                                        <div class="dokan-w5">
                                            <input type="text" id="holder_professional_occupation" name="holder_professional_occupation" placeholder="Ex: Vendedor, Produtor" class="dokan-form-control" required />
                                        </div>
                                    </div>

                                    <hr />
                                    <h4><?php _e( 'Endereço Residencial (Titular)', 'plantaja-pagarme-split' ); ?></h4>
                                    
                                    <div class="dokan-form-group">
                                        <label class="dokan-w3 control-label" for="holder_zip_code"><?php _e( 'CEP', 'plantaja-pagarme-split' ); ?></label>
                                        <div class="dokan-w5">
                                            <input type="text" id="holder_zip_code" name="holder_zip_code" placeholder="Ex: 01001-000" class="dokan-form-control" maxlength="9" required />
                                        </div>
                                    </div>

                                    <div class="dokan-form-group">
                                        <label class="dokan-w3 control-label" for="holder_street"><?php _e( 'Logradouro / Rua', 'plantaja-pagarme-split' ); ?></label>
                                        <div class="dokan-w5">
                                            <input type="text" id="holder_street" name="holder_street" placeholder="Rua, Av, etc." class="dokan-form-control" required />
                                        </div>
                                    </div>

                                    <div class="dokan-form-group">
                                        <label class="dokan-w3 control-label" for="holder_street_number"><?php _e( 'Número', 'plantaja-pagarme-split' ); ?></label>
                                        <div class="dokan-w5">
                                            <input type="text" id="holder_street_number" name="holder_street_number" placeholder="Ex: 123 ou S/N" class="dokan-form-control" required />
                                        </div>
                                    </div>

                                    <div class="dokan-form-group">
                                        <label class="dokan-w3 control-label" for="holder_complement"><?php _e( 'Complemento', 'plantaja-pagarme-split' ); ?></label>
                                        <div class="dokan-w5">
                                            <input type="text" id="holder_complement" name="holder_complement" placeholder="Apto, Bloco, etc." class="dokan-form-control" />
                                        </div>
                                    </div>

                                    <div class="dokan-form-group">
                                        <label class="dokan-w3 control-label" for="holder_neighborhood"><?php _e( 'Bairro', 'plantaja-pagarme-split' ); ?></label>
                                        <div class="dokan-w5">
                                            <input type="text" id="holder_neighborhood" name="holder_neighborhood" placeholder="Bairro" class="dokan-form-control" required />
                                        </div>
                                    </div>

                                    <div class="dokan-form-group">
                                        <label class="dokan-w3 control-label" for="holder_city"><?php _e( 'Cidade', 'plantaja-pagarme-split' ); ?></label>
                                        <div class="dokan-w5">
                                            <input type="text" id="holder_city" name="holder_city" placeholder="Cidade" class="dokan-form-control" required />
                                        </div>
                                    </div>

                                    <div class="dokan-form-group">
                                        <label class="dokan-w3 control-label" for="holder_state"><?php _e( 'Estado / UF', 'plantaja-pagarme-split' ); ?></label>
                                        <div class="dokan-w5">
                                            <input type="text" id="holder_state" name="holder_state" placeholder="Ex: SP" maxlength="2" class="dokan-form-control" required />
                                        </div>
                                    </div>

                                    <div class="dokan-form-group">
                                        <label class="dokan-w3 control-label" for="holder_reference_point"><?php _e( 'Ponto de Referência', 'plantaja-pagarme-split' ); ?></label>
                                        <div class="dokan-w5">
                                            <input type="text" id="holder_reference_point" name="holder_reference_point" placeholder="Ex: Próximo ao mercado" class="dokan-form-control" required />
                                        </div>
                                    </div>

                                    <hr />
                                    <h4><?php _e( 'Dados Bancários', 'plantaja-pagarme-split' ); ?></h4>

                                    <div class="dokan-form-group">
                                        <label class="dokan-w3 control-label" for="bank_code"><?php _e( 'Código do Banco', 'plantaja-pagarme-split' ); ?></label>
                                        <div class="dokan-w5">
                                            <input type="text" id="bank_code" name="bank_code" placeholder="Ex: 341 (Itaú), 001 (BB)" class="dokan-form-control" maxlength="3" required />
                                        </div>
                                    </div>

                                    <div class="dokan-form-group">
                                        <label class="dokan-w3 control-label" for="branch_number"><?php _e( 'Agência', 'plantaja-pagarme-split' ); ?></label>
                                        <div class="dokan-w5">
                                            <input type="text" id="branch_number" name="branch_number" placeholder="Ex: 1234" class="dokan-form-control" required />
                                        </div>
                                    </div>

                                    <div class="dokan-form-group">
                                        <label class="dokan-w3 control-label" for="branch_check_digit"><?php _e( 'Dígito da Agência', 'plantaja-pagarme-split' ); ?></label>
                                        <div class="dokan-w5">
                                            <input type="text" id="branch_check_digit" name="branch_check_digit" placeholder="Ex: 0 (se houver)" class="dokan-form-control" maxlength="1" />
                                        </div>
                                    </div>

                                    <div class="dokan-form-group">
                                        <label class="dokan-w3 control-label" for="account_number"><?php _e( 'Número da Conta', 'plantaja-pagarme-split' ); ?></label>
                                        <div class="dokan-w5">
                                            <input type="text" id="account_number" name="account_number" placeholder="Ex: 54321" class="dokan-form-control" required />
                                        </div>
                                    </div>

                                    <div class="dokan-form-group">
                                        <label class="dokan-w3 control-label" for="account_check_digit"><?php _e( 'Dígito Verificador (DV)', 'plantaja-pagarme-split' ); ?></label>
                                        <div class="dokan-w5">
                                            <input type="text" id="account_check_digit" name="account_check_digit" placeholder="Ex: 9" class="dokan-form-control" maxlength="2" required />
                                        </div>
                                    </div>

                                    <div class="dokan-form-group">
                                        <label class="dokan-w3 control-label" for="bank_account_type"><?php _e( 'Tipo de Conta', 'plantaja-pagarme-split' ); ?></label>
                                        <div class="dokan-w5">
                                            <select id="bank_account_type" name="bank_account_type" class="dokan-form-control">
                                                <option value="checking"><?php _e( 'Conta Corrente', 'plantaja-pagarme-split' ); ?></option>
                                                <option value="savings"><?php _e( 'Conta Poupança', 'plantaja-pagarme-split' ); ?></option>
                                                <option value="joint_checking"><?php _e( 'Conta Corrente Conjunta', 'plantaja-pagarme-split' ); ?></option>
                                                <option value="joint_savings"><?php _e( 'Conta Poupança Conjunta', 'plantaja-pagarme-split' ); ?></option>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="dokan-form-group">
                                        <div class="dokan-w5 dokan-offset-3">
                                            <button type="submit" class="dokan-btn dokan-btn-theme"><?php _e( 'Cadastrar e Vincular', 'plantaja-pagarme-split' ); ?></button>
                                        </div>
                                    </div>
                                </form>

        <script>
        (function($) {
            $(function() {
                // CEP Autocomplete via ViaCEP
                $('#holder_zip_code').on('blur input', function() {
                    var cep = $(this).val().replace(/\D/g, '');
                    if (cep.length === 8) {
                        var $street = $('#holder_street');
                        var $neighborhood = $('#holder_neighborhood');
                        var $city = $('#holder_city');
                        var $state = $('#holder_state');
                        
                        $street.val('Carregando...');
                        $neighborhood.val('Carregando...');
                        $city.val('Carregando...');
                        $state.val('...');

                        $.getJSON('https://viacep.com.br/ws/' + cep + '/json/', function(data) {
                            if (!data.erro) {
                                $street.val(data.logradouro);
                                $neighborhood.val(data.bairro);
                                $city.val(data.localidade);
                                $state.val(data.uf);
                                $('#holder_street_number').focus();
                            } else {
                                alert('CEP não encontrado.');
                                $street.val('');
                                $neighborhood.val('');
                                $city.val('');
                                $state.val('');
                            }
                        }).fail(function() {
                            $street.val('');
                            $neighborhood.val('');
                            $city.val('');
                            $state.val('');
                        });
                    }
                });

                // Masks helper function
                function applyMask(input, maskFn) {
                    $(input).on('input', function() {
                        var val = $(this).val();
                        var clean = val.replace(/\D/g, '');
                        $(this).val(maskFn(clean));
                    });
                }

                // CEP Mask: 00000-000
                applyMask('#holder_zip_code', function(val) {
                    if (val.length > 5) {
                        return val.substring(0, 5) + '-' + val.substring(5, 8);
                    }
                    return val;
                });

                // Phone Mask: (00) 00000-0000 or (00) 0000-0000
                applyMask('#holder_phone', function(val) {
                    val = val.substring(0, 11);
                    if (val.length > 6) {
                        if (val.length > 10) { // 11 digits: cell phone
                            return '(' + val.substring(0, 2) + ') ' + val.substring(2, 7) + '-' + val.substring(7, 11);
                        } else { // 10 digits: landline
                            return '(' + val.substring(0, 2) + ') ' + val.substring(2, 6) + '-' + val.substring(6, 10);
                        }
                    } else if (val.length > 2) {
                        return '(' + val.substring(0, 2) + ') ' + val.substring(2);
                    }
                    return val;
                });

                // Birthdate Mask: DD/MM/AAAA
                applyMask('#holder_birthdate', function(val) {
                    val = val.substring(0, 8);
                    if (val.length > 4) {
                        return val.substring(0, 2) + '/' + val.substring(2, 4) + '/' + val.substring(4, 8);
                    } else if (val.length > 2) {
                        return val.substring(0, 2) + '/' + val.substring(2);
                    }
                    return val;
                });

                // CPF/CNPJ Mask based on selected type
                function formatDocument(val, type) {
                    if (type === 'individual') {
                        // CPF: 000.000.000-00
                        val = val.substring(0, 11);
                        if (val.length > 9) {
                            return val.substring(0, 3) + '.' + val.substring(3, 6) + '.' + val.substring(6, 9) + '-' + val.substring(9, 11);
                        } else if (val.length > 6) {
                            return val.substring(0, 3) + '.' + val.substring(3, 6) + '.' + val.substring(6);
                        } else if (val.length > 3) {
                            return val.substring(0, 3) + '.' + val.substring(3);
                        }
                        return val;
                    } else {
                        // CNPJ: 00.000.000/0000-00
                        val = val.substring(0, 14);
                        if (val.length > 12) {
                            return val.substring(0, 2) + '.' + val.substring(2, 5) + '.' + val.substring(5, 8) + '/' + val.substring(8, 12) + '-' + val.substring(12, 14);
                        } else if (val.length > 8) {
                            return val.substring(0, 2) + '.' + val.substring(2, 5) + '.' + val.substring(5, 8) + '/' + val.substring(8);
                        } else if (val.length > 5) {
                            return val.substring(0, 2) + '.' + val.substring(2, 5) + '.' + val.substring(5);
                        } else if (val.length > 2) {
                            return val.substring(0, 2) + '.' + val.substring(2);
                        }
                        return val;
                    }
                }

                $('#holder_document').on('input', function() {
                    var type = $('#holder_type').val();
                    var val = $(this).val().replace(/\D/g, '');
                    $(this).val(formatDocument(val, type));
                });

                // Clear document when type changes
                $('#holder_type').on('change', function() {
                    $('#holder_document').val('');
                });
            });
        }(jQuery));
        </script>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            </div>
        </div>
        <?php
    }

    /**
     * Processa a submissão para vincular ou cadastrar recebedor
     */
    public function handle_recipient_submission() {
        if ( ! isset( $_POST['action_type'] ) || ! isset( $_POST['pagarme_nonce'] ) ) {
            return;
        }

        $seller_id = get_current_user_id();
        if ( ! $seller_id || ! dokan_is_user_seller( $seller_id ) ) {
            return;
        }

        $action = sanitize_text_field( $_POST['action_type'] );

        // 1. Vincular ID existente
        if ( $action === 'save_existing_id' && wp_verify_nonce( $_POST['pagarme_nonce'], 'plantaja_pagarme_save_id' ) ) {
            $existing_id = trim( sanitize_text_field( $_POST['existing_recipient_id'] ) );
            
            if ( strpos( $existing_id, 're_' ) !== 0 ) {
                wp_redirect( add_query_arg( 'pagarme_error', urlencode( 'O ID do recebedor deve iniciar com "re_".' ), dokan_get_navigation_url( 'pagarme' ) ) );
                exit;
            }

            update_user_meta( $seller_id, '_plantaja_pagarme_recipient_id', $existing_id );
            wp_redirect( add_query_arg( 'success', '1', dokan_get_navigation_url( 'pagarme' ) ) );
            exit;
        }

        // 2. Criar novo recebedor chamando a API do Pagar.me V5
        if ( $action === 'create_new_recipient' && wp_verify_nonce( $_POST['pagarme_nonce'], 'plantaja_pagarme_create_recipient' ) ) {
            $secret_key = trim( get_option( 'plantaja_pagarme_secret_key' ) );
            if ( empty( $secret_key ) ) {
                wp_redirect( add_query_arg( 'pagarme_error', urlencode( 'O administrador ainda não configurou as chaves do Pagar.me.' ), dokan_get_navigation_url( 'pagarme' ) ) );
                exit;
            }

            // Sanitiza os campos bancários e de cadastro
            $holder_type         = sanitize_text_field( $_POST['holder_type'] );
            $holder_name         = sanitize_text_field( $_POST['holder_name'] );
            $holder_document     = preg_replace( '/\D/', '', $_POST['holder_document'] );
            $holder_email        = sanitize_email( $_POST['holder_email'] );
            $holder_phone        = preg_replace( '/\D/', '', $_POST['holder_phone'] );
            
            // Novos campos KYC Pessoa Física
            $holder_birthdate               = sanitize_text_field( $_POST['holder_birthdate'] );
            $holder_mother_name             = sanitize_text_field( $_POST['holder_mother_name'] );
            $holder_monthly_income          = sanitize_text_field( $_POST['holder_monthly_income'] );
            $holder_professional_occupation = sanitize_text_field( $_POST['holder_professional_occupation'] );
            
            // Campos de endereço
            $holder_zip_code        = preg_replace( '/\D/', '', $_POST['holder_zip_code'] );
            $holder_street          = sanitize_text_field( $_POST['holder_street'] );
            $holder_street_number   = sanitize_text_field( $_POST['holder_street_number'] );
            $holder_complement      = sanitize_text_field( $_POST['holder_complement'] );
            $holder_neighborhood    = sanitize_text_field( $_POST['holder_neighborhood'] );
            $holder_city            = sanitize_text_field( $_POST['holder_city'] );
            $holder_state           = sanitize_text_field( $_POST['holder_state'] );
            $holder_reference_point = sanitize_text_field( $_POST['holder_reference_point'] );

            $bank_code           = preg_replace( '/\D/', '', $_POST['bank_code'] );
            $branch_number       = preg_replace( '/\D/', '', $_POST['branch_number'] );
            $branch_check_digit  = sanitize_text_field( $_POST['branch_check_digit'] );
            $account_number      = preg_replace( '/\D/', '', $_POST['account_number'] );
            $account_check_digit = sanitize_text_field( $_POST['account_check_digit'] );
            $bank_account_type   = sanitize_text_field( $_POST['bank_account_type'] );

            // Mapeia o tipo de conta para o formato aceito pela API Pagar.me V5
            $mapped_account_type = 'checking';
            if ( $bank_account_type === 'savings' ) {
                $mapped_account_type = 'savings';
            } elseif ( $bank_account_type === 'joint_checking' ) {
                $mapped_account_type = 'conjunct_checking';
            } elseif ( $bank_account_type === 'joint_savings' ) {
                $mapped_account_type = 'conjunct_savings';
            }

            // Processa o telefone para DDD e número
            $ddd = '11'; // padrão fallback
            $phone_number = '999999999'; // padrão fallback
            if ( strlen( $holder_phone ) >= 10 ) {
                $ddd = substr( $holder_phone, 0, 2 );
                $phone_number = substr( $holder_phone, 2 );
            }

            // Monta o objeto de endereço
            $address = array(
                'street'          => $holder_street,
                'number'          => $holder_street_number,
                'street_number'   => $holder_street_number,
                'complement'      => $holder_complement,
                'complementary'   => $holder_complement,
                'neighborhood'    => $holder_neighborhood,
                'city'            => $holder_city,
                'state'           => $holder_state,
                'zip_code'        => $holder_zip_code,
                'zipcode'         => $holder_zip_code,
                'reference_point' => $holder_reference_point,
                'country'         => 'BR'
            );

            // Monta o objeto de conta bancária
            $default_bank_account = array(
                'holder_name'         => $holder_name,
                'holder_type'         => $holder_type === 'individual' ? 'individual' : 'company',
                'holder_document'     => $holder_document,
                'bank'                => $bank_code,
                'branch_number'       => $branch_number,
                'account_number'      => $account_number,
                'account_check_digit' => $account_check_digit,
                'type'                => $mapped_account_type
            );

            if ( ! empty( $branch_check_digit ) ) {
                $default_bank_account['branch_check_digit'] = $branch_check_digit;
            }

            // Cria o payload seguindo o padrão da API V5
            $payload = array(
                'code'                 => 'seller_' . $seller_id . '_' . time(),
                'register_information' => array(
                    'type'                    => $holder_type === 'individual' ? 'individual' : 'corporation',
                    'name'                    => $holder_name,
                    'email'                   => $holder_email,
                    'document'                => $holder_document,
                    'document_number'         => $holder_document,
                    'site_url'                => get_home_url(),
                    'phone_numbers'           => array(
                        array(
                            'ddd'    => $ddd,
                            'number' => $phone_number,
                            'type'   => 'mobile'
                        )
                    ),
                    'birthdate'               => $holder_birthdate,
                    'mother_name'             => $holder_mother_name,
                    'monthly_income'          => $holder_monthly_income,
                    'professional_occupation' => $holder_professional_occupation,
                    'address'                 => $address,
                    'main_address'            => $address
                ),
                'default_bank_account' => $default_bank_account,
                'transfer_settings' => array(
                    'transfer_enabled'  => true,
                    'transfer_interval' => 'daily',
                    'transfer_day'      => 0
                )
            );

            // Adiciona propriedades adicionais de PJ (Pessoa Jurídica) caso necessário
            if ( $holder_type !== 'individual' ) {
                $payload['register_information']['company_name'] = $holder_name;
                $payload['register_information']['trading_name'] = $holder_name;
                $payload['register_information']['annual_revenue'] = (string) ( (float) $holder_monthly_income * 12 );
                $payload['register_information']['managing_partners'] = array(
                    array(
                        'name'                               => $holder_name,
                        'email'                              => $holder_email,
                        'document'                           => $holder_document,
                        'document_number'                    => $holder_document,
                        'type'                               => 'individual',
                        'birthdate'                          => $holder_birthdate,
                        'mother_name'                        => $holder_mother_name,
                        'monthly_income'                     => $holder_monthly_income,
                        'professional_occupation'            => $holder_professional_occupation,
                        'self_declared_legal_representative' => true,
                        'address'                            => $address
                    )
                );
            }

            // POST para a API do Pagar.me V5
            $response = wp_remote_post( 'https://api.pagar.me/core/v5/recipients', array(
                'headers' => array(
                    'Authorization' => 'Basic ' . base64_encode( $secret_key . ':' ),
                    'Content-Type'  => 'application/json',
                    'Accept'        => 'application/json'
                ),
                'body'    => wp_json_encode( $payload ),
                'timeout' => 20
            ) );

            if ( is_wp_error( $response ) ) {
                wp_redirect( add_query_arg( 'pagarme_error', urlencode( 'Falha na conexão: ' . $response->get_error_message() ), dokan_get_navigation_url( 'pagarme' ) ) );
                exit;
            }

            $body = wp_remote_retrieve_body( $response );
            $code = wp_remote_retrieve_response_code( $response );
            $data = json_decode( $body, true );

            if ( $code === 200 && isset( $data['id'] ) ) {
                // Sucesso: Salva o ID do Recebedor no metadata do usuário
                update_user_meta( $seller_id, '_plantaja_pagarme_recipient_id', sanitize_text_field( $data['id'] ) );
                wp_redirect( add_query_arg( 'success', '1', dokan_get_navigation_url( 'pagarme' ) ) );
                exit;
            } else {
                // Trata erros de validação retornados pela API
                $error_msg = isset( $data['message'] ) ? $data['message'] : 'Erro desconhecido ao cadastrar o recebedor.';
                if ( isset( $data['errors'] ) && is_array( $data['errors'] ) ) {
                    $errors_list = array();
                    foreach ( $data['errors'] as $field => $messages ) {
                        $errors_list[] = is_array( $messages ) ? implode( ', ', $messages ) : $messages;
                    }
                    $error_msg .= ' (' . implode( ' | ', $errors_list ) . ')';
                }
                wp_redirect( add_query_arg( 'pagarme_error', urlencode( $error_msg ), dokan_get_navigation_url( 'pagarme' ) ) );
                exit;
            }
        }
    }

    /**
     * Processa a desconexão do recebedor
     */
    public function handle_recipient_disconnect() {
        if ( isset( $_GET['plantaja_pagarme_disconnect'] ) ) {
            $seller_id = get_current_user_id();
            if ( ! $seller_id || ! dokan_is_user_seller( $seller_id ) ) {
                return;
            }

            // Remove o ID do recebedor
            delete_user_meta( $seller_id, '_plantaja_pagarme_recipient_id' );
            
            wp_redirect( add_query_arg( 'disconnected', '1', dokan_get_navigation_url( 'pagarme' ) ) );
            exit;
        }
    }
}
