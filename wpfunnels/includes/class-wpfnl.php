<?php
/**
 * The core plugin class.
 *
 * This is used to define internationalization, admin-specific hooks, and
 * public-facing site hooks.
 *
 * Also maintains the unique identifier of this plugin as well as the current
 * version of the plugin.
 *
 * @since      1.0.0
 * @package    Wpfnl
 * @subpackage Wpfnl/includes
 * @author     RexTheme <support@rextheme.com>
 */
namespace WPFunnels;

use Wpfnl_Activator;
use Wpfnl_i18n;
use Wpfnl_Loader;
use Wpfnl_Logger;
use WPFunnels\Admin\OptinField\OptinField;
use WPFunnels\Admin\Wpfnl_Admin as Admin;
use WPFunnels\Admin\Notices\Notice;
use WPFunnels\Admin\Banner\SpecialOccasionBanner;
use WPFunnels\Admin\Banner\SetupReminderBanner;
use WPFunnels\Ajax_Handler\Ajax_Handler;
use WPFunnels\Classes\OrderBumpActions\Wpfnl_Order_Bump_Action;
use WPFunnels\Classes\TestimonialActions\Wpfnl_Testimonial_Action;
use WPFunnels\Compatibility\CartLift\Wpfnl_Cart_Lift_Compatibility;
use WPFunnels\Compatibility\SlimSeo\Wpfnl_Slim_Seo_Compatibility;
use WPFunnels\Frontend\Wpfnl_Public;
use WPFunnels\Frontend\Wpfnl_Public as Frontend;
use WPFunnels\CPT\Wpfnl_CPT as CPT;
use WPFunnels\Data_Store\Wpfnl_Funnel_Store_Data as Funnel_Store;
use WPFunnels\Data_Store\Wpfnl_Steps_Store_Data as Step_Store;
use WPFunnels\Menu\Wpfnl_Menus as Menu;
use WPFunnels\Modules\Wpfnl_Modules_Manager as Module_Manager;
use WPFunnels\Report\OptinRecorder;
use WPFunnels\Report\StatHookHandler;
use WPFunnels\Rest\Server;
// use WPFunnels\Shortcodes\Wpfnl_Shortcode;
use WPFunnels\Shortcodes\Wpfnl_Shortcodes;
use WPFunnels\Widgets\Wpfnl_Widgets_Manager as Widget_Manager;
use WPFunnels\Batch\Elementor\Wpfnl_Batch;
use WPFunnels\Meta\Wpfnl_Default_Meta;
use WPFunnels\Compatibility\Wpfnl_Compatibility;
use WPFunnels\Export\Wpfnl_Export;
use WPFunnels\Import\Wpfnl_Import;
use WPFunnels\Report\Reporting;
/**
 * The file that defines the core plugin class
 *
 * A class definition that includes attributes and functions used across both the
 * public-facing side of the site and the admin area.
 *
 * @link  https://rextheme.com
 * @since 1.0.0
 *
 * @package    Wpfnl
 * @subpackage Wpfnl/includes
 */

class Wpfnl
{

    /**
     * Instance.
     *
     * Holds the plugin instance.
     *
     * @since  1.0.0
     * @access public
     * @static
     *
     * @var Wpfnl
     */
    public static $instance = null;

    public $module_manager;

    public $admin;

    public $plugin_public;

    public $template_manager;

    public $menu;

    public $cpt;

    public $funnel_store;

    public $step_store;

    public $batch;

    public $helper;

    public $widget_manager;

    public $page_templates;


    public $order_bump_actions;

    public $testimonial_actions;

    public $meta;

    public $frontend;

    public $log;

    public $shortcodes;
    public $shortcode;


    public $export_funnel;

    public $import_funnel;

    /**
     * Admin notice object
     *
     * @var string $admin_notice
     */
    protected $admin_notice;


    /**
     * Admin banner object
     *
     * @var string $admin_banner
     */
    protected $admin_banner;

    /**
     * Setup reminder banner object
     *
     * @var SetupReminderBanner $setup_reminder_banner
     * @since 3.6.0
     */
    protected $setup_reminder_banner;

	protected $optin_field;

    /**
     * Reporting object
     *
     * @var $reporting
     *
     * @since 3.2.0
     */
    protected $reporting;

