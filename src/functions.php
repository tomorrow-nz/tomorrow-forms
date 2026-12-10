<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'tomorrow_form' ) ) {
	/**
	 * Render a form by key or post ID; pass 'echo' => false to get the markup back without printing it.
	 */
	function tomorrow_form( $form_id_or_key, $args = [] ) {
		ob_start();
		do_action( 'af/form/render', $form_id_or_key, $args );
		$output = (string) ob_get_clean();

		if ( $args['echo'] ?? true ) {
			echo $output;
		}

		return $output;
	}
}
