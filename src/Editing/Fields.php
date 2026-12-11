<?php

namespace Tomorrow\Forms\Editing;

use Tomorrow\Forms\FieldType;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The "Editing" tab and author-only restriction of the form settings, keeping the Advanced Forms Pro keys and names.
 */
final class Fields {

	const TAB = 'field_form_editing_tab';

	const RESTRICTIONS_TAB = 'field_form_restrictions_tab';

	const TAB_TYPE = 'tab';

	const POSTS_ENABLED = 'field_form_editing_posts_enabled';

	const USERS_ENABLED = 'field_form_editing_users_enabled';

	const OWN_POSTS = 'field_form_restriction_edit_own_posts';

	const PICKER_TYPE = 'field_picker';

	const HALF = [ 'width' => '50' ];

	const MESSAGE_ROWS = 4;

	public static function add( mixed $group ): mixed {
		if ( ! is_array( $group ) ) {
			return $group;
		}

		$fields = is_array( $group['fields'] ?? null ) ? array_values( $group['fields'] ) : [];

		array_splice( $fields, self::endOfRestrictions( $fields ), 0, self::restrictions() );

		$group['fields'] = [ ...$fields, self::tab(), ...self::posts(), self::divider(), ...self::users() ];

		return $group;
	}

	/**
	 * Where the Restrictions tab's fields end: before the next tab, or the end of the group.
	 */
	private static function endOfRestrictions( array $fields ): int {
		$in_tab = false;

		foreach ( $fields as $index => $field ) {
			if ( $in_tab && self::TAB_TYPE === ( $field['type'] ?? '' ) ) {
				return $index;
			}

			$in_tab = $in_tab || self::RESTRICTIONS_TAB === ( $field['key'] ?? '' );
		}

		return count( $fields );
	}

	private static function restrictions(): array {
		return [
			[
				'key'           => self::OWN_POSTS,
				'label'         => __( 'Only allow users to edit their own posts', 'tomorrow-forms' ),
				'name'          => 'form_restriction_edit_own_posts',
				'type'          => 'true_false',
				'default_value' => 0,
				'ui'            => 1,
			],
			[
				'key'               => 'field_form_restriction_edit_own_posts_message',
				'label'             => __( 'Message if user is not author of post', 'tomorrow-forms' ),
				'name'              => 'form_restriction_edit_own_posts_message',
				'type'              => 'textarea',
				'rows'              => self::MESSAGE_ROWS,
				'conditional_logic' => self::when( self::OWN_POSTS ),
			],
		];
	}

	private static function tab(): array {
		return [
			'key'       => self::TAB,
			'label'     => __( 'Editing', 'tomorrow-forms' ),
			'name'      => '',
			'type'      => self::TAB_TYPE,
			'placement' => 'left',
		];
	}

	private static function posts(): array {
		$enabled = self::when( self::POSTS_ENABLED );

		return [
			[
				'key'          => self::POSTS_ENABLED,
				'label'        => __( 'Enable post editing?', 'tomorrow-forms' ),
				'name'         => 'form_editing_posts_enabled',
				'type'         => 'true_false',
				'ui'           => 1,
				'instructions' => __( 'A submission creates a post, or updates the post given in the form\'s "post" argument when the visitor is allowed to edit it.', 'tomorrow-forms' ),
			],
			[
				'key'               => 'field_form_editing_post_type',
				'label'             => __( 'Post type', 'tomorrow-forms' ),
				'name'              => 'form_editing_post_type',
				'type'              => 'select',
				'instructions'      => __( 'The type of new posts, and the only type this form may update.', 'tomorrow-forms' ),
				'required'          => 1,
				'choices'           => [],
				'conditional_logic' => $enabled,
				'wrapper'           => self::HALF,
			],
			[
				'key'               => 'field_form_editing_post_status',
				'label'             => __( 'Post status', 'tomorrow-forms' ),
				'name'              => 'form_editing_post_status',
				'type'              => 'select',
				'instructions'      => __( 'Only used for new posts.', 'tomorrow-forms' ),
				'required'          => 1,
				'choices'           => [],
				'default_value'     => Config::DEFAULT_STATUS,
				'conditional_logic' => $enabled,
				'wrapper'           => self::HALF,
			],
			self::picker( 'post_title', __( 'Post title', 'tomorrow-forms' ), $enabled ),
			self::picker( 'post_content', __( 'Post content', 'tomorrow-forms' ), $enabled ),
			...self::mapping( 'posts', self::POSTS_ENABLED, __( 'Check this if you want all form fields to automatically be saved to your post.', 'tomorrow-forms' ) ),
		];
	}

	/**
	 * The legacy "divider" field type is gone; a blank message keeps its key and place.
	 */
	private static function divider(): array {
		return [
			'key'   => 'field_form_editing_divider',
			'label' => '',
			'name'  => 'Editing divider',
			'type'  => 'message',
		];
	}

