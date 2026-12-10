<?php

namespace Tomorrow\Forms\Admin;

use Tomorrow\Forms\FormRepository;
use Tomorrow\Forms\UnsupportedFields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Warns on a form's edit screen about fields of types the front end skips, which visitors never see.
 */
final class UnsupportedNotice {

	const EDIT_SCREEN = 'post';

	public static function init(): void {
		add_action( 'admin_notices', [ self::class, 'render' ] );
	}

	public static function render(): void {
		$form_key    = self::isFormScreen() ? FormSettings::currentKey() : '';
		$unsupported = '' === $form_key ? [] : UnsupportedFields::in( FormRepository::fields( $form_key ) );

		if ( ! $unsupported ) {
			return;
		}

		$closed = (bool) UnsupportedFields::blocking( $unsupported );
		$items  = array_map( fn ( array $field ): string => '<li>' . esc_html( UnsupportedFields::describe( $field ) ) . '</li>', $unsupported );

		printf(
			'<div class="notice %s"><p>%s</p><ul class="ul-disc">%s</ul></div>',
			$closed ? 'notice-error' : 'notice-warning',
			esc_html( self::explanation( $closed ) ),
			implode( '', $items )
		);
	}

	private static function isFormScreen(): bool {
		$screen = get_current_screen();

		return $screen && self::EDIT_SCREEN === $screen->base && FormSettings::POST_TYPE === $screen->post_type;
	}

	private static function explanation( bool $closed ): string {
		if ( $closed ) {
			return __( 'This form is closed to visitors wherever a required field of a type that cannot be shown on the site is included. Unsupported fields (label, key, type):', 'tomorrow-forms' );
		}

		return __( 'These fields are of a type that cannot be shown on the site, so visitors will not see them (label, key, type):', 'tomorrow-forms' );
	}
}
