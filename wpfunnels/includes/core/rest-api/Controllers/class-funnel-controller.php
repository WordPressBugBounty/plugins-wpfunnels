<?php
/**
 * Funnel controller
 *
 * @package WPFunnels\Rest\Controllers
 */

namespace WPFunnels\Rest\Controllers;

use Error;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WPFunnels\Wpfnl_functions;
use Wpfnl_Controller_Type_Factory;
use WPFunnels\Modules\Admin\Funnel\Module;
use WPFunnels\Wpfnl;
use WPFunnels\Migration\Migration;

class FunnelController extends Wpfnl_REST_Controller
{

	/**
	 * Endpoint namespace.
	 *
	 * @var string
	 */
	protected $namespace = 'wpfunnels/v1';

	/**
	 * Route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'funnel-control';

	/**
	 * Check if user has valid permission
	 *
	 * @param $request
	 *
	 * @return bool|WP_Error
	 * @since  1.0.0
	 */
	public function update_items_permissions_check($request)
	{
		if (!Wpfnl_functions::wpfnl_rest_check_manager_permissions('steps', 'edit')) {
			return new WP_Error('wpfunnels_rest_cannot_edit', __('Sorry, you cannot edit this resource.', 'wpfnl'), ['status' => rest_authorization_required_code()]);
		}
		return true;
	}

	/**
	 * Makes sure the current user has access to READ the settings APIs.
	 *
	 * @param WP_REST_Request $request Full data about the request.
	 *
	 * @return WP_Error|boolean
	 * @since  3.0.0
	 */
	public function get_items_permissions_check($request)
	{
		if (!Wpfnl_functions::wpfnl_rest_check_manager_permissions('settings')) {
			return new WP_Error('wpfunnels_rest_cannot_view', __('Sorry, you cannot list resources.', 'wpfnl'), ['status' => rest_authorization_required_code()]);
		}
		return true;
	}


