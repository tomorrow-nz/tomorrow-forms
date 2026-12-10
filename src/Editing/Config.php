<?php

namespace Tomorrow\Forms\Editing;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The editing settings of a form in the array shape Advanced Forms Pro gave `$form['editing']`.
 */
final class Config {

	const KEY = 'editing';

	const OWN_POSTS = 'edit_own_posts';

	const NONE = [
		'user' => false,
		'post' => false,
		'term' => false,
	];

	const DEFAULT_STATUS = 'publish';

	/**
	 * Give every form, registered ones included, the editing keys themes read without checking.
	 */
	public static function defaults( mixed $form ): mixed {
		if ( ! is_array( $form ) ) {
			return $form;
		}

		$form[ self::KEY ]      = self::NONE;
		$form['restrictions'] ??= [];

		$form['restrictions'][ self::OWN_POSTS ] = false;

		return $form;
	}

	/**
	 * Read the editing settings saved on a form post into its legacy array.
	 */
	public static function load( mixed $form, mixed $post ): mixed {
		if ( ! is_array( $form ) || ! is_object( $post ) ) {
			return $form;
		}

		$restrictions = is_array( $form['restrictions'] ?? null ) ? $form['restrictions'] : [];

		$form[ self::KEY ] = [
			'user' => self::userSettings( $post->ID ),
			'post' => self::postSettings( $post->ID ),
			'term' => false,
		];

		$restrictions[ self::OWN_POSTS ] = self::ownPosts( $post->ID );
		$form['restrictions']            = $restrictions;

		return $form;
	}

	public static function post( array $form ): ?array {
		return self::settings( $form, 'post' );
	}

	public static function user( array $form ): ?array {
		return self::settings( $form, 'user' );
	}

	/**
	 * The message for visitors who are not the post's author, or null when the form does not restrict to authors.
	 */
	public static function ownPostsMessage( array $form ): ?string {
		$rule = $form['restrictions'][ self::OWN_POSTS ] ?? false;

		if ( ! $rule ) {
			return null;
		}

		return is_array( $rule ) ? trim( (string) ( $rule['message'] ?? '' ) ) : '';
	}

	private static function settings( array $form, string $type ): ?array {
		$settings = $form[ self::KEY ][ $type ] ?? false;

		return is_array( $settings ) && $settings ? $settings : null;
	}

	private static function postSettings( int $post_id ): array|false {
		if ( ! get_field( 'form_editing_posts_enabled', $post_id ) ) {
			return false;
		}

		$settings = [
			'post_type'    => get_field( 'form_editing_post_type', $post_id ),
			'post_status'  => get_field( 'form_editing_post_status', $post_id ) ?: self::DEFAULT_STATUS,
			'post_title'   => Picker::normalise( get_field( 'form_editing_post_title', $post_id ) ),
			'post_content' => Picker::normalise( get_field( 'form_editing_post_content', $post_id ) ),
		];

		return self::withMapping( $settings, $post_id, 'posts' );
	}

	private static function userSettings( int $post_id ): array|false {
		if ( ! get_field( 'form_editing_users_enabled', $post_id ) ) {
			return false;
		}

		$settings = [
			'role'              => get_field( 'form_editing_user_role', $post_id ),
			'email'             => Picker::normalise( get_field( 'form_editing_user_email', $post_id ) ),
			'username'          => Picker::normalise( get_field( 'form_editing_user_username', $post_id ) ),
			'first_name'        => Picker::normalise( get_field( 'form_editing_user_first_name', $post_id ) ),
			'last_name'         => Picker::normalise( get_field( 'form_editing_user_last_name', $post_id ) ),
			'password'          => Picker::normalise( get_field( 'form_editing_user_password', $post_id ) ),
			'send_notification' => get_field( 'form_editing_user_send_notification', $post_id ),
		];

		return self::withMapping( $settings, $post_id, 'users' );
	}

	/**
	 * As in the legacy shape, `custom_fields` is only present when not every field is mapped.
	 */
	private static function withMapping( array $settings, int $post_id, string $type ): array {
		$settings['map_all_fields'] = get_field( "form_editing_{$type}_map_all_fields", $post_id ) ?: false;

		if ( ! $settings['map_all_fields'] ) {
			$settings['custom_fields'] = get_field( "form_editing_{$type}_custom_fields", $post_id ) ?: [];
		}

		return $settings;
	}

	private static function ownPosts( int $post_id ): array|false {
		if ( ! get_field( 'field_form_restriction_edit_own_posts', $post_id ) ) {
			return false;
		}

		return [ 'message' => get_field( 'field_form_restriction_edit_own_posts_message', $post_id ) ];
	}
}
