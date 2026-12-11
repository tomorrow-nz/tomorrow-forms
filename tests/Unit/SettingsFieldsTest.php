<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Tomorrow\Forms\Admin\SettingsFields;
use Tomorrow\Tests\TestCase;

class SettingsFieldsTest extends TestCase {

	const LEGACY_FIELDS = [
		'field_form_display_tab'               => '',
		'field_form_shortcode_message'         => 'form_shortcode_message',
		'field_form_description'               => 'form_description',
		'field_form_success_message'           => 'form_success_message',
		'field_form_restrictions_tab'          => '',
		'field_form_restrict_entries'          => 'form_restrict_entries',
		'field_form_max_entries'               => 'form_max_entries',
		'field_form_entry_restriction_message' => 'form_entry_restriction_message',
		'field_form_require_login'             => 'form_require_login',
		'field_form_login_restriction_message' => 'form_login_restriction_message',
		'field_form_schedule_form'             => 'form_schedule_form',
		'field_form_schedule_start'            => 'form_schedule_start',
		'field_form_schedule_end'              => 'form_schedule_end',
		'field_form_before_schedule_message'   => 'form_before_schedule_message',
		'field_form_after_schedule_message'    => 'form_after_schedule_message',
		'field_form_entries_tab'               => '',
		'field_form_create_entries'            => 'form_create_entries',
		'field_form_notifications_tab'         => '',
		'field_form_emails'                    => 'form_emails',
	];

	const LEGACY_EMAIL_FIELDS = [
		'field_form_email_name'             => 'name',
		'field_form_email_active'           => 'active',
		'field_form_email_recipient_type'   => 'recipient_type',
		'field_form_email_recipient_field'  => 'recipient_field',
		'field_form_email_recipient_custom' => 'recipient_custom',
		'field_form_email_from'             => 'from',
		'field_form_email_reply_to'         => 'reply_to',
		'field_form_email_subject'          => 'subject',
		'field_form_email_content'          => 'content',
	];

	const LEGACY_TYPES = [
		'field_form_description'       => 'textarea',
		'field_form_success_message'   => 'wysiwyg',
		'field_form_restrict_entries'  => 'true_false',
		'field_form_max_entries'       => 'number',
		'field_form_schedule_start'    => 'date_time_picker',
		'field_form_create_entries'    => 'true_false',
		'field_form_emails'            => 'repeater',
	];

	protected function setUp(): void {
		parent::setUp();
		Functions\stubTranslationFunctions();
	}

	public function test_group_keeps_the_legacy_key_and_location(): void {
		$group = SettingsFields::group();

		$this->assertSame( 'group_form_settings', $group['key'] );
		$this->assertSame( [ [ [ 'param' => 'post_type', 'operator' => '==', 'value' => 'af_form' ] ] ], $group['location'] );
	}

	public function test_every_legacy_field_key_and_name_is_present(): void {
		$this->assertSame( self::LEGACY_FIELDS, array_column( SettingsFields::group()['fields'], 'name', 'key' ) );
	}

	public function test_email_sub_fields_keep_their_legacy_keys_and_names(): void {
		$this->assertSame( self::LEGACY_EMAIL_FIELDS, array_column( $this->field( 'field_form_emails' )['sub_fields'], 'name', 'key' ) );
	}

	public function test_stored_value_formats_are_unchanged(): void {
		foreach ( self::LEGACY_TYPES as $key => $type ) {
			$this->assertSame( $type, $this->field( $key )['type'], $key );
		}

		$this->assertSame( 'Y-m-d H:i:s', $this->field( 'field_form_schedule_start' )['return_format'] );
		$this->assertSame( 'Y-m-d H:i:s', $this->field( 'field_form_schedule_end' )['return_format'] );
	}

	public function test_conditional_logic_points_at_fields_that_exist(): void {
		$group = SettingsFields::group();
		$email = $this->field( 'field_form_emails' )['sub_fields'];
		$keys  = array_merge( array_column( $group['fields'], 'key' ), array_column( $email, 'key' ) );

		foreach ( array_merge( $group['fields'], $email ) as $field ) {
			foreach ( $field['conditional_logic'] ?? [] as $rules ) {
				foreach ( $rules as $rule ) {
					$this->assertContains( $rule['field'], $keys, $field['key'] );
				}
			}
		}
	}

	private function field( string $key ): array {
		$fields = array_column( SettingsFields::group()['fields'], null, 'key' );

		return $fields[ $key ];
	}
}
