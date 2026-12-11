<?php

namespace Tomorrow\Forms;

use Timber\Loader;
use Timber\Timber;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prints a form's markup from the Twig templates in views/forms, firing the af/ render hooks themes rely on.
 */
final class Renderer {

	const SHORTCODE = 'tomorrow_form';

	const LEGACY_SHORTCODE = 'advanced_form';

	const SCRIPT_HANDLE = 'tomorrow-forms';

	const SCRIPT_PATH = 'assets/forms.js';

	const STYLE_PATH = 'assets/forms.css';

	const HONEYPOT_NAME = 'email_for_non_humans';

	const BOOLEAN_ARGS = [ 'display_title', 'display_description', 'honeypot' ];

	const UNSIGNED_ARGS = [ 'echo' ];

	const SIGNED_FILTER = 'tomorrow/forms/signed_args';

	const REST_NONCE = 'wp_rest';

	const EDITOR_CAPABILITY = 'edit_posts';

	private static array $formInstances = [];

	private static array $formIds = [];

	public static function init(): void {
		add_shortcode( self::SHORTCODE, [ self::class, 'shortcode' ] );
		add_shortcode( self::LEGACY_SHORTCODE, [ self::class, 'shortcode' ] );
		add_action( 'af/form/render', [ self::class, 'output' ], 10, 2 );
		add_filter( 'timber/locations', [ self::class, 'addViewsLocation' ] );
	}

	public static function shortcode( mixed $atts ): string {
		$atts = (array) $atts;

		if ( empty( $atts['form'] ) ) {
			return '';
		}

		return self::render( $atts['form'], array_diff_key( $atts, [ 'form' => true ] ) );
	}

	public static function output( string|int $form, mixed $args = [] ): void {
		echo self::render( $form, (array) $args );
	}

	/**
	 * Add the library's views after the theme's, so a theme's views/forms/*.twig wins. Timber 1 keeps one flat list of locations.
	 */
	public static function addViewsLocation( array $locations ): array {
		if ( ! defined( Loader::class . '::MAIN_NAMESPACE' ) ) {
			$locations[] = Forms::path( 'views/' );

			return $locations;
		}

		$locations[ Loader::MAIN_NAMESPACE ][] = Forms::path( 'views/' );

		return $locations;
	}

	public static function render( string|int $form, array $args = [] ): string {
		$form = FormRepository::find( $form );

		if ( ! $form ) {
			return '';
		}

		self::enqueue();

		$form = Form::fromArray( Hooks::filter( 'af/form/before_render', $form, $form->toArray(), $args ) ) ?? $form;

		Hooks::action( 'af/form/enqueue', $form, $form->toArray(), $args );

		$args = self::args( $form, $args );

		return self::lateStyle() . self::compile( 'forms/form.twig', self::formContext( $form, $args ) );
	}

	/**
	 * Load the form script and stylesheet; af_enqueue() calls this for pages that print a form after the footer scripts are decided.
	 */
	public static function enqueue(): void {
		if ( apply_filters( 'tomorrow/forms/enqueue_script', true ) ) {
			wp_enqueue_script_module( self::SCRIPT_HANDLE, Forms::url( self::SCRIPT_PATH ), [], self::version( self::SCRIPT_PATH ) );
		}

		if ( apply_filters( 'tomorrow/forms/enqueue_style', true ) ) {
			wp_enqueue_style( self::SCRIPT_HANDLE, Forms::url( self::STYLE_PATH ), [], self::version( self::STYLE_PATH ) );
		}
	}

	private static function version( string $path ): string {
		return (string) filemtime( Forms::path( $path ) );
	}

	/**
	 * A form rendered after the head prints the stylesheet with it, rather than leaving it for the footer.
	 */
	private static function lateStyle(): string {
		if ( ! did_action( 'wp_head' ) || ! wp_style_is( self::SCRIPT_HANDLE ) || wp_style_is( self::SCRIPT_HANDLE, 'done' ) ) {
			return '';
		}

		ob_start();
		wp_print_styles( self::SCRIPT_HANDLE );

		return (string) ob_get_clean();
	}

	private static function args( Form $form, array $args ): array {
		$args = wp_parse_args( $args, [
			'ajax'                  => false,
			'display_title'         => false,
			'display_description'   => false,
			'id'                    => $form->key,
			'values'                => [],
			'submit_text'           => __( 'Submit', 'tomorrow-forms' ),
			'redirect'              => null,
			'target'                => acf_get_current_url(),
			'echo'                  => true,
			'exclude_fields'        => [],
			'uploader'              => 'wp',
			'filter_mode'           => false,
			'label_placement'       => 'top',
			'instruction_placement' => 'label',
			'honeypot'              => true,
		] );

		foreach ( self::BOOLEAN_ARGS as $name ) {
			$args[ $name ] = filter_var( $args[ $name ], FILTER_VALIDATE_BOOLEAN );
		}

		$args = (array) Hooks::filter( 'af/form/args', $form, $args, $form->toArray() );

		$args['exclude_fields'] = self::excluded( $args['exclude_fields'] ?? [] );
		$args['values']         = (array) ( $args['values'] ?? [] );

		return $args;
	}

