<?php

namespace Tomorrow\Forms\Editing;

use Tomorrow\Forms\Forms;
use Tomorrow\Forms\Submission;
use WeakMap;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Remembers which post and user a submission created or updated, for merge tags and theme code.
 */
final class Results {

	const POST = 'post';

	const USER = 'user';

	const POST_ID_TAG = 'post_id';

	const POST_URL_TAG = 'post_url';

	private static ?WeakMap $saved = null;

	public static function record( Submission $submission, string $type, int $id ): void {
		self::$saved ??= new WeakMap();

		self::$saved[ $submission ] = [ $type => $id ] + self::of( $submission );
	}

	public static function forget( Submission $submission, string $type ): void {
		self::$saved ??= new WeakMap();

		self::$saved[ $submission ] = array_diff_key( self::of( $submission ), [ $type => true ] );
	}

	/**
	 * The post saved by a submission, by default the one being processed in this request.
	 */
	public static function postId( ?Submission $submission = null ): ?int {
		return self::of( $submission )[ self::POST ] ?? null;
	}

	public static function userId( ?Submission $submission = null ): ?int {
		return self::of( $submission )[ self::USER ] ?? null;
	}

	/**
	 * Add the saved IDs to the legacy submission array, where themes read AF()->submission['post'].
	 */
	public static function expose( mixed $legacy, mixed $submission = null ): mixed {
		if ( ! is_array( $legacy ) ) {
			return $legacy;
		}

		return $legacy + self::of( $submission instanceof Submission ? $submission : null );
	}

	public static function tags( mixed $tags, mixed $form ): mixed {
		if ( ! is_array( $tags ) || ! is_array( $form ) || ! Config::post( $form ) ) {
			return $tags;
		}

		$tags[] = [
			'value' => self::POST_ID_TAG,
			'label' => __( 'Post ID', 'tomorrow-forms' ),
		];

		$tags[] = [
			'value' => self::POST_URL_TAG,
			'label' => __( 'Post URL', 'tomorrow-forms' ),
		];

		return $tags;
	}

	public static function resolveTag( mixed $output, mixed $tag ): mixed {
		$post_id = self::postId();

		if ( ! $post_id ) {
			return $output;
		}

		return match ( $tag ) {
			self::POST_ID_TAG  => (string) $post_id,
			self::POST_URL_TAG => esc_url( (string) get_permalink( $post_id ) ),
			default            => $output,
		};
	}

	private static function of( ?Submission $submission ): array {
		$submission ??= Forms::submission();

		if ( ! $submission || ! self::$saved ) {
			return [];
		}

		return self::$saved[ $submission ] ?? [];
	}
}
