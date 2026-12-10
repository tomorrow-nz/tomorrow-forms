<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Tomorrow\Forms\Acf\HideFromAdmin;
use Tomorrow\Tests\TestCase;

class HideFromAdminTest extends TestCase {

	public function test_hidden_field_is_removed_in_admin(): void {
		Functions\when( 'is_admin' )->justReturn( true );

		$this->assertFalse( HideFromAdmin::hide( [ 'key' => 'field_1', 'hide_admin' => 1 ] ) );
	}

	public function test_hidden_field_stays_on_the_front_end(): void {
		Functions\when( 'is_admin' )->justReturn( false );

		$field = [ 'key' => 'field_1', 'hide_admin' => 1 ];

		$this->assertSame( $field, HideFromAdmin::hide( $field ) );
	}

	public function test_other_fields_are_untouched(): void {
		$field = [ 'key' => 'field_1', 'hide_admin' => 0 ];

		$this->assertSame( $field, HideFromAdmin::hide( $field ) );
		$this->assertFalse( HideFromAdmin::hide( false ) );
	}

	public function test_setting_is_rendered_under_the_legacy_name(): void {
		Functions\stubTranslationFunctions();

		Functions\expect( 'acf_render_field_setting' )
			->once()
			->withArgs( fn( $field, $setting, $global ) => 'hide_admin' === $setting['name'] && 'true_false' === $setting['type'] && true === $global );

		HideFromAdmin::renderSetting( [ 'key' => 'field_1' ] );
	}
}
