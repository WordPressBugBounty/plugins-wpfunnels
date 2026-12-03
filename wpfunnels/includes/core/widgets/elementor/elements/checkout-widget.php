<?php
/**
 * Checkout widgets
 *
 * @package
 */
namespace WPFunnels\Widgets\Elementor;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Background;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Typography;
use Elementor\Widget_Base;
use WPFunnels\Wpfnl_functions;
use Elementor\Controls_Stack;
use WPFunnels\Modules\Frontend\Checkout\Wpfnl_Order_Bump_Rules;


if (!defined('ABSPATH')) {
    exit;
} // Exit if accessed directly


/**
 * Funnel sell accept button
 *
 * @since 1.0.0
 */
class Checkout_Form extends Widget_Base
{

    /**
     * Register the widget controls.
     *
     * Adds different input fields to allow the user to change and Wpvrize the widget settings.
     *
     * @since 1.0.0
     *
     * @access protected
     */
    // public $hide_section_settings;
    // $hide_section_settings = \WPFunnels\Wpfnl_functions::get_checkout_section_heading_settings( 'order' , get_the_ID() );

    public function __construct( $data = [], $args = null ) {
        parent::__construct( $data, $args );
        add_action( 'woocommerce_checkout_update_order_review', array( $this, 'apply_place_order_filter_on_ajax_update' ) );
    }

    /**
     * Fired during WooCommerce AJAX checkout update (update_order_review).
     * Reads Place Order settings from post_meta and applies the button filter
     * so the button is customized even during payment section re-renders.
     *
     * @param string $post_data URL-encoded post data string from the AJAX request.
     */
    public function apply_place_order_filter_on_ajax_update( $post_data ) {
        $parsed = array();
        wp_parse_str( $post_data, $parsed );
        $checkout_id = isset( $parsed['_wpfunnels_checkout_id'] ) ? intval( $parsed['_wpfunnels_checkout_id'] ) : 0;
        if ( ! $checkout_id ) {
            $checkout_id = intval( \WPFunnels\Wpfnl_functions::get_checkout_id_from_post_data() );
        }
        if ( ! $checkout_id ) {
            $checkout_id = intval( \WPFunnels\Wpfnl_functions::get_checkout_id_from_post( $_POST ) );
        }
        if ( ! $checkout_id ) {
            return;
        }
        $settings = get_post_meta( $checkout_id, '_wpfnl_place_order_settings', true );
        if ( empty( $settings ) || ! is_array( $settings ) ) {
            return;
        }
        $place_order_filter = $this->get_place_order_button_filter( $settings );
        add_filter( 'woocommerce_order_button_html', $place_order_filter );

        $below_text = isset( $settings['placeOrderBelowText'] ) ? $settings['placeOrderBelowText'] : '';
        if ( ! empty( $below_text ) ) {
            add_action( 'woocommerce_review_order_after_submit', function() use ( $below_text ) {
                echo '<div class="wpfnl-below-place-order-btn">' . wp_kses_post( $below_text ) . '</div>';
            } );
        }
    }

    /**
     * Build and return the woocommerce_order_button_html filter closure.
     *
     * @param array $settings Widget settings / post meta array.
     * @return \Closure
     */
    protected function get_place_order_button_filter( $settings ) {
        $btn_text     = isset( $settings['place_order_btn_text'] ) && '' !== $settings['place_order_btn_text'] ? $settings['place_order_btn_text'] : ( isset( $settings['placeOrderBtnText'] ) && '' !== $settings['placeOrderBtnText'] ? $settings['placeOrderBtnText'] : 'Place Order' );
        $sub_text     = isset( $settings['place_order_sub_text'] ) ? $settings['place_order_sub_text'] : ( isset( $settings['placeOrderSubText'] ) ? $settings['placeOrderSubText'] : '' );
        $enable_icon  = isset( $settings['place_order_enable_icon'] ) ? ( 'yes' === $settings['place_order_enable_icon'] ) : ( isset( $settings['placeOrderEnableIcon'] ) ? (bool) $settings['placeOrderEnableIcon'] : false );
        $icon_style   = isset( $settings['place_order_icon_style'] ) ? $settings['place_order_icon_style'] : ( isset( $settings['placeOrderIconStyle'] ) ? $settings['placeOrderIconStyle'] : 'lock1' );
        $enable_price = isset( $settings['place_order_enable_price'] ) ? ( 'yes' === $settings['place_order_enable_price'] ) : ( isset( $settings['placeOrderEnablePrice'] ) ? (bool) $settings['placeOrderEnablePrice'] : false );

        $icon_svgs = array(
            'lock1'    => '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" data-name="Layer 1" id="Layer_1" viewBox="0 0 128 128"><defs><style>.cls-1{fill:none;stroke:currentColor;stroke-linecap:round;stroke-linejoin:round;stroke-width:8px;}</style></defs><title/><path class="cls-1" d="M40,53V35A24,24,0,0,1,64,11h0A24,24,0,0,1,88,35V45a8,8,0,0,1-8,8H36a8,8,0,0,0-8,8v46a8,8,0,0,0,8,8H92a8,8,0,0,0,8-8"/><path class="cls-1" d="M80,53H92a8,8,0,0,1,8,8v46"/><circle cx="64" cy="82" r="8"/></svg>',
            'lock2'    => '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 32 32"><g id="Layer_11" fill="currentColor" data-name="Layer 11"><path d="m24 11.57h-.53v-3.1a7.47 7.47 0 1 0 -14.94 0v3.1h-.53a4 4 0 0 0 -4 4v11.43a4 4 0 0 0 4 4h16a4 4 0 0 0 4-4v-11.43a4 4 0 0 0 -4-4zm-13.47-3.1a5.47 5.47 0 1 1 10.94 0v3.1h-10.94zm15.47 18.53a2 2 0 0 1 -2 2h-16a2 2 0 0 1 -2-2v-11.43a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2z"/><path d="m16 17.926a1.948 1.948 0 0 0 -1.354 3.348v2.371a1 1 0 0 0 1 1h.708a1 1 0 0 0 1-1v-2.371a1.948 1.948 0 0 0 -1.354-3.348z"/></g></svg>',
            'cart1'    => '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" id="Layer_1" enable-background="new 0 0 64 64" height="512" viewBox="0 0 64 64" width="512"><g><g><path d="m25.308 61.679c-3.514 0-6.373-2.859-6.373-6.373s2.859-6.372 6.373-6.372 6.373 2.858 6.373 6.372-2.859 6.373-6.373 6.373zm0-8.745c-1.308 0-2.373 1.064-2.373 2.372 0 1.309 1.064 2.373 2.373 2.373s2.373-1.064 2.373-2.373c0-1.308-1.064-2.372-2.373-2.372z"/><path d="m47.462 61.679c-3.514 0-6.372-2.859-6.372-6.373s2.858-6.372 6.372-6.372 6.373 2.858 6.373 6.372-2.86 6.373-6.373 6.373zm0-8.745c-1.308 0-2.372 1.064-2.372 2.372 0 1.309 1.064 2.373 2.372 2.373 1.309 0 2.373-1.064 2.373-2.373 0-1.308-1.065-2.372-2.373-2.372z"/></g><path d="m52.128 43.994h-31.419c-3.057 0-5.668-2.081-6.35-5.061l-6.521-28.477c-.086-.376-.346-.698-.696-.86l-5.409-2.507c-1.252-.58-1.797-2.066-1.217-3.319.58-1.252 2.067-1.797 3.319-1.217l5.409 2.507c1.743.807 3.04 2.407 3.468 4.28l6.521 28.479c.158.692.765 1.176 1.476 1.176h31.419c.708 0 1.314-.481 1.476-1.171l5.07-21.813c.145-.62-.119-1.071-.288-1.284-.17-.214-.55-.572-1.186-.572h-37c-1.381 0-2.5-1.119-2.5-2.5s1.119-2.5 2.5-2.5h37c1.999 0 3.857.897 5.101 2.462s1.696 3.579 1.244 5.526l-5.071 21.814c-.691 2.965-3.3 5.037-6.346 5.037z"/></g></svg>',
            'checkout' => '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" xmlns:svg="http://www.w3.org/2000/svg" version="1.1" id="svg2001" xml:space="preserve" width="682.66669" height="682.66669" viewBox="0 0 682.66669 682.66669"><defs id="defs2005"><clipPath clipPathUnits="userSpaceOnUse" id="clipPath2015"><path d="M 0,512 H 512 V 0 H 0 Z" id="path2013"/></clipPath></defs><g id="g2007" transform="matrix(1.3333333,0,0,-1.3333333,0,682.66667)"><g id="g2009"><g id="g2011" clip-path="url(#clipPath2015)"><g id="g2017" transform="translate(106,406)"><path d="M 0,0 H 391 L 331,-210 H 60" style="fill:none;stroke:currentColor;stroke-width:30;stroke-linecap:round;stroke-linejoin:round;stroke-miterlimit:10;stroke-dasharray:none;stroke-opacity:1" id="path2019"/></g><g id="g2021" transform="translate(256,76)"><path d="m 0,0 c 0,-16.568 -13.432,-30 -30,-30 -16.568,0 -30,13.432 -30,30 0,16.568 13.432,30 30,30 C -13.432,30 0,16.568 0,0 Z" style="fill:none;stroke:currentColor;stroke-width:30;stroke-linecap:round;stroke-linejoin:round;stroke-miterlimit:10;stroke-dasharray:none;stroke-opacity:1" id="path2023"/></g><g id="g2025" transform="translate(407,76)"><path d="m 0,0 c 0,-16.568 -13.432,-30 -30,-30 -16.568,0 -30,13.432 -30,30 0,16.568 13.432,30 30,30 C -13.432,30 0,16.568 0,0 Z" style="fill:none;stroke:currentColor;stroke-width:30;stroke-linecap:round;stroke-linejoin:round;stroke-miterlimit:10;stroke-dasharray:none;stroke-opacity:1" id="path2027"/></g><g id="g2029" transform="translate(437,136)"><path d="m 0,0 h -252.459 c -22.301,0 -36.806,23.469 -26.833,43.417 L -271,60" style="fill:none;stroke:currentColor;stroke-width:30;stroke-linecap:round;stroke-linejoin:round;stroke-miterlimit:10;stroke-dasharray:none;stroke-opacity:1" id="path2031"/></g><g id="g2033" transform="translate(15,466)"><path d="M 0,0 H 73.861 C 99.402,-89.409 151,-270 151,-270" style="fill:none;stroke:currentColor;stroke-width:30;stroke-linecap:round;stroke-linejoin:round;stroke-miterlimit:10;stroke-dasharray:none;stroke-opacity:1" id="path2035"/></g></g></g></g></svg>',
            'arrow1'   => '<svg width="24" height="24 xmlns="http://www.w3.org/2000/svg" fill="none" height="100" viewBox="0 0 100 100" width="100"><path clip-rule="evenodd" d="m51.2204 22.0537c1.6271-1.6272 4.2653-1.6272 5.8925 0l25 25c1.6272 1.6272 1.6272 4.2654 0 5.8926l-25 25c-1.6272 1.6271-4.2654 1.6271-5.8925 0-1.6272-1.6272-1.6272-4.2654 0-5.8926l17.887-17.8871h-48.2741c-2.3012 0-4.1667-1.8654-4.1667-4.1666s1.8655-4.1667 4.1667-4.1667h48.2741l-17.887-17.887c-1.6272-1.6272-1.6272-4.2654 0-5.8926z" fill="currentColor" fill-rule="evenodd"/></svg>',
            'arrow2'   => '<svg fill="currentColor" width="24" height="24" xmlns="http://www.w3.org/2000/svg" height="512" viewBox="0 0 24 24" width="512"><g id="_19" data-name="19"><path d="m12 19a1 1 0 0 1 -.71-1.71l5.3-5.29-5.3-5.29a1 1 0 0 1 1.41-1.41l6 6a1 1 0 0 1 0 1.41l-6 6a1 1 0 0 1 -.7.29z"/><path d="m6 19a1 1 0 0 1 -.71-1.71l5.3-5.29-5.3-5.29a1 1 0 0 1 1.42-1.42l6 6a1 1 0 0 1 0 1.41l-6 6a1 1 0 0 1 -.71.3z"/></g></svg>',
            'arrow3'   => '<svg fill="currentColor" width="24" height="24" xmlns="http://www.w3.org/2000/svg" height="512" viewBox="0 0 24 24" width="512"><g id="_15" data-name="15"><path d="m9 19a1 1 0 0 1 -.71-1.71l5.3-5.29-5.3-5.29a1 1 0 0 1 1.42-1.42l6 6a1 1 0 0 1 0 1.41l-6 6a1 1 0 0 1 -.71.3z"/></g></svg>',
        );

        return function( $button_html ) use ( $btn_text, $sub_text, $enable_icon, $icon_style, $enable_price, $icon_svgs ) {
            $icon_html = '';
            if ( $enable_icon ) {
                $icon_svg  = isset( $icon_svgs[ $icon_style ] ) ? $icon_svgs[ $icon_style ] : $icon_svgs['lock1'];
                $icon_html = '<span class="wpfnl-place-order-icon">' . $icon_svg . '</span>';
            }

            $price_html = '';
            if ( $enable_price && function_exists( 'WC' ) && is_object( WC()->cart ) ) {
                $price_html = ' <span class="wpfnl-place-order-price">' . WC()->cart->get_total() . '</span>';
            }

            $sub_text_html = '';
            if ( ! empty( $sub_text ) ) {
                $sub_text_html = '<span class="wpfnl-place-order-sub-text">' . esc_html( $sub_text ) . '</span>';
            }

            $label = esc_html( $btn_text );
            return '<button type="submit" class="button alt" name="woocommerce_checkout_place_order" id="place_order" value="' . $label . '" data-value="' . $label . '">'
                . $icon_html
                . '<span class="wpfnl-place-order-text">' . $label . '</span>'
                . $price_html
                . $sub_text_html
                . '</button>';
        };
    }

    protected function init_controls() {
        if ( version_compare(ELEMENTOR_VERSION, '3.1.0', '>=') ) {
            $this->register_controls();
        } else {
            $this->_register_controls();
        }
    }

    /**
     * Retrieve the widget name.
     *
     * @return string Widget name.
     * @since  1.0.0
     *
     * @access public
     */
    public function get_name()
    {
        return 'wpfnl-checkout';
    }

    /**
     * Retrieve the widget title.
     *
     * @return string Widget title.
     * @since  1.0.0
     *
     * @access public
     */
    public function get_title()
    {
        return __('Checkout', 'wpfnl');
    }