    /**
     * The loader that's responsible for maintaining and registering all hooks that power
     * the plugin.
     *
     * @since  1.0.0
     * @access protected
     * @var    Wpfnl_Loader    $loader    Maintains and registers all hooks for the plugin.
     */
    protected $loader;

    /**
     * The unique identifier of this plugin.
     *
     * @since  1.0.0
     * @access protected
     * @var    string    $plugin_name    The string used to uniquely identify this plugin.
     */
    protected $plugin_name;


    /**
	 * Object variable for Compatibility class
	 *
	 * @since
	 * @access protected
	 * @var    $compatibility
	 */
	protected $compatibility;

    /**
     * The current version of the plugin.
     *
     * @since  1.0.0
     * @access protected
     * @var    string    $version    The current version of the plugin.
     */
    protected $version;


	/**
     * Ajax handler
     *
	 * @var $ajax_handler
	 */
	protected $ajax_handler;


	/**
	 * Object variable for Cart_Lift_Compatibility class
	 *
	 * @since
	 * @access protected
	 * @var    $cart_lift
	 */
	protected $cart_lift;


    /**
	 * Object variable for Slim_Seo_Compatibility class
	 *
	 * @since
	 * @access protected
	 * @var    $slim_seo
	 */
	protected $slim_seo;


	/**
	 * StatHookHandler Object
	 *
	 * @var $stat_hooks_handler
	 * @type StatHookHandler
	 * @since 3.2.0
	 */
	protected $stat_hooks_handler;


    /**
     * OptinRecorder Object
     *
     * @var $optin_recorder
     * @type OptinRecorder
     * @since 3.2.0
     */
    protected $optin_recorder;

    /**
     * Instance.
     *
     * Ensures only one instance of the plugin class is loaded or can be loaded.
     *
     * @since  1.0.0
     * @access public
     * @static
     *
     * @return Wpfnl An instance of the class.
     */
    public static function get_instance()
    {
        if (is_null(self::$instance)) {
            self::$instance = new self();
            do_action('wpfunnels/loaded');
        }
        return self::$instance;
    }


    /**
     * Define the core functionality of the plugin.
     *
     * Set the plugin name and the plugin version that can be used throughout the plugin.
     * Load the dependencies, define the locale, and set the hooks for the admin area and
     * the public-facing side of the site.
     *
     * @since 1.0.0
     */
    public function __construct()
    {
        if (defined('WPFNL_VERSION')) {
            $this->version = WPFNL_VERSION;
        } else {
            $this->version = '1.0.0';
        }

        $this->plugin_name = 'wpfunnels';
        $this->load_dependencies();
        $this->init_rest_api();
        $this->init_setup_wizard();


        /*if( !Wpfnl_functions::is_plugin_activated('woocommerce/woocommerce.php') ) {
			add_action( 'admin_enqueue_scripts', [$this, 'enqueue_scripts'] );
			add_action( 'wp_ajax_plugin_install_success', array($this, 'plugin_install_success') );
			add_action( 'admin_notices', array('WPFunnels\Admin\Notices\Notice', 'woocommerce_dependency_notice') );
			return;
		}*/

		/**
		 * Store Checkout needs WooCommerce. While it is missing, keep the
		 * activation endpoint registered so the Store Checkout screen can
		 * install/activate WooCommerce without leaving the page.
		 *
		 * @since 3.13.1
		 */
		if ( ! Wpfnl_functions::is_wc_active() ) {
			add_action( 'wp_ajax_plugin_install_success', array( $this, 'plugin_install_success' ) );
		}

		// load core modules
		add_action( 'admin_footer', array($this, 'admin_footer_style') );
		add_action( 'wpfunnels/pro_init', array( $this, 'after_pro_plugin_init' ) );
		add_action( 'plugins_loaded', array($this, 'load_plugin'), 9 );

		// One-click OAuth connect for the MCP endpoint. Booted here, at plugin load, not in
		// init(): its Bearer token filter runs on determine_current_user, which another plugin
		// can trigger during plugins_loaded. Required directly so a stale classmap can't miss it.
		foreach ( array( 'OAuthServer', 'OAuthClients', 'OAuthTokens', 'OAuthRoutes', 'OAuthAuthorize' ) as $wpfnl_oauth_file ) {
			require_once __DIR__ . '/core/MCP/OAuth/' . $wpfnl_oauth_file . '.php';
		}
		\WPFunnels\MCP\OAuth\OAuthServer::boot();

		// MCP application passwords only authenticate the MCP endpoint. Booted at plugin
		// load for the same reason, and whether or not MCP is on: passwords created
		// earlier must stay limited.
		require_once __DIR__ . '/core/MCP/McpAppPasswords.php';
		\WPFunnels\MCP\McpAppPasswords::boot();

        $this->set_locale();
        $this->init_hooks();
    }