	private static function excluded( mixed $fields ): array {
		if ( is_string( $fields ) ) {
			$fields = explode( ',', $fields );
		}

		return array_values( array_filter( array_map( 'trim', (array) $fields ) ) );
	}

	private static function formContext( Form $form, array $args ): array {
		$legacy      = $form->toArray();
		$hook        = fn( string $name ) => self::capture( fn() => Hooks::action( $name, $form, $legacy, $args ) );
		$id_suffix   = self::nextSuffix( self::$formInstances, $form->key );
		$form_id     = $args['id'] . self::nextSuffix( self::$formIds, (string) $args['id'] );
		$nonce       = is_user_logged_in() ? wp_create_nonce( self::REST_NONCE ) : '';
		$restriction = Restrictions::message( $form, $args );
		$groups      = null === $restriction ? FieldResolver::groups( $form, $args ) : [];
		$fields      = array_merge( ...array_column( $groups, 'fields' ) );
		$closure     = UnsupportedFields::closure( $fields );
		$pages       = Pages::of( $fields );

		$context = [
			'form'         => $legacy,
			'args'         => $args,
			'attributes'   => self::formAttributes( $form, $args, $form_id, $nonce ),
			'before_title' => $hook( 'af/form/before_title' ),
			'title'        => $args['display_title'] ? $form->title : '',
			'description'  => $args['display_description'] ? wp_kses_post( $form->description ) : '',
			'restriction'  => null === $restriction ? esc_html( (string) $closure ) : wp_kses_post( $restriction ),
			'restricted'   => null !== $restriction || null !== $closure,
		];

		if ( ! $context['restricted'] ) {
			$context += self::fieldsContext( $form, $args, $hook, $groups );
			$context += [
				'nonce'    => $nonce,
				'honeypot' => $args['honeypot'] ? self::honeypot( $form_id ) : [],
				'fields'   => self::capture( fn() => self::fieldGroups( $groups, $form, $args, $id_suffix, $pages ) ),
				'pager'    => Pages::buttons( $pages ),
			];
		}

		$context['after'] = $hook( 'af/form/after' );

		return $context;
	}

	/**
	 * Empty for the first use of a name on the page, so themes still find the legacy ids; "-2", "-3" after that.
	 */
	private static function nextSuffix( array &$seen, string $name ): string {
		$seen[ $name ] = ( $seen[ $name ] ?? 0 ) + 1;

		return 1 === $seen[ $name ] ? '' : '-' . $seen[ $name ];
	}

	private static function fieldsContext( Form $form, array $args, callable $hook, array $groups ): array {
		return [
			'before_field_wrapper' => $hook( 'af/form/before_field_wrapper' ),
			'label_placement'      => (string) $args['label_placement'],
			'before_fields'        => $hook( 'af/form/before_fields' ),
			'token'                => SignedArgs::encode( $form->key, self::signedArgs( $form, $args, $groups ) ),
			'origin'               => acf_get_current_url(),
			'hidden_fields'        => $hook( 'af/form/hidden_fields' ),
			'after_fields'         => $hook( 'af/form/after_fields' ),
			'button'               => self::buttonAttributes( $form, $args ),
			'submit_text'          => wp_kses_post( (string) $args['submit_text'] ),
			'after_field_wrapper'  => $hook( 'af/form/after_field_wrapper' ),
		];
	}

	/**
	 * The token is only encoded, not encrypted, so a password passed in `values` must not travel in it.
	 */
	private static function signedArgs( Form $form, array $args, array $groups ): array {
		$args['values'] = array_diff_key( $args['values'], array_flip( FieldResolver::secretNames( $form ) ) );

		$signed = (array) apply_filters( self::SIGNED_FILTER, array_diff_key( $args, array_flip( self::UNSIGNED_ARGS ) ), $form->toArray() );

		$signed[ FieldResolver::SIGNED_KEYS ] = FieldResolver::keys( array_merge( ...array_column( $groups, 'fields' ) ) );

		return $signed;
	}

	private static function formAttributes( Form $form, array $args, string $form_id, string $nonce ): array {
		$attributes = [
			'class'      => 'af-form acf-form',
			'id'         => $form_id,
			'data-key'   => $form->key,
			'method'     => 'post',
			'action'     => rest_url( Forms::REST_NAMESPACE . '/forms/' . $form->key ),
			'enctype'    => 'multipart/form-data',
			'novalidate' => true,
		];

		$attributes['data-error-message'] = __( 'Something went wrong. Please try again.', 'tomorrow-forms' );
		$attributes['data-problems-one']  = __( 'There is 1 problem with this form.', 'tomorrow-forms' );
		$attributes['data-problems-many'] = __( 'There are %d problems with this form.', 'tomorrow-forms' );

		if ( '' !== $nonce ) {
			$attributes['data-nonce'] = $nonce;
		}

		return Attributes::clean( (array) Hooks::filter( 'af/form/attributes', $form, $attributes, $form->toArray(), $args ) );
	}

