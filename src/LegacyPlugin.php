<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What AF() returns, for themes that read AF()->submission or AF()->classes.
 */
final class LegacyPlugin {

	const CLASSES_FILTER = 'tomorrow/forms/legacy_classes';

	/**
	 * Integrations add the objects themes reached through AF()->classes, such as `pro_core_mailchimp`.
	 */
	public array $classes {
		get => (array) apply_filters( self::CLASSES_FILTER, [] );
	}

	/**
	 * Read by reference so themes can still write AF()->submission['origin_url'], as they did to the plugin's array.
	 */
	public ?array $submission {
		&get {
			$this->legacy = $this->current();

			return $this->legacy;
		}
	}

	private ?array $legacy = null;

	private ?Submission $source = null;

	private array $read = [];

	private array $written = [];

	private function current(): ?array {
		$submission = Forms::submission();

		$this->written = $submission === $this->source ? $this->changes() + $this->written : [];
		$this->source  = $submission;
		$this->read    = null === $submission ? [] : array_replace( $submission->toArray(), $this->written );

		return null === $submission ? null : $this->read;
	}

	private function changes(): array {
		return array_filter(
			(array) $this->legacy,
			fn ( mixed $value, string|int $key ): bool => ! array_key_exists( $key, $this->read ) || $value !== $this->read[ $key ],
			ARRAY_FILTER_USE_BOTH
		);
	}
}