	/**
	 * Register rest routes
	 *
	 * @since 1.0.0
	 */
	public function register_routes()
	{
		register_rest_route($this->namespace, '/' . $this->rest_base . '/saveFunnel/', [
			[
				'methods' => \WP_REST_Server::EDITABLE,
				'callback' => [
					$this,
					'save_funnel_data'
				],
				'permission_callback' => [
					$this,
					'update_items_permissions_check'
				],
			],
		]);

		register_rest_route($this->namespace, '/' . $this->rest_base . '/getThankyouData/', [
			[
				'methods' => \WP_REST_Server::READABLE,
				'callback' => [
					$this,
					'get_thankyou_data'
				],
				'permission_callback' => [
					$this,
					'update_items_permissions_check'
				],
			],
		]);

		register_rest_route($this->namespace, '/' . $this->rest_base . '/saveConditionalNode/', [
			[
				'methods' => \WP_REST_Server::EDITABLE,
				'callback' => [
					$this,
					'save_conditional_node'
				],
				'permission_callback' => [
					$this,
					'update_items_permissions_check'
				],
			],
		]);
		register_rest_route($this->namespace, '/' . $this->rest_base . '/getConditionalNode/', [
			[
				'methods' => \WP_REST_Server::READABLE,
				'callback' => [
					$this,
					'get_conditional_node'
				],
				'args' => array(
					'funnel_id' => array(
						'required' => true,
						'type' => array('integer', 'string'),
						'sanitize_callback' => 'absint',
					),
				),
				'permission_callback' => [
					$this,
					'get_items_permissions_check'
				],
			],
		]);
		register_rest_route($this->namespace, '/' . $this->rest_base . '/getFunnel/', [
			[
				'methods' => \WP_REST_Server::READABLE,
				'callback' => [
					$this,
					'get_funnel_data'
				],
				'permission_callback' => [
					$this,
					'update_items_permissions_check'
				],
			],
		]);

		register_rest_route($this->namespace, '/' . $this->rest_base . '/getFunnelStats/', [
			[
				'methods' => \WP_REST_Server::READABLE,
				'callback' => [
					$this,
					'get_funnel_stats'
				],
				'permission_callback' => [
					$this,
					'update_items_permissions_check'
				],
			],
		]);

		register_rest_route($this->namespace, '/' . $this->rest_base . '/getStepType/', [
			[
				'methods' => \WP_REST_Server::READABLE,
				'callback' => [
					$this,
					'get_step_type'
				],
				'permission_callback' => [
					$this,
					'update_items_permissions_check'
				],
			],
		]);

		register_rest_route($this->namespace, '/' . $this->rest_base . '/getFunnelInfo/', [
			[
				'methods' => \WP_REST_Server::READABLE,
				'callback' => [
					$this,
					'get_funnel_info'
				],
				'permission_callback' => [
					$this,
					'update_items_permissions_check'
				],
			],
		]);


		register_rest_route($this->namespace, '/' . $this->rest_base . '/exportFunnel/', [
			[
				'methods' => \WP_REST_Server::READABLE,
				'callback' => [
					$this,
					'export_funnel'
				],
				'permission_callback' => [
					$this,
					'update_items_permissions_check'
				],
			],
		]);

		register_rest_route($this->namespace, '/' . $this->rest_base . '/getallfunnels/', array(
			array(
				'methods' => \WP_REST_Server::READABLE,
				'callback' => [
					$this,
					'get_all_funnels'
				],
				'permission_callback' => [
					$this,
					'update_items_permissions_check'
				],
			),
		));

		register_rest_route($this->namespace, '/' . $this->rest_base . '/getStepGeneralInfo/', [
			[
				'methods' => \WP_REST_Server::READABLE,
				'callback' => [
					$this,
					'get_step_general_info'
				],
				'permission_callback' => [
					$this,
					'update_items_permissions_check'
				],
			],
		]);

		register_rest_route($this->namespace, '/' . $this->rest_base . '/steps/', array(
			'args' => array(
				'funnel_id' => array(
					'description' => __('Funnel ID.', 'wpfnl'),
					'type' => 'string',
				),
				'step_id' => array(
					'description' => __('Step ID.', 'wpfnl'),
					'type' => 'string',
				)
			),
			array(
				'methods' => \WP_REST_Server::EDITABLE,
				'callback' => [
					$this,
					'update_step_meta'
				],
				'permission_callback' => [
					$this,
					'update_items_permissions_check'
				],
			)
		));


		register_rest_route($this->namespace, '/' . $this->rest_base . '/get_gbf_data/(?P<funnel_id>\d+)', [
			[
				'methods' => \WP_REST_Server::READABLE,
				'callback' => [
					$this,
					'get_GBF_data'
				],
				'permission_callback' => [
					$this,
					'update_items_permissions_check'
				],
			],
		]);

		register_rest_route($this->namespace, '/' . $this->rest_base . '/get-optimizations/(?P<step_id>[\d]+)', [
			[
				'methods' => \WP_REST_Server::READABLE,
				'callback' => [
					$this,
					'get_optimizations'
				],
				'permission_callback' => [
					$this,
					'update_items_permissions_check'
				],
			],
		]);

		register_rest_route($this->namespace, '/' . $this->rest_base . '/save-optimizations/', [
			[
				'methods' => \WP_REST_Server::EDITABLE,
				'callback' => [
					$this,
					'save_optimizations'
				],
				'permission_callback' => [
					$this,
					'update_items_permissions_check'
				],
			],
		]);

		register_rest_route($this->namespace, '/' . $this->rest_base . '/get-settings/(?P<step_id>[\d]+)', [
			[
				'methods' => \WP_REST_Server::READABLE,
				'callback' => [
					$this,
					'get_ab_settings'
				],
				'permission_callback' => [
					$this,
					'update_items_permissions_check'
				],
			],
		]);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<funnel_id>\d+)/funnel-name-change',
			array(
				array(
					'methods' => \WP_REST_Server::EDITABLE,
					'callback' => array(
						$this,
						'funnel_name_change',
					),
					'permission_callback' => array(
						$this,
						'update_items_permissions_check',
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/wpfnl-get-funnel-settings',
			array(
				array(
					'methods' => \WP_REST_Server::EDITABLE,
					'callback' => array(
						$this,
						'wpfnl_get_funnel_settings',
					),
					'args' => array(
						'funnel_id' => array(
							'required' => true,
							'type' => array('integer', 'string'),
							'sanitize_callback' => 'absint',
						),
					),
					'permission_callback' => array(
						$this,
						'update_items_permissions_check',
					)
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/bulk-delete-funnel',
			array(
				array(
					'methods' => \WP_REST_Server::EDITABLE,
					'callback' => array(
						$this,
						'delete_marked_funnels',
					),
					'permission_callback' => array(
						$this,
						'update_items_permissions_check',
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/bulk-restore-funnel',
			array(
				array(
					'methods' => \WP_REST_Server::EDITABLE,
					'callback' => array(
						$this,
						'restore_marked_funnels',
					),
					'permission_callback' => array(
						$this,
						'update_items_permissions_check',
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/bulk-trash-funnel',
			array(
				array(
					'methods' => \WP_REST_Server::EDITABLE,
					'callback' => array(
						$this,
						'trash_marked_funnels',
					),
					'permission_callback' => array(
						$this,
						'update_items_permissions_check',
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<funnel_id>\d+)/convert-to-store-checkout',
			array(
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'convert_to_store_checkout' ),
					'permission_callback' => array( $this, 'update_items_permissions_check' ),
					'args'                => array(
						'funnel_id' => array(
							'required'          => true,
							'validate_callback' => function ( $param ) {
								return is_numeric( $param );
							},
						),
					),
				),
			)
		);

	}

	/**
	 * Check if funnel data exists or not
	 **/
	public function get_all_funnels()
	{
		$args = array(
			'post_type' => 'wpfunnel_steps',
			'numberposts' => -1
		);
		$funnels = get_posts($args);

		if ($funnels) {
			if (count($funnels) > 0) {
				return false;
			}
		}

		return true;
	}


	/**
	 * Save thankyou data
	 */
	public function get_thankyou_data($request)
	{
		$step_id = $request['step_id'];
		$data = array();
		$data['_wpfnl_thankyou_order_overview'] = get_post_meta($step_id, '_wpfnl_thankyou_order_overview', true) ? get_post_meta($step_id, '_wpfnl_thankyou_order_overview', true) : 'on';
		$data['_wpfnl_thankyou_order_details'] = get_post_meta($step_id, '_wpfnl_thankyou_order_details', true) ? get_post_meta($step_id, '_wpfnl_thankyou_order_details', true) : 'on';
		$data['_wpfnl_thankyou_billing_details'] = get_post_meta($step_id, '_wpfnl_thankyou_billing_details', true) ? get_post_meta($step_id, '_wpfnl_thankyou_billing_details', true) : 'on';
		$data['_wpfnl_thankyou_shipping_details'] = get_post_meta($step_id, '_wpfnl_thankyou_shipping_details', true) ? get_post_meta($step_id, '_wpfnl_thankyou_shipping_details', true) : 'on';
		$data['_wpfnl_thankyou_is_custom_redirect'] = get_post_meta($step_id, '_wpfnl_thankyou_is_custom_redirect', true) ? get_post_meta($step_id, '_wpfnl_thankyou_is_custom_redirect', true) : 'off';
		$data['_wpfnl_thankyou_is_direct_redirect'] = get_post_meta($step_id, '_wpfnl_thankyou_is_direct_redirect', true) ? get_post_meta($step_id, '_wpfnl_thankyou_is_direct_redirect', true) : 'off';
		$data['_wpfnl_thankyou_set_time'] = get_post_meta($step_id, '_wpfnl_thankyou_set_time', true) ? get_post_meta($step_id, '_wpfnl_thankyou_set_time', true) : '';
		$data['_wpfnl_thankyou_custom_redirect_url'] = get_post_meta($step_id, '_wpfnl_thankyou_custom_redirect_url', true) ? get_post_meta($step_id, '_wpfnl_thankyou_custom_redirect_url', true) : '';
		return $data;
	}

	/**
	 * Get conditional node
	 *
	 * @param WP_REST_Request $request request.
	 *
	 * @return array|WP_Error
	 */
	public function get_conditional_node($request)
	{
		$funnel_id = isset($request['funnel_id']) ? absint($request['funnel_id']) : 0;
		if (!$funnel_id) {
			return new \WP_Error('rest_missing_funnelID', __('Funnel id is missing', 'wpfnl'), array('status' => 400));
		}

		$steps = Wpfnl_functions::get_steps($funnel_id);
		$optin_step = [];
		if (is_array($steps)) {
			foreach ($steps as $step) {
				if ('landing' === $step['step_type'] || 'custom' === $step['step_type']) {
					$optin_step[] = [
						'name' => __('Optin form (', 'wpfnl') . $step['name'] . ')',
						'value' => __('optin_', 'wpfnl') . $step['id'],
					];
				}
			}
		}
		$response = array(
			'status' => 'error',
		);
		if (!empty($optin_step)) {
			$response['status'] = 'success';
			$response['optinStep'] = $optin_step;
		}

		return $this->prepare_item_for_response($response, $request);
	}

	/**
	 * Save conditional node
	 *
	 * @param string $request request.
	 *
	 * @return array|WP_Error
	 */
	public function save_conditional_node($request)
	{
		$funnel_id = $request['funnel_id'];
		$condition_data = $request['condition_data'];
		$node_identifier = $request['node_identifier'];
		update_post_meta($funnel_id, $node_identifier, $condition_data);
		$response = array(
			'status' => true,
		);
		return $this->prepare_item_for_response($response, $request);
	}

	/**
	 * Get step_type.
	 *
	 * @param string $request request.
	 *
	 * @return array|WP_Error
	 */
	public function get_step_type($request)
	{
		$step_type = '';
		$step_id = $request['step_id'];
		$step_type = get_post_meta($step_id, '_step_type', true);
		return $step_type;
	}


	/**
	 * Retrieve checkout optimization settings for a funnel step.
	 *
	 * Reads post meta for the given step and returns optimization settings
	 * including express checkout, field validation, product images display,
	 * collapsible order summary, and enhanced phone field configuration.
	 * Falls back to default values when no meta is stored.
	 *
	 * @param WP_REST_Request $request Request object. Expects 'step_id' parameter.
	 * @return WP_REST_Response REST response containing the optimization settings.
	 */
	public function get_optimizations($request) {
		$step_id = $request['step_id'];
		$express_checkout_enabled  = get_post_meta($step_id, '_wpfnl_express_checkout_enabled', true);
		$express_checkout_position = get_post_meta($step_id, '_wpfnl_express_checkout_position', true);
		$field_validation_enabled  = get_post_meta($step_id, '_wpfnl_field_validation_enabled', true);
		$field_validation_message  = get_post_meta($step_id, '_wpfnl_field_validation_message', true);
		$display_product_images    = get_post_meta($step_id, '_wpfnl_display_product_images', true);
		$collapsible_order_summary_enabled = get_post_meta($step_id, '_wpfnl_collapsible_order_summary_enabled', true);
		$enhanced_phone_field_enabled = get_post_meta($step_id, '_wpfnl_enhanced_phone_field_enabled', true);
		$validate_phone_number        = get_post_meta($step_id, '_wpfnl_validate_phone_number', true);
		$save_phone_number_format     = get_post_meta($step_id, '_wpfnl_save_phone_number_format', true);
		$phone_help_text              = get_post_meta($step_id, '_wpfnl_phone_help_text', true);

		$testimonial_raw     = get_post_meta($step_id, 'wpf_checkout_testimonial', true);
		$testimonial_default = array(
			'enabled'     => false,
			'layout'      => 'layout-1',
			'position'    => 'after_bump',
			'testimonial' => array( 'text' => '', 'author' => '', 'rating' => 5 ),
			'guarantee'   => array( 'headline' => '', 'text' => '', 'days' => 30, 'image' => array( 'id' => 0, 'url' => '' ) ),
			'benefits'    => array( 'title' => "Here's what you get", 'items' => array() ),
		);
		if ( is_array( $testimonial_raw ) ) {
			$testimonial_config = wp_parse_args( $testimonial_raw, $testimonial_default );
			// Deep-merge guarantee sub-array so new fields always exist
			if ( ! isset( $testimonial_config['guarantee'] ) || ! is_array( $testimonial_config['guarantee'] ) ) {
				$testimonial_config['guarantee'] = $testimonial_default['guarantee'];
			} else {
				$testimonial_config['guarantee'] = wp_parse_args( $testimonial_config['guarantee'], $testimonial_default['guarantee'] );
			}
		} else {
			$testimonial_config = $testimonial_default;
		}

		$response = array(
			'express_checkout_enabled'  => $express_checkout_enabled  ? $express_checkout_enabled  : 'yes',
			'express_checkout_position' => $express_checkout_position ? $express_checkout_position : 'top',
			'field_validation_enabled'  => $field_validation_enabled  ? $field_validation_enabled  : 'no',
			'field_validation_message'  => $field_validation_message  ? $field_validation_message  : '{field} is required',
			'display_product_images'    => $display_product_images    ? $display_product_images    : 'no',
			'collapsible_order_summary_enabled'    => $collapsible_order_summary_enabled    ? $collapsible_order_summary_enabled    : 'yes',
			'enhanced_phone_field_enabled' => $enhanced_phone_field_enabled ? $enhanced_phone_field_enabled : 'no',
			'validate_phone_number'        => $validate_phone_number ? $validate_phone_number : 'no',
			'save_phone_number_format'     => $save_phone_number_format ? $save_phone_number_format : 'without_country_code',
			'phone_help_text'              => $phone_help_text ? $phone_help_text : '',
			'testimonial'                  => $testimonial_config,
		);
		return $this->prepare_item_for_response($response, $request);
	}

	public function save_optimizations($request) {
		$step_id = $request['step_id'];
		$express_checkout_enabled  = sanitize_text_field($request['express_checkout_enabled']);
		$express_checkout_position = sanitize_text_field($request['express_checkout_position']);
		update_post_meta($step_id, '_wpfnl_express_checkout_enabled', $express_checkout_enabled);
		if ( $express_checkout_position ) {
			update_post_meta($step_id, '_wpfnl_express_checkout_position', $express_checkout_position);
		}

		$field_validation_enabled = isset($request['field_validation_enabled']) ? sanitize_text_field($request['field_validation_enabled']) : 'no';
		$field_validation_message = isset($request['field_validation_message']) ? sanitize_text_field($request['field_validation_message']) : '{field} is required';
		update_post_meta($step_id, '_wpfnl_field_validation_enabled', $field_validation_enabled);
		update_post_meta($step_id, '_wpfnl_field_validation_message', $field_validation_message);

		$display_product_images = isset($request['display_product_images']) ? sanitize_text_field($request['display_product_images']) : 'no';
		update_post_meta($step_id, '_wpfnl_display_product_images', $display_product_images);

		$collapsible_order_summary_enabled = isset($request['collapsible_order_summary_enabled']) ? sanitize_text_field($request['collapsible_order_summary_enabled']) : 'yes';
		update_post_meta($step_id, '_wpfnl_collapsible_order_summary_enabled', $collapsible_order_summary_enabled);

		$enhanced_phone_field_enabled = isset($request['enhanced_phone_field_enabled']) ? sanitize_text_field($request['enhanced_phone_field_enabled']) : 'no';
		$validate_phone_number        = isset($request['validate_phone_number']) ? sanitize_text_field($request['validate_phone_number']) : 'no';
		$save_phone_number_format     = isset($request['save_phone_number_format']) ? sanitize_text_field($request['save_phone_number_format']) : 'without_country_code';
		$phone_help_text              = isset($request['phone_help_text']) ? sanitize_text_field($request['phone_help_text']) : '';

		update_post_meta($step_id, '_wpfnl_enhanced_phone_field_enabled', $enhanced_phone_field_enabled);
		update_post_meta($step_id, '_wpfnl_validate_phone_number', $validate_phone_number);
		update_post_meta($step_id, '_wpfnl_save_phone_number_format', $save_phone_number_format);
		update_post_meta($step_id, '_wpfnl_phone_help_text', $phone_help_text);

		// Testimonial section
		if ( isset( $request['testimonial'] ) && is_array( $request['testimonial'] ) ) {
			$raw = $request['testimonial'];

			$testimonial_data = array(
				'enabled'  => ! empty( $raw['enabled'] ),
				'layout'   => sanitize_key( isset( $raw['layout'] ) ? $raw['layout'] : 'layout-1' ),
				'position' => sanitize_key( isset( $raw['position'] ) ? $raw['position'] : 'after_bump' ),
				'testimonial' => array(
					'text'   => isset( $raw['testimonial']['text'] )   ? sanitize_textarea_field( $raw['testimonial']['text'] )   : '',
					'author' => isset( $raw['testimonial']['author'] ) ? sanitize_text_field( $raw['testimonial']['author'] ) : '',
					'rating' => isset( $raw['testimonial']['rating'] ) ? max( 1, min( 5, absint( $raw['testimonial']['rating'] ) ) ) : 5,
				),
				'guarantee' => array(
					'headline' => isset( $raw['guarantee']['headline'] ) ? sanitize_text_field( $raw['guarantee']['headline'] ) : '',
					'text'     => isset( $raw['guarantee']['text'] )     ? sanitize_textarea_field( $raw['guarantee']['text'] ) : '',
					'days'     => isset( $raw['guarantee']['days'] )     ? max( 1, absint( $raw['guarantee']['days'] ) ) : 30,
					'image'    => array(
						'id'  => isset( $raw['guarantee']['image']['id'] )  ? absint( $raw['guarantee']['image']['id'] )                    : 0,
						'url' => isset( $raw['guarantee']['image']['url'] ) ? esc_url_raw( $raw['guarantee']['image']['url'] ) : '',
					),
				),
				'benefits' => array(
					'title' => isset( $raw['benefits']['title'] ) ? sanitize_text_field( $raw['benefits']['title'] ) : '',
					'items' => array(),
				),
			);

			if ( isset( $raw['benefits']['items'] ) && is_array( $raw['benefits']['items'] ) ) {
				foreach ( $raw['benefits']['items'] as $item ) {
					$testimonial_data['benefits']['items'][] = sanitize_text_field( $item );
				}
			}

			update_post_meta( $step_id, 'wpf_checkout_testimonial', $testimonial_data );
		}

		$response = array(
			'success' => true,
			'message' => __('Saved Successfully', 'wpfnl')
		);
		return $this->prepare_item_for_response($response, $request);
	}

	/**
	 * Get step_type.
	 *
	 * @param string $request request.
	 *
	 * @return array|WP_Error
	 */
	public function get_step_general_info($request)
	{
		$step_type 			= '';
		$step_id 			= isset($request['step_id']) ? $request['step_id'] : null;
		$step_type 			= get_post_meta($step_id, '_step_type', true);
		$custom_script 		= get_post_meta($step_id, '_wpfnl_custom_script', true);
		$custom_css 		= get_post_meta($step_id, '_wpfnl_custom_css', true);

		$response = array(
			'step_type' 		=> $step_type,
			'step_title' 		=> get_the_title($step_id),
			'step_view_link' 	=> get_post_permalink($step_id),
			'custom_script' 	=> html_entity_decode($custom_script),
			'custom_css' 		=> html_entity_decode($custom_css)
		);
		return $this->prepare_item_for_response($response, $request);
	}


	/**
	 * Get the funnel title and link
	 *
	 * @param $request
	 *
	 * @return \WP_REST_Response
	 */
	public function get_funnel_info($request)
	{
		$funnel_id = $request['funnel_id'];
		$title = html_entity_decode(get_the_title($funnel_id));
		$steps = get_post_meta($funnel_id, '_steps_order', true);
		$response['success'] = false;
		if ($steps) {
			if (isset($steps[0]) && $steps[0]['id']) {
				$response['link'] = get_post_permalink($steps[0]['id']);
				$response['title'] = $title;
				$utm_params = $this->get_utm_params($funnel_id);
				if ($utm_params != '') {
					$response['link'] = $response['link'] . $utm_params;
					$response['title'] = $title;
				}
				$response['success'] = true;
			}
		}
		return $this->prepare_item_for_response($response, $request);
	}

	/**
	 * Retrieves the funnel data based on the provided request.
	 *
	 * @param mixed $request The request data.
	 * @return WP_Rest_Response The prepared funnel data response.
	 *
	 * @since 2.7.17
	 */
	public function get_funnel_data($request)
	{
		$funnel_id = isset($request['funnel_id']) ? $request['funnel_id'] : null;
		$response = [
			'status' => 'error',
			'success' => false
		];

		if (!$funnel_id) {
			return $this->prepare_item_for_response($response, $request);
		}

		if( version_compare(WPFNL_VERSION, '3.0.0', '>=') && 'yes' !== get_post_meta( $funnel_id, 'wpfnls_is_newui_migrated', true ) ){
			$migration = new Migration();
			$funnel_data = get_post_meta($funnel_id, 'funnel_data', true) ? get_post_meta($funnel_id, 'funnel_data', true) : get_post_meta($funnel_id, '_funnel_data', true);
			$migration->update_funnel_data($funnel_id, $funnel_data);
			update_post_meta($funnel_id, 'wpfnls_is_newui_migrated', 'yes');
		}
		$this->reconcile_derived_step_meta($funnel_id);
		$response = $this->prepare_funnel_data_response($funnel_id);
		// What saveFunnel checks before it overwrites the graph.
		$response['revision'] = self::get_funnel_revision($funnel_id);
		return $this->prepare_item_for_response($response, $request);
	}


	/**
	 * Revision of a funnel's stored graph: a hash of `_funnel_data`.
	 *
	 * Every save posts the whole graph, so two editors (two tabs, two people,
	 * or a canvas left open while an import, MCP call or A/B swap rewrites the
	 * graph) would overwrite each other's steps. A hash rather than a counter
	 * changes whoever writes the meta, so no writer has to remember to bump it.
	 *
	 * @param int $funnel_id Funnel ID.
	 *
	 * @return string Revision.
	 * @since 3.13.8
	 */
	public static function get_funnel_revision($funnel_id)
	{
		return md5(maybe_serialize(get_post_meta($funnel_id, '_funnel_data', true)));
	}


	/**
	 * Rebuild `_steps`, `_steps_order` and the first step from the stored graph
	 * when they have drifted from it.
	 *
	 * The classic canvas saved the graph every time it opened, which rebuilt
	 * these; the React canvas only saves after an edit. Funnels changed by an
	 * import, MCP or an A/B swap would otherwise keep a stale `_steps_order`,
	 * which gateways and A/B testing read on the front end. Writes only when
	 * something differs, so an unchanged funnel costs no write.
	 *
	 * @param int $funnel_id Funnel ID.
	 *
	 * @return bool Whether anything was rewritten.
	 * @since 3.13.8
	 */
	private function reconcile_derived_step_meta($funnel_id)
	{
		if ('yes' !== get_post_meta($funnel_id, 'wpfnls_is_newui_migrated', true)) {
			return false;
		}

		$funnel_data = get_post_meta($funnel_id, '_funnel_data', true);

		// An empty or scratch funnel has nothing to derive from; leave it alone.
		if (empty($funnel_data['drawflow']['Home']['data']) || !is_array($funnel_data['drawflow']['Home']['data'])) {
			return false;
		}

		$changed = false;
		$steps   = $this->get_steps($funnel_data);

		if ($steps != get_post_meta($funnel_id, '_steps', true)) {
			update_post_meta($funnel_id, '_steps', $steps);
			Wpfnl_functions::generate_first_step($funnel_id, $steps);
			$changed = true;
		}

		// As save_funnel_data stores it: empty entries dropped.
		$steps_order = array_values(array_filter($this->get_steps_order($funnel_data), 'count'));

		if (count($steps_order) && $steps_order != get_post_meta($funnel_id, '_steps_order', true)) {
			update_post_meta($funnel_id, '_steps_order', $steps_order);
			$changed = true;
		}

		return $changed;
	}


	/**
	 * Retrieves visit/conversion figures for a funnel's steps plus funnel totals.
	 *
	 * Deliberately kept out of get_funnel_data() so that opening a funnel on the
	 * canvas never blocks on analytics. On sites with large amounts of tracked
	 * traffic these aggregates can be slow, so the canvas renders its structure
	 * first and fills the numbers in once this responds.
	 *
	 * @param mixed $request The request data.
	 * @return \WP_REST_Response
	 *
	 * @since 3.12.12
	 */
	public function get_funnel_stats($request)
	{
		$funnel_id = isset($request['funnel_id']) ? absint($request['funnel_id']) : 0;

		$response = [
			'success'          => false,
			'steps'            => (object) [],
			'funnel_analytics' => [
				'total_orders'  => 0,
				'total_revenue' => 0,
				'aov'           => 0,
			],
		];

		if (!$funnel_id) {
			return $this->prepare_item_for_response($response, $request);
		}

		$cache_key = 'wpfnl_funnel_stats_' . $funnel_id;
		$cached    = get_transient($cache_key);

		if (false !== $cached) {
			return $this->prepare_item_for_response($cached, $request);
		}

		$steps    = get_post_meta($funnel_id, '_steps', true);
		$steps    = is_array($steps) ? $steps : [];
		$step_ids = array_map(
			function ($step) {
				return isset($step['id']) ? $step['id'] : null;
			},
			$steps
		);

		$response['success']          = true;
		$response['steps']            = self::get_steps_analytics_map($step_ids);
		$response['funnel_analytics'] = self::get_funnel_analytics($funnel_id);

		// Cached so repeated canvas opens don't recompute the aggregates. Kept
		// short enough that the numbers still track recent activity.
		set_transient($cache_key, $response, 10 * MINUTE_IN_SECONDS);

		return $this->prepare_item_for_response($response, $request);
	}


	/**
	 * Prepares the response data for the funnel data based on the provided parameters.
	 *
	 * @param int $funnel_id The ID of the funnel.
	 * @param mixed $request The request data.
	 * @return array The prepared response data.
	 *
	 * @since 2.7.17
	 */

	/**
	 * Restore node_identifier precision from the html field.
	 *
	 * PHP json_encode truncates floats, so node_identifier stored as a number loses digits.
	 * The html field is a string (e.g. "addstep311.7949003047232") and preserves full precision.
	 * This method extracts node_identifier from html so the API response always matches what JS stored.
	 *
	 * @param array $funnel_data
	 * @return array
	 */
	private function fix_node_identifier_precision($funnel_data)
	{
		if (!isset($funnel_data['drawflow']['Home']['data']) || !is_array($funnel_data['drawflow']['Home']['data'])) {
			return $funnel_data;
		}
		foreach ($funnel_data['drawflow']['Home']['data'] as &$node) {
			if (!isset($node['html'], $node['data']['node_identifier'])) {
				continue;
			}
			$html = $node['html'];
			if (strpos($html, 'addstep') === 0) {
				$node['data']['node_identifier'] = substr($html, 7);
			} elseif (strpos($html, 'conditional') === 0) {
				$node['data']['node_identifier'] = substr($html, 11);
			}
		}
		unset($node);
		return $funnel_data;
	}

	private function prepare_funnel_data_response($funnel_id)
	{
		$response = [
			'status' => 'error',
			'success' => false
		];

		$is_new_ui_data = get_post_meta($funnel_id, 'wpfnls_is_newui_migrated', true);
		$funnel_data = 'yes' === $is_new_ui_data ? get_post_meta($funnel_id, '_funnel_data', true) : get_post_meta($funnel_id, 'funnel_data', true);
		$funnel_identifier = get_post_meta($funnel_id, 'funnel_identifier', true);
		$_steps_order = get_post_meta($funnel_id, '_steps', true);
		$_steps_order = is_array($_steps_order) ? $_steps_order : [];
		$status = get_post_status($funnel_id);
		$title = html_entity_decode(get_the_title($funnel_id));
		$first_step_id = Wpfnl_functions::get_first_step($funnel_id);

		// Notice: We recently updated the architecture of our funnel template showcase site to version 3.1.3.
		// If user's site's template data isn't synchronized with the latest data from our showcase site,
		// user may encounter issues importing templates. Unfortunately, this situation is unavoidable.
		// To ensure a smooth experience, we'll display a notice if user's site's template data needs updating.
		$is_imported_funnel = get_post_meta($funnel_id, '_is_imported', true);
		$show_template_sync_notice = false;
		if ('yes' === $is_new_ui_data && 'yes' === $is_imported_funnel && !$funnel_data) {
			$show_template_sync_notice = true;
		}

		/**
		 * Fires to modify funnel view link for A/B testing
		 *
		 * @param string $link
		 * @param int $step_id
		 * @param int $funnel_id
		 *
		 * @return string $link
		 * @since 1.7.8
		 */
		$link = apply_filters('wpfunnels/modify_funnel_view_link', get_post_permalink($first_step_id), $first_step_id, $funnel_id);
		$response['title'] = $title;

		$utm_settings = Wpfnl_functions::get_funnel_utm_settings($funnel_id);
		$view_link = !empty($response['link']) ? $response['link'] : $link;

		if ($utm_settings['utm_enable'] == 'on') {
			unset($utm_settings['utm_enable']);
			$view_link = add_query_arg($utm_settings, $view_link);
			$view_link = strtolower($view_link);
			$utm_settings['utm_enable'] = 'on';
		}

		$response['success'] = true;
		$step_order_data = self::get_steps_order_data($_steps_order);
		$response['steps_order'] = isset( $step_order_data['steps_order'] ) ? $step_order_data['steps_order'] : [];
		$response['is_ob']       = isset( $step_order_data['is_ob'] ) ? $step_order_data['is_ob'] : false;
		$response['ob_steps']    = isset( $step_order_data['ob_steps'] ) ? $step_order_data['ob_steps'] : [];

		$init_position = [
			'pos_x' => 383,
			'pos_y' => 143
		];

		$funnel_data = Wpfnl_functions::remove_disconnected_addstep_node($funnel_data, $funnel_id);
		$funnel_data = $this->fix_node_identifier_precision($funnel_data);

		if ($funnel_data) {
			$response = [
				'status' => 'success',
				'funnel_data' => $funnel_data,
				'funnel_identifier' => $funnel_identifier,
				'steps_order' => isset ($response['steps_order']) ? $response['steps_order'] : [],
				'funnel_status' => $status,
				'title' => $title,
				'link' => $view_link,
				'reset_funnel' => get_post_meta($funnel_id, '_wpfnl_is_reset', true),
				'is_ob' => isset ($response['is_ob']) ? $response['is_ob'] : false,
				'ob_steps' => isset ($response['ob_steps']) ? $response['ob_steps'] : []
			];

			if (empty($funnel_data['drawflow']['Home']['data'])) {
				$data = $this->get_default_add_step_node_data($init_position);
				$response['status'] = 'scratch-funnel';
				$response['funnel_data'] = $data['data'];
				$response['node_identifier'] = $data['node_identifier'];
			}

			$response['funnel_data'] = $this->update_step_id_in_funnel_data_and_identifier($response['funnel_data'], $utm_settings);

			/**
			 * Fires to update funnel data response in case of A/B Testing
			 *
			 * @param array $response
			 *
			 * @return array $response
			 **@since 1.7.8
			 */
			$response = apply_filters('wpfunnels/update_funnel_data_response', $response);
			if (!empty($response['ab_data'])) {
				$response['ab_data'] = $this->update_step_view_link_with_utm_params($response['ab_data'], $utm_settings);
			}
		} elseif ($title && $status) {

			$data = $this->get_default_add_step_node_data($init_position);
			$response = array(
				'status' => 'scratch-funnel',
				'title' => $title,
				'funnel_status' => $status,
				'funnel_data' => $data['data'],
				'reset_funnel' => get_post_meta($funnel_id, '_wpfnl_is_reset', true),
				'node_identifier' => $data['node_identifier'],
				'show_template_sync_notice' => $show_template_sync_notice,
			);
		}


		$response['first_node_id'] = $this->get_first_step_node($first_step_id, $response['funnel_data']);
		$response['conditional_data'] = $this->get_conditional_step($response['funnel_data']);

		// Visit/conversion figures and funnel totals are intentionally absent
		// here — the canvas fetches them separately via getFunnelStats so that
		// opening a funnel never waits on analytics. See get_funnel_stats().
		return $response;
	}


	/**
	 * Update funnel identifier
	 *
	 * @param $remote_step
	 * @param $new_step
	 * @param $args
	 *
	 * @return void
	 */
	public function update_step_id_in_funnel_data_and_identifier($funnel_flow_array, $utm_settings)
	{

		if (!isset($funnel_flow_array['drawflow']['Home']['data']) || !is_array($funnel_flow_array['drawflow']['Home']['data'])) {
			return $funnel_flow_array;
		}
		$isUtm = false;
		if (isset($utm_settings['utm_enable']) && $utm_settings['utm_enable'] == 'on') {
			$isUtm = true;
			unset($utm_settings['utm_enable']);
		}

		// Loop through each step in funnel
		foreach ($funnel_flow_array['drawflow']['Home']['data'] as &$step) {

			// Find corresponding step in step id data
			if ('conditional' !== $step['data']['step_type'] && 'addstep' !== $step['data']['step_type'] ) {

				$step_view_link = get_post_permalink($step['data']['step_id']);
				$step_view_link = $isUtm ? add_query_arg($utm_settings, $step_view_link) : $step_view_link;
				// Check if step id is not in used_step_types array
				$post_edit_link = base64_encode(get_edit_post_link($step['data']['step_id']));
				$post_view_link = base64_encode($step_view_link);

				$step['data']['step_edit_link'] = $post_edit_link;
				$step['data']['step_view_link'] = $post_view_link;
			}
		}
		return $funnel_flow_array;
	}


	/**
	 * get conditional steps with validity checking
	 *
	 * @param $funnel_flow_array
	 *
	 * @return array
	 *
	 * @since 3.4.13
	 */
	public function get_conditional_step($funnel_flow_array){
		if (!isset($funnel_flow_array['drawflow']['Home']['data']) || !is_array($funnel_flow_array['drawflow']['Home']['data'])) {
			return [];
		}

		$condition_data = [];
		foreach ($funnel_flow_array['drawflow']['Home']['data'] as &$step) {

			// Find corresponding step in step id data
			if ('conditional' !== $step['data']['step_type'] && 'addstep' !== $step['data']['step_type'] ) {
				$step_id = $step['data']['step_id'];
				$is_condition_enabled = get_post_meta($step_id, '_wpfnl_maybe_enable_condition', true);
				if( 'yes' === $is_condition_enabled ){
					$data = [
						'step_id' => $step_id,
						'data'	  => 'no'
					];
					$conditions = get_post_meta($step_id, '_wpfnl_step_conditions', true);
					if( is_array($conditions) && !empty($conditions) ){
						$data['data'] = 'yes';
					}
					array_push($condition_data, $data);
				}
			}
		}
		return $condition_data;
	}

	/**
	 * Updates A/B test variations' step view links with UTM parameters.
	 *
	 * This method takes A/B test data, specifically variations, and appends UTM parameters
	 * to the step view links of each variation. It does so based on the provided UTM settings
	 * if UTM tracking is enabled.
	 *
	 * @param array $ab_data An array containing A/B test data with variations.
	 * @param array $utm_settings An array of UTM parameters and their values.
	 *
	 * @return array The modified A/B test data with UTM parameters appended to step view links.
	 * @since 2.8.14
	 */
	private function update_step_view_link_with_utm_params($ab_data, $utm_settings)
	{
		if (!empty($ab_data) && !empty($utm_settings['utm_enable']) && 'on' === $utm_settings['utm_enable']) {
			unset($utm_settings['utm_enable']);
			foreach ($ab_data as $ab_key => $data) {
				$variations = $data['data']['start_settings']['variations'] ?? [];
				if (!empty($variations)) {
					foreach ($variations as $var_key => $variation) {
						if (!empty($variation['step_view_link'])) {
							$ab_data[$ab_key]['data']['start_settings']['variations'][$var_key]['step_view_link'] = add_query_arg($utm_settings, $variation['step_view_link']);
						}
					}
				}
			}
		}
		return $ab_data;
	}

	/**
	 * Get the first step Node
	 */
	public function get_first_step_node($first_step_id, $funnel_data)
	{
		$data = isset($funnel_data['drawflow']['Home']['data']) ? $funnel_data['drawflow']['Home']['data'] : [];
		foreach ($data as $step_data) {
			if (isset($step_data['data']['step_id']) && $step_data['data']['step_id'] == $first_step_id) {
				return $step_data['id'];
			}
		}
	}


	/**
	 * Get default add step node data and identifire for canvas
	 *
	 * @return Array Returns an array containing the default add step node data and identifier
	 * @since 2.8.0
	 *
	 */
	public function get_default_add_step_node_data($init_position)
	{
		$node_identifier = rand() * (500 - 100) + 100;
		$data = [
			'drawflow' => [
				'Home' => [
					'data' => [
						1 => [
							'id' => 1,
							'name' => 'addstep',
							'data' => [
								'step_type' => 'addstep',
								'node_identifier' => $node_identifier
							],
							'class' => 'addstep',
							'html' => 'addstep' . $node_identifier,
							'typenode' => 'vue',
							'inputs' => [
								'input_1' => [
									'connections' => []
								]
							],
							'outputs' => [],
							'pos_x' => isset($init_position['pos_x']) ? $init_position['pos_x'] : 383,
							'pos_y' => isset($init_position['pos_y']) ? $init_position['pos_y'] : 143,
						]
					]
				]
			]
		];
		return [
			'data' => $data,
			'node_identifier' => $node_identifier,
		];
	}

	/**
	 * Get formatted steps order data.
	 *
	 * Formats the steps order data by populating additional fields and determining if any step is an order bump.
	 *
	 * @param array $steps_order The array of funnel steps order.
	 * @return array             Formatted steps order data with additional fields and order bump flag.
	 *
	 * @since 2.7.17
	 */
	private static function get_steps_order_data($steps_order)
	{
		$is_order_bump = false;
		$ob_steps      = [];
		$formatted_steps_order = [];

		foreach ($steps_order as $step) {
			$step_id = isset($step['id']) ? $step['id'] : null;
			$_temp_step = $step;

			// Null rather than 0 so the canvas can tell "not loaded yet" apart
			// from a genuine zero and show a placeholder until getFunnelStats
			// responds.
			$_temp_step['visit'] = null;
			$_temp_step['conversion'] = null;
			$_temp_step['name'] = get_the_title($step_id);
			$_step_type = get_post_meta($step_id, '_step_type', true);
			$should_assign_product = in_array($_step_type, ['checkout', 'upsell', 'downsell']) && !get_post_meta($step_id, '_wpfnl_' . $_step_type . '_products', true);

			if ('checkout' === $_step_type) {
				$step_has_ob = self::is_order_bump($step_id);
				if ($step_has_ob) {
					$is_order_bump = true;
					$ob_steps[]    = (int) $step_id;
				}
			}

			$_temp_step['should_assign_product'] = $should_assign_product;
			// The Mail Mint automation linked to this step, so the canvas can open it.
			$_temp_step['mint_automation_id'] = (int) get_post_meta( $step_id, 'wpfnl_mint_automation_id', true );

			/**
			 * Fires to add Mail Mint automation data
			 *
			 * @param array $step
			 * @param int $step_id
			 * @since 2.7.0
			 */
			$formatted_steps_order[] = apply_filters('wpfunnels/step_data', $_temp_step, $step_id);
		}

		return [
			'steps_order' => $formatted_steps_order,
			'is_ob'       => $is_order_bump,
			'ob_steps'    => $ob_steps,
		];
	}

	/**
	 * Get visit and conversion analytics data for a set of steps in one batch.
	 *
	 * Replaces N per-step queries (previously run once per step in
	 * get_steps_order_data()) with two GROUP BY queries covering the whole
	 * funnel, avoiding an N+1 query pattern that caused the funnel canvas to
	 * time out on funnels with several steps. Count semantics are unchanged
	 * from the previous per-step queries — grouping by step_id and running
	 * the same WHERE/JOIN conditions together is equivalent to running them
	 * individually per step.
	 *
	 * @param array $step_ids The step IDs to fetch analytics for.
	 * @return array Map of step_id => ['visit' => int, 'conversion' => int].
	 *
	 * @since 3.12.12
	 */
	private static function get_steps_analytics_map($step_ids)
	{
		$step_ids = array_values(array_unique(array_filter($step_ids)));

		$map = [];
		foreach ($step_ids as $step_id) {
			$map[$step_id] = array(
				'visit'      => 0,
				'conversion' => 0,
			);
		}

		if (empty($step_ids)) {
			return $map;
		}

		global $wpdb;
		$analytics_table      = $wpdb->prefix . 'wpfnl_analytics';
		$analytics_meta_table = $wpdb->prefix . 'wpfnl_analytics_meta';

		// Check if the analytics table exists before querying.
		$table_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $analytics_table));
		if (!$table_exists) {
			return $map;
		}

		$cache_key = 'wpfnl_pro_steps_analytics_' . md5(implode(',', $step_ids));
		$cached_map = wp_cache_get($cache_key, 'wpfnl_pro');

		if (false !== $cached_map) {
			return $cached_map;
		}

		$placeholders = implode(', ', array_fill(0, count($step_ids), '%s'));

		// Get total visits, grouped per step.
		$visits_query = $wpdb->prepare(
			"SELECT wpft1.step_id, COUNT( DISTINCT( wpft1.id ) ) AS total_visits
			FROM {$analytics_table} as wpft1
			WHERE wpft1.step_id IN ({$placeholders})
			GROUP BY wpft1.step_id
			ORDER BY NULL",
			$step_ids
		); // phpcs:ignore
		$visits_rows = $wpdb->get_results($visits_query); // phpcs:ignore

		foreach ($visits_rows as $row) {
			if (isset($map[$row->step_id])) {
				$map[$row->step_id]['visit'] = $row->total_visits;
			}
		}

		// Get conversions, grouped per step.
		//
		// Read the meta table directly on its denormalised step_id rather than
		// joining back through the analytics table. The join form had to walk
		// every visit for the funnel (tens of thousands of rows) and look up
		// each one's meta rows, which dominated the whole request on sites
		// with real traffic volume. Filtering on step_id touches only the
		// conversion rows themselves — a few thousand instead of ~150k.
		//
		// Counting meta rows keeps the original numbers intact, including the
		// pre-existing behaviour where a visit carrying two 'conversion'='yes'
		// meta rows counts twice.
		$conversion_query = $wpdb->prepare(
			"SELECT step_id, COUNT(*) AS conversions
			FROM {$analytics_meta_table}
			WHERE step_id IN ({$placeholders})
			AND meta_key = 'conversion'
			AND meta_value = 'yes'
			GROUP BY step_id
			ORDER BY NULL",
			$step_ids
		); // phpcs:ignore
		$conversion_rows = $wpdb->get_results($conversion_query); // phpcs:ignore

		foreach ($conversion_rows as $row) {
			if (isset($map[$row->step_id])) {
				$map[$row->step_id]['conversion'] = $row->conversions;
			}
		}

		wp_cache_set($cache_key, $map, 'wpfnl_pro', 3600);

		return $map;
	}

	/**
	 * Get funnel-level analytics data (total orders, revenue, AOV, orderbump revenue).
	 *
	 * Queries the wpfnl_stats table for completed orders belonging to a specific funnel.
	 *
	 * @param int $funnel_id The funnel ID.
	 * @return array Analytics data with total_orders, total_revenue, aov, and orderbump_revenue.
	 *
	 * @since 3.5.0
	 */
	private static function get_funnel_analytics($funnel_id)
	{
		$analytics = array(
			'total_orders'      => 0,
			'total_revenue'     => 0,
			'aov'               => 0,
		);

		if (!$funnel_id) {
			return $analytics;
		}

		global $wpdb;
		$stats_table = $wpdb->prefix . 'wpfnl_stats';

		// Check if the stats table exists before querying.
		$table_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $stats_table));
		if (!$table_exists) {
			return $analytics;
		}

		$cache_key = 'wpfnl_funnel_analytics_' . $funnel_id;
		$cached_data = wp_cache_get($cache_key, 'wpfnl_pro');

		if (false !== $cached_data) {
			return $cached_data;
		}

		$row = $wpdb->get_row($wpdb->prepare(
			"SELECT 
				COUNT(DISTINCT id) AS total_orders,
				COALESCE(SUM(total_sales), 0) AS total_revenue
			FROM {$stats_table}
			WHERE funnel_id = %d AND status IN (%s, %s)",
			$funnel_id,
			'completed',
			'processing'
		)); // phpcs:ignore

		if ($row) {
			$analytics['total_orders']      = (int) $row->total_orders;
			$analytics['total_revenue']     = round((float) $row->total_revenue, 2);
			$analytics['aov']               = $analytics['total_orders'] > 0
				? round($analytics['total_revenue'] / $analytics['total_orders'], 2)
				: 0;
		}

		wp_cache_set($cache_key, $analytics, 'wpfnl_pro', 3600);

		return $analytics;
	}

	/**
	 * Checks if a step in the funnel is an order bump.
	 * Retrieves the order bump settings for the specified step and determines if it is an order bump.
	 * @param array $steps_order The array of funnel steps.
	 * @param int $step_id The ID of the step to check.
	 *
	 *
	 * @return bool True if the step is an order bump, false otherwise.
	 * @since 2.7.17
	 *
	 */
	public static function is_order_bump($step_id)
	{
		$all_settings = get_post_meta($step_id, 'order-bump-settings', true) ?: [];
		$is_multiple = Wpfnl_functions::check_array_is_multidimentional($all_settings);

		if (!$is_multiple && $all_settings) {
			$all_settings['name'] = 'Order bump';
			$all_settings = Wpfnl_functions::migrate_order_bump($all_settings, $step_id);
		}

		if (is_array($all_settings) && count($all_settings) > 0) {
			$funnel_id = get_post_meta($step_id, '_funnel_id', true);
			$type = get_post_meta($funnel_id, '_wpfnl_funnel_type', true) ?: 'wc';
			$class_object = Wpfnl_Controller_Type_Factory::build($type);
			if ($class_object) {
				$all_settings = $class_object->get_ob_settings($all_settings);
			}
		}


		if (count($all_settings)) {
			return true;
		}
		return false;
	}

	/**
	 * Get formatted funnel data
	 *
	 * @param $drawflow
	 *
	 * @return mixed
	 *
	 * @since 2.0.5
	 */
	private function get_formatted_funnel_data($drawflow)
	{
		if (isset($drawflow['drawflow']['Home']['data'])) {
			$drawflow_data = $drawflow['drawflow']['Home']['data'];
			foreach ($drawflow_data as $key => $data) {
				$step_data = $data['data'];
				$step_type = $step_data['step_type'];
				if ('conditional' !== $step_type) {
					$step_id = $step_data['step_id'];
					$funnel_id = Wpfnl_functions::get_funnel_id_from_step($step_id);
					if ('conditional' !== $step_type) {
						$edit_post_link = get_edit_post_link($step_id);
						$view_link = get_the_permalink($step_id);
						$utm_params = $this->get_utm_params($funnel_id);
						if ($utm_params != '') {
							$view_link = $view_link . $utm_params;
						}
						$title = get_the_title($step_id);
						$drawflow['drawflow']['Home']['data'][$key]['data'] = array(
							'step_edit_link' => base64_encode($edit_post_link),
							'step_id' => $step_id,
							'step_type' => $step_data['step_type'],
							'step_view_link' => base64_encode(rtrim($view_link, '/')),
							'step_name' => $title,
						);
					}
				}
			}
		}
		return $drawflow;
	}

	/**
	 * Save funnel data.
	 *
	 * @param string $request request.
	 *
	 * @return array|WP_Error
	 */
	public function save_funnel_data($request)
	{
		$funnel_id = $request['funnel_id'] ?? null;
		$funnel_json = $request['funnel_data'] ?? [];
		$funnel_identifier = $request['funnel_identifier'] ?? [];
		$should_update_steps_order = $request['should_update_steps_order'] ?? false;
		$should_update_steps = $request['should_update_steps'] ?? false;
		$funnel_data = [];
		$_steps = [];
		$response = ['success' => true, 'link' => home_url()];

		/*
		 * The revision the graph was read at (getFunnel / the last save). When
		 * the stored graph has changed since, this save would drop whatever
		 * changed it, so it is refused; the editor reloads and redoes its edit.
		 * Without one (the classic canvas, older callers) nothing is checked.
		 */
		$base_revision = isset($request['revision']) ? sanitize_text_field($request['revision']) : '';

		/*
		 * Without a funnel there is nothing to write the graph to; saying so
		 * beats a 200 that saved nothing, which the editor took as saved.
		 */
		$funnel_id = absint($funnel_id);
		if (!$funnel_id || WPFNL_FUNNELS_POST_TYPE !== get_post_type($funnel_id)) {
			return new WP_Error(
				'wpfunnels_funnel_not_found',
				__('This funnel no longer exists, so the canvas could not be saved.', 'wpfnl'),
				array('status' => 404)
			);
		}

		if ($funnel_json) {
			$funnel_data = $funnel_json;
			$steps = $funnel_data['drawflow']['Home']['data'];

			if (is_array($steps)) {
				foreach ($steps as $key => $step) {
					if ($step) {
						$node_data = $step['data'];
						if (isset($node_data["step_name"])) unset($node_data["step_name"]);

						// Preserve node_identifier at full precision by extracting it from the html
						// field (a string) rather than using the float value decoded by json_decode,
						// which PHP truncates before we can read it.
						if (isset($step['html'], $node_data['node_identifier'])) {
							$html = $step['html'];
							if (strpos($html, 'addstep') === 0) {
								$node_data['node_identifier'] = substr($html, 7);
							} elseif (strpos($html, 'conditional') === 0) {
								$node_data['node_identifier'] = substr($html, 11);
							}
						}

						$step['data'] = $node_data;
						$_steps[$key] = $step;

					}
				}
			}

		}
		$funnel_data['drawflow']['Home']['data'] = apply_filters('wpfunnels/modify_funnel_data', $_steps);

		$current_revision = self::get_funnel_revision($funnel_id);

		/*
		 * A retried save whose first try did reach the server (the answer was
		 * lost to a timeout or a dropped connection) carries the revision from
		 * before it. The graph it sends is already the stored one, so it is
		 * not a conflict: writing it again changes nothing.
		 */
		if ('' !== $base_revision && $current_revision !== $base_revision
			&& md5(maybe_serialize($funnel_data)) !== $current_revision) {
			return new WP_Error(
				'wpfunnels_funnel_conflict',
				__('This funnel was changed somewhere else (another tab, another user or an import) since it was opened. The canvas now shows the latest version; please make your last change again.', 'wpfnl'),
				array(
					'status'   => 409,
					'revision' => $current_revision,
				)
			);
		}

		update_post_meta($funnel_id, '_funnel_data', $funnel_data);
		update_post_meta($funnel_id, 'funnel_identifier', $funnel_identifier);

		if ($should_update_steps) {
			$steps = $this->get_steps($funnel_data);
			update_post_meta($funnel_id, '_steps', $steps);
			Wpfnl_functions::generate_first_step($funnel_id, $steps);
		}

		$_steps_order = $this->get_steps_order($funnel_data);
		$key = array_search('checkout', array_column($_steps_order, 'step_type'));
		if (false !== $key) {
			$funnel_type = get_post_meta($funnel_id, '_wpfnl_funnel_type', true);
			// 'lead' means no checkout, so a funnel that has one is never 'lead'.
			if ('lead' === $funnel_type) {
				// Check if LMS add-on is active AND at least one LMS plugin (LearnDash or CreatorLMS) is active
				if (!Wpfnl_functions::is_wc_active() && Wpfnl_functions::is_lms_addon_active() && Wpfnl_functions::is_any_lms_plugin_active()) {
					update_post_meta($funnel_id, '_wpfnl_funnel_type', 'lms');
				} else {
					// WooCommerce is the default checkout stack, active or not.
					update_post_meta($funnel_id, '_wpfnl_funnel_type', 'wc');
				}
			}
		}
		if ($should_update_steps_order) {
			$steps_order = array();
			foreach ($_steps_order as $_step) {
				if (count($_step)) {
					$steps_order[] = $_step;
				}
			}

			if (count($steps_order)) {
				update_post_meta($funnel_id, '_steps_order', $steps_order);

			} else {
				delete_post_meta($funnel_id, '_steps_order');
			}
		}

		$response['step_id'] = Wpfnl_functions::get_first_step($funnel_id);

		// Fallback for existing users' existing funnel
		// For new funnel, this condition should not trigger
		if (!$response['step_id']) {
			Wpfnl_functions::generate_first_step($funnel_id);
			$response['step_id'] = Wpfnl_functions::get_first_step($funnel_id);
		}

		$utm_settings = Wpfnl_functions::get_funnel_utm_settings($funnel_id);
		$view_link = get_post_permalink($response['step_id']);

		if (!empty($utm_settings['utm_enable']) && 'on' === $utm_settings['utm_enable']) {
			unset($utm_settings['utm_enable']);
			$view_link = add_query_arg($utm_settings, $view_link);
			$view_link = strtolower($view_link);
		}

		$response['link'] = esc_url($view_link);

		$response['funnel_id'] = $funnel_id;
		$response['success'] = true;
		$response['funnel_type'] = get_post_meta($funnel_id, '_wpfnl_funnel_type', true);
		$response = apply_filters('wpfunnels/update_funnel_link', $response);
		do_action('wpfunnels/after_save_funnel_data', $funnel_id);
		if (isset($request['mintSteps'])) {
			do_action('wpfunnels/save_mint_automation', $funnel_id, $request['mintSteps']);
		}
		Wpfnl_functions::generate_first_step($funnel_id);

		do_action( 'wpfunnels_canvas_saved', absint( $funnel_id ) );

		// Read after the hooks above, which may rewrite the graph themselves.
		$response['revision'] = self::get_funnel_revision($funnel_id);

		return rest_ensure_response($response);
	}


	/**
	 * Get steps
	 *
	 * @param $funnel_flow_data
	 *
	 * @return array
	 *
	 * @since 2.0.5
	 */
	private function get_steps($funnel_flow_data)
	{
		$drawflow = $funnel_flow_data['drawflow'];
		$steps = array();
		if (isset($drawflow['Home']['data'])) {
			$drawflow_data = $drawflow['Home']['data'];
			foreach ($drawflow_data as $key => $data) {
				$step_data = $data['data'];
				if ('conditional' !== $step_data['step_type'] && 'addstep' !== $step_data['step_type']) {
					$step_id = $step_data['step_id'];
					$step_type = $step_data['step_type'];
					$step_name = sanitize_text_field(get_the_title($step_data['step_id']));
					$steps[] = array(
						'id' => $step_id,
						'step_type' => $step_type,
						'name' => $step_name,
					);
				}
			}
		}
		return $steps;
	}


	/**
	 * Get steps order
	 *
	 * @param $funnel_flow_data
	 *
	 * @return array
	 *
	 * @since 2.0.5
	 */
	public function get_steps_order($funnel_flow_data)
	{
		$drawflow = $funnel_flow_data['drawflow'];
		$nodes = array();
		$step_order = array();
		$first_node_id = '';
		$start_node = array();


		if (isset($drawflow['Home']['data'])) {
			$drawflow_data = $drawflow['Home']['data'];

			/**
			 * If has only one step, that only step will be the first step, no conditions should be checked.
			 * just return the step order
			 */
			if (1 === count($drawflow_data)) {
				$node_id = array_keys($drawflow_data)[0];
				$data = $drawflow_data[$node_id];
				$step_data = isset($data['data']) ? $data['data'] : array();
				$step_type = isset($step_data['step_type']) ? $step_data['step_type'] : '';
				$step_id = isset($step_data['step_id']) ? $step_data['step_id'] : 0;
				$step_order[] = array(
					'id' => $step_id,
					'step_type' => $step_type,
					'name' => sanitize_text_field(get_the_title($step_id)),
				);
				return $step_order;

			}

			/**
			 * First we will find the first node (the node which has only output connection but no input connection will be considered as first node) and the list of nodes array which has the
			 * step information includes output connection and input connection and it will be stored on $nodes
			 */
			foreach ($drawflow_data as $key => $data) {
				$step_data = $data['data'];

				$step_type = $step_data['step_type'];
				$step_id = 'conditional' !== $step_type && 'addstep' !== $step_type ? $step_data['step_id'] : 0;
				if (
					(isset($data['outputs']['output_1']['connections']) && count($data['outputs']['output_1']['connections'])) ||
					(isset($data['inputs']['input_1']['connections']) && count($data['inputs']['input_1']['connections']))
				) {


					if ('conditional' === $step_type || 'addstep' === $step_type) {
						continue;
					}

					/**
					 * A starting node is a node which has only output connection but not any input connection.
					 * if the step is landing, then there should not be any input connection for this step. so we will only consider the output connection for landing only.
					 * for other step types (checkout, offer, thankyou), we will check if the step has any output connection and no input connection.
					 */
					if ('landing' === $step_type) {
						if (
							isset($data['outputs']['output_1']['connections']) && count($data['outputs']['output_1']['connections']) &&
							(isset($data['inputs']) && (count($data['inputs']) == 0 || (isset($data['inputs']['input_1']['connections']) && count($data['inputs']['input_1']['connections']) == 0)))
						) {
							$start_node = array(
								'id' => $step_id,
								'step_type' => $step_type,
								'name' => sanitize_text_field(get_the_title($step_id)),
							);
						}
					} else {
						if (
							isset($data['outputs']['output_1']['connections']) && count($data['outputs']['output_1']['connections']) &&
							(isset($data['inputs']['input_1']['connections']) && count($data['inputs']['input_1']['connections']) === 0)
						) {
							$start_node = array(
								'id' => $step_id,
								'step_type' => $step_type,
								'name' => sanitize_text_field(get_the_title($step_id)),
							);
						} else {
							$step_order[] = array(
								'id' => $step_id,
								'step_type' => $step_type,
								'name' => sanitize_text_field(get_the_title($step_id)),
							);
						}
					}
				}
			}

			$step_order = $this->array_insert($step_order, $start_node, 0);
		}
		return $step_order;
	}


	/**
	 * Array insert element on position
	 *
	 * @param $original
	 * @param $inserted
	 * @param int $position
	 *
	 * @return mixed
	 */
	private function array_insert(&$original, $inserted, $position)
	{
		array_splice($original, $position, 0, array($inserted));
		return $original;
	}


	/**
	 * Export funnel data
	 *
	 * @param $request
	 *
	 * @return false|string
	 *
	 * @since 1.0.0
	 */
	public function export_funnel($request)
	{
		$funnel_id = $request['funnel_id'];

		//===main array of data which will be downloaded as json file===//
		$data = array();

		$funnel_title = get_the_title($funnel_id);
		$funnel_meta = get_post_meta($funnel_id);

		//=== Added title and meta of current funnel post===//
		$data['title'] = $funnel_title;
		$data['meta'] = $funnel_meta;

		//=== Find list of steps and ther data===//
		//== Getting steps from identifier meta==//
		if (isset($data['meta']['funnel_identifier'])) {
			$identifier_meta = $data['meta']['funnel_identifier'];
			$all_steps_array = array();
			foreach ($identifier_meta as $identifier_meta_key => $identifier_meta_value) {
				$node_step_pair = json_decode($identifier_meta_value, true);
				foreach ($node_step_pair as $node_step_pair_key => $node_step_pair_value) {
					$current_steps_array = array();
					$step_id = $node_step_pair_value;
					$step_title = get_the_title($step_id);
					$step_meta = get_post_meta($step_id);
					$content_post = get_post($step_id);
					$content = json_encode($content_post->post_content);
					$current_steps_array['step_id'] = $step_id;
					$current_steps_array['title'] = $step_title;
					$current_steps_array['meta'] = $step_meta;
					$current_steps_array['content'] = $content;
					$all_steps_array[] = $current_steps_array;
				}
			}
			$data['steps'] = $all_steps_array;
		}

		return json_encode($data);
	}

	/**
	 * Get UTM Params URL
	 */

	public function get_utm_params($funnel_id)
	{
		$utm_params = '';
		$utm_settings = $this->get_utm_settings($funnel_id);
		$utm_params = '?utm_source=' . 'fgddffd' . '&utm_medium=' . 'ghfds' . '&utm_campaign=' . 'dsaghfds';
		return $utm_params;
		if ($utm_settings['utm_enable'] == 'on') {
			$utm_params = '?utm_source=' . $utm_settings['utm_source'] . '&utm_medium=' . $utm_settings['utm_medium'] . '&utm_campaign=' . $utm_settings['utm_campaign'];
			$utm_params .= ((!empty($utm_settings['utm_content'])) ? '&utm_content=' . $utm_settings['utm_content'] : '');
			$utm_params = strtolower($utm_params);
		}
		return $utm_params;
	}

	/**
	 * Get GTM Settings
	 *
	 * @return array
	 */
	public function get_utm_settings($funnel_id)
	{
		$default_settings = array(
			'utm_enable' => 'off',
			'utm_source' => '',
			'utm_medium' => '',
			'utm_campaign' => '',
			'utm_content' => '',
		);
		$utm_settings = get_post_meta($funnel_id, '_wpfunnels_utm_params', true);
		return wp_parse_args($utm_settings, $default_settings);
	}


	/**
	 * Prepare a single setting object for response.
	 *
	 * @param object|array $item Setting object.
	 * @param WP_REST_Request $request Request object.
	 *
	 * @return \WP_REST_Response $response Response data.
	 * @since  1.0.0
	 */
	public function prepare_item_for_response($item, $request)
	{
		$data = $this->add_additional_fields_to_object($item, $request);
		return rest_ensure_response($data);
	}


	/**
	 * Get GBF data
	 *
	 * @param $request
	 *
	 * @return WP_Error|\WP_REST_Response
	 */
	public function get_GBF_data($request)
	{

		$funnel_id = $request['funnel_id'];
		$steps = Wpfnl_functions::get_steps($funnel_id);

		if ( ! Wpfnl_functions::is_global_funnel_activated() ) {
			$response = array(
				'success' => false,
				'data' => 'Global Funnel is not activated'
			);
			return rest_ensure_response($response);
		}

		$is_gbf   = get_post_meta($funnel_id, 'is_global_funnel', true);
		$step_ids = array();
		if ('yes' === $is_gbf) {
			$start_condition = get_post_meta($funnel_id, 'global_funnel_start_condition', true);
			foreach ($steps as $step) {
				if ($step['step_type'] == 'checkout') {
					if (!empty($start_condition)) {
						array_push($step_ids, $step['id']);
					}
				} elseif ($step['step_type'] == 'upsell') {
					$upsell_rules = get_post_meta($step['id'], 'global_funnel_upsell_rules', true);
					if (!empty($upsell_rules)) {
						array_push($step_ids, $step['id']);
					}
				} elseif ($step['step_type'] == 'downsell') {
					$downsell_rules = get_post_meta($step['id'], 'global_funnel_downsell_rules', true);
					if (!empty($downsell_rules)) {
						array_push($step_ids, $step['id']);
					}
				}
			}
		}
		// The steps whose Global Funnel rules are set — the ones the canvas tags
		// as having products. Fixed: the ids were collected and then dropped,
		// so every Global Funnel card read "Add Product".
		$response = array(
			'success' => 'yes' === $is_gbf,
			'data'    => array_map('absint', $step_ids),
		);
		return rest_ensure_response($response);
	}


	/**
	 * Get ab testing default setttings
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return Array
	 *
	 * @since 1.6.21
	 */
	public function get_ab_settings(WP_REST_Request $request)
	{

		$response = [];
		if (isset($request['step_id'])) {
			$step_id = $request['step_id'];
			$default_settings = $this->get_default_start_setting($step_id);
			$response['data'] = $default_settings;
			$response['success'] = true;
		} else {
			$response['data'] = '';
			$response['success'] = false;
		}

		return rest_ensure_response($response);
	}

	/**
	 * Change funnel name
	 *
	 * @param WP_REST_Request $payload Funnel name payload.
	 *
	 * @return array
	 * @since  2.7.5
	 */
	public function funnel_name_change($payload)
	{
		if (!isset($payload['funnel_id'], $payload['funnel_name'])) {
			return new WP_Error(
				'rest_invalid_request_params',
				__('Invalid request params.'),
				array('status' => 404)
			);
		}

		$funnel_id = sanitize_text_field($payload['funnel_id']);
		$updated_name = sanitize_text_field($payload['funnel_name']);
		Wpfnl::$instance->funnel_store->set_id($funnel_id);
		Wpfnl::$instance->funnel_store->update_funnel_name($updated_name);
		self::update_steps_url_on_funnel_name_update($funnel_id);
		flush_rewrite_rules();

		$response = array(
			'success' => true,
			'message' => 'Funnel name changed successfully',
			'funnelID' => $funnel_id,
			'name' => $updated_name
		);

		return rest_ensure_response($response);
	}

	/**
	 * Update the URL and funnel name for each step in a funnel.
	 *
	 * This function retrieves the step IDs associated with a specific funnel,
	 * and updates the URL and funnel name for each step based on the step ID.
	 *
	 * @param int $funnel_id The ID of the funnel.
	 * @return void
	 * @since 2.7.10
	 */
	public function update_steps_url_on_funnel_name_update($funnel_id)
	{
		$step_controller = new StepController();
		$step_ids = Wpfnl_functions::get_step_ids($funnel_id);
		foreach ($step_ids as $step_id) {
			$step_title = get_post_meta($step_id, '_wpf_step_title', true);
			$step_slug = get_post_meta($step_id, '_wpf_step_slug', true);
			$settings = array(
				'funnel_id' => $funnel_id,
				'step_id' => $step_id,
				'title' => !empty($step_title) ? $step_title : get_the_title($step_id),
				'slug' => !empty($step_slug) ? $step_slug : get_post_field('post_name', $step_id)
			);
			$step_controller->update_step_meta_on_funnel_name_change($funnel_id, $step_id, $settings);
		}
	}

	/**
	 * Get funnel settings by funnel id
	 *
	 * @param array $payload Funnel Settings payload data.
	 * @return WP_Rest_Response
	 *
	 * @since 1.0.0
	 */
	public function wpfnl_get_funnel_settings($payload)
	{
		// Early return in case of missing funnel id.
		if (!isset($payload['funnel_id'])) {
			return $this->prepare_wp_error_response(
				'rest_missing_funnelID',
				__('Funnel id is missing', 'wpfnl'),
				array(
					'status' => 400
				)
			);
		}

		// To get global settings.
		$global_gtm = Wpfnl_functions::get_gtm_settings();
		$global_pixel = Wpfnl_functions::get_facebook_pixel_settings();
		$settings = Wpfnl_functions::get_funnel_settings($payload['funnel_id']);

		// Set default skip offer settings.
		$skip_settings = array(
			'skip_offer' => 'no',
			'skip_if_quantity' => 'no',
		);

		if (get_post_meta($payload['funnel_id'], '_wpfunnels_skip_offer', true)) {
			$skip_settings = get_post_meta($payload['funnel_id'], '_wpfunnels_skip_offer', true);
		}

		// Preparing rest response.
		$response = array(
			'success' => true,
			'data' => $settings,
			'globalGtm' => isset ($global_gtm['gtm_enable']) ? $global_gtm['gtm_enable'] : 'no',
			'globalPixel' => isset ($global_pixel['enable_fb_pixel']) ? $global_pixel['enable_fb_pixel'] : 'no',
			'skipSettings' => $skip_settings,
			'skipRecurringOffer' => get_post_meta($payload['funnel_id'], '_wpfunnels_skip_recurring_offer', true),
			'skipRecurringOfferWithinDays' => sanitize_text_field(get_post_meta($payload['funnel_id'], '_wpfunnels_skip_recurring_offer_within_days', true)),
		);

		/**
		 * Fires to get an individual funnel settings.
		 *
		 * @param string $response The settings data.
		 * @param string $payload ['funnel_id'] The individual funnel id.
		 * @since 1.0.0
		 *
		 */
		$response = apply_filters('wpfunnels/funnel_individual_settings', $response, $payload['funnel_id']);
		$response = rest_ensure_response($response);

		return $response;//phpcs:ignore
	}

	/**
	 * Delete marked funnel
	 *
	 * @param $payload
	 *
	 * @return array|bool
	 * @since  1.0.0
	 */
	public function delete_marked_funnels($payload)
	{
		$funnel_controller = Module::instance();

		return $funnel_controller->delete_marked_funnels($payload);
	}


	/**
	 * Restore  marked funnel
	 *
	 * @param $payload
	 *
	 * @return array|bool
	 * @since  3.1.8
	 */
	public function restore_marked_funnels($payload)
	{
		$funnel_controller = Module::instance();

		return $funnel_controller->restore_marked_funnels($payload);
	}

	/**
	 * Restore  marked funnel
	 *
	 * @param $payload
	 *
	 * @return array|bool
	 * @since  3.1.8
	 */
	public function trash_marked_funnels($payload)
	{
		$funnel_controller = Module::instance();

		return $funnel_controller->trash_marked_funnels($payload);
	}


	/**
	 * Convert a regular funnel to a Store Checkout funnel.
	 *
	 * Sets the funnel type to store_checkout, removes any landing steps
	 * permanently, and ensures the checkout step is first.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 * @since 3.10.6
	 */
	public function convert_to_store_checkout( $request ) {
		$funnel_id = absint( $request['funnel_id'] );

		if ( ! $funnel_id ) {
			return new WP_Error(
				'rest_invalid_funnel_id',
				__( 'Invalid funnel ID.', 'wpfnl' ),
				array( 'status' => 400 )
			);
		}

		// Set funnel type to store_checkout.
		update_post_meta( $funnel_id, '_wpfnl_funnel_type', 'store_checkout' );

		// Get current steps order.
		$steps_order = get_post_meta( $funnel_id, '_steps_order', true );
		if ( ! is_array( $steps_order ) ) {
			$steps_order = array();
		}

		// Find and permanently delete all landing steps.
		$new_steps_order = array();
		foreach ( $steps_order as $step ) {
			if ( isset( $step['step_type'] ) && 'landing' === $step['step_type'] ) {
				wp_delete_post( absint( $step['id'] ), true );
			} else {
				$new_steps_order[] = $step;
			}
		}

		// Sort so checkout step comes first.
		usort( $new_steps_order, function( $a, $b ) {
			$priority = array( 'checkout' => 0, 'thankyou' => 1, 'upsell' => 2, 'downsell' => 3 );
			$a_priority = isset( $priority[ $a['step_type'] ] ) ? $priority[ $a['step_type'] ] : 99;
			$b_priority = isset( $priority[ $b['step_type'] ] ) ? $priority[ $b['step_type'] ] : 99;
			return $a_priority - $b_priority;
		} );

		// Re-index to avoid serialization issues.
		$new_steps_order = array_values( $new_steps_order );

		// Persist both step meta keys that the codebase reads from.
		update_post_meta( $funnel_id, '_steps_order', $new_steps_order );
		update_post_meta( $funnel_id, '_steps', $new_steps_order );

		// Update _first_step to the checkout step.
		foreach ( $new_steps_order as $step ) {
			if ( isset( $step['step_type'] ) && 'checkout' === $step['step_type'] ) {
				Wpfnl_functions::update_funnel_first_step( $funnel_id, $step['id'] );
				break;
			}
		}

		// Remove landing step nodes from funnel canvas data and clean up dangling connections.
		$funnel_data = get_post_meta( $funnel_id, '_funnel_data', true );
		if ( is_array( $funnel_data ) && isset( $funnel_data['drawflow']['Home']['data'] ) ) {
			// Collect landing node IDs first.
			$landing_node_ids = array();
			foreach ( $funnel_data['drawflow']['Home']['data'] as $node_id => $node ) {
				if ( isset( $node['data']['step_type'] ) && 'landing' === $node['data']['step_type'] ) {
					$landing_node_ids[] = (string) $node_id;
				}
			}

			// Remove landing nodes.
			foreach ( $landing_node_ids as $landing_node_id ) {
				unset( $funnel_data['drawflow']['Home']['data'][ $landing_node_id ] );
			}

			// Clean up input/output connections in remaining nodes that referenced landing nodes.
			foreach ( $funnel_data['drawflow']['Home']['data'] as $node_id => &$node ) {
				// Clean inputs.
				if ( isset( $node['inputs'] ) && is_array( $node['inputs'] ) ) {
					foreach ( $node['inputs'] as $input_key => &$input ) {
						if ( isset( $input['connections'] ) && is_array( $input['connections'] ) ) {
							$input['connections'] = array_values( array_filter(
								$input['connections'],
								function( $conn ) use ( $landing_node_ids ) {
									return ! in_array( (string) $conn['node'], $landing_node_ids, true );
								}
							) );
						}
					}
					unset( $input );
				}
				// Clean outputs.
				if ( isset( $node['outputs'] ) && is_array( $node['outputs'] ) ) {
					foreach ( $node['outputs'] as $output_key => &$output ) {
						if ( isset( $output['connections'] ) && is_array( $output['connections'] ) ) {
							$output['connections'] = array_values( array_filter(
								$output['connections'],
								function( $conn ) use ( $landing_node_ids ) {
									return ! in_array( (string) $conn['node'], $landing_node_ids, true );
								}
							) );
						}
					}
					unset( $output );
				}
			}
			unset( $node );

			update_post_meta( $funnel_id, '_funnel_data', $funnel_data );
		}

		// Return the checkout step ID so the frontend can use it immediately.
		$checkout_step_id = null;
		foreach ( $new_steps_order as $step ) {
			if ( isset( $step['step_type'] ) && 'checkout' === $step['step_type'] ) {
				$checkout_step_id = $step['id'];
				delete_post_meta( absint( $step['id'] ), '_wpfnl_checkout_products' );
				break;
			}
		}

		return rest_ensure_response( array(
			'success'          => true,
			'message'          => __( 'Funnel converted to Store Checkout successfully.', 'wpfnl' ),
			'checkout_step_id' => $checkout_step_id,
		) );
	}

}
