<?php

namespace Tomorrow\Forms\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The form settings field group, keeping the Advanced Forms field keys and names so saved settings still load.
 */
final class SettingsFields {

	const GROUP_KEY = 'group_form_settings';

	const POST_TYPE = 'af_form';

	const HALF = [ 'width' => '50' ];

	const SCHEDULE_DISPLAY = 'd/m/Y g:i a';

	const SCHEDULE_STORAGE = 'Y-m-d H:i:s';

	const MESSAGE_ROWS = 4;

	public static function group(): array {
		return [
			'key'                   => self::GROUP_KEY,
			'title'                 => __( 'Form settings', 'tomorrow-forms' ),
			'fields'                => [
				...self::display(),
				...self::restrictions(),
				...self::entries(),
				...self::notifications(),
			],
			'location'              => [
				[
					[
						'param'    => 'post_type',
						'operator' => '==',
						'value'    => self::POST_TYPE,
					],
				],
			],
			'position'              => 'normal',
			'style'                 => 'default',
			'label_placement'       => 'top',
			'instruction_placement' => 'label',
			'active'                => true,
		];
	}

	private static function display(): array {
		return [
			self::tab( 'field_form_display_tab', __( 'Display', 'tomorrow-forms' ) ),
			[
				'key'   => 'field_form_shortcode_message',
				'label' => __( 'Shortcode', 'tomorrow-forms' ),
				'name'  => 'form_shortcode_message',
				'type'  => 'message',
			],
			[
				'key'   => 'field_form_description',
				'label' => __( 'Description', 'tomorrow-forms' ),
				'name'  => 'form_description',
				'type'  => 'textarea',
			],
			[
				'key'          => 'field_form_success_message',
				'label'        => __( 'Success message', 'tomorrow-forms' ),
				'name'         => 'form_success_message',
				'type'         => 'wysiwyg',
				'instructions' => __( 'The message displayed after a successful submission.', 'tomorrow-forms' ),
			],
		];
	}

	private static function restrictions(): array {
		return [
			self::tab( 'field_form_restrictions_tab', __( 'Restrictions', 'tomorrow-forms' ) ),
			self::toggle( 'restrict_entries', __( 'Restrict number of entries', 'tomorrow-forms' ) ),
			[
				'key'               => 'field_form_max_entries',
				'label'             => __( 'Maximum number of entries', 'tomorrow-forms' ),
				'name'              => 'form_max_entries',
				'type'              => 'number',
				'required'          => 1,
				'default_value'     => 0,
				'conditional_logic' => self::when( 'field_form_restrict_entries' ),
				'wrapper'           => self::HALF,
			],
			self::message( 'entry_restriction_message', __( 'Message after entry limit has been reached', 'tomorrow-forms' ), 'field_form_restrict_entries', self::HALF ),
			self::toggle( 'require_login', __( 'Require user to be logged in', 'tomorrow-forms' ) ),
			self::message( 'login_restriction_message', __( 'Message if user is not logged in', 'tomorrow-forms' ), 'field_form_require_login' ),
			self::toggle( 'schedule_form', __( 'Only display form during a specific time', 'tomorrow-forms' ) ),
			self::scheduleTime( 'schedule_start', __( 'Start time', 'tomorrow-forms' ) ),
			self::scheduleTime( 'schedule_end', __( 'End time', 'tomorrow-forms' ) ),
			self::message( 'before_schedule_message', __( 'Message before scheduled time', 'tomorrow-forms' ), 'field_form_schedule_form', self::HALF ),
			self::message( 'after_schedule_message', __( 'Message after scheduled time', 'tomorrow-forms' ), 'field_form_schedule_form', self::HALF ),
		];
	}

	private static function entries(): array {
		return [
			self::tab( 'field_form_entries_tab', __( 'Entries', 'tomorrow-forms' ) ),
			[
				'key'           => 'field_form_create_entries',
				'label'         => __( 'Create entries?', 'tomorrow-forms' ),
				'name'          => 'form_create_entries',
				'type'          => 'true_false',
				'instructions'  => __( 'When entries are enabled, each submission is saved as an entry with all the submitted field data.', 'tomorrow-forms' ),
				'default_value' => 0,
				'ui'            => 1,
			],
		];
	}

	private static function notifications(): array {
		return [
			self::tab( 'field_form_notifications_tab', __( 'Notifications', 'tomorrow-forms' ) ),
			[
				'key'          => 'field_form_emails',
				'label'        => __( 'Emails', 'tomorrow-forms' ),
				'name'         => 'form_emails',
				'type'         => 'repeater',
				'instructions' => __( 'The emails defined here will be sent upon successful submission.', 'tomorrow-forms' ),
				'collapsed'    => 'field_form_email_name',
				'layout'       => 'block',
				'button_label' => __( 'Add new email', 'tomorrow-forms' ),
				'sub_fields'   => self::emailFields(),
			],
		];
	}

