<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds forms saved as af_form posts or registered in code, and the ACF fields that belong to them.
 */
final class FormRepository {

	const KEY_META = 'form_key';

	const KEY_PREFIX = 'form_';

	const KEY_PATTERN = 'form_[A-Za-z0-9_-]+';

	const LOCATION_PARAM = 'af_form';

	const CACHE_GROUP = 'tomorrow_forms';

	const LIVE_STATUS = 'publish';

	const STORED_STATUSES = [ 'publish', 'draft', 'pending', 'private', 'future', 'trash' ];

	const COMPOSITE_TYPES = [ 'repeater', 'clone', 'flexible_content' ];

	const DEFAULTS = [
		'key'            => '',
		'post_id'        => false,
		'title'          => '',
		'display'        => [
			'description'     => '',
			'success_message' => '',
		],
		'create_entries' => false,
	];

	private static array $registered = [];

	public static function find( string|int $key_or_id ): ?Form {
		if ( isset( self::$registered[ $key_or_id ] ) ) {
			return self::$registered[ $key_or_id ];
		}

		if ( self::isKey( $key_or_id ) ) {
			return self::fromPostId( self::postId( $key_or_id ) );
		}

		if ( is_numeric( $key_or_id ) ) {
			return self::fromPostId( (int) $key_or_id );
		}

		return null;
	}

	/**
	 * A form by key whatever its post status, for upkeep that must still honour an unpublished form's settings.
	 */
	public static function findStored( string $key ): ?Form {
		if ( ! self::isKey( $key ) ) {
			return null;
		}

		return self::$registered[ $key ] ?? self::fromPostId( self::storedPostId( $key ) );
	}

	/**
	 * The lookup the public endpoint uses: by key only, and a saved form must be published.
	 */
	public static function findPublic( string $key ): ?Form {
		if ( ! self::isKey( $key ) ) {
			return null;
		}

		return self::$registered[ $key ] ?? self::fromPostId( self::postId( $key ) );
	}

	/**
	 * The published af_form post holding a key, as af_form_post_from_key() returned it.
	 */
	public static function post( string $key ): ?object {
		$post_id = self::isKey( $key ) ? self::postId( $key ) : 0;

		return $post_id ? get_post( $post_id ) : null;
	}

	public static function all(): array {
		$post_ids = get_posts( [
			'post_type'      => PostTypes::FORM,
			'post_status'    => is_admin() ? 'any' : self::LIVE_STATUS,
			'posts_per_page' => -1,
			'fields'         => 'ids',
		] );

		$saved = array_filter( array_map( [ self::class, 'fromPostId' ], $post_ids ) );

		return [ ...array_values( $saved ), ...array_values( self::$registered ) ];
	}

	/**
	 * Add a form defined in code, in the array shape af_register_form() takes.
	 */
	public static function register( array $form ): ?Form {
		if ( ! self::isKey( $form['key'] ?? null ) ) {
			return null;
		}

		$form = Form::fromArray( self::withDefaults( $form ) );

		if ( $form ) {
			self::$registered[ $form->key ] = $form;
		}

		return $form;
	}

	/**
	 * The one form-key grammar, shared by registration, lookup, the REST route and the entries filter.
	 */
	public static function isKey( mixed $key ): bool {
		return is_string( $key ) && 1 === preg_match( '/\A' . self::KEY_PATTERN . '\z/', $key );
	}

	public static function withDefaults( array $form ): array {
		return wp_parse_args( $form, apply_filters( 'af/form/valid_form', self::DEFAULTS ) );
	}

	/**
	 * Groups assigned to the form by their own "Form is equal to" rule, plus any a theme adds through the filters.
	 */
	public static function fieldGroups( Form|string $form ): array {
		$key    = $form instanceof Form ? $form->key : $form;
		$groups = acf_get_field_groups( [ self::LOCATION_PARAM => $key ] );
		$groups = array_values( array_filter( $groups, fn ( array $group ): bool => self::isAssigned( $group, $key ) ) );
		$groups = apply_filters( 'af/form/field_groups', $groups, $key );

		return (array) apply_filters( "af/form/field_groups/key={$key}", $groups, $key );
	}

