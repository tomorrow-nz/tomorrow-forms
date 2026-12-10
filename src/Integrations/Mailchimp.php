<?php

namespace Tomorrow\Forms\Integrations;

use Tomorrow\Forms\Entries;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\Forms;
use Tomorrow\Forms\Hooks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Subscribes the person who submitted a form to the Mailchimp audience chosen in the form's settings.
 */
final class Mailchimp {

	const AFTER_RESPONSE = 'tomorrow/forms/after_response';

	const SUBMISSION_HOOK = 'af/form/submission';

	const REQUEST_FILTER = 'af/form/mailchimp/request';

	const ALREADY_MEMBER = 'HTTP 400 Member Exists';

	const LIST_FIELD = 'form_mailchimp_list';

	const LOG_META = 'entry_integration_log';

	const LOG_NAME = 'mailchimp';

	const FORM_POST_TYPE = 'af_form';

	const EDITOR_PAGES = [ 'post.php', 'post-new.php' ];

	const NAME_TAGS = [
		'first_name' => 'FNAME',
		'last_name'  => 'LNAME',
	];

	private static array $waiting = [];

	public static function init(): void {
		require_once __DIR__ . '/mailchimp-compat.php';

		add_action( 'acf/include_field_types', [ self::class, 'registerPicker' ] );
		add_filter( 'af/form/settings_fields', [ self::class, 'addFormFields' ] );
		add_filter( 'af/settings_fields', [ self::class, 'addApiKeyField' ] );
		add_filter( 'acf/update_value/key=' . MailchimpFields::API_KEY_FIELD, [ self::class, 'forgetAudiences' ] );
		add_filter( 'acf/load_field/name=' . self::LIST_FIELD, [ MailchimpLegacy::instance(), 'populate_mailchimp_list_choices' ] );

		add_filter( 'af/form/valid_form', [ self::class, 'addDefault' ] );
		add_filter( 'af/form/from_post', [ self::class, 'loadSettings' ], 10, 2 );
		add_action( self::SUBMISSION_HOOK, [ MailchimpLegacy::instance(), 'add_subscriber_to_list' ], 10, 3 );
		add_action( self::AFTER_RESPONSE, [ self::class, 'afterResponse' ] );
		add_filter( 'tomorrow/forms/legacy_classes', [ self::class, 'addLegacyClasses' ] );
	}

	public static function registerPicker(): void {
		acf_register_field_type( MailchimpFieldPicker::class );
	}

	public static function addFormFields( array $group ): array {
		$fields = $group['fields'] ?? [];

		if ( ! in_array( MailchimpFields::TAB_KEY, array_column( $fields, 'key' ), true ) ) {
			$fields[] = MailchimpFields::tab();
		}

		array_splice( $fields, self::endOfTab( $fields ), 0, MailchimpFields::form( MailchimpClient::connected() ) );

		$group['fields'] = $fields;

		return $group;
	}

	public static function addApiKeyField( array $group ): array {
		$group['fields'][] = MailchimpFields::apiKey();

		return $group;
	}

	public static function forgetAudiences( mixed $api_key ): mixed {
		MailchimpClient::forgetLists();

		return $api_key;
	}

	/**
	 * Fill the audience select, only on a form's edit screen so no other request waits on Mailchimp.
	 */
	public static function audienceChoices( array $field ): array {
		if ( ! self::editingForm() ) {
			return $field;
		}

		foreach ( MailchimpClient::lists() ?? [] as $list ) {
			$field['choices'][ $list['id'] ] = $list['name'];
		}

		return $field;
	}

	public static function addDefault( array $form ): array {
		$form['mailchimp'] = false;

		return $form;
	}

	public static function loadSettings( array $form, object $post ): array {
		if ( ! get_field( 'form_mailchimp', $post->ID ) ) {
			return $form;
		}

		$form['mailchimp'] = [
			'list'       => (string) get_field( self::LIST_FIELD, $post->ID ),
			'email'      => MailchimpPick::shape( get_field( 'form_mailchimp_email_field', $post->ID ) ),
			'first_name' => MailchimpPick::shape( get_field( 'form_mailchimp_first_name', $post->ID ) ),
			'last_name'  => MailchimpPick::shape( get_field( 'form_mailchimp_last_name', $post->ID ) ),
		];

		return $form;
	}

	public static function addLegacyClasses( array $classes ): array {
		return array_fill_keys( MailchimpLegacy::CLASSES, MailchimpLegacy::instance() ) + $classes;
	}

