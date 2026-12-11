<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Front-end forms built from ACF field groups, replacing the Advanced Forms plugin.
 */
final class Forms {

	const REST_NAMESPACE = 'tomorrow/v1';

	const PLUGIN_FILE = 'tomorrow-forms.php';

	const COMPONENTS = [
		PostTypes::class,
		Acf\LocationRule::class,
		Acf\HideFromAdmin::class,
		Acf\RequiredMessage::class,
		Acf\FieldTypes::class,
		Restrictions::class,
		Renderer::class,
		Preview\Preview::class,
		SubmissionController::class,
		PageController::class,
		CalculationController::class,
		Calculated::class,
		Entries::class,
		MergeTags::class,
		Emails::class,
		EmailRules::class,
		Stats\Stats::class,
		Admin\FormSettings::class,
		Admin\FormsList::class,
		Admin\EntriesList::class,
		Admin\NotificationsBox::class,
		Admin\ResendRequest::class,
		Admin\SettingsPage::class,
		ValidationNotice::class,
		FillTime::class,
		Drafts::class,
		Integrations\Mailchimp::class,
		Integrations\Recaptcha::class,
		Integrations\Turnstile::class,
		Integrations\Webhooks::class,
		Editing\Editing::class,
		Retention\Retention::class,
	];

	private static ?Submission $submission = null;

	/**
	 * Boot the forms, unless the Advanced Forms plugin is still active or ACF is missing.
	 */
	public static function init(): void {
		if ( class_exists( 'AF' ) || ! class_exists( 'ACF' ) ) {
			return;
		}

		require_once __DIR__ . '/functions.php';
		require_once __DIR__ . '/compat.php';

		foreach ( self::COMPONENTS as $component ) {
			$component::init();
		}

		add_action( 'acf/init', [ self::class, 'registerForms' ], 1 );
	}

	public static function registerForms(): void {
		do_action( 'af/register_forms' );
	}

	/**
	 * The submission being processed in this request, if any.
	 */
	public static function submission(): ?Submission {
		return self::$submission;
	}

	public static function begin( Submission $submission ): void {
		self::$submission = $submission;
	}

	public static function path( string $relative = '' ): string {
		return dirname( __DIR__ ) . '/' . ltrim( $relative, '/' );
	}

	public static function url( string $relative = '' ): string {
		return plugins_url( $relative, self::path( self::PLUGIN_FILE ) );
	}
}
