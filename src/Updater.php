<?php

namespace Tomorrow\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Updates the plugin from its GitHub releases, through WordPress's own update screen and background updates.
 */
final class Updater {

	const HOST = 'github.com';

	const REPOSITORY = 'tomorrow-nz/tomorrow-forms';

	const LATEST_URL = 'https://api.github.com/repos/' . self::REPOSITORY . '/releases/latest';

	const PACKAGE_NAME = 'tomorrow-forms.zip';

	const SLUG = 'tomorrow-forms';

	const CACHE_KEY = 'tomorrow_forms_latest_release';

	const CACHE_SECONDS = 300;

	const RETRY_SECONDS = 300;

	const TIMEOUT = 5;

	const HTTP_OK = 200;

	const AUTO_UPDATE_FILTER = 'tomorrow/forms/auto_update';

	const AUTO_UPDATES_OPTION = 'auto_update_plugins';

	const ENABLED_OPTION = 'tomorrow_forms_auto_update_enabled';

	const DESCRIBED = [ 'Usage', 'Styling', 'Date picker', 'Compatibility' ];

	public static function init(): void {
		add_filter( 'update_plugins_' . self::HOST, [ self::class, 'check' ], 10, 3 );
		add_filter( 'plugins_api', [ self::class, 'details' ], 10, 3 );
		add_filter( 'site_transient_update_plugins', [ self::class, 'keepListed' ] );
		add_filter( 'auto_update_plugin', [ self::class, 'autoUpdate' ], 10, 2 );
		add_action( 'admin_init', [ self::class, 'enableOnce' ] );
	}

	/**
	 * Answer WordPress's update check for this plugin with the latest stable release.
	 */
	public static function check( mixed $update, mixed $plugin_data, mixed $plugin_file ): mixed {
		if ( self::file() !== $plugin_file ) {
			return $update;
		}

		$release = self::latest();

		if ( ! $release ) {
			return $update;
		}

		return [
			'id'      => 'https://' . self::HOST . '/' . self::REPOSITORY,
			'slug'    => self::SLUG,
			'version' => $release['version'],
			'url'     => $release['url'],
			'package' => $release['package'],
		];
	}

	/**
	 * WordPress drops a plugin from its update list once it has updated, and with it the "View details" link, until the next check; keep it listed as up to date.
	 */
	public static function keepListed( mixed $updates ): mixed {
		$file = self::file();

		if ( ! is_object( $updates ) || isset( $updates->response[ $file ] ) || isset( $updates->no_update[ $file ] ) ) {
			return $updates;
		}

		$version = self::header()['version'];

		$updates->no_update          = (array) ( $updates->no_update ?? [] );
		$updates->no_update[ $file ] = (object) [
			'id'          => 'https://' . self::HOST . '/' . self::REPOSITORY,
			'slug'        => self::SLUG,
			'plugin'      => $file,
			'version'     => $version,
			'new_version' => $version,
			'url'         => 'https://' . self::HOST . '/' . self::REPOSITORY,
			'package'     => '',
		];

		return $updates;
	}

	/**
	 * Fill the "View details" window from the plugin's own README and changelog, since WordPress.org knows nothing of it.
	 */
	public static function details( mixed $result, mixed $action, mixed $args ): mixed {
		if ( 'plugin_information' !== $action || self::SLUG !== ( is_object( $args ) ? ( $args->slug ?? '' ) : '' ) ) {
			return $result;
		}

		$release = self::latest();
		$header  = self::header();
		$readme  = self::read( 'README.md' );

		return (object) [
			'name'          => 'Tomorrow Forms',
			'slug'          => self::SLUG,
			'version'       => $release['version'] ?? $header['version'],
			'author'        => sprintf( '<a href="%s">%s</a>', esc_url( $header['author_uri'] ), esc_html( $header['author'] ) ),
			'homepage'      => 'https://' . self::HOST . '/' . self::REPOSITORY,
			'requires_php'  => $header['php'],
			'download_link' => $release['package'] ?? '',
			'sections'      => array_filter( [
				'description'  => Markdown::toHtml( self::description( $readme ) ),
				'installation' => Markdown::toHtml( Markdown::section( $readme, 'Requirements' ) . "\n\n" . Markdown::section( $readme, 'Installation' ) ),
				'changelog'    => Markdown::toHtml( self::changelog() ),
			] ),
		];
	}

