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

	const PUBLIC_ROLES = [ 'subscriber' ];

	const PUBLIC_ROLES_HOOK = 'tomorrow/forms/editing/public_roles';

	const EDIT_POST_HOOK = 'tomorrow/forms/editing/may_edit_post';

	const CREATE_USERS = 'create_users';

	const PROMOTE_USERS = 'promote_users';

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
		$settings  = Config::post( $form );
		$own_posts = Config::ownPostsMessage( $form );

		if ( $settings && ! self::isEditable( $post_id, (string) ( $settings['post_type'] ?? '' ) ) ) {
			return $own_posts ?: __( 'You are not allowed to edit this content.', 'tomorrow-forms' );
		}

		if ( null !== $own_posts ) {
			return self::isAuthor( $post_id ) ? null : ( $own_posts ?: __( 'You can only edit your own content.', 'tomorrow-forms' ) );
		}

		if ( ! $settings || self::mayEditPost( $post_id, $form ) ) {
			return null;
		}

		return __( 'You are not allowed to edit this content.', 'tomorrow-forms' );
	}

	/**
	 * WordPress decides, unless a theme grants more, such as a retailer editing the one store their account is tied to.
	 */
	private static function mayEditPost( int $post_id, array $form ): bool {
		return (bool) apply_filters( self::EDIT_POST_HOOK, current_user_can( 'edit_post', $post_id ), $post_id, $form );
	}

	public static function userDenial( int $user_id ): ?string {
		return self::mayEditUser( $user_id ) ? null : __( 'You are not allowed to edit this account.', 'tomorrow-forms' );
	}

	public static function roleDenial( string $role, array $form ): ?string {
		return self::mayCreateUser( $role, $form ) ? null : __( 'This form cannot create accounts.', 'tomorrow-forms' );
	}

	/**
	 * The message for a target the form asked for but could not find, such as the current user of a visitor.
	 */
	public static function unresolved(): string {
		return __( 'This form is not available.', 'tomorrow-forms' );
	}

	public static function mayEditUser( int $user_id ): bool {
		$current = get_current_user_id();

		if ( ! $current || ! $user_id || ! get_userdata( $user_id ) ) {
			return false;
		}

		return $current === $user_id || current_user_can( 'edit_user', $user_id );
	}

	/**
	 * Anyone may register into a role the form's allow-list opens; any other role takes the rights to create and promote.
	 */
	public static function mayCreateUser( string $role, array $form ): bool {
		if ( ! get_role( $role ) ) {
			return false;
		}

		if ( in_array( $role, (array) apply_filters( self::PUBLIC_ROLES_HOOK, self::PUBLIC_ROLES, $form ), true ) ) {
			return true;
		}

		return current_user_can( self::CREATE_USERS ) && self::mayGrant( $role );
	}

	public static function mayGrant( string $role ): bool {
		return current_user_can( self::PROMOTE_USERS ) && array_key_exists( $role, self::editableRoles() );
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

		if ( $target->exists() ) {
			return self::postDenial( $form, $target->id );
		}

		return Config::post( $form ) && $target->isNone() ? self::unresolved() : null;
	}

	private static function userTargetDenial( array $form, array $args ): ?string {
		$settings = Config::user( $form );
		$target   = Target::fromArg( $args['user'] ?? null );

		if ( ! $settings ) {
			return null;
		}

		if ( $target->isNone() ) {
			return self::unresolved();
		}

		return $target->exists() ? self::userDenial( $target->id ) : self::roleDenial( self::role( $settings ), $form );
	}

	private static function isEditable( int $post_id, string $post_type ): bool {
		$post = get_current_user_id() && $post_id ? get_post( $post_id ) : null;

		return $post && '' !== $post_type && $post_type === $post->post_type && self::TRASHED !== $post->post_status;
	}

	private static function isAuthor( int $post_id ): bool {
		$user_id = get_current_user_id();

		return $user_id && (int) get_post( $post_id )?->post_author === $user_id;
	}

	// get_editable_roles() is only loaded in the admin.
	private static function editableRoles(): array {
		return (array) apply_filters( 'editable_roles', wp_roles()->roles );
	}
}
