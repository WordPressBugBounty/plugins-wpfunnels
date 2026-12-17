<?php
/**
 * Divi source
 *
 * @package WPFunnels\Batch\Divi
 */

namespace WPFunnels\Batch\Divi;

use WPFunnels\Importer\Wpfnl_Importer_Helper;

/**
 * Divi source
 *
 * @package
 */
class Wpfnl_Divi_Source {


	/**
	 * Import single template

	 * @param string $step_id Funnel Step Id.
	 *
	 * @return array|int|void|\WP_Error
	 *
	 * @since 1.0.0
	 */
	public function import_single_template( $step_id ) {
		// No wp_kses_allowed_html filter here: one used to be added with a callback this class
		// never had, and it stayed registered, so every later post save that ran KSES (WP-Cron,
		// users without unfiltered_html) died on it and took the rest of the import down.
		$content = get_post_field( 'post_content', $step_id );
		if ( $content ) {
			$content = Wpfnl_Importer_Helper::get_instance()->get_post_contents( $step_id );
			wp_update_post(
				array(
					'ID'           => $step_id,
					'post_content' => $content,
				)
			);

			// Delete temporary meta key.
			delete_post_meta( $step_id, 'divi_content' );
		}
	}
}
