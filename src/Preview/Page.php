<?php

namespace Tomorrow\Forms\Preview;

use Tomorrow\Forms\Form;
use Tomorrow\Forms\FormRepository;
use Tomorrow\Forms\Forms;
use Tomorrow\Forms\Renderer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Answers a preview link with the form in the theme's own page chrome, open past its restrictions.
 */
final class Page {

	const TEMPLATE = 'views/preview.php';

	const STYLE_HANDLE = 'tomorrow-forms-preview';

	const STYLE_PATH = 'assets/preview.css';

	private static ?Form $form = null;

	private static string $html = '';

	public static function serve(): void {
		$post_id = self::requested();

		if ( 0 === $post_id ) {
			return;
		}

		$access = Access::check( $post_id, self::nonce() );

		if ( Access::Allowed !== $access ) {
			self::refuse( $access );

			return;
		}

		$form = FormRepository::find( $post_id );

		if ( null === $form ) {
			self::refuse( Access::Missing );

			return;
		}

		self::open( $form );
	}

	/**
	 * Clears the previewed form's schedule, entry limit and login rule before it renders.
	 */
	public static function lift( mixed $legacy ): mixed {
		return is_array( $legacy ) && self::isPreviewed( $legacy ) ? Lifted::legacy( $legacy ) : $legacy;
	}

	/**
	 * Marks the previewed form's token as a preview, and strips the mark from any other render that passed it in.
	 */
	public static function sign( mixed $signed, mixed $legacy ): mixed {
		if ( ! is_array( $signed ) ) {
			return $signed;
		}

		unset( $signed[ Preview::SIGNED_ARG ] );

		if ( ! is_array( $legacy ) || ! self::isPreviewed( $legacy ) ) {
			return $signed;
		}

		$signed[ Preview::SIGNED_ARG ] = self::$form->postId;
		$signed['redirect']            = null;

		return $signed;
	}

	/**
	 * The file that prints the page; a theme can return its own, which prints Page::form() between its header and footer.
	 */
	public static function template(): string {
		$default  = Forms::path( self::TEMPLATE );
		$template = apply_filters( Preview::TEMPLATE_FILTER, $default, self::$form );

		return is_string( $template ) && is_readable( $template ) ? $template : $default;
	}

	/**
	 * The previewed form's markup, rendered before the head so its styles print there.
	 */
	public static function form(): string {
		return self::$html;
	}

	/**
	 * Whether the theme has the header and footer templates get_header() and get_footer() load.
	 */
	public static function hasChrome(): bool {
		return '' !== locate_template( 'header.php' ) && '' !== locate_template( 'footer.php' );
	}

	public static function title(): string {
		return esc_html( sprintf( __( 'Preview: %s', 'tomorrow-forms' ), self::$form?->title ) );
	}

	public static function printBanner(): void {
		if ( null === self::$form ) {
			return;
		}

		$notes = array_map( fn ( string $note ): string => '<span class="tomorrow-form-preview-note">' . esc_html( $note ) . '</span>', Lifted::notes( self::$form ) );

		printf(
			'<div class="tomorrow-form-preview-banner" role="note"><strong>%s</strong>%s</div>',
			esc_html__( 'Preview: submissions are not saved or sent.', 'tomorrow-forms' ),
			implode( '', $notes )
		);
	}

	private static function open( Form $form ): void {
		self::$form = $form;

		self::keepPrivate();

		wp_enqueue_style( self::STYLE_HANDLE, Forms::url( self::STYLE_PATH ), [], (string) filemtime( Forms::path( self::STYLE_PATH ) ) );

		self::$html = Renderer::render( $form->postId );

		add_filter( 'pre_get_document_title', [ self::class, 'title' ] );
		add_action( 'wp_footer', [ self::class, 'printBanner' ] );
		add_filter( 'template_include', [ self::class, 'template' ], Preview::LAST );
	}

	private static function isPreviewed( array $legacy ): bool {
		return null !== self::$form && self::$form->key === ( $legacy['key'] ?? null );
	}

	private static function keepPrivate(): void {
		nocache_headers();

		if ( ! headers_sent() ) {
			header( 'X-Robots-Tag: noindex, nofollow' );
		}

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}

		add_filter( 'wp_robots', 'wp_robots_no_robots' );
	}

	private static function refuse( Access $access ): void {
		if ( Access::LoggedOut === $access ) {
			auth_redirect();

			return;
		}

		wp_die( esc_html( $access->message() ), esc_html__( 'Form preview', 'tomorrow-forms' ), [ 'response' => $access->status() ] );
	}

	private static function requested(): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$post_id = $_GET[ Preview::QUERY_VAR ] ?? '';

		return is_string( $post_id ) && ctype_digit( $post_id ) ? (int) $post_id : 0;
	}

	private static function nonce(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$nonce = $_GET[ Preview::NONCE_PARAM ] ?? '';

		return is_string( $nonce ) ? sanitize_text_field( wp_unslash( $nonce ) ) : '';
	}
}