	/**
	 * Turn auto-updates on once, the first time the plugin runs; after that the toggle on the Plugins screen decides.
	 */
	public static function enableOnce(): void {
		if ( get_site_option( self::ENABLED_OPTION ) ) {
			return;
		}

		$enabled = (array) get_site_option( self::AUTO_UPDATES_OPTION, [] );

		update_site_option( self::AUTO_UPDATES_OPTION, array_values( array_unique( [ ...$enabled, self::file() ] ) ) );
		update_site_option( self::ENABLED_OPTION, 1 );
	}

	/**
	 * A theme that hooks the filter has the last word and locks the toggle; otherwise the toggle is left alone.
	 */
	public static function autoUpdate( mixed $update, mixed $item ): mixed {
		if ( ! has_filter( self::AUTO_UPDATE_FILTER ) || self::file() !== ( is_object( $item ) ? ( $item->plugin ?? '' ) : '' ) ) {
			return $update;
		}

		return (bool) apply_filters( self::AUTO_UPDATE_FILTER, true );
	}

	/**
	 * The latest release that is neither a draft nor a pre-release and carries the built zip. WordPress already spaces out its update checks, so this is cached only briefly and "Check again" finds a new release.
	 */
	private static function latest(): ?array {
		$cached = get_site_transient( self::CACHE_KEY );

		if ( is_array( $cached ) ) {
			return $cached ?: null;
		}

		$release = self::fetch();

		set_site_transient( self::CACHE_KEY, $release ?? [], $release ? self::CACHE_SECONDS : self::RETRY_SECONDS );

		return $release;
	}

	/**
	 * Asks GitHub under the plugin's own name: the default user agent would tell it the site's address.
	 */
	private static function fetch(): ?array {
		$response = wp_remote_get( self::LATEST_URL, [
			'timeout'    => self::TIMEOUT,
			'user-agent' => 'Tomorrow Forms',
			'headers'    => [ 'Accept' => 'application/vnd.github+json' ],
		] );

		if ( is_wp_error( $response ) || self::HTTP_OK !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$release = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$package = is_array( $release ) ? self::package( $release ) : '';
		$version = is_array( $release ) ? ltrim( (string) ( $release['tag_name'] ?? '' ), 'v' ) : '';

		if ( '' === $package || ! preg_match( '/^\d+\.\d+\.\d+$/', $version ) || ! empty( $release['prerelease'] ) || ! empty( $release['draft'] ) ) {
			return null;
		}

		return [
			'version' => $version,
			'package' => $package,
			'url'     => (string) ( $release['html_url'] ?? '' ),
			'notes'   => (string) ( $release['body'] ?? '' ),
		];
	}

	/**
	 * Only the zip the release workflow built, served from GitHub: its folder is named as WordPress expects.
	 */
	private static function package( array $release ): string {
		foreach ( (array) ( $release['assets'] ?? [] ) as $asset ) {
			$url = (string) ( $asset['browser_download_url'] ?? '' );

			if ( self::PACKAGE_NAME === ( $asset['name'] ?? '' ) && str_starts_with( $url, 'https://' . self::HOST . '/' . self::REPOSITORY . '/releases/download/' ) ) {
				return $url;
			}
		}

		return '';
	}

	/**
	 * What the plugin is and how it is used: the README's feature table, then its usage, styling and compatibility notes.
	 */
	private static function description( string $readme ): string {
		$intro    = preg_match( '/^\|.*\|$(?:\n^\|.*\|$)*/m', $readme, $table ) ? $table[0] : '';
		$sections = array_map(
			fn ( string $heading ): string => "# {$heading}\n\n" . Markdown::section( $readme, $heading ),
			array_filter( self::DESCRIBED, fn ( string $heading ): bool => '' !== Markdown::section( $readme, $heading ) )
		);

		return implode( "\n\n", [ $intro, ...$sections ] );
	}

	private static function header(): array {
		return get_file_data( Forms::path( Forms::PLUGIN_FILE ), [ 'version' => 'Version', 'php' => 'Requires PHP', 'author' => 'Author', 'author_uri' => 'Author URI' ] );
	}

	private static function changelog(): string {
		return trim( (string) preg_replace( '/^# .*$/m', '', self::read( 'CHANGELOG.md' ), 1 ) );
	}

	private static function read( string $file ): string {
		$path = Forms::path( $file );

		return is_readable( $path ) ? (string) file_get_contents( $path ) : '';
	}

	private static function file(): string {
		return plugin_basename( Forms::path( Forms::PLUGIN_FILE ) );
	}
}
