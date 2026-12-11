<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Tomorrow\Forms\Markdown;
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
		Functions\when( 'esc_url' )->alias( 'htmlspecialchars' );
		Functions\when( 'get_file_data' )->justReturn( [ 'version' => '0.0.1', 'php' => '8.4', 'author' => 'Tomorrow Studio', 'author_uri' => 'https://tomorrowstudio.co.nz' ] );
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
		$this->assertSame( self::ZIP, $details->download_link );
		$this->assertSame( [ 'description', 'installation', 'changelog' ], array_keys( $details->sections ) );
		$this->assertStringContainsString( '<h2>Usage</h2>', $details->sections['description'] );
		$this->assertStringContainsString( '<li><strong>Drop-in</strong>', $details->sections['description'] );
		$this->assertStringContainsString( 'Advanced Custom Fields', $details->sections['installation'] );
		$this->assertMatchesRegularExpression( '/<h3>\d+\.\d+\.\d+ \(\d{4}-\d\d-\d\d\)<\/h3>\s*<ul><li>/', $details->sections['changelog'] );
		$this->assertStringNotContainsString( '<script', implode( '', $details->sections ) );
		$this->assertFalse( Updater::details( false, 'plugin_information', (object) [ 'slug' => 'akismet' ] ) );
		$this->assertFalse( Updater::details( false, 'query_plugins', (object) [ 'slug' => 'tomorrow-forms' ] ) );
	}

	public function test_view_details_still_answers_when_github_cannot_be_reached(): void {
		$this->status = 503;

		$details = Updater::details( false, 'plugin_information', (object) [ 'slug' => 'tomorrow-forms' ] );

		$this->assertSame( '0.0.1', $details->version );
		$this->assertSame( '', $details->download_link );
		$this->assertArrayHasKey( 'changelog', $details->sections );
	}

	public function test_the_plugin_stays_listed_so_view_details_shows_straight_after_an_update(): void {
		$updates = Updater::keepListed( (object) [ 'response' => [], 'no_update' => [] ] );

		$this->assertSame( 'tomorrow-forms', $updates->no_update[ self::FILE ]->slug );
		$this->assertSame( '0.0.1', $updates->no_update[ self::FILE ]->new_version );

		$pending = (object) [ 'response' => [ self::FILE => (object) [ 'new_version' => '9.9.9' ] ], 'no_update' => [] ];

		$this->assertSame( [], Updater::keepListed( $pending )->no_update );
		$this->assertFalse( Updater::keepListed( false ) );
	}

	public function test_markdown_is_escaped_before_it_is_marked_up(): void {
		$html = Markdown::toHtml( "## Title <b>\n\nSome `code` and **bold** [link](https://example.test/a?b=1&c=2) <script>x</script>\n\n- one\n- two\n\n```php\necho '<p>';\n```" );

		$this->assertStringContainsString( '<h3>Title &lt;b&gt;</h3>', $html );
		$this->assertStringContainsString( '<code>code</code> and <strong>bold</strong> <a href="https://example.test/a?b=1&amp;c=2">link</a> &lt;script&gt;', $html );
		$this->assertStringContainsString( '<ul><li>one</li><li>two</li></ul>', $html );
		$this->assertStringContainsString( '<pre><code>echo &#039;&lt;p&gt;&#039;;</code></pre>', $html );
	}

	public function test_auto_updates_are_switched_on_once_and_then_left_to_the_toggle(): void {
		$options = [ 'auto_update_plugins' => [ 'akismet/akismet.php' ] ];

		Functions\when( 'get_site_option' )->alias( function ( string $name, mixed $default = false ) use ( &$options ) {
			return $options[ $name ] ?? $default;
		} );
		Functions\when( 'update_site_option' )->alias( function ( string $name, mixed $value ) use ( &$options ): bool {
			$options[ $name ] = $value;

			return true;
		} );

		Updater::enableOnce();

		$this->assertSame( [ 'akismet/akismet.php', self::FILE ], $options['auto_update_plugins'] );

		$options['auto_update_plugins'] = [];

		Updater::enableOnce();

		$this->assertSame( [], $options['auto_update_plugins'] );
	}

	public function test_the_toggle_decides_unless_a_theme_hooks_the_filter(): void {
		$item = (object) [ 'plugin' => self::FILE ];

		$this->assertNull( Updater::autoUpdate( null, $item ) );
		$this->assertFalse( Updater::autoUpdate( false, $item ) );

		add_filter( Updater::AUTO_UPDATE_FILTER, '__return_false' );
		Filters\expectApplied( Updater::AUTO_UPDATE_FILTER )->andReturn( false );

		$this->assertFalse( Updater::autoUpdate( true, $item ) );
		$this->assertTrue( Updater::autoUpdate( true, (object) [ 'plugin' => 'akismet/akismet.php' ] ) );
	}

}
