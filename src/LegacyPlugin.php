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

	public ?array $submission {
		get => Forms::submission()?->toArray();
	}
}
