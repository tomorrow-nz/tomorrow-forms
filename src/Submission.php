<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One visitor's submission of a form as it moves through validation, saving and notification.
 */
final class Submission {

	const ARRAY_FILTER = 'tomorrow/forms/submission_array';

	public array $errors = [];

	public array $fieldErrors = [];

	public ?int $entryId = null;

	/**
	 * The attachment IDs stored from this submission's own uploads.
	 */
	public array $uploads = [];

	/**
	 * Where a theme's submission handler redirected to, which replaces the form's own success reply.
	 */
	public string $redirect = '';

	/**
	 * Each field is an ACF field array carrying the formatted `value` and the raw `_input`.
	 */
	public function __construct(
		public readonly Form $form,
		public readonly array $args,
		public array $fields,
		public readonly string $originUrl = '',
	) {
	}

	public function field( string $key_or_name ): ?array {
		foreach ( $this->fields as $field ) {
			if ( $field['key'] === $key_or_name || $field['name'] === $key_or_name ) {
				return $field;
			}
		}

		return null;
	}

	public function value( string $key_or_name ): mixed {
		return $this->field( $key_or_name )['value'] ?? null;
	}

	public function addError( string $message ): void {
		$this->errors[] = $message;
	}

	public function addFieldError( string $field_key, string $message ): void {
		$this->fieldErrors[ $field_key ] = $message;
	}

	public function failed(): bool {
		return $this->errors || $this->fieldErrors;
	}

	/**
	 * The array shape Advanced Forms kept in AF()->submission; the filter lets editing add its `post` and `user`.
	 */
	public function toArray(): array {
		$legacy = [
			'form'       => $this->form->toArray(),
			'args'       => $this->args,
			'fields'     => $this->fields,
			'errors'     => $this->errors,
			'origin_url' => $this->originUrl,
			'entry'      => $this->entryId,
		];

		return (array) apply_filters( self::ARRAY_FILTER, $legacy, $this );
	}
}
