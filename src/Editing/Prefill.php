<?php

namespace Tomorrow\Forms\Editing;

use Tomorrow\Forms\FieldType;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fills a form's fields from the post or user it edits, only for a visitor allowed to edit them.
 */
final class Prefill {

	const USER_PREFIX = 'user_';

	public static function fill( mixed $value, mixed $field = [], mixed $form = [], mixed $args = [] ): mixed {
		if ( ! is_array( $field ) || ! is_array( $form ) || ! is_array( $args ) || self::isPassword( $field ) ) {
			return $value;
		}

		$value = self::fromUser( $value, $field, $form, $args );

		return self::fromPost( $value, $field, $form, $args );
	}

	private static function isPassword( array $field ): bool {
		return FieldType::Password->value === ( $field['type'] ?? '' );
	}

	private static function fromPost( mixed $value, array $field, array $form, array $args ): mixed {
		$settings = Config::post( $form );
		$target   = Target::fromArg( $args['post'] ?? null );

		if ( ! $settings || ! $target->exists() || null !== Access::postDenial( $form, $target->id ) ) {
			return $value;
		}

		$post = get_post( $target->id );

		if ( ! $post ) {
			return $value;
		}

		if ( Picker::fieldKey( $settings['post_title'] ?? null ) === $field['key'] ) {
			return wp_specialchars_decode( (string) $post->post_title, ENT_QUOTES );
		}

		if ( Picker::fieldKey( $settings['post_content'] ?? null ) === $field['key'] ) {
			return (string) $post->post_content;
		}

		return CustomFields::maps( $settings, $field ) ? acf_get_value( $target->id, $field ) : $value;
	}

	private static function fromUser( mixed $value, array $field, array $form, array $args ): mixed {
		$settings = Config::user( $form );
		$target   = Target::fromArg( $args['user'] ?? null );

		if ( ! $settings || ! $target->exists() || ! Access::mayEditUser( $target->id ) ) {
			return $value;
		}

		$user = get_userdata( $target->id );

		if ( ! $user ) {
			return $value;
		}

		$core = [
			Picker::fieldKey( $settings['email'] ?? null )      => $user->user_email,
			Picker::fieldKey( $settings['first_name'] ?? null ) => $user->first_name,
			Picker::fieldKey( $settings['last_name'] ?? null )  => $user->last_name,
		];

		unset( $core[''] );

		if ( isset( $core[ $field['key'] ] ) ) {
			return (string) $core[ $field['key'] ];
		}

		if ( ! CustomFields::maps( $settings, $field ) || UserMeta::isProtected( (string) $field['name'] ) ) {
			return $value;
		}

		return acf_get_value( self::USER_PREFIX . $target->id, $field );
	}
}
