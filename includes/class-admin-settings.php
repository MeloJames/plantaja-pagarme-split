<?php
/**
 * Adds a custom settings tab to WooCommerce for PlantaJá Pagar.me Split credentials.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PlantaJa_Pagarme_Admin_Settings {

    public function __construct() {
        add_filter( 'woocommerce_settings_tabs_array', array( $this, 'add_settings_tab' ), 50 );
        add_action( 'woocommerce_settings_tabs_plantaja_pagarme', array( $this, 'settings_tab' ) );
        add_action( 'woocommerce_update_options_plantaja_pagarme', array( $this, 'update_settings' ) );
    }

    public function add_settings_tab( $settings_tabs ) {
        $settings_tabs['plantaja_pagarme'] = __( 'PlantaJá Pagar.me Split', 'plantaja-pagarme-split' );
        return $settings_tabs;
    }

    public function settings_tab() {
        woocommerce_admin_fields( $this->get_settings() );
    }

    public function update_settings() {
        woocommerce_update_options( $this->get_settings() );
    }

    public function get_settings() {
        $settings = array(
            'section_title' => array(
                'name'     => __( 'Credenciais do Aplicativo Pagar.me V5', 'plantaja-pagarme-split' ),
                'type'     => 'title',
                'desc'     => 'Insira as credenciais da conta administradora (PlantaJá) para realizar o Split de Pagamentos.',
                'id'       => 'wc_settings_plantaja_pagarme_title'
            ),
            'secret_key' => array(
                'name' => __( 'Chave Secreta (Secret Key)', 'plantaja-pagarme-split' ),
                'type' => 'password',
                'desc' => __( 'Chave secreta obtida no painel Pagar.me (sk_test_... ou sk_live_...).', 'plantaja-pagarme-split' ),
                'id'   => 'plantaja_pagarme_secret_key'
            ),
            'public_key' => array(
                'name' => __( 'Chave de Criptografia (Public/Encryption Key)', 'plantaja-pagarme-split' ),
                'type' => 'text',
                'desc' => __( 'Chave pública de criptografia (pk_test_... ou pk_live_...).', 'plantaja-pagarme-split' ),
                'id'   => 'plantaja_pagarme_public_key'
            ),
            'admin_recipient_id' => array(
                'name' => __( 'ID do Recebedor Padrão (Admin Recipient)', 'plantaja-pagarme-split' ),
                'type' => 'text',
                'desc' => __( 'O ID do recebedor (re_...) da conta principal para receber a taxa de split ou saldo remanescente.', 'plantaja-pagarme-split' ),
                'id'   => 'plantaja_pagarme_admin_recipient_id'
            ),
            'section_end' => array(
                'type' => 'sectionend',
                'id' => 'wc_settings_plantaja_pagarme_end'
            )
        );

        return apply_filters( 'plantaja_pagarme_settings_fields', $settings );
    }
}
