<?php

namespace Tomorrow\Forms\Editing;

use Tomorrow\Forms\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Decides whether the current visitor may use a form's post or user target, at render and again at submit.
 */
final class Access {

	const PRIVILEGED = [ 'manage_options', 'edit_users', 'promote_users', 'create_users' ];

	const CREATE_USERS = 'create_users';

	const TRASHED = 'trash';

	/**
	 * Show the denial in place of the form, and refuse the post when a token is replayed.
	 */
	public static function restrict( mixed $restriction, mixed $form = [], mixed $args = [] ): mixed {
		if ( $restriction || ! is_array( $form ) ) {
			return $restriction;
		}

		return self::denial( $form, (array) $args ) ?? $restriction;
	}

	/**
	 * Fail the submission before anything is stored, even if a theme lifted the restriction.
	 */
	public static function guard( mixed $form, mixed $fields = [], mixed $args = [] ): void {
		$denial = is_array( $form ) ? self::denial( $form, (array) $args ) : null;

		if ( null !== $denial ) {
			Forms::submission()?->addError( $denial );
		}
	}

	/**
	 * Why the current visitor may not use the form's targets, or null when they may.
	 */
	public static function denial( array $form, array $args ): ?string {
		return self::postTargetDenial( $form, $args ) ?? self::userTargetDenial( $form, $args );
	}

	/**
	 * Why the current visitor may not update a post through the form, or null when they may.
	 */
	public static function postDenial( array $form, int $post_id ): ?string {
		$settings  = Config::post( $form ) ?? [];
		$own_posts = Config::ownPostsMessage( $form );

		if ( ! self::mayEditPost( $post_id, (string) ( $settings['post_type'] ?? '' ) ) ) {
			return $own_posts ?: __( 'You are not allowed to edit this content.', 'tomorrow-forms' );
		}

		if ( null === $own_posts || self::isAuthor( $post_id ) ) {
			return null;
		}

		return $own_posts ?: __( 'You can only edit your own content.', 'tomorrow-forms' );
	}

	public static function userDenial( int $user_id ): ?string {
		return self::mayEditUser( $user_id ) ? null : __( 'You are not allowed to edit this account.', 'tomorrow-forms' );
	}

	public static function roleDenial( string $role ): ?string {
		return self::mayCreateUser( $role ) ? null : __( 'This form cannot create accounts.', 'tomorrow-forms' );
	}

	public static function mayEditPost( int $post_id, string $post_type ): bool {
		$user_id = get_current_user_id();
		$post    = $user_id && $post_id ? get_post( $post_id ) : null;

		if ( ! $post || '' === $post_type || $post_type !== $post->post_type || self::TRASHED === $post->post_status ) {
			return false;
		}

		return (int) $post->post_author === $user_id || current_user_can( 'edit_post', $post_id );
	}

	public static function mayEditUser( int $user_id ): bool {
		$current = get_current_user_id();

		if ( ! $current || ! $user_id || ! get_userdata( $user_id ) ) {
			return false;
		}

		return $current === $user_id || current_user_can( 'edit_user', $user_id );
	}

	/**
	 * A visitor may only register into a role that cannot manage the site or other users.
	 */
	public static function mayCreateUser( string $role ): bool {
		$capabilities = get_role( $role )?->capabilities;

		if ( ! is_array( $capabilities ) ) {
			return false;
		}

		if ( current_user_can( self::CREATE_USERS ) ) {
			return true;
		}

		return ! array_filter( array_intersect_key( $capabilities, array_flip( self::PRIVILEGED ) ) );
	}

	/**
	 * The role new users get: the form's, else the site default.
	 */
	public static function role( array $settings ): string {
		$role = $settings['role'] ?? '';
		$role = is_array( $role ) ? reset( $role ) : $role;

		return (string) ( $role ?: get_option( 'default_role' ) );
	}

	private static function postTargetDenial( array $form, array $args ): ?string {
		$target = Target::fromArg( $args['post'] ?? null );

		if ( ! Config::post( $form ) || ! $target->exists() ) {
			return null;
		}

		return self::postDenial( $form, $target->id );
	}

	private static function userTargetDenial( array $form, array $args ): ?string {
		$settings = Config::user( $form );
		$target   = Target::fromArg( $args['user'] ?? null );

		if ( ! $settings || $target->isNone() ) {
			return null;
		}

		return $target->exists() ? self::userDenial( $target->id ) : self::roleDenial( self::role( $settings ) );
	}

	private static function isAuthor( int $post_id ): bool {
		$user_id = get_current_user_id();

		return $user_id && (int) get_post( $post_id )?->post_author === $user_id;
	}
}