    /**
     * Retrieve the widget icon.
     *
     * @return string Widget icon.
     * @since  1.0.0
     *
     * @access public
     *order-bump-settings
     */
    public function get_icon()
    {
        return 'icon-wpfnl checkout-icon';
    }

    /**
     * Retrieve the list of categories the widget belongs to.
     *
     * Used to determine where to display the widget in the editor.
     *
     * Note that currently Elementor supports only one category.
     * When multiple categories passed, Elementor uses the first one.
     *
     * @return array Widget categories.
     * @since  1.0.0
     *
     * @access public
     */
    public function get_categories()
    {
        return ['wp-funnel'];
    }

    /**
     * Retrieve the list of scripts the widget depended on.
     *
     * Used to set scripts dependencies required to run the widget.
     *
     * @return array Widget scripts dependencies.
     * @since  1.0.0
     *
     * @access public
     */
    public function get_script_depends()
    {
        return ['wpfnl-checkout-widget'];
    }

    /**
     * Get all funnel steps
     *
     * @since 1.0.0
     *
     * @access protected
     */
    protected function get_steps_array($type = 'upsell')
    {
        $options = $this->get_prev_next_link_options();
        $response = [];

        if (isset($options[$type])) {
            $prime_data = $options[$type];
            foreach ($prime_data as $data) {
                $response[$data['id']] = $data['title'];
            }
        }
        return $response;
    }

    public function get_prev_next_link_options()
    {
        $associate_funnel_id = get_post_meta(get_the_ID(), '_funnel_id', true);
        $steps_array = [
            'upsell' => 'Upsell',
            'downsell' => 'Downsell',
            'thankyou' => 'Thankyou'
        ];
        $option_group = [];
        foreach ($steps_array as $key => $value) {
            $args = [
                'posts_per_page' => -1,
                'orderby' => 'date',
                'order' => 'DESC',
                'post_type' => WPFNL_STEPS_POST_TYPE,
                'post_status' => 'publish',
                'post__not_in' => [$this->get_id()],
                'meta_query' => [
                    'relation' => 'AND',
                    [
                        'key' => '_step_type',
                        'value' => $key,
                        'compare' => '=',
                    ],
                    [
                        'key' => '_funnel_id',
                        'value' => $associate_funnel_id,
                        'compare' => '=',
                    ],
                ],
            ];
            $query = new \WP_Query($args);
            $steps = $query->posts;
            if ($steps) {
                foreach ($steps as $s) {
                    $option_group[$key][] = [
                        'id' => $s->ID,
                        'title' => $s->post_title,
                    ];
                }
            }
        }
        return $option_group;
    }

    /**
     * Get all WC products
     *
     * @since 1.0.0
     *
     * @access protected
     */
    protected function get_products_array()
    {
        $products = [];
        $ids = wc_get_products(['return' => 'ids', 'limit' => -1]);
        if( !empty($ids) ){
            foreach ($ids as $id) {
                $title = get_the_title($id);
                $products[$id] = $title ? $title : '';
            }
        }

        return $products;
    }

    /**
     * Order Bump Settings
     *
     * @since 1.0.0
     *
     * @access protected
     */
    protected function order_bump_primary_settings()
    {
        $default = [
        ];

        $settings = get_post_meta(get_the_ID(), 'order-bump-settings', true);

        if ($settings) {
            return $settings;
        }

        return $default;
    }


	/**
	 * Get layout types
	 *
	 * @return array
	 */
    private function get_layout_types() {
    	$layouts = array(
			'wpfnl-col-1' 		        => __('1 Column Checkout', 'wpfnl'),
			'wpfnl-col-2' 		        => __('2 Column Checkout', 'wpfnl'),
			'wpfnl-2-step' 	            => __('2 Step Checkout', 'wpfnl'),
			// 'wpfnl-multistep' 	        => __('Multistep Checkout', 'wpfnl'),
			'wpfnl-modern-multistep' 	=> __('Modern Multistep Checkout', 'wpfnl'),
			'wpfnl-express-checkout' 	=> __('Express Checkout', 'wpfnl'),
            'wpfnl-modern-checkout' 	=> __('Modern Checkout', 'wpfnl'),
            'wpfnl-modern-one-column' => __('Modern One Column Checkout', 'wpfnl'),
		);
    	return $layouts;
	}


    /**
     * Register cart controls controls.
     *
     * @since  1.0.0
     * @access protected
     */
    protected function _register_controls()
    {
        $this->start_controls_section(
            'section_content',
            [
                'label' => __('Layout Selection', 'wpfnl'),
            ]
        );

        $this->add_control(
            'checkout_layout',
            [
                'label' 	=> __('Select Layout', 'wpfnl'),
                'type' 		=> \Elementor\Controls_Manager::SELECT,
                'default' 	=> 'wpfnl-col-2',
                'label_block' 	=> true,
                'options' 	=> $this->get_layout_types(),
            ]
        );

        $this->add_control(
            'checkout_floating_label',
            [
                'label' 	=> __('Floating Label', 'wpfnl'),
                'type' 		=> \Elementor\Controls_Manager::SELECT,
                'default' 	=> '',
                'label_block' 	=> true,
                'options' 	=> array(
                    '' 		            => __('Select option', 'wpfnl'),
                    'floating-label'    => __('Floating Label', 'wpfnl'),
                ),
            ]
        );

        $this->add_control(
            'customer_info_heading',
            [
                'label'       => __('Customer Information Heading', 'wpfnl'),
                'type'        => \Elementor\Controls_Manager::TEXT,
                'default'     => '',
                'placeholder' => __('Customer information', 'wpfnl'),
                'description' => __('Heading above the email field. Leave empty to use the default (translatable) text.', 'wpfnl'),
                'label_block' => true,
                'separator'   => 'after',
            ]
        );

		if ( ! Wpfnl_functions::is_wpfnl_pro_activated() ) {

			$this->add_control(
				'layout_upgrade_pro',
				array(
					'type'            => Controls_Manager::RAW_HTML,
					'raw'             => sprintf( __( 'This is a pro feature. <a href="https://getwpfunnels.com/pricing/" target="_blank" rel="noopener">Upgrade Now!</a>.', 'wpfnl' )),
					'content_classes' => 'elementor-panel-alert elementor-panel-alert-warning',
					'condition'       => array(
						'checkout_layout' => ['wpfnl-multistep', 'wpfnl-express-checkout', 'wpfnl-2-step'],
					),
				)
			);
		}

        $this->end_controls_section();

        $this->register_display_conditions_controls();
        $this->register_order_bump_controls();
        $this->register_place_order_controls();

        $this->register_billing_style_controls();
        $this->register_shipping_style_controls();
        $this->register_your_order_style_controls();
        $this->register_payment_section_style_controls();
        $this->register_coupon_style_controls();
        $this->register_error_style_controls();
        $this->register_multistep_style_controls();
    }


    /**
     * Register cart controls controls.
     *
     * @since  x.x.x
     * @access protected
     */
    protected function register_controls()
    {
        $this->start_controls_section(
            'section_content',
            [
                'label' => __('Layout Selection', 'wpfnl'),
            ]
        );

        $this->add_control(
            'checkout_layout',
            [
                'label' 	=> __('Select Layout', 'wpfnl'),
                'type' 		=> \Elementor\Controls_Manager::SELECT,
                'default' 	=> 'wpfnl-col-2',
                'label_block' 	=> true,
                'options' 	=> $this->get_layout_types(),
            ]
        );

        $this->add_control(
            'checkout_floating_label',
            [
                'label' 	=> __('Floating Label', 'wpfnl'),
                'type' 		=> \Elementor\Controls_Manager::SELECT,
                'default' 	=> '',
                'label_block' 	=> true,
                'options' 	=> array(
                    '' 		            => __('Select option', 'wpfnl'),
                    'floating-label'    => __('Floating Label', 'wpfnl'),
                ),
            ]
        );

        $this->add_control(
            'customer_info_heading',
            [
                'label'       => __('Customer Information Heading', 'wpfnl'),
                'type'        => \Elementor\Controls_Manager::TEXT,
                'default'     => '',
                'placeholder' => __('Customer information', 'wpfnl'),
                'description' => __('Heading above the email field. Leave empty to use the default (translatable) text.', 'wpfnl'),
                'label_block' => true,
                'separator'   => 'after',
            ]
        );

		if ( ! Wpfnl_functions::is_wpfnl_pro_activated() ) {

			$this->add_control(
				'layout_upgrade_pro',
				array(
					'type'            => Controls_Manager::RAW_HTML,
					'raw'             => sprintf( __( 'This is a pro feature. <a href="https://getwpfunnels.com/pricing/" target="_blank" rel="noopener">Upgrade Now!</a>.', 'wpfnl' ) ),
					'content_classes' => 'elementor-panel-alert elementor-panel-alert-warning',
					'condition'       => array(
						'checkout_layout' => ['wpfnl-multistep', 'wpfnl-express-checkout', 'wpfnl-2-step'],
					),
				)
			);
		}

        $this->end_controls_section();

        $this->register_display_conditions_controls();
        $this->register_order_bump_controls();
        $this->register_place_order_controls();

        $this->register_billing_style_controls();
        $this->register_shipping_style_controls();
        $this->register_your_order_style_controls();
        $this->register_payment_section_style_controls();
        $this->register_coupon_style_controls();
        $this->register_error_style_controls();
        $this->register_multistep_style_controls();
    }


    /**
     * Get user roles.
     *
     * Retrieve an array of WordPress user roles.
     *
     * @return array An array containing user roles.
     * @since  x.x.x
     * @access protected
     */
    protected function get_user_roles()
    {
        $roles = array(
            'none' => __('None', 'wpfnl'),
        );

        if (!function_exists('get_editable_roles')) {
            require_once ABSPATH . 'wp-admin/includes/user.php';
        }

        $wp_roles = get_editable_roles();

        foreach ($wp_roles as $role_key => $role_info) {
            $roles[$role_key] = $role_info['name'];
        }

        return $roles;
    }

    /**
     * Register Display Conditions Controls.
     *
     * @since  x.x.x
     * @access protected
     */
    protected function register_display_conditions_controls()
    {
        $this->start_controls_section(
            'section_display_conditions',
            [
                'label' => __('Display Conditions', 'wpfnl'),
            ]
        );

        $this->add_control(
            'display_condition_type',
            [
                'label' => __('Display Condition', 'wpfnl'),
                'type' => \Elementor\Controls_Manager::SELECT,
                'default' => 'none',
                'options' => [
                    'none' => __('None', 'wpfnl'),
                    'user_state' => __('User State', 'wpfnl'),
                    'user_role' => __('User Role', 'wpfnl'),
                    'browser' => __('Browser', 'wpfnl'),
                    'operating_system' => __('Operating System', 'wpfnl'),
                    'day' => __('Day', 'wpfnl'),
                ],
            ]
        );

        // User State Conditions
        $this->add_control(
            'hide_from_logged_in',
            [
                'label' => __('Hide From Logged In User', 'wpfnl'),
                'type' => \Elementor\Controls_Manager::SWITCHER,
                'label_on' => __('Yes', 'wpfnl'),
                'label_off' => __('No', 'wpfnl'),
                'return_value' => 'yes',
                'default' => 'no',
                'condition' => [
                    'display_condition_type' => 'user_state',
                ],
            ]
        );

        $this->add_control(
            'hide_from_logged_out',
            [
                'label' => __('Hide From Logged Out User', 'wpfnl'),
                'type' => \Elementor\Controls_Manager::SWITCHER,
                'label_on' => __('Yes', 'wpfnl'),
                'label_off' => __('No', 'wpfnl'),
                'return_value' => 'yes',
                'default' => 'no',
                'condition' => [
                    'display_condition_type' => 'user_state',
                ],
            ]
        );

        // User Role Condition
        $this->add_control(
            'hide_for_user_role',
            [
                'label' => __('Hide For User Role', 'wpfnl'),
                'type' => \Elementor\Controls_Manager::SELECT,
                'default' => 'none',
                'options' => $this->get_user_roles(),
                'condition' => [
                    'display_condition_type' => 'user_role',
                ],
            ]
        );

        // Browser Condition
        $this->add_control(
            'hide_on_browser',
            [
                'label' => __('Hide On Browser', 'wpfnl'),
                'type' => \Elementor\Controls_Manager::SELECT,
                'default' => 'none',
                'options' => [
                    'none' => __('None', 'wpfnl'),
                    'mozilla' => __('Mozilla Firefox', 'wpfnl'),
                    'chrome' => __('Google Chrome', 'wpfnl'),
                    'opera_mini' => __('Opera Mini', 'wpfnl'),
                    'safari' => __('Safari', 'wpfnl'),
                    'edge' => __('Microsoft Edge', 'wpfnl'),
                ],
                'condition' => [
                    'display_condition_type' => 'browser',
                ],
            ]
        );

        // Operating System Condition
        $this->add_control(
            'hide_on_os',
            [
                'label' => __('Hide On Operating System', 'wpfnl'),
                'type' => \Elementor\Controls_Manager::SELECT,
                'default' => 'none',
                'options' => [
                    'none' => __('None', 'wpfnl'),
                    'ios' => __('iOS', 'wpfnl'),
                    'android' => __('Android', 'wpfnl'),
                    'windows' => __('Windows', 'wpfnl'),
                    'macos' => __('MacOS', 'wpfnl'),
                    'linux' => __('Linux', 'wpfnl'),
                    'sunos' => __('SunOS', 'wpfnl'),
                    'openbsd' => __('OpenBSD', 'wpfnl'),
                ],
                'condition' => [
                    'display_condition_type' => 'operating_system',
                ],
            ]
        );

        // Day Condition
        $this->add_control(
            'disable_on_days',
            [
                'label' => __('Select Days You Want To Disable', 'wpfnl'),
                'type' => \Elementor\Controls_Manager::SELECT2,
                'multiple' => true,
                'options' => [
                    'monday' => __('Monday', 'wpfnl'),
                    'tuesday' => __('Tuesday', 'wpfnl'),
                    'wednesday' => __('Wednesday', 'wpfnl'),
                    'thursday' => __('Thursday', 'wpfnl'),
                    'friday' => __('Friday', 'wpfnl'),
                    'saturday' => __('Saturday', 'wpfnl'),
                    'sunday' => __('Sunday', 'wpfnl'),
                ],
                'condition' => [
                    'display_condition_type' => 'day',
                ],
            ]
        );

        $this->end_controls_section();
    }

