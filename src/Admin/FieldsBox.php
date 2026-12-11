<?php

namespace Tomorrow\Forms\Admin;

use Tomorrow\Forms\FormRepository;
use Tomorrow\Forms\PostTypes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Fields box on a form's edit screen: the field groups assigned to the form and the fields in each.
 */
final class FieldsBox {

	const ID = 'af_form_fields';

	const NEW_GROUP_PATH = 'post-new.php?post_type=acf-field-group';

	public static function init(): void {
		add_action( 'add_meta_boxes_' . PostTypes::FORM, [ self::class, 'add' ] );
	}

	public static function add(): void {
		add_meta_box( self::ID, __( 'Fields', 'tomorrow-forms' ), [ self::class, 'render' ], PostTypes::FORM, 'normal', 'default' );
	}

	public static function render(): void {
		$form_key = FormSettings::currentKey();
		$groups   = '' === $form_key ? [] : FormRepository::fieldGroups( $form_key );

		printf( '<p>%s</p>', esc_html__( 'Add fields by setting the location of a field group to this form.', 'tomorrow-forms' ) );
		printf(
			'<table class="widefat af-field-group-table"><thead><tr><th scope="col">%s</th><th scope="col">%s</th><th scope="col">%s</th></tr></thead><tbody>',
			esc_html__( 'Label', 'tomorrow-forms' ),
			esc_html__( 'Name', 'tomorrow-forms' ),
			esc_html__( 'Type', 'tomorrow-forms' )
		);

		array_map( self::renderGroup( ... ), $groups );

		if ( ! $groups ) {
			printf( '<tr><td colspan="3">%s</td></tr>', esc_html__( 'No field groups are connected to this form.', 'tomorrow-forms' ) );
		}

		printf(
			'</tbody></table><p><a href="%s" class="button">%s</a></p>',
			esc_url( admin_url( self::NEW_GROUP_PATH ) ),
			esc_html__( 'Create field group', 'tomorrow-forms' )
		);
	}

	private static function renderGroup( array $group ): void {
		printf( '<tr class="af-field-group-heading"><th scope="colgroup" colspan="3">%s</th></tr>', self::groupTitle( $group ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		foreach ( (array) acf_get_fields( $group ) as $field ) {
			$name = (string) ( $field['name'] ?? '' );

			printf(
				'<tr><td>%s</td><td>%s</td><td>%s</td></tr>',
				esc_html( wp_strip_all_tags( (string) ( $field['label'] ?? '' ) ) ),
				'' === $name ? '' : '<code>' . esc_html( $name ) . '</code>',
				esc_html( acf_get_field_type_label( (string) ( $field['type'] ?? '' ) ) )
			);
		}
	}

	/**
	 * A group saved in the database links to its editor; one registered in code or loaded from JSON has no screen to open.
	 */
	private static function groupTitle( array $group ): string {
		$title = esc_html( (string) ( $group['title'] ?? '' ) );
		$link  = empty( $group['ID'] ) ? '' : (string) get_edit_post_link( (int) $group['ID'] );

		return '' === $link ? $title : sprintf( '<a href="%s">%s</a>', esc_url( $link ), $title );
	}
}
