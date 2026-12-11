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

	public function test_validation_settings_lead_the_group(): void {
		$group = ValidationNotice::addFields( [ 'fields' => [ [ 'key' => 'field_af_example' ] ] ] );

		$this->assertSame(
			[ 'field_af_validation', 'field_af_validation_display', 'field_af_validation_message_one', 'field_af_validation_message_many', 'field_af_example' ],
			array_column( $group['fields'], 'key' )
		);
		$this->assertSame( [ 'toast', 'bar' ], array_keys( $group['fields'][1]['choices'] ) );
		$this->assertSame( 'toast', $group['fields'][1]['default_value'] );
	}

	public function test_a_form_gets_its_own_validation_fields_at_the_end_of_its_first_tab(): void {
		$group = ValidationNotice::addFormFields( [ 'fields' => [
			[ 'key' => 'tab_one', 'type' => 'tab' ],
			[ 'key' => 'field_a', 'type' => 'text' ],
			[ 'key' => 'tab_two', 'type' => 'tab' ],
		] ] );

		$this->assertSame(
			[ 'tab_one', 'field_a', 'field_form_validation_display', 'field_form_validation_message_one', 'field_form_validation_message_many', 'tab_two' ],
			array_column( $group['fields'], 'key' )
		);
		$this->assertSame( [ '', 'toast', 'bar' ], array_keys( $group['fields'][2]['choices'] ) );
	}

	public function test_url_points_at_the_settings_screen(): void {
		Functions\when( 'admin_url' )->alias( fn( string $path ) => 'https://example.test/wp-admin/' . $path );

		$this->assertSame( 'https://example.test/wp-admin/edit.php?post_type=af_form&page=acf-options-settings', SettingsPage::url() );
	}
}
