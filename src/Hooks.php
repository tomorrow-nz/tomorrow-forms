<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fires the af/ hooks in the generic, per-post and per-key variants themes already listen on.
 */
final class Hooks {

	public static function action( string $hook, Form $form, mixed ...$args ): void {
		foreach ( self::formNames( $hook, $form ) as $name ) {
			do_action( $name, ...$args );
		}
	}

	public static function filter( string $hook, Form $form, mixed $value, mixed ...$args ): mixed {
		foreach ( self::formNames( $hook, $form ) as $name ) {
			$value = apply_filters( $name, $value, ...$args );
		}

		return $value;
	}

	/**
	 * For the filters Advanced Forms also fired as /post=<id>, which it ran before the /key= one.
	 */
	public static function postFilter( string $hook, Form $form, mixed $value, mixed ...$args ): mixed {
		foreach ( [ $hook, "{$hook}/id={$form->postId}", "{$hook}/post={$form->postId}", "{$hook}/key={$form->key}" ] as $name ) {
			$value = apply_filters( $name, $value, ...$args );
		}

		return $value;
	}

	public static function fieldAction( string $hook, array $field, mixed ...$args ): void {
		foreach ( self::fieldNames( $hook, $field ) as $name ) {
			do_action( $name, ...$args );
		}
	}

	public static function fieldFilter( string $hook, array $field, mixed $value, mixed ...$args ): mixed {
		foreach ( self::fieldNames( $hook, $field ) as $name ) {
			$value = apply_filters( $name, $value, ...$args );
		}

		return $value;
	}

	private static function formNames( string $hook, Form $form ): array {
		return [ $hook, "{$hook}/id={$form->postId}", "{$hook}/key={$form->key}" ];
	}

	private static function fieldNames( string $hook, array $field ): array {
		return [ $hook, "{$hook}/name={$field['name']}", "{$hook}/key={$field['key']}" ];
	}
}
