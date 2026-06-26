<?php
/**
 * Plugin Name: PlantaJá Pagar.me Split
 * Plugin URI:  https://plantaja.com.br
 * Description: Bridge entre WooCommerce, Dokan e Pagar.me V5 API para Split de Pagamentos no Checkout Transparente.
 * Version:     1.0.0
 * Author:      PlantaJá
 * Author URI:  https://plantaja.com.br
 * Text Domain: plantaja-pagarme-split
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

// Define plugin constants
define( 'PLANTAJA_PAGARME_SPLIT_VERSION', '1.0.0' );
define( 'PLANTAJA_PAGARME_SPLIT_DIR', plugin_dir_path( __FILE__ ) );
define( 'PLANTAJA_PAGARME_SPLIT_URL', plugin_dir_url( __FILE__ ) );

/**
 * Main Plugin Class
 */
class PlantaJa_Pagarme_Split {

    /**
     * The single instance of the class.
     */
    protected static $_instance = null;

    /**
     * Main Instance.
     */
    public static function instance() {
        if ( is_null( self::$_instance ) ) {
            self::$_instance = new self();
        }
        return self::$_instance;
    }

    /**
     * Constructor.
     */
    public function __construct() {
        add_action( 'plugins_loaded', array( $this, 'init' ) );
    }

    /**
     * Initialize plugin.
     */
    public function init() {
        if ( ! class_exists( 'WooCommerce' ) || ! class_exists( 'WeDevs_Dokan' ) ) {
            add_action( 'admin_notices', array( $this, 'missing_dependencies_notice' ) );
            return;
        }

        $this->includes();
        $this->init_classes();
    }

    /**
     * Include required files.
     */
    public function includes() {
        require_once PLANTAJA_PAGARME_SPLIT_DIR . 'includes/class-admin-settings.php';
        require_once PLANTAJA_PAGARME_SPLIT_DIR . 'includes/class-seller-recipient.php';
        require_once PLANTAJA_PAGARME_SPLIT_DIR . 'includes/class-payment-gateway.php';
        require_once PLANTAJA_PAGARME_SPLIT_DIR . 'includes/class-payment-gateway-pix.php';
        require_once PLANTAJA_PAGARME_SPLIT_DIR . 'includes/class-payment-gateway-boleto.php';
        require_once PLANTAJA_PAGARME_SPLIT_DIR . 'includes/class-webhooks.php';
    }

    /**
     * Initialize classes.
     */
    public function init_classes() {
        // Inicializa as configurações de admin
        new PlantaJa_Pagarme_Admin_Settings();

        // Inicializa o gerenciamento de recebedores do vendedor
        new PlantaJa_Pagarme_Seller_Recipient();

        // Inicializa webhooks
        new PlantaJa_Pagarme_Webhooks();

        // Registra o gateway de pagamento no WooCommerce
        add_filter( 'woocommerce_payment_gateways', array( $this, 'add_pagarme_split_gateway' ) );
    }

    /**
     * Add the Gateway to WooCommerce.
     */
    public function add_pagarme_split_gateway( $methods ) {
        $methods[] = 'WC_Gateway_PlantaJa_Pagarme_Split';
        $methods[] = 'WC_Gateway_PlantaJa_Pagarme_Split_Pix';
        $methods[] = 'WC_Gateway_PlantaJa_Pagarme_Split_Boleto';
        return $methods;
    }

    /**
     * Admin notice for missing dependencies.
     */
    public function missing_dependencies_notice() {
        ?>
        <div class="error">
            <p><?php _e( 'PlantaJá Pagar.me Split necessita que o <strong>WooCommerce</strong> e o <strong>Dokan Multivendor</strong> estejam instalados e ativos.', 'plantaja-pagarme-split' ); ?></p>
        </div>
        <?php
    }
}

// Run the plugin.
PlantaJa_Pagarme_Split::instance();
