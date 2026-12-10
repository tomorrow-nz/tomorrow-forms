<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A form definition, loaded from an af_form post or registered in code.
 */
final readonly class Form {

	const NO_RESTRICTIONS = [
		'entries'  => false,
		'user'     => false,
		'schedule' => false,
	];

	const CORE_KEYS = [ 'key', 'post_id', 'title', 'display', 'create_entries', 'emails', 'restrictions' ];

	public function __construct(
		public string $key,
		public int $postId = 0,
		public string $title = '',
		public string $description = '',
		public string $successMessage = '',
		public bool $createEntries = false,
		public array $emails = [],
		public array $restrictions = self::NO_RESTRICTIONS,
		public array $extra = [],
	) {
	}

	/**
	 * Build a form from the array shape the af/ hooks and af_register_form() use.
	 */
	public static function fromArray( array $form ): ?self {
		if ( empty( $form['key'] ) || ! is_string( $form['key'] ) ) {
			return null;
		}

		return new self(
			key: $form['key'],
			postId: (int) ( $form['post_id'] ?? 0 ),
			title: (string) ( $form['title'] ?? '' ),
			description: (string) ( $form['display']['description'] ?? '' ),
			successMessage: (string) ( $form['display']['success_message'] ?? '' ),
			createEntries: ! empty( $form['create_entries'] ),
			emails: is_array( $form['emails'] ?? null ) ? $form['emails'] : [],
			restrictions: array_merge( self::NO_RESTRICTIONS, is_array( $form['restrictions'] ?? null ) ? $form['restrictions'] : [] ),
			extra: array_diff_key( $form, array_flip( self::CORE_KEYS ) ),
		);
	}

	/**
	 * The array shape passed to af/ hooks, matching what Advanced Forms handed to themes.
	 */
	public function toArray(): array {
		return $this->extra + [
			'key'            => $this->key,
			'post_id'        => $this->postId ?: false,
			'title'          => $this->title,
			'display'        => [
				'description'     => $this->description,
				'success_message' => $this->successMessage,
			],
			'create_entries' => $this->createEntries,
			'emails'         => $this->emails ?: false,
			'restrictions'   => $this->restrictions,
		];
	}
}
