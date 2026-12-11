<?php

namespace Tomorrow\Forms\Preview;

use Tomorrow\Forms\PostTypes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the current user may open a form's preview.
 */
enum Access {

	case Allowed;
	case LoggedOut;
	case Missing;
	case Forbidden;
	case Expired;

	const CAPABILITY = 'edit_post';

	const FORBIDDEN = 403;

	const NOT_FOUND = 404;

	public static function check( int $post_id, string $nonce ): self {
		if ( ! is_user_logged_in() ) {
			return self::LoggedOut;
		}

		if ( PostTypes::FORM !== get_post_type( $post_id ) ) {
			return self::Missing;
		}

		if ( ! self::canEdit( $post_id ) ) {
			return self::Forbidden;
		}

		if ( ! wp_verify_nonce( $nonce, Preview::nonceAction( $post_id ) ) ) {
			return self::Expired;
		}

		return self::Allowed;
	}

	public static function canEdit( int $post_id ): bool {
		return PostTypes::FORM === get_post_type( $post_id ) && current_user_can( self::CAPABILITY, $post_id );
	}

	public function message(): string {
		return match ( $this ) {
			self::Missing => __( 'This form does not exist.', 'tomorrow-forms' ),
			self::Expired => __( 'This preview link has expired. Open the preview again from the form.', 'tomorrow-forms' ),
			default       => __( 'You are not allowed to preview this form.', 'tomorrow-forms' ),
		};
	}

	public function status(): int {
		return self::Missing === $this ? self::NOT_FOUND : self::FORBIDDEN;
	}
}