     /**
     * update funnel data response
     *
     * @param Array $response
     *
     * @since 1.7.8
     * @return Array $response
     */
    public function update_mint_funnel_data_response( $response ){

        $automation_steps = [];
        if( is_array($response) && !empty($response['funnel_data']['drawflow']['Home']['data']) ){
            $steps_order = $response['funnel_data']['drawflow']['Home']['data'];
            if( is_array($steps_order) ){
                foreach( $steps_order as $key=>$step ){
                    if( isset( $step['data']['step_id'] ) ){
                        $step_id = $step['data']['step_id'];
                        if( Wpfnl_functions::is_mint_mrm_active() ){
                            $automation_steps['step_'.$step_id]['data'] = [];
                        }
                    }
                }
            }
        }
        $response['automationSteps'] = $automation_steps;
        return $response;
    }


	/**
	 * Enqueue funnel admin common scripts
	 */
    public function enqueue_scripts() {
		wp_enqueue_script($this->plugin_name . '-common', WPFNL_DIR_URL . 'admin/assets/js/wpfnl-admin-common.js', [ 'jquery', 'wp-i18n', 'wp-util', 'updates' ], $this->version, true);
		wp_localize_script( $this->plugin_name. '-common', 'wpfnl_common_vars', array(
			'ajaxurl' 						=> admin_url( 'admin-ajax.php' ),
			'wpfnl_activate_plugin_nonce'	=> wp_create_nonce('wpfnl_activate_plugin_nonce')
		));

        $post_id = get_the_ID();
        $custom_css = get_post_meta( $post_id, 'rex_gutenberg_css', true );

        if ( $custom_css ) {
            wp_register_style( 'rex-gutenberg-css', false );
            wp_enqueue_style( 'rex-gutenberg-css' );
            wp_add_inline_style( 'rex-gutenberg-css', $custom_css );
        }
    }


