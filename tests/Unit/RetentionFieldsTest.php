<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Mockery;
use Tomorrow\Forms\Admin\SettingsFields;
use Tomorrow\Forms\Retention\Fields;
use Tomorrow\Tests\TestCase;

class RetentionFieldsTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();

		Functions\when( 'get_post_stati' )->justReturn( [ 'publish' => 'publish', 'draft' => 'draft' ] );

		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		Functions\when( 'number_format_i18n' )->alias( 'number_format' );
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );

		parent::tearDown();
	}

	public function test_the_privacy_tab_comes_after_every_other_setting(): void {
		$group = [
			'fields' => [
				[ 'key' => 'field_af_settings_integrations_tab', 'type' => 'tab' ],
				[ 'key' => 'field_af_recaptcha_site_key', 'type' => 'text' ],
			],
		];

		$fields = Fields::addSiteFields( $group )['fields'];

		$this->assertSame(
			[ 'field_af_settings_integrations_tab', 'field_af_recaptcha_site_key', Fields::TAB, Fields::SITE_DAYS, Fields::STATUS ],
			array_column( $fields, 'key' )
		);
		$this->assertSame( 'Privacy', $fields[2]['label'] );
		$this->assertSame( 'af_entry_retention_days', $fields[3]['name'] );
		$this->assertSame( [ 'number', 0 ], [ $fields[3]['type'], $fields[3]['min'] ] );
		$this->assertStringContainsString( 'deleted permanently', $fields[3]['af_hint'] );
		$this->assertStringContainsString( 'files uploaded', $fields[3]['af_hint'] );
		$this->assertSame( 'Leave blank or 0 to keep entries forever.', $fields[3]['instructions'] );
	}

	public function test_the_form_period_ends_the_entries_tab(): void {
		$fields = Fields::addFormField( SettingsFields::group() )['fields'];
		$keys   = array_column( $fields, 'key' );
		$index  = array_search( Fields::FORM_DAYS, $keys, true );

		$this->assertSame( 'field_form_create_entries', $keys[ $index - 1 ] );
		$this->assertSame( 'field_form_notifications_tab', $keys[ $index + 1 ] );
		$this->assertSame( 'form_entry_retention_days', $fields[ $index ]['name'] );
		$this->assertStringContainsString( 'blank', $fields[ $index ]['instructions'] );
	}

	public function test_the_form_period_is_appended_when_there_is_no_entries_tab(): void {
		$fields = Fields::addFormField( [ 'fields' => [ [ 'key' => 'field_other_tab', 'type' => 'tab' ] ] ] )['fields'];

		$this->assertSame( [ 'field_other_tab', Fields::FORM_DAYS ], array_column( $fields, 'key' ) );
		$this->assertSame( 'not a group', Fields::addFormField( 'not a group' ) );
	}

	public function test_the_status_shows_the_entries_due_and_the_next_clean_up(): void {
		$this->expired( 3 );

		Functions\when( 'wp_next_scheduled' )->justReturn( 1700000000 );
		Functions\when( 'get_option' )->alias( fn( string $name ) => 'date_format' === $name ? 'j F Y' : 'g:i a' );
		Functions\expect( 'wp_date' )->once()->with( 'j F Y g:i a', 1700000000 )->andReturn( '15 November 2023 10:13 am' );

		$message = Fields::describeStatus( [ 'key' => Fields::STATUS ] )['message'];

		$this->assertSame( '3 entries are older than their retention period.<br>Next clean-up: 15 November 2023 10:13 am.', $message );
	}

	public function test_the_status_says_when_nothing_is_due_or_scheduled(): void {
		$this->expired( 0 );

		Functions\when( 'wp_next_scheduled' )->justReturn( false );

		$message = Fields::describeStatus( [ 'key' => Fields::STATUS ] )['message'];

		$this->assertSame( 'No entries are older than their retention period.<br>The clean-up is not scheduled yet.', $message );
	}

	private function expired( int $count ): void {
		$wpdb           = Mockery::mock();
		$wpdb->posts    = 'wp_posts';
		$wpdb->postmeta = 'wp_postmeta';

		$wpdb->shouldReceive( 'prepare' )->andReturn( 'prepared' );
		$wpdb->shouldReceive( 'get_col' )->andReturn( [ 'form_status_gone' ] );

		$GLOBALS['wpdb'] = $wpdb;

		Functions\when( 'get_field' )->justReturn( '30' );
		Functions\when( 'wp_cache_get' )->justReturn( false );
		Functions\when( 'get_posts' )->alias( fn( array $args ) => 'af_entry' === $args['post_type'] && 'form_status_gone' === ( $args['meta_query'][0]['value'] ?? '' ) ? array_fill( 0, $count, 1 ) : [] );
	}
}
