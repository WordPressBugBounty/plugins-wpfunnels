<?php
/**
 * Order details
 *
 * @package
 */
namespace WPFunnels\Widgets\DiviModules\Modules;

use ET_Builder_Element;
use ET_Builder_Module;
use WPFunnels\Wpfnl_functions;

class WPFNL_Order_details extends ET_Builder_Module {

    public $slug       = 'wpfnl_order_details';
    public $vb_support = 'on';

    protected $module_credits = array(
        'module_uri' => '',
        'author'     => '',
        'author_uri' => '',
    );

    /**
     * Module properties initialization
     */
    public function init() {

        $this->name = __( 'WPF Order Details', 'wpfnl' );

        $this->icon_path        =  plugin_dir_path( __FILE__ ) . 'order_details.svg';

        $this->settings_modal_toggles  = array(
            'general'  => array(
                'toggles' => array(
                    'order_details'     => __( 'Order Details', 'wpfnl' ),
                ),
            ),
        );
    }

    /**
     * Module's specific fields
     *
     * The following modules are automatically added regardless being defined or not:
     *   Tabs     | Toggles          | Fields
     *   --------- ------------------ -------------
     *   Content  | Admin Label      | Admin Label
     *   Advanced | CSS ID & Classes | CSS ID
     *   Advanced | CSS ID & Classes | CSS Class
     *   Advanced | Custom CSS       | Before
     *   Advanced | Custom CSS       | Main Element
     *   Advanced | Custom CSS       | After
     *   Advanced | Visibility       | Disable On
     *
     * @return array
     */

    public function get_fields() {
        return array(
            'enable_order_overview'       => array(
                'label'            => __( 'Show Order Overview', 'wpfnl' ),
                'description'      => __( 'Show Order Overview', 'wpfnl' ),
                'type'             => 'yes_no_button',
                'option_category'  => 'configuration',
                'options'          => array(
                    'off' => __( 'No','wpfnl' ),
                    'on'  => __( 'Yes','wpfnl' ),
                ),
                'default'          => 'on',
                'default_on_front' => 'on',
                'toggle_slug'      => 'order_details',
                'computed_affects' => array(
                    '__orderDetails',
                ),
            ),
            'enable_order_details'       => array(
                'label'            => __( 'Show Order Details', 'wpfnl' ),
                'description'      => __( 'Show Order Details', 'wpfnl' ),
                'type'             => 'yes_no_button',
                'option_category'  => 'configuration',
                'options'          => array(
                    'off' => __( 'No','wpfnl' ),
                    'on'  => __( 'Yes','wpfnl' ),
                ),
                'default'          => 'on',
                'default_on_front' => 'on',
                'toggle_slug'      => 'order_details',
                'computed_affects' => array(
                    '__orderDetails'
                ),
            ),
            'enable_billing_details'       => array(
                'label'            => __( 'Show Billing Details', 'wpfnl' ),
                'description'      => __( 'Show Billing Details', 'wpfnl' ),
                'type'             => 'yes_no_button',
                'option_category'  => 'configuration',
                'options'          => array(
                    'off' => __( 'No','wpfnl' ),
                    'on'  => __( 'Yes','wpfnl' ),
                ),
                'default'          => 'on',
                'default_on_front' => 'on',
                'toggle_slug'      => 'order_details',
                'computed_affects' => array(
                    '__orderDetails'
                ),
            ),
            'enable_shipping_details'       => array(
                'label'            => __( 'Show Shipping Details', 'wpfnl' ),
                'description'      => __( 'Show Shipping Details', 'wpfnl' ),
                'type'             => 'yes_no_button',
                'option_category'  => 'configuration',
                'options'          => array(
                    'off' => __( 'No','wpfnl' ),
                    'on'  => __( 'Yes','wpfnl' ),
                ),
                'default'          => 'on',
                'default_on_front' => 'on',
                'toggle_slug'      => 'order_details',
                'computed_affects' => array(
                    '__orderDetails'
                ),
            ),

            '__orderDetails'        => array(
                'type'                => 'computed',
                'computed_callback'   => array(
                    'WPFunnels\Widgets\DiviModules\Modules\WPFNL_Order_details',
                    'get_order_details',
                ),
                'computed_depends_on' => array(
                    'enable_order_overview',
                    'enable_shipping_details',
                    'enable_billing_details',
                    'enable_order_details'
                )
            ),
        );
    }

    /**
     * Computed checkout form
     *
     * @param $props
     *
     * @return string
     */

    public static  function get_order_details($props) {

        $step_id = isset($_POST['current_page']['id']) ? absint( $_POST['current_page']['id'] ) : get_the_ID();

        // Rendering also runs for visitors and for any post holding the
        // shortcode, so only someone who may edit the step saves its settings.
        $can_save = $step_id && current_user_can( 'edit_post', $step_id );

        $toggles = array(
            'enable_order_overview'   => '_wpfnl_thankyou_order_overview',
            'enable_order_details'    => '_wpfnl_thankyou_order_details',
            'enable_billing_details'  => '_wpfnl_thankyou_billing_details',
            'enable_shipping_details' => '_wpfnl_thankyou_shipping_details',
        );
        $values  = array();
        foreach ( $toggles as $prop => $meta_key ) {
            $value = ! empty( $props[ $prop ] ) ? sanitize_html_class( $props[ $prop ] ) : '';
            $value = '' !== $value ? $value : 'off';
            $values[ $prop ] = $value;
            if ( $can_save ) {
                update_post_meta( $step_id, $meta_key, $value );
            }
        }
        $order_overview   = $values['enable_order_overview'];
        $order_details    = $values['enable_order_details'];
        $billing_details  = $values['enable_billing_details'];
        $shipping_details = $values['enable_shipping_details'];


        add_filter( 'wpfunnels/show_dummy_order_details', '__return_true' );

        $html = '<div class = "wpfnl-elementor-order-details-form wpfnl-elementor-display-order-overview-'.esc_attr( $order_overview ).'  wpfnl-elementor-display-order-details-'.esc_attr( $order_details ) .' wpfnl-elementor-display-billing-address-'.esc_attr( $billing_details ).' wpfnl-elementor-display-shipping-address-'.esc_attr( $shipping_details ).'">
				 '.\WPFunnels\Wpfnl_functions::escape_shortcode_brackets( do_shortcode( '[wpfunnels_order_details]' ) ).'
			</div>';
        remove_filter( 'wpfunnels/show_dummy_order_details', '__return_true' );
        return $html;
    }

    /**
     * Get Custom  Woocommerce template
     *
     * @param $template
     * @param $template_name
     * @param $template_path
     *
     * @return mixed|string
     */

    public static function wpfunnels_woocommerce_locate_template($template, $template_name, $template_path)
    {
        /***
		 * Fires when change the wc template
		 *
		 * @since 2.8.21
		 */
        if( apply_filters( 'wpfunnels/maybe_locate_template', true ) ){
            global $woocommerce;
            $_template 		= $template;
            $plugin_path 	= WPFNL_DIR . '/woocommerce/templates/';

            if (file_exists($plugin_path . $template_name)) {
                $template = $plugin_path . $template_name;
            }

            if ( ! $template ) {
                $template = $_template;
            }
        }

        return $template;
    }

    /**
     * Render Checkout form
     *
     * @param array $attrs
     * @param null $content
     * @param string $render_slug
     *
     * @return bool|string|null
     */

    public function render( $attrs, $content, $render_slug ) {
        $output = self::get_order_details( $this->props );
        return $output;
    }
}
