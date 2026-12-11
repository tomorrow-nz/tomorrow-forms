<?php

namespace Tomorrow\Forms\Preview;

use Tomorrow\Forms\PostTypes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Preview links in the forms list and the form's publish box, each opening the preview in a new tab.
 */
final class AdminLinks {

	const SKIPPED_STATUSES = [ 'auto-draft', 'trash' ];

	public static function rowAction( mixed $actions, mixed $post ): mixed {
		if ( ! is_array( $actions ) || ! self::previewable( $post ) ) {
			return $actions;
		}

		$actions['preview'] = self::link( (int) $post->ID, '' );

		return $actions;
	}

	public static function publishButton( mixed $post ): void {
		if ( ! self::previewable( $post ) ) {
			return;
		}

		printf( '<div id="preview-action">%s</div>', self::link( (int) $post->ID, 'preview button' ) );
	}

	private static function previewable( mixed $post ): bool {
		if ( ! is_object( $post ) || PostTypes::FORM !== ( $post->post_type ?? '' ) ) {
			return false;
		}

		return ! in_array( $post->post_status ?? '', self::SKIPPED_STATUSES, true ) && Access::canEdit( (int) $post->ID );
	}

	private static function link( int $post_id, string $class ): string {
		return sprintf(
			'<a href="%s" class="%s" target="_blank" rel="noopener">%s<span class="screen-reader-text"> %s</span></a>',
			esc_url( Preview::url( $post_id ) ),
			esc_attr( $class ),
			esc_html__( 'Preview', 'tomorrow-forms' ),
			esc_html__( '(opens in a new tab)', 'tomorrow-forms' )
		);
	}
}