	private static function users(): array {
		$enabled       = self::when( self::USERS_ENABLED );
		$only_new      = [ 'instructions' => __( 'Only used for new users.', 'tomorrow-forms' ) ];
		$same_as_email = [
			'choices'       => [ UserWriter::SAME_AS_EMAIL => __( 'Same as email', 'tomorrow-forms' ) ],
			'default_value' => [ 'field' => UserWriter::SAME_AS_EMAIL ],
		];
		$generate      = [
			'choices'       => [ UserWriter::GENERATE => __( 'Auto-generate', 'tomorrow-forms' ) ],
			'default_value' => [ 'field' => UserWriter::GENERATE ],
			'allow_null'    => 0,
			'allow_custom'  => 0,
			'field_type'    => FieldType::Password->value,
		];

		return [
			[
				'key'          => self::USERS_ENABLED,
				'label'        => __( 'Enable user editing?', 'tomorrow-forms' ),
				'name'         => 'form_editing_users_enabled',
				'type'         => 'true_false',
				'ui'           => 1,
				'instructions' => __( 'A submission creates a user, or updates the user given in the form\'s "user" argument when the visitor is allowed to edit them.', 'tomorrow-forms' ),
			],
			[
				'key'               => 'field_form_editing_user_role',
				'label'             => __( 'User role', 'tomorrow-forms' ),
				'name'              => 'form_editing_user_role',
				'type'              => 'select',
				'instructions'      => __( 'Only used for new users. Visitors can only register as a subscriber; any other role is refused unless the person submitting may create users and assign that role.', 'tomorrow-forms' ),
				'required'          => 1,
				'choices'           => [],
				'default_value'     => 'subscriber',
				'conditional_logic' => $enabled,
			],
			self::picker( 'user_email', __( 'Email', 'tomorrow-forms' ), $enabled, [ 'required' => 1, 'instructions' => __( 'Must be a valid email address.', 'tomorrow-forms' ) ] ),
			self::picker( 'user_username', __( 'Username', 'tomorrow-forms' ), $enabled, [ 'required' => 1 ] + $only_new + $same_as_email ),
			self::picker( 'user_first_name', __( 'First name', 'tomorrow-forms' ), $enabled ),
			self::picker( 'user_last_name', __( 'Last name', 'tomorrow-forms' ), $enabled ),
			self::picker( 'user_password', __( 'Password', 'tomorrow-forms' ), $enabled, $generate + [ 'instructions' => __( 'Only used for new users. Only password fields can be picked.', 'tomorrow-forms' ) ] ),
			[
				'key'               => 'field_form_editing_user_send_notification',
				'label'             => __( 'Send notification', 'tomorrow-forms' ),
				'name'              => 'form_editing_user_send_notification',
				'type'              => 'true_false',
				'instructions'      => __( 'Send new users an email about their account.', 'tomorrow-forms' ),
				'ui'                => 1,
				'conditional_logic' => $enabled,
				'wrapper'           => self::HALF,
			],
			...self::mapping( 'users', self::USERS_ENABLED, __( 'Check this if you want all form fields to automatically be saved to your user.', 'tomorrow-forms' ) ),
		];
	}

	private static function picker( string $name, string $label, array $conditions, array $overrides = [] ): array {
		return $overrides + [
			'key'               => "field_form_editing_{$name}",
			'label'             => $label,
			'name'              => "form_editing_{$name}",
			'type'              => self::PICKER_TYPE,
			'allow_null'        => 1,
			'allow_custom'      => 1,
			'placeholder'       => __( 'None', 'tomorrow-forms' ),
			'conditional_logic' => $conditions,
			'wrapper'           => self::HALF,
		];
	}

	private static function mapping( string $type, string $enabled_key, string $instructions ): array {
		$map_all = "field_form_editing_{$type}_map_all_fields";

		return [
			[
				'key'               => $map_all,
				'label'             => __( 'Map all fields', 'tomorrow-forms' ),
				'name'              => "form_editing_{$type}_map_all_fields",
				'type'              => 'true_false',
				'instructions'      => $instructions,
				'ui'                => 1,
				'default_value'     => 1,
				'conditional_logic' => self::when( $enabled_key ),
			],
			[
				'key'               => "field_form_editing_{$type}_custom_fields",
				'label'             => __( 'Custom fields to map', 'tomorrow-forms' ),
				'name'              => "form_editing_{$type}_custom_fields",
				'type'              => 'checkbox',
				'instructions'      => __( 'If new fields are added this setting has to be updated manually. Unchecking a field will not hide it from the form.', 'tomorrow-forms' ),
				'choices'           => [],
				'layout'            => 'vertical',
				'toggle'            => 1,
				'conditional_logic' => [ [ ...self::when( $enabled_key )[0], ...self::when( $map_all, '0' )[0] ] ],
			],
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