	/**
	 * Plugin activation ajax
	 */
    public function plugin_install_success() {

		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'activate_plugins' ) ) {
			wp_send_json_error( array(
				'message'	=> __('You are not authorize to activate plugins.', 'wpfnl')
			) );
		}

		if ( ! check_ajax_referer( 'wpfnl_activate_plugin_nonce', 'security', false ) ) {
			$response_data = array( 'message' => __('Nonce verification failed', 'wpfnl') );
			wp_send_json_error( $response_data );
		}

		$plugin_init = ( isset( $_POST['plugin_init'] ) && is_string( $_POST['plugin_init'] ) ) ? sanitize_text_field( wp_unslash( $_POST['plugin_init'] ) ) : '';

		// Only WooCommerce is activated from here (Store Checkout), never any installed plugin.
		if ( 'woocommerce/woocommerce.php' !== $plugin_init ) {
			wp_send_json_error( array(
				'message'	=> __('This plugin cannot be activated from here.', 'wpfnl')
			) );
		}

		\wp_clean_plugins_cache();
		$activate = \activate_plugin( $plugin_init, '', false, true );

		if ( is_wp_error( $activate ) ) {
			wp_send_json_error(
				array(
					'success' => false,
					'message' => $activate->get_error_message(),
				)
			);
		}

		wp_send_json_success(
			array(
				'message' => __('Plugin activated successfully.', 'wpfnl'),
			)
		);
	}


    public function init_hooks() {
        $this->loader->add_action( 'init', $this, 'load_admin_modules' );
        $shortcode = new Wpfnl_Shortcodes();
		add_action( 'init', array( $shortcode, 'init') );
    }

    public function init_rest_api() {
        $this->loader->add_action( 'init', $this, 'load_rest_api' );
    }

    public function load_admin_modules() {
        $this->module_manager = new Module_Manager();
    }

    public function load_rest_api() {
        Server::instance()->init();
    }


	/**
	 * Load plugin classes
	 */
    public function load_plugin() {
		$this->batch			= new Wpfnl_Batch();
		$this->init();

		do_action( 'wpfunnels/init' );
	}

    public function init() {
        $this->admin 					= new Admin( $this->get_plugin_name(), $this->get_version() );
        $this->frontend                 = Wpfnl_Public::getInstance();
        $this->cpt                      = new CPT();
        $this->menu                     = new Menu();
        $this->funnel_store             = new Funnel_Store();
        $this->step_store               = new Step_Store();
        $this->template_manager         = new TemplateLibrary\Manager();

        $this->widget_manager           = Widget_Manager::getInstance()->init();
        $this->page_templates           = new PageTemplates\Manager();
        $this->admin_notice             = new Notice();
        $this->admin_banner             = new SpecialOccasionBanner('black-friday-2026', '2026-11-21 00:00:00', '2026-12-11 23:59:59', 'https://getwpfunnels.com/pricing/?utm_source=plugin&utm_medium=dashboard-banner-wpf&utm_campaign=bfcm2026');
        $this->setup_reminder_banner    = new SetupReminderBanner();
        $this->order_bump_actions       = new Wpfnl_Order_Bump_Action();
        $this->testimonial_actions      = new Wpfnl_Testimonial_Action();
        $this->meta                     = new Wpfnl_Default_Meta();
        $this->shortcodes				= Wpfnl_Shortcodes::getInstance()->init();
		$this->ajax_handler 			= new Ajax_Handler();
		$this->optin_field 				= new OptinField();
        $this->log	                    = Wpfnl_Logger::getInstance()->initialize_logging();
        $this->compatibility 		    = new Wpfnl_Compatibility();

        $this->stat_hooks_handler		= new StatHookHandler();
        $this->optin_recorder		    = new OptinRecorder();

		// Initialize Payment Gateway Factory
		if ( Wpfnl_functions::is_wc_active() ) {
			Gateway\Payment_Gateways_Factory::getInstance();

			// Initialize Offer Module (upsell/downsell) only if Pro is not active
			// When Pro is active, it handles offer functionality
			if ( ! Wpfnl_functions::is_wpfnl_pro_activated() ) {
				new Offer\Wpfnl_Offer();
			}

			// Store Checkout: override the WooCommerce default checkout with the
			// WPFunnels Store Checkout step (only when a step is configured).
			require_once WPFNL_DIR . 'includes/core/woocommerce/class-wpfnl-store-checkout-override.php';
			\WPFunnels\WooCommerce\Wpfnl_Store_Checkout_Override::getInstance();

			// Checkout block on funnel checkout steps, and Store API funnel orders.
			require_once WPFNL_DIR . 'includes/core/woocommerce/class-wpfnl-block-checkout.php';
			\WPFunnels\WooCommerce\Wpfnl_Block_Checkout::getInstance();
		}

        $this->export_funnel        = Wpfnl_Export::getInstance()->init_ajax();
        $this->import_funnel        = new Wpfnl_Import();

        $this->reporting	= Reporting::get_instance();
		$this->reporting->init();

		// AI copilot module: settings migration + conversation tables.
		\WPFunnels\AI\AIInit::init();

		// Tool layer: WordPress Abilities (always, when available) + the MCP
		// server for external agents (gated on the `_wpfnl_mcp_enabled` option).
		// Ability registration must NOT depend on that option — the in-plugin
		// AI copilot resolves its own tools through the same registry
		// (ToolGateway -> wp_get_abilities()), so turning off the external
		// MCP endpoint would otherwise silently leave the copilot with zero
		// tools to call.
		if ( \WPFunnels\MCP\MCPInit::abilitiesApiAvailable() ) {
			$expose_mcp_server = 'no' !== get_option( '_wpfnl_mcp_enabled', 'yes' );
			( new \WPFunnels\MCP\MCPInit() )->init( $expose_mcp_server );
		}

		Wpfnl_Activator::init();
    }



    /**
     * Load the required dependencies for this plugin.
     *
     * Include the following files that make up the plugin:
     *
     * - Wpfnl_Loader. Orchestrates the hooks of the plugin.
     * - Wpfnl_i18n. Defines internationalization functionality.
     * - Wpfnl_Admin. Defines all hooks for the admin area.
     * - Wpfnl_Public. Defines all hooks for the public side of the site.
     *
     * Create an instance of the loader which will be used to register the hooks
     * with WordPress.
     *
     * @since  1.0.0
     * @access private
     */
    private function load_dependencies()
    {

		/**
		 * Require the action scheduler
		 */
		require_once plugin_dir_path(dirname(__FILE__)) . 'vendor/woocommerce/action-scheduler/action-scheduler.php';

        /**
         * The class responsible for auto loading all files of the
         * core plugin.
         */
        require_once plugin_dir_path(dirname(__FILE__)) . 'vendor/autoload.php';

        /**
         * The class responsible for orchestrating the actions and filters of the
         * core plugin.
         */
        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/utils/class-wpfnl-loader.php';

        /**
         * The class responsible for defining internationalization functionality
         * of the plugin.
         */
        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/utils/class-wpfnl-i18n.php';

        /**
         * The class responsible for defining all actions that occur in the admin area.
         */
        require_once plugin_dir_path(dirname(__FILE__)) . 'admin/class-wpfnl-admin.php';

        /**
         * The class responsible for defining all actions that occur in the public-facing
         * side of the site.
         */
         require_once plugin_dir_path(dirname(__FILE__)) . 'public/class-wpfnl-public.php';

         /**
          * Require action scheduler for crm
          */
         //require_once plugin_dir_path(dirname(__FILE__)) . 'packages/action-scheduler/action-scheduler.php';

        $this->loader = new Wpfnl_Loader();
    }


	/**
	 * After pro plugin init action
	 */
    public function after_pro_plugin_init() {

		if ( ! is_admin() ) {
			return;
		}

		if ( version_compare( WPFNL_PRO_VERSION, WPFNL_PRO_REQUIRED_VERSION, '<' ) ) {
			add_action( 'admin_notices', array( $this, 'required_wpf_pro_notice' ) );
			add_action( 'after_plugin_row_'. WPFNL_BASE, 'wpfnl_pro_update_notice_after_plugin_row' );
		}
	}


	/**
	 * Required pro plugin notice
	 */
	public function required_wpf_pro_notice() {
		$class 		= 'notice notice-error';
		$message 	= sprintf(__("It appears you have an older version of <strong>WPFunnels Pro</strong>. This may cause some issues with the plugin's functionality. Please update <strong>WPFunnels Pro</strong> to v%s and above.","wpfnl"), WPFNL_PRO_REQUIRED_VERSION); // phpcs:ignore
		printf( '<div class="%1$s"><p>%2$s</p></div>', $class, $message );
	}


	/**
	 * Show pro dependency notice
	 * after plugin row
	 */
	public function wpfnl_pro_update_notice_after_plugin_row() {
		$message 	= sprintf(__("It appears you have an older version of <strong>WPFunnels Pro</strong>. This may cause some issues with the plugin's functionality. Please update <strong>WPFunnels Pro</strong> to v%s and above.",'wpfnl'), WPFNL_PRO_REQUIRED_VERSION ); // phpcs:ignore
		printf( '</tr><tr class="plugin-update-tr"><td colspan="5" class="plugin-update"><div class="update-message" style="background-color: #ffebe8;">%s</div></td>', $message );
	}


    /**
     * Define the locale for this plugin for internationalization.
     *
     * Uses the Wpfnl_i18n class in order to set the domain and to register the hook
     * with WordPress.
     *
     * @since  1.0.0
     * @access private
     */
    private function set_locale()
    {
        $plugin_i18n = new Wpfnl_i18n();

        $this->loader->add_action('init', $plugin_i18n, 'load_plugin_textdomain');

    }


    /**
     * Run the loader to execute all of the hooks with WordPress.
     *
     * @since 1.0.0
     */
    public function run()
    {
        $this->loader->run();
    }


    /**
     * The name of the plugin used to uniquely identify it within the context of
     * WordPress and to define internationalization functionality.
     *
     * @since  1.0.0
     * @return string    The name of the plugin.
     */
    public function get_plugin_name()
    {
        return $this->plugin_name;
    }


    /**
     * The reference to the class that orchestrates the hooks with the plugin.
     *
     * @since  1.0.0
     * @return Wpfnl_Loader    Orchestrates the hooks of the plugin.
     */
    public function get_loader()
    {
        return $this->loader;
    }


    /**
     * Retrieve the version number of the plugin.
     *
     * @since  1.0.0
     * @return string    The version number of the plugin.
     */
    public function get_version()
    {
        return $this->version;
    }


    /**
     * Render admin footer styles
     */
    public function admin_footer_style() {
        echo '<style>
            .wpfnl-notice {
                border-left-color: #dba617;
            }
            .wpfnl-notice .wpfnl-notice__content {
                padding: 10px 0;
            }

            .wpfnl-notice .notice-dismiss {
                top: 11px;
            }

            .wpfnl-notice .wpfnl-notice__content > p {
                font-weight: 600;
                margin: 0;
            }
            .wpfnl-notice .wpfnl-notice__actions {
                margin-top: 8px;
            }

            .wpfnl-notice .wpfnl-notice__content .wpfnl-notice-button {
                height: 36px;
                line-height: 36px;
                border-radius: 6px;
                color: #fff;
                font-weight: 500;
                padding: 0 20px;
                background: #6e42d3;
                display: inline-block;
                text-decoration: none;
                letter-spacing: 0.5px;
                transition: all 0.3s ease;
            }

            .wpfnl-notice .wpfnl-notice__content .wpfnl-notice-button:hover {
                background: #4C25A5;
            }
            .wpfnl-notice .wpfnl-notice__content .wpfnl-notice-button .notice-loader {
                border: 2px solid #8265c5;
                border-radius: 50%;
                border-top: 2px solid #fff;
                width: 10px;
                height: 10px;
                animation: spin 0.7s linear infinite;
                display: none;
                position: relative;
                top: 3px;
                margin-left: 9px;
            }
            @-webkit-keyframes spin {
                0% { -webkit-transform: rotate(0deg); }
                100% { -webkit-transform: rotate(360deg); }
            }

            @keyframes spin {
                0% { transform: rotate(0deg); }
                100% { transform: rotate(360deg); }
            }
        </style>';
    }


    /**
     * Init setup wizard options
     */
    public function init_setup_wizard() {
        add_action('init', array( $this, 'register_setup_wizard_page' ));
        add_action('admin_init', array($this, 'admin_redirects'));

        // Register AJAX handlers for setup wizard (needs to be available even when not on wizard page)
        \WPFunnels\Admin\SetupWizard::register_ajax_handlers();
    }


    /**
     * URL of the setup wizard.
     *
     * The wizard is a route of the React admin (src/admin/pages/SetupWizard/),
     * so moving between it and the rest of the admin costs no page load.
     *
     * @return string
     * @since  3.13.8
     */
    public static function get_setup_wizard_url() {
        return admin_url( 'admin.php?page=' . WPFNL_MAIN_PAGE_SLUG ) . '#/setup';
    }


    /**
     * Send the old setup wizard screen to its React admin route.
     *
     * `?page=wpfunnels-setup` was a PHP page of its own; links to it (and
     * bookmarks) still work, they just land on the route.
     */
    public function register_setup_wizard_page() {
        if ( ! empty( $_GET['page'] ) && 'wpfunnels-setup' === sanitize_text_field( wp_unslash( $_GET['page'] ) ) ) {
            // admin_menu, not admin_init: WordPress refuses an unregistered
            // `page` (403) between the two.
            add_action( 'admin_menu', function () {
                wp_safe_redirect( self::get_setup_wizard_url() );
                exit;
            } );
        }
    }


    /**
     * Handle redirects to setup/welcome page after install and updates.
     *
     * For setup wizard, transient must be present, the user must have access rights, and we must ignore the network/bulk plugin updaters.
     */
    public function admin_redirects()
    {
        // Setup wizard redirect.
        if (get_transient('_wpfunnels_activation_redirect')) {
            $do_redirect = true;
            // On these pages, or during these events, postpone the redirect.
            // The wizard is a route of the React admin, which also needs its
            // own capability (see Wpfnl_functions::role_permission_to_allow_wpfunnel()).
            if (wp_doing_ajax() || is_network_admin() || !current_user_can('manage_options') || !current_user_can(\WPFunnels\Wpfnl_functions::role_permission_to_allow_wpfunnel())) {
                $do_redirect = false;
            }

            if ( $do_redirect ) {
                delete_transient('_wpfunnels_activation_redirect');
                wp_safe_redirect( self::get_setup_wizard_url() );
                exit;
            }
        }
    }
}