	private static function buttonAttributes( Form $form, array $args ): array {
		$attributes = [ 'class' => 'acf-button af-submit-button' ];
		$attributes = (array) Hooks::filter( 'af/form/button_attributes', $form, $attributes, $form->toArray(), $args );

		return Attributes::clean( [ 'type' => 'submit' ] + $attributes );
	}

	private static function honeypot( string $form_id ): array {
		return [
			'name'  => self::HONEYPOT_NAME,
			'id'    => 'af_' . self::HONEYPOT_NAME . '_' . $form_id,
			'label' => __( 'Email for non-humans', 'tomorrow-forms' ),
		];
	}

	/**
	 * Prints the groups FieldResolver resolved, the same fields a submission of this form will be held to.
	 */
	private static function fieldGroups( array $groups, Form $form, array $args, string $id_suffix, array $pages ): void {
		$legacy = $form->toArray();
		$paged  = Pages::indexes( $pages );

		foreach ( $groups as $resolved ) {
			do_action( 'af/field_group/before_field_group', $resolved['group'], $legacy, $args );

			foreach ( Rows::mark( $resolved['fields'] ) as $field ) {
				self::field( $field, $form, $args, $id_suffix, $pages, $paged[ $field['key'] ] ?? null );
			}

			do_action( 'af/field_group/after_field_group', $resolved['group'], $legacy, $args );
		}
	}

	private static function field( array $field, Form $form, array $args, string $id_suffix, array $pages, ?int $page ): void {
		if ( ! FieldType::supports( (string) $field['type'] ) ) {
			self::explainSkipped( $field );

			return;
		}

		if ( FieldType::Page->value === $field['type'] ) {
			self::steps( $field, $pages );

			return;
		}

		$legacy  = $form->toArray();
		$context = FieldView::context( $field, self::instructionPlacement( $field, $legacy, $args ), $id_suffix );

		$context['wrapper']    = self::wrapperAttributes( $field, $form, $args, $page );
		$context += self::nested( $field, $form, $args, $id_suffix );
		$context['form']    = $legacy;
		$context['args']    = $args;

		Hooks::fieldAction( 'af/field/before_field', $field, $field, $legacy, $args );

		echo self::compile( 'forms/field.twig', $context );

		Hooks::fieldAction( 'af/field/after_field', $field, $field, $legacy, $args );
	}

	/**
	 * The rendered sub-fields a group or repeater template prints.
	 */
	private static function nested( array $field, Form $form, array $args, string $id_suffix ): array {
		$print = fn ( array $sub_fields ): string => self::subFields( $sub_fields, $form, $args, $id_suffix );

		return match ( FieldType::of( (string) $field['type'] ) ) {
			FieldType::Group    => [ 'sub_fields' => $print( Groups::subFields( $field ) ) ],
			FieldType::Repeater => [
				'repeater'  => Repeaters::view( $field ),
				'rows'      => array_map( $print, Repeaters::rows( $field ) ),
				'blank_row' => $print( Repeaters::blank( $field ) ),
			],
			default             => [],
		};
	}

	private static function subFields( array $sub_fields, Form $form, array $args, string $id_suffix ): string {
		ob_start();

		foreach ( Rows::mark( $sub_fields ) as $sub_field ) {
			self::field( $sub_field, $form, $args, $id_suffix, [], null );
		}

		return (string) ob_get_clean();
	}

	private static function instructionPlacement( array $field, array $legacy, array $args ): string {
		return (string) Hooks::fieldFilter( 'af/field/instruction_placement', $field, $args['instruction_placement'], $field, $legacy, $args );
	}

	private static function wrapperAttributes( array $field, Form $form, array $args, ?int $page ): array {
		$attributes = FieldView::wrapper( $field ) + ( null === $page ? [] : [ 'data-page' => (string) $page ] );
		$attributes = Hooks::filter( 'af/form/field_attributes', $form, $attributes, $field, $form->toArray(), $args );

		return Attributes::clean( (array) $attributes );
	}

	/**
	 * The step buttons go where the first page starts; the other Page fields print nothing.
	 */
	private static function steps( array $field, array $pages ): void {
		if ( $field['key'] !== ( $pages[0]['field']['key'] ?? null ) ) {
			return;
		}

		echo self::compile( 'forms/pages.twig', Pages::steps( $pages ) );
	}

	private static function explainSkipped( array $field ): void {
		if ( ! current_user_can( self::EDITOR_CAPABILITY ) ) {
			return;
		}

		printf(
			'<!-- Form field "%s" was skipped: the "%s" field type is not supported. -->',
			esc_html( str_replace( '--', '', (string) $field['name'] ) ),
			esc_html( str_replace( '--', '', (string) $field['type'] ) )
		);
	}

	private static function capture( callable $print ): string {
		ob_start();
		$print();

		return (string) ob_get_clean();
	}

	private static function compile( string $template, array $context ): string {
		return (string) Timber::compile( $template, $context );
	}
}