    /**
     * Register Place Order Button Controls.
     *
     * @since  x.x.x
     * @access protected
     */
    protected function register_place_order_controls()
    {
        $this->start_controls_section(
            'section_place_order',
            [
                'label' => __( 'Checkout Button', 'wpfnl' ),
            ]
        );

        $this->add_control(
            'place_order_btn_text',
            [
                'label'       => __( 'Button Text', 'wpfnl' ),
                'type'        => Controls_Manager::TEXT,
                'default'     => __( 'Place Order', 'wpfnl' ),
                'label_block' => true,
            ]
        );

        $this->add_control(
            'place_order_sub_text',
            [
                'label'       => __( 'Button Sub Text', 'wpfnl' ),
                'type'        => Controls_Manager::TEXT,
                'default'     => '',
                'label_block' => true,
            ]
        );

        $this->add_control(
            'place_order_enable_icon',
            [
                'label'   => __( 'Enable Icon', 'wpfnl' ),
                'type'    => Controls_Manager::SWITCHER,
                'default' => '',
            ]
        );

        $this->add_control(
            'place_order_icon_style',
            [
                'label'       => __( 'Icon Style', 'wpfnl' ),
                'type'        => Controls_Manager::SELECT,
                'default'     => 'lock1',
                'label_block' => true,
                'options'     => [
                    'lock1'    => __( 'Lock (Filled)', 'wpfnl' ),
                    'lock2'    => __( 'Lock (Outlined)', 'wpfnl' ),
                    'cart1'    => __( 'Shopping Cart', 'wpfnl' ),
                    'checkout' => __( 'Checkmark', 'wpfnl' ),
                    'arrow1'   => __( 'Arrow Right', 'wpfnl' ),
                    'arrow2'   => __( 'Arrow Chevron', 'wpfnl' ),
                    'arrow3'   => __( 'Arrow Down', 'wpfnl' ),
                ],
                'condition' => [
                    'place_order_enable_icon' => 'yes',
                ],
            ]
        );

        $this->add_control(
            'place_order_enable_price',
            [
                'label'   => __( 'Show Cart Total on Button', 'wpfnl' ),
                'type'    => Controls_Manager::SWITCHER,
                'default' => '',
            ]
        );

        $this->add_control(
            'place_order_below_text',
            [
                'label'       => __( 'Text Below Button', 'wpfnl' ),
                'type'        => Controls_Manager::WYSIWYG,
                'default'     => '',
                'label_block' => true,
            ]
        );

        $this->end_controls_section();
    }

    /**
     * Register Order Bump Controls as a dedicated section.
     *
     * @since  x.x.x
     * @access protected
     */
    protected function register_order_bump_controls()
    {
        $ob_settings = $this->order_bump_primary_settings();
        if ( empty( $ob_settings ) ) {
            return;
        }

        $this->start_controls_section(
            'section_order_bump',
            [
                'label' => __( 'Order Bump', 'wpfnl' ),
            ]
        );

        $this->ob_register_control();

        $this->end_controls_section();
    }

    private function ob_register_control(){
        $ob_settings = $this->order_bump_primary_settings();
        if( count($ob_settings) > 0 ){
            foreach( $ob_settings as $key=>$settings ){
                $key = (int) $key;
                $index = ((int)($key) + 1);

                $this->add_control(
                    'order_bump_'.$key,
                    [
                        'label' => sprintf( __("Enable Order bump %s", "wpfnl"),$index ), // phpcs:ignore
                        'type' => \Elementor\Controls_Manager::SELECT,
                        'default' => $settings['isEnabled'] ? 'yes' : 'no',
                        'options' => [
                            'yes' => __('Yes', 'wpfnl'),
                            'no' => __('No', 'wpfnl'),
                        ],
                    ]
                );

                $this->add_control(
                    'order_bump_position_'.$key,
                    [
                        'label' => sprintf( __( "Order bump %s Position", "wpfnl"), $index ), // phpcs:ignore
                        'type' => \Elementor\Controls_Manager::SELECT,
                        'default' => $ob_settings[$key]['position'],
                        'options' => [
                            'before-order' 				=> __('Before Order Details', 'wpfnl'),
                            'after-order' 				=> __('After Order Details', 'wpfnl'),
                            'before-checkout' 			=> __('Before Checkout Details', 'wpfnl'),
                            'after-customer-details' 	=> __('After Customer Details', 'wpfnl'),
                            'after-payment' 			=> __('After Payment Options', 'wpfnl'),
                            'before-payment'	 		=> __('Before Payment Options', 'wpfnl'),
                            'popup' 					=> __('Pop-up offer', 'wpfnl'),
                        ],
                        'label_block' => true,
                        'condition' => [
                            'order_bump_'.$key => 'yes',
                        ]
                    ]
                );

            }
        }
    }

