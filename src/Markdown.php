<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns the plugin's own README and changelog into HTML for WordPress's "View details" window.
 */
final class Markdown {

	const FENCE = '```';

	/**
	 * Headings, lists, paragraphs, code and two-column tables; everything is escaped before any tag is added.
	 */
	public static function toHtml( string $markdown ): string {
		$html  = [];
		$block = [];
		$code  = null;

		foreach ( explode( "\n", str_replace( "\r", '', $markdown ) ) as $line ) {
			if ( str_starts_with( trim( $line ), self::FENCE ) ) {
				$html[] = null === $code ? self::close( $block ) : '<pre><code>' . esc_html( implode( "\n", $code ) ) . '</code></pre>';
				$block  = [];
				$code   = null === $code ? [] : null;

				continue;
			}

			if ( null !== $code ) {
				$code[] = $line;

				continue;
			}

			if ( '' === trim( $line ) || self::startsBlock( $line, $block ) ) {
				$html[] = self::close( $block );
				$block  = [];
			}

			if ( '' !== trim( $line ) ) {
				$block[] = trim( $line );
			}
		}

		$html[] = self::close( $block );

		return implode( "\n", array_filter( $html ) );
	}

	/**
	 * The lines from one second-level heading up to the next, without the heading itself.
	 */
	public static function section( string $markdown, string $heading ): string {
		$pattern = '/^## ' . preg_quote( $heading, '/' ) . '\s*$(.*?)(?=^## |\z)/ms';

		return preg_match( $pattern, $markdown, $found ) ? trim( $found[1] ) : '';
	}

	/**
	 * A heading stands alone; a list, a table and a paragraph each run until a line of another kind.
	 */
	private static function startsBlock( string $line, array $block ): bool {
		if ( ! $block ) {
			return false;
		}

		return self::isHeading( $block[0] ) || self::kind( trim( $line ) ) !== self::kind( $block[0] );
	}

	private static function isHeading( string $line ): bool {
		return 1 === preg_match( '/^#{1,6} /', $line );
	}

	private static function kind( string $line ): string {
		return match ( true ) {
			self::isHeading( $line )      => 'heading',
			str_starts_with( $line, '- ' ) => 'list',
			str_starts_with( $line, '|' )  => 'table',
			default                        => 'text',
		};
	}

	private static function close( array $block ): string {
		if ( ! $block ) {
			return '';
		}

		$first = $block[0];

		if ( preg_match( '/^(#{1,6}) (.+)$/', $first, $heading ) ) {
			$level = min( 6, strlen( $heading[1] ) + 1 );

			return "<h{$level}>" . self::inline( $heading[2] ) . "</h{$level}>";
		}

		if ( str_starts_with( $first, '- ' ) ) {
			return '<ul>' . implode( '', array_map( fn ( string $line ): string => '<li>' . self::inline( substr( $line, 2 ) ) . '</li>', $block ) ) . '</ul>';
		}

		if ( str_starts_with( $first, '|' ) ) {
			return '<ul>' . implode( '', array_filter( array_map( self::row( ... ), $block ) ) ) . '</ul>';
		}

		return '<p>' . self::inline( implode( ' ', $block ) ) . '</p>';
	}

	/**
	 * A table row becomes "first cell: second cell"; the header and divider rows carry nothing.
	 */
	private static function row( string $line ): string {
		$cells = array_values( array_filter( array_map( 'trim', explode( '|', $line ) ), fn ( string $cell ): bool => '' !== trim( $cell, '-: ' ) ) );

		return $cells ? '<li>' . self::inline( implode( ': ', $cells ) ) . '</li>' : '';
	}

	private static function inline( string $text ): string {
		$text = esc_html( $text );
		$text = (string) preg_replace( '/`([^`]+)`/', '<code>$1</code>', $text );
		$text = (string) preg_replace( '/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $text );

		return (string) preg_replace_callback(
			'/\[([^\]]+)\]\((https?:\/\/[^)\s]+)\)/',
			fn ( array $link ): string => sprintf( '<a href="%s">%s</a>', esc_url( html_entity_decode( $link[2] ) ), $link[1] ),
			$text
		);
	}
}
