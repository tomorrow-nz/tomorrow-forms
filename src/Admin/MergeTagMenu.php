<?php

namespace Tomorrow\Forms\Admin;

use Tomorrow\Forms\FieldScope;
use Tomorrow\Forms\FieldType;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\FormRepository;
use Tomorrow\Forms\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The "Insert field" menu on the form settings that resolve merge tags, listing the tags the form offers.
 */
final class MergeTagMenu {

	const FIELDS = [
		'field_form_success_message'        => FieldScope::All,
		'field_form_email_content'          => FieldScope::All,
		'field_form_email_recipient_custom' => FieldScope::Stringable,
		'field_form_email_from'             => FieldScope::Stringable,
		'field_form_email_reply_to'         => FieldScope::Stringable,
		'field_form_email_subject'          => FieldScope::Stringable,
	];

	const SCOPE_SETTING = 'merge_tags';

	const BEFORE_INPUT = 5;

	const HANDLE = 'tomorrow-forms-admin';

	const NO_VALUE_TYPES = [ FieldType::Page->value, FieldType::Message->value ];

	const PARENT_TYPES = [ 'group', 'clone' ];

	private static array $options = [];

	public static function init(): void {
		add_action( 'acf/render_field', [ self::class, 'render' ], self::BEFORE_INPUT );
		add_action( 'acf/input/admin_enqueue_scripts', [ self::class, 'enqueue' ] );
	}

	/**
	 * Print the menu ahead of a setting's input; a field can also ask for one with a `merge_tags` scope of its own.
	 */
	public static function render( array $field ): void {
		$scope = self::FIELDS[ $field['key'] ?? '' ] ?? $field[ self::SCOPE_SETTING ] ?? null;

		if ( $scope instanceof FieldScope ) {
			echo self::markup( $scope ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/**
	 * The menu for the form being edited, or nothing when it has no tags to offer.
	 */
	public static function markup( FieldScope $scope ): string {
		$form_key = FormSettings::currentKey();
		$options  = '' === $form_key ? [] : self::formOptions( $form_key, $scope );

		if ( ! $options ) {
			return '';
		}

		return sprintf(
			'<div class="af-merge-tags"><button type="button" class="button button-small af-merge-tags-toggle" aria-haspopup="true" aria-expanded="false">%s</button><div class="af-merge-tags-menu" role="menu" hidden>%s</div></div>',
			esc_html__( 'Insert field', 'tomorrow-forms' ),
			implode( '', array_map( self::item( ... ), $options ) )
		);
	}

	public static function enqueue(): void {
		if ( '' === FormSettings::currentKey() ) {
			return;
		}

		wp_enqueue_style( self::HANDLE, Forms::url( 'assets/admin.css' ), [], (string) filemtime( Forms::path( 'assets/admin.css' ) ) );
		wp_enqueue_script_module( self::HANDLE, Forms::url( 'assets/admin.js' ), [], (string) filemtime( Forms::path( 'assets/admin.js' ) ) );
	}

	/**
	 * The menu's options for a set of form fields: custom tags first, then {all_fields} where a table fits, then each field.
	 */
	public static function options( array $custom_tags, array $fields, FieldScope $scope ): array {
		$options = array_map(
			fn ( array $tag ): array => self::option( '{' . ( $tag['value'] ?? '' ) . '}', (string) ( $tag['label'] ?? $tag['value'] ?? '' ) ),
			$custom_tags
		);

		if ( FieldScope::All === $scope ) {
			$options[] = self::option( '{all_fields}', __( 'All fields', 'tomorrow-forms' ) );
		}

		foreach ( $fields as $field ) {
			array_push( $options, ...self::fieldOptions( $field ) );
		}

		return $options;
	}

	private static function formOptions( string $form_key, FieldScope $scope ): array {
		return self::$options[ $form_key ][ $scope->name ] ??= self::buildOptions( $form_key, $scope );
	}

	private static function buildOptions( string $form_key, FieldScope $scope ): array {
		$form = FormRepository::find( $form_key );

		return $form ? self::options( self::customTags( $form ), FormRepository::fields( $form, $scope ), $scope ) : [];
	}

	/**
	 * A group's sub-fields follow it as {field:group[sub]}.
	 */
	private static function fieldOptions( array $field, array $ancestors = [] ): array {
		$type = (string) ( $field['type'] ?? '' );
		$name = (string) ( $field['name'] ?? '' );

		if ( '' === $name || in_array( $type, self::NO_VALUE_TYPES, true ) ) {
			return [];
		}

		$path    = [ ...$ancestors, $name ];
		$tag     = 1 === count( $path ) ? "{field:{$name}}" : sprintf( '{field:%s[%s]}', $path[0], implode( '][', array_slice( $path, 1 ) ) );
		$options = [ self::option( $tag, (string) ( $field['label'] ?? $name ), $type, count( $ancestors ) ) ];

		if ( ! in_array( $type, self::PARENT_TYPES, true ) ) {
			return $options;
		}

		foreach ( (array) ( $field['sub_fields'] ?? [] ) as $sub_field ) {
			array_push( $options, ...self::fieldOptions( $sub_field, $path ) );
		}

		return $options;
	}

	private static function option( string $tag, string $label, string $type = '', int $depth = 0 ): array {
		return [
			'tag'   => $tag,
			'label' => $label,
			'type'  => $type,
			'depth' => $depth,
		];
	}

	private static function item( array $option ): string {
		return sprintf(
			'<button type="button" role="menuitem" class="af-merge-tags-item" data-tag="%s" data-depth="%d"><span>%s</span><span class="af-merge-tags-type">%s</span></button>',
			esc_attr( $option['tag'] ),
			$option['depth'],
			esc_html( wp_strip_all_tags( $option['label'] ) ),
			esc_html( str_replace( '_', ' ', $option['type'] ) )
		);
	}

	private static function customTags( Form $form ): array {
		$tags = apply_filters( 'af/merge_tags/custom', [], $form->toArray() );

		return is_array( $tags ) ? array_filter( $tags, 'is_array' ) : [];
	}
}
