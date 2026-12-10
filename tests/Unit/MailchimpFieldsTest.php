<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Tomorrow\Forms\Integrations\Mailchimp;
use Tomorrow\Forms\Integrations\MailchimpFields;
use Tomorrow\Forms\Integrations\MailchimpPick;
use Tomorrow\Tests\TestCase;

class MailchimpFieldsTest extends TestCase {

	const CONNECTED = [
		'field_form_mailchimp'             => 'form_mailchimp',
		'field_form_mailchimp_list'        => 'form_mailchimp_list',
		'field_form_mailchimp_email_field' => 'form_mailchimp_email_field',
		'field_form_mailchimp_first_name'  => 'form_mailchimp_first_name',
		'field_form_mailchimp_last_name'   => 'form_mailchimp_last_name',
	];

	const DISCONNECTED = [
		'field_form_mailchimp'             => 'form_mailchimp',
		'field_form_mailchimp_missing_key' => 'form_mailchimp_missing_key',
	];

	protected function setUp(): void {
		parent::setUp();
		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		Functions\when( 'admin_url' )->returnArg();
	}

	public function test_form_fields_keep_the_legacy_keys_and_names(): void {
		$fields = MailchimpFields::form( true );

		$this->assertSame( self::CONNECTED, array_column( $fields, 'name', 'key' ) );
		$this->assertSame(
			[ 'true_false', 'select', MailchimpPick::TYPE, MailchimpPick::TYPE, MailchimpPick::TYPE ],
			array_column( $fields, 'type' )
		);
	}

	public function test_without_an_api_key_the_form_shows_a_prompt_instead_of_the_mapping(): void {
		$fields = MailchimpFields::form( false );

		$this->assertSame( self::DISCONNECTED, array_column( $fields, 'name', 'key' ) );
		$this->assertStringContainsString( 'page=acf-options-settings', $fields[1]['message'] );
	}

	public function test_mapping_only_shows_while_mailchimp_is_enabled(): void {
		foreach ( array_slice( MailchimpFields::form( true ), 1 ) as $field ) {
			$this->assertSame(
				[ 'field' => 'field_form_mailchimp', 'operator' => '==', 'value' => '1' ],
				$field['conditional_logic'][0][0]
			);
		}
	}

	public function test_api_key_keeps_the_legacy_key_and_name_and_is_masked(): void {
		$field = MailchimpFields::apiKey();

		$this->assertSame( 'field_af_mailchimp_api_key', $field['key'] );
		$this->assertSame( 'af_mailchimp_api_key', $field['name'] );
		$this->assertSame( 'password', $field['type'] );
	}

	public function test_integrations_tab_keeps_the_legacy_key(): void {
		$this->assertSame( 'field_form_integrations_tab', MailchimpFields::tab()['key'] );
		$this->assertSame( 'tab', MailchimpFields::tab()['type'] );
	}

	public function test_fields_join_the_integrations_tab_which_is_added_once(): void {
		Functions\when( 'get_field' )->justReturn( '' );

		$alone  = Mailchimp::addFormFields( [ 'fields' => [ [ 'key' => 'field_form_display_tab' ] ] ] );
		$shared = Mailchimp::addFormFields( [ 'fields' => [ MailchimpFields::tab(), [ 'key' => 'field_form_integrations_recaptcha' ], [ 'key' => 'field_form_editing_tab', 'type' => 'tab' ] ] ] );

		$this->assertSame(
			[ 'field_form_display_tab', 'field_form_integrations_tab', 'field_form_mailchimp', 'field_form_mailchimp_missing_key' ],
			array_column( $alone['fields'], 'key' )
		);
		$this->assertSame(
			[ 'field_form_integrations_tab', 'field_form_integrations_recaptcha', 'field_form_mailchimp', 'field_form_mailchimp_missing_key', 'field_form_editing_tab' ],
			array_column( $shared['fields'], 'key' )
		);
	}

	public function test_api_key_field_joins_the_settings_page(): void {
		$group = Mailchimp::addApiKeyField( [ 'fields' => [ [ 'key' => 'field_af_other' ] ] ] );

		$this->assertSame( [ 'field_af_other', 'field_af_mailchimp_api_key' ], array_column( $group['fields'], 'key' ) );
	}
}