    /**
     * Register Multistep style Controls.
     *
     * @since  x.x.x
     * @access protected
     */
    protected function register_multistep_style_controls()
    {
        $this->start_controls_section(
            'section_multistep_style_fields',
            [
                'label' => __('Multistep Section', 'wpfnl'),
                'tab' => Controls_Manager::TAB_STYLE,
                'condition' => [
                    'checkout_layout' => ['wpfnl-multistep', 'wpfnl-express-checkout', 'wpfnl-2-step'],
                ],
            ]
        );


        // ----start step title style-----
        $this->add_control(
            'step_title_heading',
            [
                'label' => __('Step Title', 'wpfnl'),
                'type' => Controls_Manager::HEADING,
                'label_block' => true,
            ]
        );

        $this->add_control(
            'step_title_color',
            [
                'label' => __('Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '#363B4E',
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-multistep .wpfnl-multistep-wizard li .step-title' => 'color: {{VALUE}};'
                ],


            ]
        );

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'step_title_typography',
                'label' => 'Typography',
                'selector' => '{{WRAPPER}} .wpfnl-multistep .wpfnl-multistep-wizard li .step-title',
            ]
        );

        // ----start active step style-----
        $this->add_control(
            'hr2',
            [
                'type' => \Elementor\Controls_Manager::DIVIDER,
            ]
        );

        $this->add_control(
            'multistep_checkout_state',
            [
                'label' => __('Step State', 'wpfnl'),
                'type' => Controls_Manager::HEADING,
                'label_block' => true,
            ]
        );

        $this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			[
				'name' => 'step_box_shadow',
				'label' => __( 'Box Shadow', 'wpfnl' ),
				'selector' => '{{WRAPPER}} .wpfnl-multistep .wpfnl-multistep-wizard li .step-icon',
			]
		);

        //----start normal tab style---
        $this->start_controls_tabs('multistep_checkout_tab');
        $this->start_controls_tab(
            'multistep_checkout_normal',
            [
                'label' => __('Normal', 'wpfnl'),
            ]
        );

        $this->add_control(
            'step_normal_line_color',
            [
                'label' => __('Line Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '#eee',
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-multistep .wpfnl-multistep-wizard:before' => 'background-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'step_normal_box_bgcolor',
            [
                'label' => __('Box Background Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '#e8e8ed',
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-multistep .wpfnl-multistep-wizard li .step-icon' => 'background-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'step_normal_icon_color',
            [
                'label' => __('Icon Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '#6E42D3',
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-multistep .wpfnl-multistep-wizard li .step-icon svg path' => 'fill: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'step_normal_box_border_style',
            [
                'label' => __('Border Style', 'wpfnl'),
                'type' => Controls_Manager::SELECT,
                'label_block' => false,
                'default' => 'solid',
                'options' => [
                    'inherit' => __('None', 'wpfnl'),
                    'solid' => __('Solid', 'wpfnl'),
                    'double' => __('Double', 'wpfnl'),
                    'dotted' => __('Dotted', 'wpfnl'),
                    'dashed' => __('Dashed', 'wpfnl'),
                ],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-multistep .wpfnl-multistep-wizard li .step-icon' => 'border-style: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'step_normal_box_border_size',
            [
                'label' => __('Border Width', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-multistep .wpfnl-multistep-wizard li .step-icon' => 'border-width: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
                'condition' => [
                    'step_normal_box_border_style!' => 'inherit',
                ]
            ]
        );

        $this->add_control(
            'step_normal_box_border_color',
            [
                'label' => __('Border Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '#ffffff',
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-multistep .wpfnl-multistep-wizard li .step-icon' => 'border-color: {{VALUE}};',
                ],
                'condition' => [
                    'step_normal_box_border_style!' => 'inherit',
                ]

            ]
        );

        $this->end_controls_tab();
        //----end normal tab style---

        //----active/completed tab style---
        $this->start_controls_tab(
            'multistep_checkout_active',
            [
                'label' => __('Active / Completed', 'wpfnl'),
            ]
        );

        $this->add_control(
            'step_active_line_color',
            [
                'label' => __('Line Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '#6E42D3',
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-multistep .wpfnl-multistep-wizard > li.completed:before,
                    {{WRAPPER}} .wpfnl-multistep .wpfnl-multistep-wizard > li.current:before' => 'background-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'step_active_box_bgcolor',
            [
                'label' => __('Box Background Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '#6E42D3',
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-multistep .wpfnl-multistep-wizard li.completed .step-icon,
                    {{WRAPPER}} .wpfnl-multistep .wpfnl-multistep-wizard li.current .step-icon' => 'background-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'step_active_icon_color',
            [
                'label' => __('Icon Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '#ffffff',
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-multistep .wpfnl-multistep-wizard li.completed .step-icon svg path,
                    {{WRAPPER}} .wpfnl-multistep .wpfnl-multistep-wizard li.current .step-icon svg path' => 'fill: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'step_active_box_border_style',
            [
                'label' => __('Border Style', 'wpfnl'),
                'type' => Controls_Manager::SELECT,
                'label_block' => false,
                'default' => 'solid',
                'options' => [
                    'inherit' => __('None', 'wpfnl'),
                    'solid' => __('Solid', 'wpfnl'),
                    'double' => __('Double', 'wpfnl'),
                    'dotted' => __('Dotted', 'wpfnl'),
                    'dashed' => __('Dashed', 'wpfnl'),
                ],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-multistep .wpfnl-multistep-wizard li.completed .step-icon,
                    {{WRAPPER}} .wpfnl-multistep .wpfnl-multistep-wizard li.current .step-icon' => 'border-style: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'step_active_box_border_size',
            [
                'label' => __('Border Width', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-multistep .wpfnl-multistep-wizard li.completed .step-icon,
                    {{WRAPPER}} .wpfnl-multistep .wpfnl-multistep-wizard li.current .step-icon' => 'border-width: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
                'condition' => [
                    'step_active_box_border_style!' => 'inherit',
                ]
            ]
        );

        $this->add_control(
            'step_active_box_border_color',
            [
                'label' => __('Border Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '#6E42D3',
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-multistep .wpfnl-multistep-wizard li.completed .step-icon,
                    {{WRAPPER}} .wpfnl-multistep .wpfnl-multistep-wizard li.current .step-icon' => 'border-color: {{VALUE}};',
                ],
                'condition' => [
                    'step_active_box_border_style!' => 'inherit',
                ]

            ]
        );

        $this->end_controls_tab();
        $this->end_controls_tabs();
        // ----end active step style-----


        // ----start navigation button style-----
        $this->add_control(
            'hr3',
            [
                'type' => \Elementor\Controls_Manager::DIVIDER,
            ]
        );

        $this->add_control(
            'step_navigation_btn',
            [
                'label' => __('Navigation Button', 'wpfnl'),
                'type' => Controls_Manager::HEADING,
                'label_block' => true,
            ]
        );

        //----start normal tab style---
        $this->start_controls_tabs('step_navigation_btn_tab');
        $this->start_controls_tab(
            'step_navigation_btn_normal',
            [
                'label' => __('Normal', 'wpfnl'),
            ]
        );

        $this->add_control(
            'step_navigation_btn_color',
            [
                'label' => __('Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '',
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-multistep .wpfnl-multistep-navigation button[type=button]' => 'color: {{VALUE}}!important;',
                ],
            ]
        );

        $this->add_control(
            'step_navigation_btn_bgcolor',
            [
                'label' => __('Background Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '',
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-multistep .wpfnl-multistep-navigation button[type=button]' => 'background-color: {{VALUE}}!important;',
                ],
            ]
        );

        $this->end_controls_tab();
        //----end normal tab style---

        //----hover tab style---
        $this->start_controls_tab(
            'step_navigation_btn_hover',
            [
                'label' => __('Hover', 'wpfnl'),
            ]
        );

        $this->add_control(
            'step_navigation_btn_hover_color',
            [
                'label' => __('Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '',
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-multistep .wpfnl-multistep-navigation button[type=button]:not(:disabled):hover' => 'color: {{VALUE}}!important;',
                ],
            ]
        );

        $this->add_control(
            'step_navigation_btn_hover_bgcolor',
            [
                'label' => __('Background Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '',
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-multistep .wpfnl-multistep-navigation button[type=button]:not(:disabled):hover' => 'background-color: {{VALUE}}!important;',
                ],
            ]
        );

        $this->end_controls_tab();
        $this->end_controls_tabs();
        // ----end hover step style-----

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'step_navigation_btn_typography',
                'label' => 'Typography',
                'selector' => '{{WRAPPER}} .wpfnl-multistep .wpfnl-multistep-navigation button[type=button]',
            ]
        );

        $this->add_responsive_control(
            'step_navigation_btn_padding',
            [
                'label' => __('Padding', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', 'em', '%'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-multistep .wpfnl-multistep-navigation button[type=button]' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_responsive_control(
            'step_navigation_btn_radius',
            [
                'label' => __('Radius', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', 'em', '%'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-multistep .wpfnl-multistep-navigation button[type=button]' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->end_controls_section();
    }

    /**
     * Register Sections error Controls.
     *
     * @since  x.x.x
     * @access protected
     */
    protected function register_error_style_controls()
    {
        $this->start_controls_section(
            'section_error_style_fields',
            [
                'label' => __('Field Validation & Error Messages', 'wpfnl'),
                'tab' => Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_control(
            'error_fields_text',
            [
                'label' => __('Field Validation', 'wpfnl'),
                'type' => Controls_Manager::HEADING,
                'label_block' => true,
            ]
        );

        $this->add_control(
            'error_label_color',
            [
                'label' => __('Label Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '',
                'selectors' => [
                    '{{WRAPPER}} .woocommerce form .form-row.woocommerce-invalid label' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'error_field_border_color',
            [
                'label' => __('Field Border Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .wpfunnels-checkout-form .select2-container--default.field-required .select2-selection--single,
                    {{WRAPPER}}  form .form-row input.input-text.field-required,
                    {{WRAPPER}}  form .form-row textarea.input-text.field-required,
                    {{WRAPPER}}  #order_review .input-text.field-required
                    {{WRAPPER}}  form .form-row.woocommerce-invalid .select2-container,
                    {{WRAPPER}}  form .form-row.woocommerce-invalid input.input-text,
                    {{WRAPPER}}  form .form-row.woocommerce-invalid select' => 'border-color: {{VALUE}};',

                ],
                'separator' => 'after',
            ]
        );

        $this->add_control(
            'error_fields_section',
            [
                'label' => __('Error Messages', 'wpfnl'),
                'type' => Controls_Manager::HEADING,
                'label_block' => true,
            ]
        );

        $this->add_control(
            'error_text_color',
            [
                'label' => __('Error Message Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '',
                'selectors' => [
                    '{{WRAPPER}}  .woocommerce-error,
            {{WRAPPER}}  .woocommerce-NoticeGroup .woocommerce-error,
            {{WRAPPER}}  .woocommerce-notices-wrapper .woocommerce-error' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'error_bg_color',
            [
                'label' => __('Background Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}}  .woocommerce-error,
            {{WRAPPER}}  .woocommerce-NoticeGroup .woocommerce-error,
            {{WRAPPER}}  .woocommerce-notices-wrapper .woocommerce-error' => 'background-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'error_border_color',
            [
                'label' => __('Border Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}}  .woocommerce-error,
                    {{WRAPPER}}  .woocommerce-NoticeGroup .woocommerce-error,
                    {{WRAPPER}}  .woocommerce-notices-wrapper .woocommerce-error' => 'border-color: {{VALUE}};',
                    '{{WRAPPER}}  .woocommerce-error::before' => 'color: {{VALUE}};',

                ],
            ]
        );

        $this->end_controls_section();
    }

    /**
     * Register Sections Style Controls.
     *
     * @since  x.x.x
     * @access protected
     */
    protected function register_payment_section_style_controls()
    {
        $this->start_controls_section(
            'section_payment_style_fields',
            [
                'label' => __('Payment Section', 'wpfnl'),
                'tab' => Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_control(
            'payment_section_text_color',
            [
                'label' => __('Text Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '',
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout #payment .place-order,
                    {{WRAPPER}} .wpfnl-checkout #payment .place-order p' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'payment_section_link_color',
            [
                'label' => __('Link Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '',
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout #payment .place-order a' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'payment_section_bg_color',
            [
                'label' => __('Background Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-checkout #payment' => 'background-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'payment_section_typography',
                'label' => 'Typography',
                'selector' => '{{WRAPPER}} .wpfnl-checkout #payment .place-order,
                {{WRAPPER}} .wpfnl-checkout #payment .place-order p',
            ]
        );

        $this->add_responsive_control(
            'payment_section_radius',
            [
                'label' => __('Radius', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', 'em', '%'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-checkout #payment' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
                'separator' => 'after',
            ]
        );

        // ----Payment Method style-----
        $this->add_control(
            'payment_method_heading_style',
            [
                'label' => __('Payment Method Style', 'wpfnl'),
                'type' => Controls_Manager::HEADING,
                'label_block' => true,
            ]
        );

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'payment_method_typography',
                'label' => 'Typography',
                'selector' => '{{WRAPPER}} .wpfnl-checkout .woocommerce-checkout #payment ul.payment_methods li,
                {{WRAPPER}} .wpfnl-checkout .woocommerce-checkout #payment div.payment_box',
            ]
        );

        $this->add_control(
            'payment_method_color',
            [
                'label' => __('Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '',
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-checkout #payment ul.payment_methods li' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'payment_method_bg_color',
            [
                'label' => __('Background Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-checkout #payment ul.payment_methods' => 'background-color: {{VALUE}};',
                ],
                'separator' => 'after'

            ]
        );

        $this->add_control(
            'payment_method_radio_default_color',
            [
                'label' => __('Radio Button Default Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '',
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-checkout #payment .woocommerce-SavedPaymentMethods > li > label:before,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-checkout #payment ul.payment_methods > li > label:before' => 'border-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'payment_method_radio_color',
            [
                'label' => __('Radio Button Active Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '',
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-checkout #payment .woocommerce-SavedPaymentMethods > li > input[type=radio]:checked + label:before,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-checkout #payment ul.payment_methods > li > input[type=radio]:checked + label:before' => 'border-color: {{VALUE}};',

                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-checkout #payment .woocommerce-SavedPaymentMethods > li > input[type=radio]:checked + label:after,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-checkout #payment ul.payment_methods > li > input[type=radio]:checked + label:after' => 'background-color: {{VALUE}};',
                ],
                'separator' => 'after'
            ]
        );

        $this->add_control(
            'saved_payment_checkbox_default_color',
            [
                'label' => __('Checkbox Default Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '',
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-checkout #payment .woocommerce-SavedPaymentMethods-saveNew > label:before,
                    {{WRAPPER}} .wpfnl-checkout #mailpoet_woocommerce_checkout_optin_field #mailpoet_woocommerce_checkout_optin' => 'border-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'saved_payment_checkbox_color',
            [
                'label' => __('Checkbox Active Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '',
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-checkout #payment .woocommerce-SavedPaymentMethods-saveNew > input[type=checkbox]:checked + label:before,
                    {{WRAPPER}} .wpfnl-checkout #mailpoet_woocommerce_checkout_optin_field #mailpoet_woocommerce_checkout_optin:checked' => 'background-color: {{VALUE}}; border-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'saved_payment_checkbox_tic_color',
            [
                'label' => __('Checkbox Tic Sign Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '',
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-checkout #payment .woocommerce-SavedPaymentMethods-saveNew > label:after' => 'border-color: {{VALUE}};',
                ],
                'separator' => 'after'
            ]
        );


        $this->add_control(
            'payment_method_border_style',
            [
                'label' => __('Border Style', 'wpfnl'),
                'type' => Controls_Manager::SELECT,
                'label_block' => false,
                'default' => '',
                'options' => [
                    '' => __('Inherit', 'wpfnl'),
                    'solid' => __('Solid', 'wpfnl'),
                    'double' => __('Double', 'wpfnl'),
                    'dotted' => __('Dotted', 'wpfnl'),
                    'dashed' => __('Dashed', 'wpfnl'),
                ],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-checkout #payment ul.payment_methods' => 'border-style: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'payment_method_border_size',
            [
                'label' => __('Border Width', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-checkout #payment ul.payment_methods' => 'border-width: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_control(
            'payment_method_border_color',
            [
                'label' => __('Border Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-checkout #payment ul.payment_methods' => 'border-color: {{VALUE}};',
                ],

            ]
        );

        $this->add_responsive_control(
            'payment_method_radius',
            [
                'label' => __('Radius', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', 'em', '%'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-checkout #payment ul.payment_methods' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_responsive_control(
            'payment_method_padding',
            [
                'label' => __('Padding', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', 'em', '%'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-checkout #payment ul.payment_methods' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_responsive_control(
            'payment_method_margin',
            [
                'label' => __('Margin', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', 'em', '%'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-checkout #payment ul.payment_methods' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
                'separator' => 'after',
            ]
        );

        // ----Payment Box style-----
        $this->add_control(
            'payment_box_heading_style',
            [
                'label' => __('Payment Box Style', 'wpfnl'),
                'type' => Controls_Manager::HEADING,
                'label_block' => true,
            ]
        );

        $this->add_control(
            'payment_box_txt_color',
            [
                'label' => __('Text Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '',
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-checkout #payment div.payment_box' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'payment_box_bg_color',
            [
                'label' => __('Background Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-checkout #payment div.payment_box' => 'background-color: {{VALUE}};',
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-checkout #payment div.payment_box:before' => 'border-bottom-color: {{VALUE}};',
                ],

            ]
        );
        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'payment_box_typography',
                'label' => 'Typography',
                'selector' => '{{WRAPPER}} .wpfnl-checkout .woocommerce-checkout #payment div.payment_box',
            ]
        );
        $this->add_responsive_control(
            'payment_box_radius',
            [
                'label' => __('Radius', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', 'em', '%'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-checkout #payment div.payment_box' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_responsive_control(
            'payment_box_padding',
            [
                'label' => __('Padding', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', 'em', '%'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-checkout #payment div.payment_box' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_responsive_control(
            'payment_box_margin',
            [
                'label' => __('Margin', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', 'em', '%'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-checkout #payment div.payment_box' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
                'separator' => 'after',
            ]
        );


        // ----Order Button style-----
        $this->add_control(
            'order_button_heading_style',
            [
                'label' => __('Order Button Style', 'wpfnl'),
                'type' => Controls_Manager::HEADING,
                'label_block' => true,
            ]
        );

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'order_button_typography',
                'label' => 'Typography',
                'selector' => '{{WRAPPER}} .wpfnl-checkout .woocommerce #payment #place_order',
            ]
        );

        $this->start_controls_tabs('order_button_tab');
        $this->start_controls_tab(
            'order_button_normal',
            [
                'label' => __('Normal', 'wpfnl'),
            ]
        );

        $this->add_control(
            'order_button_color',
            [
                'label' => __('Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '',
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce #payment #place_order' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'order_button_bg_color',
            [
                'label' => __('Background Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce #payment #place_order' => 'background-color: {{VALUE}};',
                ],

            ]
        );

        $this->add_group_control(
            Group_Control_Box_Shadow::get_type(),
            [
                'name' => 'order_button_box_shadow',
                'selector' => '{{WRAPPER}} .wpfnl-checkout .woocommerce #payment #place_order',
            ]
        );
        $this->end_controls_tab();

        //----hover style---
        $this->start_controls_tab(
            'order_button_button_hover',
            [
                'label' => __('Hover', 'wpfnl'),
            ]
        );

        $this->add_control(
            'order_button_color_hover',
            [
                'label' => __('Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '',
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce #payment #place_order:hover' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'order_button_bg_color_hover',
            [
                'label' => __('Background Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce #payment #place_order:hover' => 'background-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Box_Shadow::get_type(),
            [
                'name' => 'order_button_box_shadow_hover',
                'selector' => '{{WRAPPER}} .wpfnl-checkout .woocommerce #payment #place_order:hover',
            ]
        );
        $this->end_controls_tab();
        $this->end_controls_tabs();
        //-----------------------

        $this->add_responsive_control(
            'order_button_radius',
            [
                'label' => __('Radius', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', 'em', '%'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce #payment #place_order' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
                'separator' => 'before',
            ]
        );

        $this->add_responsive_control(
            'order_button_padding',
            [
                'label' => __('Padding', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', 'em', '%'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce #payment #place_order' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_responsive_control(
            'order_button_margin',
            [
                'label' => __('Margin', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', 'em', '%'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce #payment #place_order' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
                'separator' => 'after',
            ]
        );

        $this->end_controls_section();
    }

    /**
     * Register General Style Controls.
     *
     * @since  x.x.x
     * @access protected
     */
    protected function register_global_style_controls()
    {
        $this->start_controls_section(
            'section_general_style_fields',
            [
                'label' => __('Global', 'wpfnl'),
                'tab' => Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_control(
            'global_primary_color',
            [
                'label' => __('Primary Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '',
                'selectors' => [
                    '{{WRAPPER}}  .woocommerce-checkout .product-name .remove:hover,
            {{WRAPPER}}  #payment input[type=checkbox]:checked:before,
            {{WRAPPER}}  .woocommerce-shipping-fields [type="checkbox"]:checked:before,
            {{WRAPPER}} -info::before,
            {{WRAPPER}} .wpfunnels-checkout-form .woocommerce-message::before,
            {{WRAPPER}} .wpfunnels-checkout-form .woocommerce a,
            {{WRAPPER}} .wpfunnels-checkout-form-two-step .wpfunnels-checkout-form-steps .wpfunnels-current .step-name,
            body .wpfunnels-pre-checkout-offer-wrapper .wpfunnels-content-main-head .wpfunnels-content-modal-title .wpfunnels_first_name' => 'color: {{VALUE}};',

                    '{{WRAPPER}} .wpfunnels-checkout-form .woocommerce .woocommerce-checkout .product-name .remove:hover,
            {{WRAPPER}} .wpfunnels-checkout-form .woocommerce #payment input[type=checkbox]:focus,
            {{WRAPPER}} .wpfunnels-checkout-form .woocommerce .woocommerce-shipping-fields [type="checkbox"]:focus,
            {{WRAPPER}} .wpfunnels-checkout-form .woocommerce #payment input[type=radio]:checked:focus,
            {{WRAPPER}} .wpfunnels-checkout-form .woocommerce #payment input[type=radio]:not(:checked):focus,
            {{WRAPPER}} .wpfunnels-checkout-form .woocommerce #order_review button,
            {{WRAPPER}} .wpfunnels-checkout-form .woocommerce form.woocommerce-form-login .form-row button,
            {{WRAPPER}} .wpfunnels-checkout-form .woocommerce #order_review button.wpfunnels-btn-small,
            {{WRAPPER}} .wpfunnels-checkout-form .woocommerce-checkout form.woocommerce-form-login .button,
            {{WRAPPER}} .wpfunnels-checkout-form .woocommerce-checkout form.checkout_coupon .button,
            {{WRAPPER}} .wpfunnels-checkout-form .woocommerce-checkout form.login .button:hover,
            {{WRAPPER}} .wpfunnels-checkout-form .woocommerce-checkout form.checkout_coupon .button:hover,
            {{WRAPPER}} .wpfunnels-checkout-form .woocommerce #payment #place_order:hover,
            {{WRAPPER}} .wpfunnels-checkout-form .woocommerce #order_review button.wpfunnels-btn-small:hover,
            {{WRAPPER}} .wpfunnels-checkout-form-two-step .woocommerce .wpfunnels-checkout-form-nav-btns .wpfunnels-next-button,
            {{WRAPPER}} .wpfunnels-checkout-form-two-step .wpfunnels-checkout-form-note,
            body .wpfunnels-pre-checkout-offer-wrapper #wpfunnels-pre-checkout-offer-content button.wpfunnels-pre-checkout-offer-btn' => 'border-color: {{VALUE}};',

                    '{{WRAPPER}} .wpfunnels-checkout-form .woocommerce #payment input[type=radio]:checked:before,
            {{WRAPPER}} .wpfunnels-checkout-form .woocommerce #order_review button,
            {{WRAPPER}} .wpfunnels-checkout-form .woocommerce form.woocommerce-form-login .form-row button,
            {{WRAPPER}} .wpfunnels-checkout-form .woocommerce #order_review button.wpfunnels-btn-small,
            {{WRAPPER}} .wpfunnels-checkout-form .woocommerce-checkout form.woocommerce-form-login .button,
            {{WRAPPER}} .wpfunnels-checkout-form .woocommerce-checkout form.checkout_coupon .button,
            {{WRAPPER}} .wpfunnels-checkout-form .woocommerce-checkout form.login .button:hover,
            {{WRAPPER}} .wpfunnels-checkout-form .woocommerce-checkout form.checkout_coupon .button:hover,
            {{WRAPPER}} .wpfunnels-checkout-form .woocommerce #payment #place_order:hover,
            {{WRAPPER}} .wpfunnels-checkout-form .woocommerce #order_review button.wpfunnels-btn-small:hover,
            {{WRAPPER}} .wpfunnels-checkout-form-two-step  .wpfunnels-checkout-form-steps .step-one.wpfunnels-current:before,
            {{WRAPPER}} .wpfunnels-checkout-form-two-step  .wpfunnels-checkout-form-steps .step-two.wpfunnels-current:before,
            {{WRAPPER}} .wpfunnels-checkout-form-two-step .wpfunnels-checkout-form-steps .steps.wpfunnels-current:before,
            {{WRAPPER}} .wpfunnels-checkout-form-two-step .wpfunnels-checkout-form-note,
            body .wpfunnels-pre-checkout-offer-wrapper .wpfunnels-nav-bar-step.active .wpfunnels-progress-nav-step,
            body .wpfunnels-pre-checkout-offer-wrapper .wpfunnels-nav-bar-step.active .wpfunnels-nav-bar-step-line:before,
            body .wpfunnels-pre-checkout-offer-wrapper .wpfunnels-nav-bar-step.active .wpfunnels-nav-bar-step-line:after' => 'background-color: {{VALUE}};',

                    '{{WRAPPER}} .wpfunnels-checkout-form-two-step .wpfunnels-checkout-form-note:before' => 'border-top-color: {{VALUE}};',

                    '{{WRAPPER}} .wpfunnels-checkout-form-two-step .woocommerce .wpfunnels-checkout-form-nav-btns .wpfunnels-next-button,
            {{WRAPPER}} .wpfunnels-checkout-form-two-step .woocommerce .wpfunnels-checkout-form-nav-btns a.wpfunnels-next-button,
            {{WRAPPER}} .wpfunnels-checkout-form form.checkout_coupon .button,
            body .wpfunnels-pre-checkout-offer-wrapper #wpfunnels-pre-checkout-offer-content button.wpfunnels-pre-checkout-offer-btn' => 'background-color: {{VALUE}}; color: #fff;',
                ],
            ]
        );

        $this->add_control(
            'global_text_color',
            [
                'label' => __('Text Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '',
                'selectors' => [
                    '{{WRAPPER}} .wpfunnels-checkout-form,
            {{WRAPPER}} .wpfunnels-checkout-form #payment .woocommerce-privacy-policy-text p' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'global_typography',
                'label' => 'Typography',
                'selector' => '{{WRAPPER}} .wpfunnels-checkout-form',
            ]
        );

        $this->end_controls_section();
    }

    /**
     * Register Button Style Controls.
     *
     * @since  x.x.x
     * @access protected
     */
    protected function register_button_style_controls()
    {
        $this->start_controls_section(
            'button_section',
            [
                'label' => __('Buttons', 'wpfnl'),
                'tab' => Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'buttons_typography',
                'label' => 'Typography',
                'selector' => '{{WRAPPER}} .wpfunnels-checkout-form .woocommerce #order_review button,
          {{WRAPPER}} .wpfunnels-checkout-form .woocommerce form.woocommerce-form-login .form-row button,
          {{WRAPPER}} .wpfunnels-checkout-form .woocommerce #order_review button.wpfnl-btn-small,
          {{WRAPPER}} .wpfunnels-checkout-form .woocommerce-checkout form.woocommerce-form-login .button,
          {{WRAPPER}} .wpfunnels-checkout-form .woocommerce-checkout form.checkout_coupon .button,
          {{WRAPPER}} .wpfunnels-checkout-form form.checkout_coupon .button,
          {{WRAPPER}} .wpfunnels-checkout-form-two-step .woocommerce .wpfunnels-checkout-form-nav-btns .wpfnl-next-button,
          body .wpfnl-pre-checkout-offer-wrapper #wpfnl-pre-checkout-offer-content button.wpfnl-pre-checkout-offer-btn',
            ]
        );

        $this->start_controls_tabs('tabs_button_style');

        $this->start_controls_tab(
            'tab_button_normal',
            [
                'label' => __('Normal', 'wpfnl'),
            ]
        );

        $this->add_control(
            'button_text_color',
            [
                'label' => __('Text Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '',
                'selectors' => [
                    '{{WRAPPER}} .wpfunnels-checkout-form .woocommerce #order_review button,
                {{WRAPPER}} .wpfunnels-checkout-form .woocommerce form.woocommerce-form-login .form-row button,
                {{WRAPPER}} .wpfunnels-checkout-form .woocommerce #order_review button.wpfnl-btn-small,
                {{WRAPPER}} .wpfunnels-checkout-form .woocommerce-checkout form.woocommerce-form-login .button,
                {{WRAPPER}} .wpfunnels-checkout-form .woocommerce-checkout form.checkout_coupon .button,
                {{WRAPPER}} .wpfunnels-checkout-form form.checkout_coupon .button,
                {{WRAPPER}} .wpfunnels-checkout-form-two-step .woocommerce .wpfunnels-checkout-form-nav-btns .wpfnl-next-button,
                body .wpfnl-pre-checkout-offer-wrapper #wpfnl-pre-checkout-offer-content button.wpfnl-pre-checkout-offer-btn' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Background::get_type(),
            [
                'name' => 'btn_background_color',
                'label' => __('Background Color', 'wpfnl'),
                'types' => ['classic', 'gradient'],
                'selector' => '{{WRAPPER}} .wpfunnels-checkout-form .woocommerce #order_review button,
              {{WRAPPER}} .wpfunnels-checkout-form .woocommerce form.woocommerce-form-login .form-row button,
              {{WRAPPER}} .wpfunnels-checkout-form .woocommerce #order_review button.wpfnl-btn-small,
              {{WRAPPER}} .wpfunnels-checkout-form .woocommerce-checkout form.woocommerce-form-login .button,
              {{WRAPPER}} .wpfunnels-checkout-form .woocommerce-checkout form.checkout_coupon .button,
              {{WRAPPER}} .wpfunnels-checkout-form form.checkout_coupon .button,
              {{WRAPPER}} .wpfunnels-checkout-form-two-step .woocommerce .wpfunnels-checkout-form-nav-btns .wpfnl-next-button,
              body .wpfnl-pre-checkout-offer-wrapper #wpfnl-pre-checkout-offer-content button.wpfnl-pre-checkout-offer-btn',
            ]
        );

        $this->add_group_control(
            Group_Control_Border::get_type(),
            [
                'name' => 'btn_border',
                'label' => __('Border', 'wpfnl'),
                'selector' => '{{WRAPPER}} .wpfunnels-checkout-form .woocommerce #order_review button,
              {{WRAPPER}} .wpfunnels-checkout-form .woocommerce form.woocommerce-form-login .form-row button,
              {{WRAPPER}} .wpfunnels-checkout-form .woocommerce #order_review button.wpfnl-btn-small,
              {{WRAPPER}} .wpfunnels-checkout-form .woocommerce-checkout form.woocommerce-form-login .button,
              {{WRAPPER}} .wpfunnels-checkout-form .woocommerce-checkout form.checkout_coupon .button,
              {{WRAPPER}} .wpfunnels-checkout-form form.checkout_coupon .button,
              {{WRAPPER}} .wpfunnels-checkout-form-two-step .woocommerce .wpfunnels-checkout-form-nav-btns .wpfnl-next-button,
              body .wpfnl-pre-checkout-offer-wrapper #wpfnl-pre-checkout-offer-content button.wpfnl-pre-checkout-offer-btn',
            ]
        );

        $this->add_responsive_control(
            'btn_border_radius',
            [
                'label' => __('Rounded Corners', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', '%'],
                'selectors' => [
                    '{{WRAPPER}} .wpfunnels-checkout-form .woocommerce #order_review button,
                {{WRAPPER}} .wpfunnels-checkout-form .woocommerce form.woocommerce-form-login .form-row button,
                {{WRAPPER}} .wpfunnels-checkout-form .woocommerce #order_review button.wpfnl-btn-small,
                {{WRAPPER}} .wpfunnels-checkout-form .woocommerce-checkout form.woocommerce-form-login .button,
                {{WRAPPER}} .wpfunnels-checkout-form .woocommerce-checkout form.checkout_coupon .button,
                {{WRAPPER}} .wpfunnels-checkout-form form.checkout_coupon .button,
                {{WRAPPER}} .wpfunnels-checkout-form-two-step .woocommerce .wpfunnels-checkout-form-nav-btns .wpfnl-next-button,
                body .wpfnl-pre-checkout-offer-wrapper #wpfnl-pre-checkout-offer-content button.wpfnl-pre-checkout-offer-btn' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Box_Shadow::get_type(),
            [
                'name' => 'button_box_shadow',
                'selector' => '{{WRAPPER}} .wpfunnels-checkout-form .woocommerce #order_review button,
              {{WRAPPER}} .wpfunnels-checkout-form .woocommerce form.woocommerce-form-login .form-row button,
              {{WRAPPER}} .wpfunnels-checkout-form .woocommerce #order_review button.wpfnl-btn-small,
              {{WRAPPER}} .wpfunnels-checkout-form .woocommerce-checkout form.woocommerce-form-login .button,
              {{WRAPPER}} .wpfunnels-checkout-form .woocommerce-checkout form.checkout_coupon .button,
              {{WRAPPER}} .wpfunnels-checkout-form form.checkout_coupon .button,
              {{WRAPPER}} .wpfunnels-checkout-form-two-step .woocommerce .wpfunnels-checkout-form-nav-btns .wpfnl-next-button,
              body .wpfnl-pre-checkout-offer-wrapper #wpfnl-pre-checkout-offer-content button.wpfnl-pre-checkout-offer-btn',
            ]
        );

        $this->end_controls_tab();

        $this->start_controls_tab(
            'tab_button_hover',
            [
                'label' => __('Hover', 'wpfnl'),
            ]
        );

        $this->add_control(
            'btn_hover_color',
            [
                'label' => __('Text Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .wpfunnels-checkout-form .woocommerce-checkout form.login .button:hover,
                {{WRAPPER}} .wpfunnels-checkout-form .woocommerce-checkout form.checkout_coupon .button:hover,
                {{WRAPPER}} .wpfunnels-checkout-form .woocommerce #payment #place_order:hover,
                {{WRAPPER}} .wpfunnels-checkout-form .woocommerce #order_review button.wpfnl-btn-small:hover,
                {{WRAPPER}} .wpfunnels-checkout-form form.checkout_coupon .button:hover,
                {{WRAPPER}} .wpfunnels-checkout-form-two-step .woocommerce .wpfunnels-checkout-form-nav-btns .wpfnl-next-button:hover,
                body .wpfnl-pre-checkout-offer-wrapper #wpfnl-pre-checkout-offer-content button.wpfnl-pre-checkout-offer-btn' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'button_hover_border_color',
            [
                'label' => __('Border Hover Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .wpfunnels-checkout-form .woocommerce-checkout form.login .button:hover,
                {{WRAPPER}} .wpfunnels-checkout-form .woocommerce-checkout form.checkout_coupon .button:hover,
                {{WRAPPER}} .wpfunnels-checkout-form .woocommerce #payment #place_order:hover,
                {{WRAPPER}} .wpfunnels-checkout-form .woocommerce #order_review button.wpfnl-btn-small:hover,
                {{WRAPPER}} .wpfunnels-checkout-form form.checkout_coupon .button:hover,
                {{WRAPPER}} .wpfunnels-checkout-form-two-step .woocommerce .wpfunnels-checkout-form-nav-btns .wpfnl-next-button:hover,
                body .wpfnl-pre-checkout-offer-wrapper #wpfnl-pre-checkout-offer-content button.wpfnl-pre-checkout-offer-btn' => 'border-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Background::get_type(),
            [
                'name' => 'button_background_hover_color',
                'label' => __('Background Color', 'wpfnl'),
                'types' => ['classic', 'gradient'],
                'selector' => '{{WRAPPER}} .wpfunnels-checkout-form .woocommerce-checkout form.login .button:hover,
              {{WRAPPER}} .wpfunnels-checkout-form .woocommerce-checkout form.checkout_coupon .button:hover,
              {{WRAPPER}} .wpfunnels-checkout-form .woocommerce #payment #place_order:hover,
              {{WRAPPER}} .wpfunnels-checkout-form .woocommerce #order_review button.wpfnl-btn-small:hover,
              {{WRAPPER}} .wpfunnels-checkout-form form.checkout_coupon .button:hover,
              {{WRAPPER}} .wpfunnels-checkout-form-two-step .woocommerce .wpfunnels-checkout-form-nav-btns .wpfnl-next-button:hover,
              body .wpfnl-pre-checkout-offer-wrapper #wpfnl-pre-checkout-offer-content button.wpfnl-pre-checkout-offer-btn',
            ]
        );

        $this->end_controls_tab();

        $this->end_controls_tabs();

        $this->end_controls_section();
    }

    /**
     * Function to get skin types.
     *
     * @since  x.x.x
     * @access protected
     */
    protected function get_skin_types()
    {
        $skin_options = [];

        $skin_options = [
            'default' => __('Default', 'wpfnl'),
            'style-one' => __('Floating Labels', 'wpfnl'),
        ];

        return $skin_options;
    }

    /**
     * Register Billing Fields Style Controls.
     *
     * @since  x.x.x
     * @access protected
     */
    protected function register_billing_style_controls()
    {
        $this->start_controls_section(
            'billing_input_section',
            [
                'label' => __('Billing Section', 'wpfnl'),
                'tab' => Controls_Manager::TAB_STYLE,
            ]
        );

        // ----headding style-----
        $this->add_control(
            'billing_heading_style',
            [
                'label' => __('Heading Style', 'wpfnl'),
                'type' => Controls_Manager::HEADING,
                'label_block' => true,
            ]
        );

        $this->add_control(
            'billing_heading_text_color',
            [
                'label' => __('Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '',
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-billing-fields h3,
                    {{WRAPPER}}  .wpfnl-checkout .woocommerce-billing-fields h3 span' => 'color: {{VALUE}};'
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'billing_heading_typography',
                'label' => 'Typography',
                'selector' => '{{WRAPPER}} .wpfnl-checkout .woocommerce-billing-fields h3,
                {{WRAPPER}} .woocommerce.woocommerce-checkout #customer_details .woocommerce-billing-fields h3,
                {{WRAPPER}} .woocommerce-page.woocommerce-checkout #customer_details .woocommerce-billing-fields h3',
            ]
        );

        $this->add_responsive_control(
            'billing_heading_margin',
            [
                'label' => __('Margin', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', '%', 'em'],
                'selectors' => [
                    '{{WRAPPER}}  .wpfnl-checkout .woocommerce-billing-fields h3' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}',
                ],
            ]
        );

        $this->add_responsive_control(
            'billing_heading_padding',
            [
                'label' => __('Padding', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', '%', 'em'],
                'selectors' => [
                    '{{WRAPPER}}  .wpfnl-checkout .woocommerce-billing-fields h3' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}',
                ],
                'separator' => 'after',
            ]
        );
        //-----end heading style-----


        // -----label style------
        $this->add_control(
            'billing_label_style',
            [
                'label' => __('Label Style', 'wpfnl'),
                'type' => Controls_Manager::HEADING,
                'label_block' => true,
            ]
        );

        $this->add_control(
            'billing_label_color',
            [
                'label' => __('Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '',
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-billing-fields p.form-row label' => 'color: {{VALUE}};'
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'billing_label_typography',
                'label' => 'Typography',
                'selector' => '{{WRAPPER}} .wpfnl-checkout .woocommerce-billing-fields p.form-row label',
            ]
        );

        $this->add_responsive_control(
            'billing_label_margin',
            [
                'label' => __('Margin', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', '%', 'em'],
                'selectors' => [
                    '{{WRAPPER}}  .wpfnl-checkout .woocommerce-billing-fields p.form-row label' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}',
                ],
                'separator' => 'after',
            ]
        );
        //-----end label style-----


        // -----input field style------
        $this->add_control(
            'billing_input_field_style',
            [
                'label' => __('Input Field Style', 'wpfnl'),
                'type' => Controls_Manager::HEADING,
                'label_block' => true,
            ]
        );

        $this->add_control(
            'billing_input_color',
            [
                'label' => __('Text Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-billing-fields .form-row input.input-text,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-billing-fields .form-row textarea,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-billing-fields .select2-container--default .select2-selection--single,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-billing-fields .select2-container--default .select2-selection--single .select2-selection__rendered,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-billing-fields .form-row select,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-billing-fields ::placeholder,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-billing-fields ::-webkit-input-placeholder' => 'color: {{VALUE}} !important;',
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'billing_input_text_typography',
                'label' => 'Typography',
                'selector' => '{{WRAPPER}} .wpfnl-checkout .woocommerce-billing-fields .form-row input.input-text,
                {{WRAPPER}} .wpfnl-checkout .woocommerce-account-fields .form-row input.input-text,
                {{WRAPPER}} .wpfnl-checkout .woocommerce-billing-fields .form-row textarea,
                {{WRAPPER}} .wpfnl-checkout .woocommerce-billing-fields .select2-container--default .select2-selection--single,
                {{WRAPPER}} .woocommerce-billing-fields .select2-container--default .select2-selection--single .select2-selection__rendered,
                {{WRAPPER}} .wpfnl-checkout .woocommerce-billing-fields .form-row select.select,
                {{WRAPPER}} .wpfnl-checkout .woocommerce-billing-fields .form-row select,
                {{WRAPPER}} .wpfnl-checkout.floating-label #customer_details #wpfnl_checkout_billing .form-row:not(.create-account) input.input-text:not(#billing_address_2, #shipping_address_2),
                {{WRAPPER}} .wpfnl-checkout.floating-label #customer_details #wpfnl_checkout_billing .form-row:not(.create-account) textarea',
            ]
        );

        $this->add_control(
            'billing_input_bgcolor',
            [
                'label' => __('Background Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-billing-fields .form-row input.input-text,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-account-fields .form-row input.input-text,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-billing-fields .form-row textarea,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-billing-fields .select2-container--default .select2-selection--single,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-billing-fields .form-row select.select,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-billing-fields .form-row select,
                    {{WRAPPER}} .wpfnl-checkout.floating-label #customer_details #wpfnl_checkout_billing .form-row:not(.create-account) > label' => 'background-color: {{VALUE}};',
                ],
            ]
        );


        $this->add_control(
            'billing_input_border_style',
            [
                'label' => __('Border Style', 'wpfnl'),
                'type' => Controls_Manager::SELECT,
                'label_block' => false,
                'default' => '',
                'options' => [
                    '' => __('Inherit', 'wpfnl'),
                    'solid' => __('Solid', 'wpfnl'),
                    'double' => __('Double', 'wpfnl'),
                    'dotted' => __('Dotted', 'wpfnl'),
                    'dashed' => __('Dashed', 'wpfnl'),
                ],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-billing-fields .form-row input.input-text,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-account-fields .form-row input.input-text,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-billing-fields .form-row textarea,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-billing-fields .select2-container--default .select2-selection--single,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-billing-fields .form-row select.select,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-billing-fields .form-row select' => 'border-style: {{VALUE}};',
                ],
            ]
        );
        $this->add_control(
            'billing_input_border_size',
            [
                'label' => __('Border Width', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-billing-fields .form-row input.input-text,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-account-fields .form-row input.input-text,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-billing-fields .form-row textarea,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-billing-fields .select2-container--default .select2-selection--single,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-billing-fields .form-row select.select,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-billing-fields .form-row select' => 'border-width: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_control(
            'billing_input_border_color',
            [
                'label' => __('Border Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout form .woocommerce-billing-fields .form-row input.input-text,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-account-fields .form-row input.input-text,
                    {{WRAPPER}} .wpfnl-checkout form .woocommerce-billing-fields .form-row textarea,
                    {{WRAPPER}} .wpfnl-checkout form .woocommerce-billing-fields .select2-container--default .select2-selection--single,
                    {{WRAPPER}} .wpfnl-checkout form .woocommerce-billing-fields .form-row select.select,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-billing-fields .select2-container--focus .select2-selection,
                    {{WRAPPER}} .wpfnl-checkout form .woocommerce-billing-fields .form-row select' => 'border-color: {{VALUE}}!important;',
                ],
            ]
        );

        $this->add_responsive_control(
            'billing_input_radius',
            [
                'label' => __('Radius', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', 'em', '%'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout form .woocommerce-billing-fields .form-row input.input-text,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-account-fields .form-row input.input-text,
                    {{WRAPPER}} .wpfnl-checkout form .woocommerce-billing-fields .form-row textarea,
                    {{WRAPPER}} .wpfnl-checkout form .woocommerce-billing-fields .select2-container--default .select2-selection--single,
                    {{WRAPPER}} .wpfnl-checkout form .woocommerce-billing-fields select.select,
                    {{WRAPPER}} .wpfnl-checkout form .woocommerce-billing-fields .form-row select' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_responsive_control(
            'billing_input_padding',
            [
                'label' => __('Padding', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', '%', 'em'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout form .woocommerce-billing-fields .form-row input.input-text,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-account-fields .form-row input.input-text,
                    {{WRAPPER}} .wpfnl-checkout form .woocommerce-billing-fields .form-row textarea,
                    {{WRAPPER}} .wpfnl-checkout form .woocommerce-billing-fields select.select,
                    {{WRAPPER}} .wpfnl-checkout form .woocommerce-billing-fields .form-row select,
                    {{WRAPPER}} .wpfnl-checkout.floating-label #customer_details #wpfnl_checkout_billing .form-row:not(.create-account) input.input-text:not(#billing_address_2, #shipping_address_2),
                    {{WRAPPER}} .wpfnl-checkout.floating-label #customer_details #wpfnl_checkout_billing .form-row:not(.create-account) textarea' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',

                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-billing-fields .select2-container .select2-selection--single .select2-selection__rendered' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}!important;',
                ],

            ]
        );

        $this->add_responsive_control(
            'billing_input_margin',
            [
                'label' => __('Margin', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', '%', 'em'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout form .woocommerce-billing-fields p.form-row:not(#billing_address_1_field),
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-account-fields .form-row' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],

            ]
        );

        $this->end_controls_section();
    }

    /**
     * Register Shipping Fields Style Controls.
     *
     * @since  x.x.x
     * @access protected
     */
    protected function register_shipping_style_controls()
    {
        $this->start_controls_section(
            'shipping_input_section',
            [
                'label' => __('Additional Info / Shipping Section', 'wpfnl'),
                'tab' => Controls_Manager::TAB_STYLE,
            ]
        );

        // ----headding style-----
        $this->add_control(
            'shipping_heading_style',
            [
                'label' => __('Heading Style', 'wpfnl'),
                'type' => Controls_Manager::HEADING,
                'label_block' => true,
            ]
        );

        $this->add_control(
            'shipping_heading_text_color',
            [
                'label' => __('Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '',
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields #ship-to-different-address label.woocommerce-form__label,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-additional-fields > h3, {{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields .shipping-field-title' => 'color: {{VALUE}};'
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'shipping_heading_typography',
                'label' => 'Typography',
                'selector' => '{{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields #ship-to-different-address span,
                {{WRAPPER}} .wpfnl-checkout .woocommerce-additional-fields > h3, {{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields .shipping-field-title'
            ]
        );

        $this->add_responsive_control(
            'shipping_heading_margin',
            [
                'label' => __('Margin', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', '%', 'em'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields #ship-to-different-address,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-additional-fields > h3, {{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields .shipping-field-title' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}',
                ],
            ]
        );

        $this->add_responsive_control(
            'shipping_heading_padding',
            [
                'label' => __('Padding', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', '%', 'em'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields #ship-to-different-address,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-additional-fields > h3, {{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields .shipping-field-title' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}',
                ],
                'separator' => 'after',
            ]
        );
        //-----end heading style-----


        // -----label style------
        $this->add_control(
            'shipping_label_style',
            [
                'label' => __('Label Style', 'wpfnl'),
                'type' => Controls_Manager::HEADING,
                'label_block' => true,
            ]
        );

        $this->add_control(
            'shipping_label_color',
            [
                'label' => __('Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '',
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields p.form-row label,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-additional-fields p.form-row label' => 'color: {{VALUE}};'
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'shipping_label_typography',
                'label' => 'Typography',
                'selector' => '{{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields p.form-row label,
                                {{WRAPPER}} .wpfnl-checkout .woocommerce-additional-fields p.form-row label',
            ]
        );

        $this->add_responsive_control(
            'shipping_label_margin',
            [
                'label' => __('Margin', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', '%', 'em'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields p.form-row label,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-additional-fields p.form-row label' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}',
                ],
                'separator' => 'after',
            ]
        );
        //-----end label style-----


        // -----input field style------
        $this->add_control(
            'shipping_input_field_style',
            [
                'label' => __('Input Field Style', 'wpfnl'),
                'type' => Controls_Manager::HEADING,
                'label_block' => true,
            ]
        );

        $this->add_control(
            'shipping_input_color',
            [
                'label' => __('Text Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields .form-row input.input-text,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-additional-fields .form-row textarea,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields .select2-container--default .select2-selection--single,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields .select2-container--default .select2-selection--single .select2-selection__rendered,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields .form-row select,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields ::placeholder,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields ::-webkit-input-placeholder,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-additional-fields ::placeholder,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce-additional-fields ::-webkit-input-placeholder' => 'color: {{VALUE}} !important;',
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'shipping_input_text_typography',
                'label' => 'Typography',
                'selector' => '{{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields .form-row input.input-text,
                {{WRAPPER}} .wpfnl-checkout .woocommerce-additional-fields .form-row textarea,
                {{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields .select2-container--default .select2-selection--single,
                {{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields .select2-container--default .select2-selection--single .select2-selection__rendered,
                {{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields .form-row select.select,
                {{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields .form-row select,
                {{WRAPPER}} .wpfnl-checkout.floating-label #customer_details #wpfnl_checkout_shipping .form-row:not(.create-account) input.input-text:not(#billing_address_2, #shipping_address_2),
                {{WRAPPER}} .wpfnl-checkout.floating-label #customer_details #wpfnl_checkout_shipping .form-row:not(.create-account) textarea',
            ]
        );

        $this->add_control(
            'shipping_input_bgcolor',
            [
                'label' => __('Background Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields .form-row input.input-text,
            {{WRAPPER}} .wpfnl-checkout .woocommerce-additional-fields .form-row textarea,
            {{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields .select2-container--default .select2-selection--single,
            {{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields .form-row select.select,
            {{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields .form-row select,
            {{WRAPPER}} .wpfnl-checkout.floating-label #customer_details #wpfnl_checkout_shipping .form-row:not(.create-account) > label' => 'background-color: {{VALUE}};',
                ],
            ]
        );


        $this->add_control(
            'shipping_input_border_style',
            [
                'label' => __('Border Style', 'wpfnl'),
                'type' => Controls_Manager::SELECT,
                'label_block' => false,
                'default' => '',
                'options' => [
                    '' => __('Inherit', 'wpfnl'),
                    'solid' => __('Solid', 'wpfnl'),
                    'double' => __('Double', 'wpfnl'),
                    'dotted' => __('Dotted', 'wpfnl'),
                    'dashed' => __('Dashed', 'wpfnl'),
                ],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields .form-row input.input-text,
            {{WRAPPER}} .wpfnl-checkout .woocommerce-additional-fields .form-row textarea,
            {{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields .select2-container--default .select2-selection--single,
            {{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields .form-row select.select,
            {{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields .form-row select' => 'border-style: {{VALUE}};',
                ],
            ]
        );
        $this->add_control(
            'shipping_input_border_size',
            [
                'label' => __('Border Width', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields .form-row input.input-text,
            {{WRAPPER}} .wpfnl-checkout .woocommerce-additional-fields .form-row textarea,
            {{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields .select2-container--default .select2-selection--single,
            {{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields .form-row select.select,
            {{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields .form-row select' => 'border-width: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_control(
            'shipping_input_border_color',
            [
                'label' => __('Border Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout form .woocommerce-shipping-fields .form-row input.input-text,
            {{WRAPPER}} .wpfnl-checkout form .woocommerce-additional-fields .form-row textarea,
            {{WRAPPER}} .wpfnl-checkout form .woocommerce-shipping-fields .select2-container--default .select2-selection--single,
            {{WRAPPER}} .wpfnl-checkout form .woocommerce-shipping-fields .form-row select.select,
            {{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields .select2-container--focus .select2-selection,
            {{WRAPPER}} .wpfnl-checkout form .woocommerce-shipping-fields .form-row select' => 'border-color: {{VALUE}};',
                ],
            ]
        );


        $this->add_responsive_control(
            'shipping_input_radius',
            [
                'label' => __('Radius', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', 'em', '%'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout form .woocommerce-shipping-fields .form-row input.input-text,
                    {{WRAPPER}} .wpfnl-checkout form .woocommerce-additional-fields .form-row textarea,
                    {{WRAPPER}} .wpfnl-checkout form .woocommerce-shipping-fields .select2-container--default .select2-selection--single,
                    {{WRAPPER}} .wpfnl-checkout form .woocommerce-shipping-fields select.select,
                    {{WRAPPER}} .wpfnl-checkout form .woocommerce-shipping-fields .form-row select' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_responsive_control(
            'shipping_input_padding',
            [
                'label' => __('Padding', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', '%', 'em'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout form .woocommerce-shipping-fields .form-row input.input-text,
                    {{WRAPPER}} .wpfnl-checkout form .woocommerce-additional-fields .form-row textarea,
                    {{WRAPPER}} .wpfnl-checkout form .woocommerce-shipping-fields select.select,
                    {{WRAPPER}} .wpfnl-checkout form .woocommerce-shipping-fields .form-row select,
                    {{WRAPPER}} .wpfnl-checkout.floating-label #customer_details #wpfnl_checkout_shipping .form-row:not(.create-account) input.input-text:not(#billing_address_2, #shipping_address_2),
                    {{WRAPPER}} .wpfnl-checkout.floating-label #customer_details #wpfnl_checkout_shipping .form-row:not(.create-account) textarea' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',

                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-shipping-fields .select2-container .select2-selection--single .select2-selection__rendered' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}!important;',
                ],

            ]
        );

        $this->add_responsive_control(
            'shipping_input_margin',
            [
                'label' => __('Margin', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', '%', 'em'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout form .woocommerce-shipping-fields p.form-row:not(#shipping_address_1_field)' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],

            ]
        );

        $this->end_controls_section();
    }


    /**
     * Register Order Table Style Controls.
     *
     * @since  x.x.x
     * @access protected
     */
    protected function register_your_order_style_controls()
    {
        $this->start_controls_section(
            'your_order_section',
            [
                'label' => __('Order Table Section', 'wpfnl'),
                'tab' => Controls_Manager::TAB_STYLE,
            ]
        );

        // ----headding style-----
        $this->add_control(
            'order_heading_style',
            [
                'label' => __('Heading Style', 'wpfnl'),
                'type' => Controls_Manager::HEADING,
                'label_block' => true,
            ]
        );

        $this->add_control(
            'order_heading_color',
            [
                'label' => __('Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '',
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-checkout #order_review_heading' => 'color: {{VALUE}};'
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'order_heading_typography',
                'label' => 'Typography',
                'selector' => '{{WRAPPER}} .wpfnl-checkout .woocommerce-checkout #order_review_heading',
            ]
        );

        $this->add_responsive_control(
            'order_heading_margin',
            [
                'label' => __('Margin', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', '%', 'em'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-checkout #order_review_heading' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}!important',
                ],
            ]
        );

        $this->add_responsive_control(
            'order_heading_padding',
            [
                'label' => __('Padding', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', '%', 'em'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-checkout #order_review_heading' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}!important',
                ],
                'separator' => 'after',
            ]
        );
        //-----end heading style-----

        // ----order table style-----
        $this->add_control(
            'order_table_style',
            [
                'label' => __('Table Style', 'wpfnl'),
                'type' => Controls_Manager::HEADING,
                'label_block' => true,
            ]
        );

        $this->add_control(
            'your_order_text_color',
            [
                'label' => __('Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '',
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-checkout table.woocommerce-checkout-review-order-table td,
                     {{WRAPPER}} .wpfnl-checkout .woocommerce-checkout table.woocommerce-checkout-review-order-table th' => 'color: {{VALUE}};'
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'your_order_text_typography',
                'label' => 'Typography',
                'selector' => '{{WRAPPER}} .wpfnl-checkout .woocommerce-checkout table.woocommerce-checkout-review-order-table td,
                {{WRAPPER}} .wpfnl-checkout .woocommerce-checkout table.woocommerce-checkout-review-order-table th',
            ]
        );

        $this->add_control(
            'order_table_border_style',
            [
                'label' => __('Border Style', 'wpfnl'),
                'type' => Controls_Manager::SELECT,
                'label_block' => false,
                'default' => '',
                'options' => [
                    '' => __('Inherit', 'wpfnl'),
                    'solid' => __('Solid', 'wpfnl'),
                    'double' => __('Double', 'wpfnl'),
                    'dotted' => __('Dotted', 'wpfnl'),
                    'dashed' => __('Dashed', 'wpfnl'),
                ],

                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table' => 'border-style: {{VALUE}}!important;',
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table thead th,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table thead td,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table tbody th,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table tbody td,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table tfoot td,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table tfoot th' => 'border-left-style: {{VALUE}}!important; border-top-style: {{VALUE}}!important;',
                ],
            ]
        );

        $this->add_control(
            'order_table_border_size',
            [
                'label' => __('Border Width', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table' => 'border-width: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}!important; border-top: none!important;',

                    '{{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table thead th,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table thead td,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table tbody th,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table tbody td,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table tfoot td,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table tfoot th' => 'border-width: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}!important;',

                    '{{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table thead th:first-child,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table thead td:first-child,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table tbody th:first-child,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table tbody td:first-child,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table tfoot td:first-child,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table tfoot th:first-child' => 'border-left: none!important;',

                ],
            ]
        );

        $this->add_control(
            'order_table_border_color',
            [
                'label' => __('Border Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table' => 'border-color: {{VALUE}}!important;',
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table thead th,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table thead td,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table tbody th,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table tbody td,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table tfoot td,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table tfoot th' => 'border-left-color: {{VALUE}}!important; border-top-color: {{VALUE}}!important;',
                ],

            ]
        );

        $this->add_responsive_control(
            'order_table_radius',
            [
                'label' => __('Radius', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', 'em', '%'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_responsive_control(
            'order_table_cell_padding',
            [
                'label' => __('Cell Padding', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', '%', 'em'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table thead th,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table thead td,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table tbody th,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table tbody td,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table tfoot td,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table tfoot th' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}!important;',
                ],

            ]
        );

        $this->add_responsive_control(
            'order_table_margin',
            [
                'label' => __('Margin', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', '%', 'em'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce table.shop_table' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}!important;',
                ],

            ]
        );

        $this->end_controls_section();
    }


    /**
     * Register Coupon Field Style Controls.
     *
     * @since  x.x.x
     * @access protected
     */
    protected function register_coupon_style_controls()
    {
        $this->start_controls_section(
            'coupon_section',
            [
                'label' => __('Coupon Section', 'wpfnl'),
                'tab' => Controls_Manager::TAB_STYLE,
            ]
        );

        // ----toggle area style-----
        $this->add_control(
            'coupon_toggle_area_style',
            [
                'label' => __('Coupon Toggle Area Style', 'wpfnl'),
                'type' => Controls_Manager::HEADING,
                'label_block' => true,
            ]
        );

        $this->add_control(
            'coupon_toggle_color',
            [
                'label' => __('Text Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-form-coupon-toggle .woocommerce-info' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'coupon_toggle_link_color',
            [
                'label' => __('Link Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-form-coupon-toggle .woocommerce-info a' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'coupon_toggle_bgcolor',
            [
                'label' => __('Background Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-form-coupon-toggle .woocommerce-info' => 'background-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'coupon_toggle_typography',
                'label' => 'Typography',
                'selector' => '{{WRAPPER}} .wpfnl-checkout .woocommerce-form-coupon-toggle .woocommerce-info',
            ]
        );

        $this->add_control(
            'coupon_toggle_border_style',
            [
                'label' => __('Border Style', 'wpfnl'),
                'type' => Controls_Manager::SELECT,
                'label_block' => false,
                'default' => '',
                'options' => [
                    '' => __('Inherit', 'wpfnl'),
                    'solid' => __('Solid', 'wpfnl'),
                    'double' => __('Double', 'wpfnl'),
                    'dotted' => __('Dotted', 'wpfnl'),
                    'dashed' => __('Dashed', 'wpfnl'),
                ],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-form-coupon-toggle .woocommerce-info' => 'border-style: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'coupon_toggle_border_size',
            [
                'label' => __('Border Width', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-form-coupon-toggle .woocommerce-info' => 'border-width: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
                'condition' => [
                    'coupon_toggle_border_style!' => '',
                ]
            ]
        );

        $this->add_control(
            'coupon_toggle_border_color',
            [
                'label' => __('Border Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-form-coupon-toggle .woocommerce-info' => 'border-color: {{VALUE}};',
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-form-coupon-toggle .woocommerce-info::before' => 'color: {{VALUE}};',
                ],
                'condition' => [
                    'coupon_toggle_border_style!' => '',
                ]
            ]
        );


        $this->add_responsive_control(
            'coupon_toggle_radius',
            [
                'label' => __('Radius', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', 'em', '%'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-form-coupon-toggle .woocommerce-info' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_responsive_control(
            'coupon_toggle_padding',
            [
                'label' => __('Padding', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', '%', 'em'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-form-coupon-toggle .woocommerce-info' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',

                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-form-coupon-toggle .woocommerce-info::before' => 'top: {{TOP}}{{UNIT}};',
                ],

            ]
        );

        $this->add_responsive_control(
            'coupon_toggle_margin',
            [
                'label' => __('Margin', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', '%', 'em'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce-form-coupon-toggle .woocommerce-info' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
                'separator' => 'after'

            ]
        );


        // ----coupon form box style-----
        $this->add_control(
            'coupon_form_box_style',
            [
                'label' => __('Coupon Form Box Style', 'wpfnl'),
                'type' => Controls_Manager::HEADING,
                'label_block' => true,
            ]
        );

        $this->add_control(
            'coupon_form_box_color',
            [
                'label' => __('Text Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce form.woocommerce-form-coupon p' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'coupon_form_box_bgcolor',
            [
                'label' => __('Background Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce form.woocommerce-form-coupon' => 'background-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'coupon_form_box_typography',
                'label' => 'Typography',
                'selector' => '{{WRAPPER}} .wpfnl-checkout .woocommerce form.woocommerce-form-coupon p',
            ]
        );

        $this->add_control(
            'coupon_form_box_border_style',
            [
                'label' => __('Border Style', 'wpfnl'),
                'type' => Controls_Manager::SELECT,
                'label_block' => false,
                'default' => '',
                'options' => [
                    '' => __('Inherit', 'wpfnl'),
                    'solid' => __('Solid', 'wpfnl'),
                    'double' => __('Double', 'wpfnl'),
                    'dotted' => __('Dotted', 'wpfnl'),
                    'dashed' => __('Dashed', 'wpfnl'),
                ],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce form.woocommerce-form-coupon' => 'border-style: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'coupon_form_box_border_size',
            [
                'label' => __('Border Width', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce form.woocommerce-form-coupon' => 'border-width: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
                'condition' => [
                    'coupon_form_box_border_style!' => '',
                ]
            ]
        );

        $this->add_control(
            'coupon_form_box_border_color',
            [
                'label' => __('Border Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce form.woocommerce-form-coupon' => 'border-color: {{VALUE}};',
                ],
                'condition' => [
                    'coupon_form_box_border_style!' => '',
                ]
            ]
        );

        $this->add_responsive_control(
            'coupon_form_box_radius',
            [
                'label' => __('Radius', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', 'em', '%'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce form.woocommerce-form-coupon' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_responsive_control(
            'coupon_form_box_padding',
            [
                'label' => __('Padding', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', '%', 'em'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce form.woocommerce-form-coupon' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],

            ]
        );

        $this->add_responsive_control(
            'coupon_form_box_margin',
            [
                'label' => __('Margin', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', '%', 'em'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce form.woocommerce-form-coupon' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
                'separator' => 'after'
            ]
        );

        // ----coupon input field style-----
        $this->add_control(
            'coupon_input_field_style',
            [
                'label' => __('Coupon Input field Style', 'wpfnl'),
                'type' => Controls_Manager::HEADING,
                'label_block' => true,
            ]
        );

        $this->add_control(
            'coupon_input_field_color',
            [
                'label' => __('Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce form.woocommerce-form-coupon .input-text,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce form.woocommerce-form-coupon ::placeholder,
                    {{WRAPPER}} .wpfnl-checkout .woocommerce form.woocommerce-form-coupon ::-webkit-input-placeholder' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'coupon_input_field_bgcolor',
            [
                'label' => __('Background Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce form.woocommerce-form-coupon .input-text' => 'background-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'coupon_input_field_typography',
                'label' => 'Typography',
                'selector' => '{{WRAPPER}} .wpfnl-checkout .woocommerce form.woocommerce-form-coupon .input-text',
            ]
        );

        $this->add_control(
            'coupon_input_field_border_style',
            [
                'label' => __('Border Style', 'wpfnl'),
                'type' => Controls_Manager::SELECT,
                'label_block' => false,
                'default' => '',
                'options' => [
                    '' => __('Inherit', 'wpfnl'),
                    'solid' => __('Solid', 'wpfnl'),
                    'double' => __('Double', 'wpfnl'),
                    'dotted' => __('Dotted', 'wpfnl'),
                    'dashed' => __('Dashed', 'wpfnl'),
                ],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce form.woocommerce-form-coupon .input-text' => 'border-style: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'coupon_input_field_border_size',
            [
                'label' => __('Border Width', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce form.woocommerce-form-coupon .input-text' => 'border-width: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}!important;',
                ],
                'condition' => [
                    'coupon_input_field_border_style!' => '',
                ]
            ]
        );

        $this->add_control(
            'coupon_input_field_border_color',
            [
                'label' => __('Border Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce form.woocommerce-form-coupon .input-text' => 'border-color: {{VALUE}};',
                ],
                'condition' => [
                    'coupon_input_field_border_style!' => '',
                ]
            ]
        );


        $this->add_responsive_control(
            'coupon_input_field_radius',
            [
                'label' => __('Radius', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', 'em', '%'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce form.woocommerce-form-coupon .input-text' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_responsive_control(
            'coupon_input_field_padding',
            [
                'label' => __('Padding', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', '%', 'em'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce form.woocommerce-form-coupon .input-text' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}!important;',
                ],
                'separator' => 'after'
            ]
        );


        // ----Coupon Button style-----
        $this->add_control(
            'coupon_button_style',
            [
                'label' => __('Coupon Button Style', 'wpfnl'),
                'type' => Controls_Manager::HEADING,
                'label_block' => true,
            ]
        );

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'coupon_button_typography',
                'label' => 'Typography',
                'selector' => '{{WRAPPER}} .wpfnl-checkout .woocommerce form.woocommerce-form-coupon button.button',
            ]
        );

        $this->start_controls_tabs('coupon_button_tab');
        $this->start_controls_tab(
            'coupon_button_normal',
            [
                'label' => __('Normal', 'wpfnl'),
            ]
        );

        $this->add_control(
            'coupon_button_color',
            [
                'label' => __('Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '',
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce form.woocommerce-form-coupon button.button' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'coupon_button_bg_color',
            [
                'label' => __('Background Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce form.woocommerce-form-coupon button.button' => 'background-color: {{VALUE}};',
                ],

            ]
        );

        $this->add_group_control(
            Group_Control_Box_Shadow::get_type(),
            [
                'name' => 'coupon_button_box_shadow',
                'selector' => '{{WRAPPER}} .wpfnl-checkout .woocommerce form.woocommerce-form-coupon button.button',
            ]
        );
        $this->end_controls_tab();

        //----hover style---
        $this->start_controls_tab(
            'coupon_button_button_hover',
            [
                'label' => __('Hover', 'wpfnl'),
            ]
        );

        $this->add_control(
            'coupon_button_color_hover',
            [
                'label' => __('Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'default' => '',
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce form.woocommerce-form-coupon button.button:hover' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'coupon_button_bg_color_hover',
            [
                'label' => __('Background Color', 'wpfnl'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce form.woocommerce-form-coupon button.button:hover' => 'background-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Box_Shadow::get_type(),
            [
                'name' => 'coupon_button_box_shadow_hover',
                'selector' => '{{WRAPPER}} .wpfnl-checkout .woocommerce form.woocommerce-form-coupon button.button:hover',
            ]
        );
        $this->end_controls_tab();
        $this->end_controls_tabs();
        //-----------------------

        $this->add_responsive_control(
            'coupon_button_radius',
            [
                'label' => __('Radius', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', 'em', '%'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce form.woocommerce-form-coupon button.button' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
                'separator' => 'before',
            ]
        );

        $this->add_responsive_control(
            'coupon_button_padding',
            [
                'label' => __('Padding', 'wpfnl'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', 'em', '%'],
                'selectors' => [
                    '{{WRAPPER}} .wpfnl-checkout .woocommerce form.woocommerce-form-coupon button.button' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );


        $this->end_controls_section();
    }


    /**
     * Render the widget output on the frontend.
     *
     * Written in PHP and used to generate the final HTML.
     *
     * @since 1.0.0
     *
     * @access protected
     */
    protected function render()
    {

        $settings       = $this->get_settings_for_display();

        // ---- Display Conditions ----------------------------------------
        $display_condition = isset($settings['display_condition_type']) ? $settings['display_condition_type'] : 'none';

        // Check display conditions and return early if widget should be hidden
        if ($display_condition === 'user_state') {
            $hide_logged_in = isset($settings['hide_from_logged_in']) ? $settings['hide_from_logged_in'] : 'no';
            $hide_logged_out = isset($settings['hide_from_logged_out']) ? $settings['hide_from_logged_out'] : 'no';

            // Hide from logged in users
            if ($hide_logged_in === 'yes' && is_user_logged_in()) {
                return;
            }

            // Hide from logged out users
            if ($hide_logged_out === 'yes' && !is_user_logged_in()) {
                return;
            }

        } elseif ($display_condition === 'user_role') {
            $hide_for_user_role = isset($settings['hide_for_user_role']) ? $settings['hide_for_user_role'] : 'none';

            if ($hide_for_user_role !== 'none' && is_user_logged_in()) {
                $user = wp_get_current_user();
                if (in_array($hide_for_user_role, $user->roles)) {
                    return;
                }
            }

        } elseif ($display_condition === 'day') {
            $disable_on_days = isset($settings['disable_on_days']) ? $settings['disable_on_days'] : array();

            if (!empty($disable_on_days) && is_array($disable_on_days)) {
                $current_day = strtolower(date('l')); // e.g., 'monday'
                if (in_array($current_day, $disable_on_days)) {
                    return;
                }
            }

        } elseif ($display_condition === 'browser') {
            $hide_on_browser = isset($settings['hide_on_browser']) ? $settings['hide_on_browser'] : 'none';

            if ($hide_on_browser !== 'none') {
                $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? strtolower($_SERVER['HTTP_USER_AGENT']) : '';
                $current_browser = '';

                // Detect browser from user agent
                if (strpos($user_agent, 'edg') !== false) {
                    $current_browser = 'edge';
                } elseif (strpos($user_agent, 'opr') !== false || strpos($user_agent, 'opera') !== false) {
                    $current_browser = 'opera_mini';
                } elseif (strpos($user_agent, 'chrome') !== false) {
                    $current_browser = 'chrome';
                } elseif (strpos($user_agent, 'safari') !== false) {
                    $current_browser = 'safari';
                } elseif (strpos($user_agent, 'firefox') !== false) {
                    $current_browser = 'mozilla';
                }

                // Hide widget if current browser matches
                if ($current_browser === $hide_on_browser) {
                    return;
                }
            }
        } elseif ($display_condition === 'operating_system') {
            $hide_on_os = isset($settings['hide_on_os']) ? $settings['hide_on_os'] : 'none';

            if ($hide_on_os !== 'none') {
                $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? strtolower($_SERVER['HTTP_USER_AGENT']) : '';
                $current_os = '';

                // Detect operating system from user agent
                if (strpos($user_agent, 'windows') !== false || strpos($user_agent, 'win32') !== false || strpos($user_agent, 'win64') !== false) {
                    $current_os = 'windows';
                } elseif (strpos($user_agent, 'macintosh') !== false || strpos($user_agent, 'mac os x') !== false) {
                    $current_os = 'macos';
                } elseif (strpos($user_agent, 'linux') !== false && strpos($user_agent, 'android') === false) {
                    $current_os = 'linux';
                } elseif (strpos($user_agent, 'android') !== false) {
                    $current_os = 'android';
                } elseif (strpos($user_agent, 'iphone') !== false || strpos($user_agent, 'ipad') !== false || strpos($user_agent, 'ipod') !== false) {
                    $current_os = 'ios';
                } elseif (strpos($user_agent, 'sunos') !== false) {
                    $current_os = 'sunos';
                } elseif (strpos($user_agent, 'openbsd') !== false) {
                    $current_os = 'openbsd';
                }

                // Hide widget if current OS matches
                if ($current_os === $hide_on_os) {
                    return;
                }
            }
        }
        // ---- End Display Conditions ------------------------------------

        $checkout       = WC()->checkout();
        if( wp_doing_ajax() && isset($_REQUEST['action']) && 'elementor_ajax' === $_REQUEST['action'] ) {
			$checkout_id = absint( $_REQUEST['editor_post_id'] );
		} else {
			$checkout_id    = get_the_ID();
		}

        //===Coupon Enabler===//
        $coupon_enabler = get_post_meta(get_the_ID(), '_wpfnl_checkout_coupon', true);
        if ( 'no' === $coupon_enabler ) {
            remove_action('woocommerce_before_checkout_form', 'woocommerce_checkout_coupon_form', 10);
        }

		$checkout_layout = isset($settings['checkout_layout']) ? $settings['checkout_layout'] : 'two-column';

        //-----floating label class-----
		$floating_label = isset($settings['checkout_floating_label']) ? $settings['checkout_floating_label'] : '';

        /**
         * Check if pro is activated or not
        */
        if( !Wpfnl_functions::is_wpfnl_pro_activated() && ('wpfnl-multistep' === $checkout_layout || 'wpfnl-express-checkout' === $checkout_layout) ) {
			$checkout_layout = 'wpfnl-col-2';
		}

		if( PHP_SESSION_DISABLED == session_status() ) {
			session_start();
		}
		$_SESSION[ 'checkout_layout' ] = $checkout_layout;

        /**
         * Check if pro is activated and wpfnl-express-checkout selected
        */
        if( Wpfnl_functions::is_wpfnl_pro_activated() && 'wpfnl-express-checkout' === $checkout_layout ) {
			$checkout_layout .= ' wpfnl-multistep';
		}

        /**
         * Check if pro is activated and wpfnl-express-checkout selected
        */
        if( Wpfnl_functions::is_wpfnl_pro_activated() && 'wpfnl-2-step' === $checkout_layout ) {
			$checkout_layout .= ' wpfnl-multistep';
		}

        // Add shared modern checkout class for both modern layouts
        if( 'wpfnl-modern-one-column' === $checkout_layout || 'wpfnl-modern-checkout' === $checkout_layout ) {
            if( false === strpos( $checkout_layout, 'wpfnl-modern-checkout' ) ) {
                $checkout_layout .= ' wpfnl-modern-checkout';
            }
        }

		/**
         * Check wpfnl-modern-multistep selected
        */
        if('wpfnl-modern-multistep' === $checkout_layout ) {
			$checkout_layout .= ' wpfnl-modern-checkout';
		}


        query_posts('post_type="checkout"');

        // Persist layout and floating label so the shortcode / template picks them up.
        update_post_meta( $checkout_id, '_wpfnl_checkout_layout', isset( $settings['checkout_layout'] ) ? $settings['checkout_layout'] : 'wpfnl-col-2' );
        update_post_meta( $checkout_id, '_wpfnl_floating_label', $floating_label );

        // Persist Place Order settings for WooCommerce AJAX checkout updates.
        $place_order_meta = array(
            'placeOrderBtnText'    => isset( $settings['place_order_btn_text'] ) ? $settings['place_order_btn_text'] : 'Place Order',
            'placeOrderSubText'    => isset( $settings['place_order_sub_text'] ) ? $settings['place_order_sub_text'] : '',
            'placeOrderEnableIcon' => isset( $settings['place_order_enable_icon'] ) ? ( 'yes' === $settings['place_order_enable_icon'] ) : false,
            'placeOrderIconStyle'  => isset( $settings['place_order_icon_style'] ) ? $settings['place_order_icon_style'] : 'lock1',
            'placeOrderEnablePrice'=> isset( $settings['place_order_enable_price'] ) ? ( 'yes' === $settings['place_order_enable_price'] ) : false,
            'placeOrderBelowText'  => isset( $settings['place_order_below_text'] ) ? $settings['place_order_below_text'] : '',
        );
        update_post_meta( $checkout_id, '_wpfnl_place_order_settings', $place_order_meta );

        // Saved on the step so the checkout refresh keeps it (see Module::filter_customer_info_heading).
        $customer_info_heading = isset( $settings['customer_info_heading'] ) ? trim( sanitize_text_field( $settings['customer_info_heading'] ) ) : '';
        update_post_meta( $checkout_id, '_wpfnl_customer_info_heading', $customer_info_heading );
        $customer_info_heading_filter = function ( $text ) use ( $customer_info_heading ) {
            return '' !== $customer_info_heading ? $customer_info_heading : $text;
        };
        add_filter( 'wpfunnels_woo_customer_info_text', $customer_info_heading_filter, 6 );

        $place_order_filter = $this->get_place_order_button_filter( $settings );
        add_filter( 'woocommerce_order_button_html', $place_order_filter );

        $below_text       = isset( $settings['place_order_below_text'] ) ? $settings['place_order_below_text'] : '';
        $below_btn_filter = null;
        if ( ! empty( $below_text ) ) {
            $below_btn_filter = function() use ( $below_text ) {
                echo '<div class="wpfnl-below-place-order-btn">' . wp_kses_post( $below_text ) . '</div>';
            };
            add_action( 'woocommerce_review_order_after_submit', $below_btn_filter );
        }

		do_action( 'wpfunnels/before_elementor_checkout_form', $settings );
		do_action( 'wpfunnels/before_checkout_form', $checkout_id );
		?>
		<div class="wpfnl-checkout <?php echo esc_attr( $checkout_layout . ' ' . $floating_label ); ?>">

			<?php echo \WPFunnels\Wpfnl_functions::escape_shortcode_brackets( do_shortcode('[woocommerce_checkout]') ); ?>

            <!-- when checkout layout Express Checkout selected then show -->
            <?php if( Wpfnl_functions::is_wpfnl_pro_activated() && 'wpfnl-express-checkout' === $settings['checkout_layout'] ){
                ?>
            <?php } ?>
		</div>
		<?php

        remove_filter( 'woocommerce_order_button_html', $place_order_filter );
        remove_filter( 'wpfunnels_woo_customer_info_text', $customer_info_heading_filter, 6 );
        if ( null !== $below_btn_filter ) {
            remove_action( 'woocommerce_review_order_after_submit', $below_btn_filter );
        }
        // query_posts() above swaps the main query for the render; give it back.
        wp_reset_query();
    }

    public function render_popup_in_editor()
    {
        if (\Elementor\Plugin::$instance->editor->is_edit_mode()) {

            add_action('woocommerce_before_checkout_form', [$this, 'render_order_bump'], 10);
        }
    }

    /**
     * Render order bump data with hooks.
     *
     * @since 1.0.0
     *
     * @access protected
     */
    public function render_order_bump()
    {


        $step_id = get_the_ID();
        $order_bump = get_post_meta($step_id, 'order-bump', true);
        $order_bump_settings = get_post_meta($step_id, 'order-bump-settings', true);
        foreach( $order_bump_settings as $key=>$ob_settings ){
            if ( $ob_settings['isEnabled'] && isset($ob_settings['product']) && $ob_settings['product'] != '' ) {
                // Check conditional rules before displaying
                if ( Wpfnl_Order_Bump_Rules::should_display_order_bump( $ob_settings ) ) {
                    $this->render_order_bump_template($ob_settings);
                }
            }
        }


    }

    public function render_order_bump_template($settings)
    {
        if (!empty($settings['selectedStyle'])) {

            if ($settings['position'] == 'popup') {
                if (\Elementor\Plugin::$instance->editor->is_edit_mode()) {
                    echo '<h5 style="margin-bottom: 15px;"><strong>' . __('To see the pop-up offer in action, please preview or view the page.', 'wpfnl') . '</strong></h5>';
                } else {
                    require_once WPFNL_DIR . 'public/modules/checkout/templates-style/order-bump-template-' . $settings['selectedStyle'] . '.php';
                }

            } else {
                require_once WPFNL_DIR . 'public/modules/checkout/templates-style/order-bump-template-' . $settings['selectedStyle'] . '.php';
            }
        }
    }

}
