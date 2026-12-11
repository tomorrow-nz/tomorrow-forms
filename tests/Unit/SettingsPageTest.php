<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Mockery;
use Tomorrow\Forms\Admin\SettingsPage;
use Tomorrow\Forms\ValidationNotice;
use Tomorrow\Tests\TestCase;

class SettingsPageTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
	}

	public function test_page_sits_under_forms_for_administrators(): void {
		Functions\when( 'acf_add_local_field_group' )->justReturn( true );

		Functions\expect( 'acf_add_options_sub_page' )->once()->with( Mockery::on( function ( array $page ) {
			$this->assertSame( 'Settings', $page['menu_title'] );
			$this->assertSame( 'edit.php?post_type=af_form', $page['parent_slug'] );
			$this->assertSame( 'acf-options-settings', $page['menu_slug'] );
			$this->assertSame( 'manage_options', $page['capability'] );
			$this->assertSame( 'options', $page['post_id'] );

			return true;
		} ) );

		SettingsPage::register();
	}

	public function test_field_group_keeps_the_legacy_key_location_and_filter(): void {
		Functions\when( 'acf_add_options_sub_page' )->justReturn( [] );

		$field = [ 'key' => 'field_af_example', 'name' => 'af_example', 'type' => 'password' ];

		Filters\expectApplied( 'af/settings_fields' )
			->once()
			->andReturnUsing( fn( array $group ) => [ 'fields' => [ $field ] ] + $group );

		Functions\expect( 'acf_add_local_field_group' )->once()->with( Mockery::on( function ( array $group ) use ( $field ) {
			$this->assertSame( 'group_5957d1766a514', $group['key'] );
			$this->assertSame( [ $field ], $group['fields'] );
			$this->assertSame(
				[ 'param' => 'options_page', 'operator' => '==', 'value' => 'acf-options-settings' ],
				$group['location'][0][0]
			);

			return true;
		} ) );

		SettingsPage::register();
	}

	public function test_settings_open_on_an_integrations_tab(): void {
		Functions\when( 'acf_add_options_sub_page' )->justReturn( [] );

		Functions\expect( 'acf_add_local_field_group' )->once()->with( Mockery::on( function ( array $group ) {
			$this->assertSame( [ 'tab' ], array_column( $group['fields'], 'type' ) );
			$this->assertSame( 'Integrations', $group['fields'][0]['label'] );

			return true;
		} ) );

		SettingsPage::register();
	}

	public function test_a_form_gets_a_validation_tab_after_its_first_tab(): void {
		$group = ValidationNotice::addFormFields( [ 'fields' => [
			[ 'key' => 'tab_one', 'type' => 'tab' ],
			[ 'key' => 'field_a', 'type' => 'text' ],
			[ 'key' => 'tab_two', 'type' => 'tab' ],
		] ] );

		$this->assertSame(
			[ 'tab_one', 'field_a', 'field_form_validation_tab', 'field_form_validation_display', 'field_form_validation_message_one', 'field_form_validation_message_many', 'tab_two' ],
			array_column( $group['fields'], 'key' )
		);
		$this->assertSame( [ 'toast', 'bar', 'both' ], array_keys( $group['fields'][3]['choices'] ) );
		$this->assertSame( '', $group['fields'][5]['instructions'] ?? '' );
		$this->assertStringContainsString( 'title="{count} becomes', ValidationNotice::hint( 'Label', $group['fields'][5] ) );
		$this->assertSame( 'Label', ValidationNotice::hint( 'Label', [ 'key' => 'field_other' ] ) );
	}

	public function test_url_points_at_the_settings_screen(): void {
		Functions\when( 'admin_url' )->alias( fn( string $path ) => 'https://example.test/wp-admin/' . $path );

		$this->assertSame( 'https://example.test/wp-admin/edit.php?post_type=af_form&page=acf-options-settings', SettingsPage::url() );
	}
}
