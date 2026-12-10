<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The status and JSON body the submission endpoint answers with.
 */
final readonly class Reply {

	const OK = 200;

	const BAD_REQUEST = 400;

	const FORBIDDEN = 403;

	const NOT_FOUND = 404;

	const INVALID = 422;

	const TYPE_REDIRECT = 'redirect';

	const TYPE_MESSAGE = 'success_message';

	public function __construct(
		public int $status,
		public array $body,
	) {
	}

	public function succeeded(): bool {
		return self::OK === $this->status;
	}

	public function redirectUrl(): string {
		if ( self::TYPE_REDIRECT !== ( $this->body['type'] ?? '' ) ) {
			return '';
		}

		return (string) ( $this->body['redirect_url'] ?? '' );
	}

	/**
	 * Every error message in the body as one flat list, form-level first.
	 */
	public function errorMessages(): array {
		$errors = $this->body['errors'] ?? [];

		return array_values( array_merge( $errors['form'] ?? [], (array) ( $errors['fields'] ?? [] ) ) );
	}
}
