<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Tomorrow\Forms\Updater;
use Tomorrow\Tests\TestCase;

class UpdaterTest extends TestCase {

	const FILE = 'tomorrow-forms/tomorrow-forms.php';

	const ZIP = 'https://github.com/tomorrow-nz/tomorrow-forms/releases/download/v1.2.3/tomorrow-forms.zip';

	private array $release = [];

	private int $status = 200;

	private mixed $cached = false;

	private array $stored = [];

	private array $requests = [];

	protected function setUp(): void {
		parent::setUp();

		$this->status   = 200;
		$this->cached   = false;
		$this->stored   = [];
		$this->requests = [];
		$this->release  = [
			'tag_name'   => 'v1.2.3',
			'html_url'   => 'https://github.com/tomorrow-nz/tomorrow-forms/releases/tag/v1.2.3',
			'body'       => 'Fixes <script>',
			'prerelease' => false,
			'draft'      => false,
			'assets'     => [ [ 'name' => 'tomorrow-forms.zip', 'browser_download_url' => self::ZIP ] ],
		];

		Functions\when( 'plugin_basename' )->justReturn( self::FILE );
		Functions\when( 'get_site_transient' )->alias( fn() => $this->cached );
		Functions\when( 'set_site_transient' )->alias( function ( string $key, mixed $value, int $seconds ): bool {
			$this->stored = [ $key, $value, $seconds ];

			return true;
		} );
		Functions\when( 'wp_remote_get' )->alias( function ( string $url, array $args ): array {
			$this->requests[] = [ $url, $args ];

			return [];
		} );
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'wp_remote_retrieve_response_code' )->alias( fn() => $this->status );
		Functions\when( 'wp_remote_retrieve_body' )->alias( fn() => json_encode( $this->release ) );
		Functions\when( 'esc_html' )->alias( 'htmlspecialchars' );
		Functions\when( 'wpautop' )->alias( fn( string $text ) => "<p>{$text}</p>" );
	}

	public function test_the_latest_stable_release_is_offered_as_an_update(): void {
		$update = Updater::check( false, [], self::FILE );

		$this->assertSame( '1.2.3', $update['version'] );
		$this->assertSame( self::ZIP, $update['package'] );
		$this->assertSame( 'tomorrow-forms', $update['slug'] );
		$this->assertSame( [ 'tomorrow_forms_latest_release', 21600 ], [ $this->stored[0], $this->stored[2] ] );
	}

	public function test_github_is_not_told_which_site_is_asking(): void {
		Updater::check( false, [], self::FILE );

		[ $url, $args ] = $this->requests[0];

		$this->assertSame( 'https://api.github.com/repos/tomorrow-nz/tomorrow-forms/releases/latest', $url );
		$this->assertSame( 'Tomorrow Forms', $args['user-agent'] );
	}

	public function test_other_plugins_are_left_alone(): void {
		$this->assertFalse( Updater::check( false, [], 'akismet/akismet.php' ) );
		$this->assertSame( [], $this->requests );
	}

	public function test_a_pre_release_a_draft_or_a_release_without_the_zip_is_not_offered(): void {
		foreach ( [ [ 'prerelease' => true ], [ 'draft' => true ], [ 'assets' => [] ], [ 'tag_name' => 'nightly' ] ] as $change ) {
			$this->release = $change + $this->release;

			$this->assertFalse( Updater::check( false, [], self::FILE ) );
			$this->assertSame( [ [], 1800 ], [ $this->stored[1], $this->stored[2] ] );
		}
	}

	public function test_a_zip_hosted_anywhere_else_is_refused(): void {
		$this->release['assets'] = [ [ 'name' => 'tomorrow-forms.zip', 'browser_download_url' => 'https://evil.example/tomorrow-forms.zip' ] ];

		$this->assertFalse( Updater::check( false, [], self::FILE ) );
	}

	public function test_a_failed_request_offers_nothing_and_is_retried_sooner(): void {
		$this->status = 403;

		$this->assertFalse( Updater::check( false, [], self::FILE ) );
		$this->assertSame( 1800, $this->stored[2] );
	}

	public function test_the_cached_release_is_used_between_checks(): void {
		$this->cached = [ 'version' => '9.9.9', 'package' => self::ZIP, 'url' => '', 'notes' => '' ];

		$this->assertSame( '9.9.9', Updater::check( false, [], self::FILE )['version'] );

		$this->cached = [];

		$this->assertFalse( Updater::check( false, [], self::FILE ) );
		$this->assertSame( [], $this->requests );
	}

	public function test_view_details_shows_the_release_notes_escaped(): void {
		$details = Updater::details( false, 'plugin_information', (object) [ 'slug' => 'tomorrow-forms' ] );

		$this->assertSame( '1.2.3', $details->version );
		$this->assertSame( '<p>Fixes &lt;script&gt;</p>', $details->sections['changelog'] );
		$this->assertFalse( Updater::details( false, 'plugin_information', (object) [ 'slug' => 'akismet' ] ) );
		$this->assertFalse( Updater::details( false, 'query_plugins', (object) [ 'slug' => 'tomorrow-forms' ] ) );
	}

	public function test_releases_install_by_themselves_unless_a_site_says_no(): void {
		$this->assertTrue( Updater::autoUpdate( null, (object) [ 'plugin' => self::FILE ] ) );
		$this->assertNull( Updater::autoUpdate( null, (object) [ 'plugin' => 'akismet/akismet.php' ] ) );

		Filters\expectApplied( Updater::AUTO_UPDATE_FILTER )->andReturn( false );

		$this->assertFalse( Updater::autoUpdate( true, (object) [ 'plugin' => self::FILE ] ) );
	}
}