	private static function emailFields(): array {
		return [
			[
				'key'         => 'field_form_email_name',
				'label'       => __( 'Name', 'tomorrow-forms' ),
				'name'        => 'name',
				'type'        => 'text',
				'required'    => 1,
				'placeholder' => __( 'Name this email for your reference', 'tomorrow-forms' ),
				'wrapper'     => [ 'width' => '66' ],
			],
			[
				'key'           => 'field_form_email_active',
				'label'         => __( 'Active?', 'tomorrow-forms' ),
				'name'          => 'active',
				'type'          => 'true_false',
				'default_value' => 1,
				'ui'            => 1,
				'wrapper'       => [ 'width' => '33' ],
			],
			[
				'key'     => 'field_form_email_recipient_type',
				'label'   => __( 'Send to', 'tomorrow-forms' ),
				'name'    => 'recipient_type',
				'type'    => 'radio',
				'choices' => [
					'field'  => __( 'Select from field', 'tomorrow-forms' ),
					'custom' => __( 'Custom recipient', 'tomorrow-forms' ),
				],
				'layout'  => 'horizontal',
			],
			[
				'key'               => 'field_form_email_recipient_field',
				'label'             => __( 'Recipient field', 'tomorrow-forms' ),
				'name'              => 'recipient_field',
				'type'              => 'select',
				'choices'           => [],
				'conditional_logic' => self::when( 'field_form_email_recipient_type', 'field' ),
			],
			[
				'key'               => 'field_form_email_recipient_custom',
				'label'             => __( 'Custom recipient', 'tomorrow-forms' ),
				'name'              => 'recipient_custom',
				'type'              => 'text',
				'conditional_logic' => self::when( 'field_form_email_recipient_type', 'custom' ),
			],
			[
				'key'          => 'field_form_email_from',
				'label'        => __( 'From', 'tomorrow-forms' ),
				'name'         => 'from',
				'type'         => 'text',
				'instructions' => __( 'Either an email address or "Name &lt;email address&gt;".', 'tomorrow-forms' ),
				'wrapper'      => self::HALF,
			],
			[
				'key'          => 'field_form_email_reply_to',
				'label'        => __( 'Reply to', 'tomorrow-forms' ),
				'name'         => 'reply_to',
				'type'         => 'text',
				'instructions' => __( 'Where a reply to this email goes, such as the visitor\'s email field. Leave blank to reply to the From address.', 'tomorrow-forms' ),
				'wrapper'      => self::HALF,
			],
			[
				'key'   => 'field_form_email_subject',
				'label' => __( 'Subject', 'tomorrow-forms' ),
				'name'  => 'subject',
				'type'  => 'text',
			],
			[
				'key'   => 'field_form_email_content',
				'label' => __( 'Content', 'tomorrow-forms' ),
				'name'  => 'content',
				'type'  => 'wysiwyg',
			],
		];
	}

	private static function tab( string $key, string $label ): array {
		return [
			'key'       => $key,
			'label'     => $label,
			'name'      => '',
			'type'      => 'tab',
			'placement' => 'left',
		];
	}

	private static function toggle( string $name, string $label ): array {
		return [
			'key'           => "field_form_{$name}",
			'label'         => $label,
			'name'          => "form_{$name}",
			'type'          => 'true_false',
			'default_value' => 0,
			'ui'            => 1,
		];
	}

	private static function message( string $name, string $label, string $toggle_key, array $wrapper = [] ): array {
		return [
			'key'               => "field_form_{$name}",
			'label'             => $label,
			'name'              => "form_{$name}",
			'type'              => 'textarea',
			'rows'              => self::MESSAGE_ROWS,
			'conditional_logic' => self::when( $toggle_key ),
			'wrapper'           => $wrapper,
		];
	}

	private static function scheduleTime( string $name, string $label ): array {
		return [
			'key'               => "field_form_{$name}",
			'label'             => $label,
			'name'              => "form_{$name}",
			'type'              => 'date_time_picker',
			'display_format'    => self::SCHEDULE_DISPLAY,
			'return_format'     => self::SCHEDULE_STORAGE,
			'first_day'         => 1,
			'required'          => 1,
			'conditional_logic' => self::when( 'field_form_schedule_form' ),
			'wrapper'           => self::HALF,
		];
	}

	private static function when( string $field_key, string $value = '1' ): array {
		return [
			[
				[
					'field'    => $field_key,
					'operator' => '==',
					'value'    => $value,
				],
			],
		];
	}
}
