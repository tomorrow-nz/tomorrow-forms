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

	const CACHE_SECONDS = 21600;

	const RETRY_SECONDS = 1800;

	const TIMEOUT = 5;

	const HTTP_OK = 200;

	const AUTO_UPDATE_FILTER = 'tomorrow/forms/auto_update';

	public static function init(): void {
		add_filter( 'update_plugins_' . self::HOST, [ self::class, 'check' ], 10, 3 );
		add_filter( 'plugins_api', [ self::class, 'details' ], 10, 3 );
		add_filter( 'auto_update_plugin', [ self::class, 'autoUpdate' ], 10, 2 );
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
	 * Fill the "View details" window from the release, since WordPress.org knows nothing of this plugin.
	 */
	public static function details( mixed $result, mixed $action, mixed $args ): mixed {
		if ( 'plugin_information' !== $action || self::SLUG !== ( is_object( $args ) ? ( $args->slug ?? '' ) : '' ) ) {
			return $result;
		}

		$release = self::latest();

		if ( ! $release ) {
			return $result;
		}

		return (object) [
			'name'          => 'Tomorrow Forms',
			'slug'          => self::SLUG,
			'version'       => $release['version'],
			'homepage'      => 'https://' . self::HOST . '/' . self::REPOSITORY,
			'download_link' => $release['package'],
			'sections'      => [ 'changelog' => wpautop( esc_html( $release['notes'] ) ) ],
		];
	}

	/**
	 * Releases install by themselves unless a site turns that off.
	 */
	public static function autoUpdate( mixed $update, mixed $item ): mixed {
		if ( self::file() !== ( is_object( $item ) ? ( $item->plugin ?? '' ) : '' ) ) {
			return $update;
		}

		return (bool) apply_filters( self::AUTO_UPDATE_FILTER, true );
	}

	/**
	 * The latest release that is neither a draft nor a pre-release and carries the built zip, cached between checks.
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

	private static function file(): string {
		return plugin_basename( Forms::path( Forms::PLUGIN_FILE ) );
	}
}