	/**
	 * Send only what the af/form/submission callback queued, so a theme that unhooks it for an unticked consent box subscribes nobody.
	 */
	public static function afterResponse(): void {
		$waiting       = self::$waiting;
		self::$waiting = [];

		foreach ( $waiting as $subscription ) {
			self::subscribe( ...$subscription );
		}
	}

	/**
	 * Subscribe once the visitor has their response when called while a submission is being handled, straight away otherwise.
	 */
	public static function subscribeLater( array $form, array $fields, array $args = [] ): void {
		if ( ! Forms::submission() || did_action( self::AFTER_RESPONSE ) ) {
			self::subscribe( $form, $fields, $args );

			return;
		}

		self::$waiting[] = [ $form, $fields, $args ];
	}

	/**
	 * Add the audience member described by `$form['mailchimp']`, whose pickers name fields by key or name; an existing member is never changed.
	 */
	public static function subscribe( array $form, array $fields, array $args = [] ): void {
		$target   = Form::fromArray( $form );
		$settings = $form['mailchimp'] ?? false;

		if ( ! $target || ! is_array( $settings ) || empty( $settings['list'] ) || ! MailchimpClient::connected() ) {
			return;
		}

		$member = self::member( $settings, $fields );

		if ( ! is_email( $member['email_address'] ) ) {
			return;
		}

		$request = MailchimpClient::request( 'POST', $member );
		$request = Hooks::filter( self::REQUEST_FILTER, $target, $request, $form, $args );
		$path    = is_array( $request ) ? self::membersPath( (string) $settings['list'], $request ) : '';

		if ( '' === $path ) {
			return;
		}

		$failure = MailchimpClient::send( $path, $request );

		self::record( $target, (string) $settings['list'], self::ALREADY_MEMBER === $failure ? '' : $failure );
	}

	private static function endOfTab( array $fields ): int {
		$tab = array_search( MailchimpFields::TAB_KEY, array_column( $fields, 'key' ), true );

		foreach ( array_slice( $fields, $tab + 1, null, true ) as $index => $field ) {
			if ( MailchimpFields::TAB_TYPE === ( $field['type'] ?? '' ) ) {
				return $index;
			}
		}

		return count( $fields );
	}

	private static function editingForm(): bool {
		global $pagenow;

		if ( ! is_admin() || wp_doing_ajax() || ! in_array( $pagenow, self::EDITOR_PAGES, true ) ) {
			return false;
		}

		$post_id   = absint( $_GET['post'] ?? 0 );
		$post_type = $post_id ? get_post_type( $post_id ) : sanitize_key( $_GET['post_type'] ?? '' );

		return self::FORM_POST_TYPE === $post_type;
	}

	private static function member( array $settings, array $fields ): array {
		$member = [
			'email_address' => sanitize_email( MailchimpPick::value( $settings['email'] ?? null, $fields ) ),
			'status'        => 'subscribed',
			'merge_fields'  => [],
		];

		foreach ( self::NAME_TAGS as $setting => $tag ) {
			$name = MailchimpPick::value( $settings[ $setting ] ?? null, $fields );

			if ( '' !== $name ) {
				$member['merge_fields'][ $tag ] = $name;
			}
		}

		return $member;
	}

	/**
	 * The create-only endpoint, refused when a theme's filter left the request without a usable address.
	 */
	private static function membersPath( string $list, array $request ): string {
		$body  = json_decode( (string) ( $request['body'] ?? '' ), true );
		$email = is_array( $body ) ? $body['email_address'] ?? '' : '';

		if ( ! is_string( $email ) || ! is_email( $email ) ) {
			return '';
		}

		return sprintf( 'lists/%s/members', rawurlencode( $list ) );
	}

	private static function record( Form $form, string $list, string $failure ): void {
		if ( '' !== $failure ) {
			error_log( sprintf( 'Tomorrow Forms: Mailchimp did not subscribe a submission of form %s to audience %s. %s', $form->key, $list, $failure ) );
		}

		$entry_id = Forms::submission()?->entryId;

		if ( ! $entry_id ) {
			return;
		}

		add_post_meta( $entry_id, self::LOG_META, [
			'integration' => self::LOG_NAME,
			'target'      => $list,
			'sent'        => '' === $failure,
			'error'       => $failure,
			'date'        => gmdate( Entries::DATE_FORMAT ),
		] );
	}
}