	public static function fields( Form|string $form, FieldScope $scope = FieldScope::All ): array {
		$fields = [];

		foreach ( self::fieldGroups( $form ) as $group ) {
			array_push( $fields, ...array_values( acf_get_fields( $group ) ?: [] ) );
		}

		if ( FieldScope::All === $scope ) {
			return $fields;
		}

		return array_values( array_filter( $fields, fn( array $field ) => ! in_array( $field['type'], self::COMPOSITE_TYPES, true ) ) );
	}

	/**
	 * The only fields a submission of this form may carry values for.
	 */
	public static function inputFields( Form $form, array $args ): array {
		return FieldResolver::inputs( FieldResolver::fields( $form, $args ) );
	}

	/**
	 * A group matched only by an unrelated rule (a user role, say) is not the form's.
	 */
	private static function isAssigned( array $group, string $key ): bool {
		$rules = array_merge( ...array_values( array_filter( (array) ( $group['location'] ?? [] ), 'is_array' ) ) );

		return array_any( $rules, fn ( mixed $rule ): bool => is_array( $rule ) && self::assigns( $rule, $key ) );
	}

	private static function assigns( array $rule, string $key ): bool {
		return self::LOCATION_PARAM === ( $rule['param'] ?? '' ) && '==' === ( $rule['operator'] ?? '' ) && $key === ( $rule['value'] ?? '' );
	}

	private static function postId( string $key ): int {
		$cached = (int) wp_cache_get( $key, self::CACHE_GROUP );

		if ( $cached && self::holdsKey( $cached, $key ) ) {
			return $cached;
		}

		$post_ids = get_posts( [
			'post_type'      => PostTypes::FORM,
			'post_status'    => self::LIVE_STATUS,
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_key'       => self::KEY_META,
			'meta_value'     => $key,
			'no_found_rows'  => true,
		] );

		$post_id = (int) ( $post_ids[0] ?? 0 );

		// Misses are not cached: a form's key is written after its first save.
		if ( $post_id ) {
			wp_cache_set( $key, $post_id, self::CACHE_GROUP );
		}

		return $post_id;
	}

	private static function storedPostId( string $key ): int {
		$post_ids = get_posts( [
			'post_type'      => PostTypes::FORM,
			'post_status'    => self::STORED_STATUSES,
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_key'       => self::KEY_META,
			'meta_value'     => $key,
			'no_found_rows'  => true,
		] );

		return (int) ( $post_ids[0] ?? 0 );
	}

	private static function holdsKey( int $post_id, string $key ): bool {
		return self::LIVE_STATUS === get_post_status( $post_id ) && $key === get_post_meta( $post_id, self::KEY_META, true );
	}

	private static function fromPostId( int $post_id ): ?Form {
		$post = $post_id ? get_post( $post_id ) : null;

		if ( ! $post || PostTypes::FORM !== $post->post_type ) {
			return null;
		}

		return self::fromPost( $post );
	}

	private static function fromPost( object $post ): ?Form {
		$legacy = self::withDefaults( [
			'post_id'        => $post->ID,
			'title'          => $post->post_title,
			'key'            => (string) get_post_meta( $post->ID, self::KEY_META, true ),
			'display'        => [
				'description'     => (string) get_field( 'form_description', $post->ID ),
				'success_message' => (string) get_field( 'form_success_message', $post->ID ),
			],
			'create_entries' => (bool) get_field( 'form_create_entries', $post->ID ),
		] );

		$form = Form::fromArray( $legacy );

		if ( ! $form ) {
			return null;
		}

		$legacy = Hooks::filter( 'af/form/from_post', $form, $legacy, $post );

		return is_array( $legacy ) ? Form::fromArray( $legacy ) : null;
	}
}
