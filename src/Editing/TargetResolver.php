<?php

namespace Tomorrow\Forms\Editing;

use Tomorrow\Forms\Form;
use Tomorrow\Forms\Hooks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns the `post` and `user` render arguments ("new", "current", "param" or an ID) into what the signed token carries.
 */
final class TargetResolver {

	const QUERY_PARAM_HOOK = 'af/form/editing/query_param';

	const DEFAULT_QUERY_PARAM = 'post';

	public static function resolve( mixed $args, mixed $form = [] ): mixed {
		if ( ! is_array( $args ) || ! is_array( $form ) ) {
			return $args;
		}

		if ( Config::post( $form ) ) {
			$args['post'] = self::post( $args['post'] ?? Target::CREATE, $form, $args );
		}

		if ( Config::user( $form ) ) {
			$args['user'] = self::user( $args['user'] ?? Target::CREATE );
		}

		return $args;
	}

	private static function post( mixed $post, array $form, array $args ): mixed {
		return match ( $post ) {
			Target::CURRENT => Target::id( get_the_ID() ) ?: $post,
			Target::PARAM   => self::queried( $form, $args ) ?: $post,
			default         => Target::id( $post ) ?: $post,
		};
	}

	private static function user( mixed $user ): mixed {
		if ( Target::CURRENT === $user ) {
			return get_current_user_id() ?: $user;
		}

		return Target::id( $user ) ?: $user;
	}

	private static function queried( array $form, array $args ): int {
		$param = self::queryParam( $form, $args );
		$value = '' === $param ? null : wp_unslash( $_GET[ $param ] ?? null );

		return Target::id( $value );
	}

	private static function queryParam( array $form, array $args ): string {
		$form_object = Form::fromArray( $form );

		if ( ! $form_object ) {
			return self::DEFAULT_QUERY_PARAM;
		}

		$param = Hooks::filter( self::QUERY_PARAM_HOOK, $form_object, self::DEFAULT_QUERY_PARAM, $form, $args );

		return is_string( $param ) ? $param : '';
	}
}
