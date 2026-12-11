<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tomorrow\Forms\Admin\MenuIcon;
use Tomorrow\Tests\TestCase;

// Each test decides whether WordPress's icon functions exist, which cannot be undone within a process.
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
class MenuIconTest extends TestCase {

	public function test_older_wordpress_keeps_the_dashicon(): void {
		$this->assertSame( 'dashicons-list-view', MenuIcon::name() );
	}

	public function test_the_icon_is_registered_in_its_own_private_collection(): void {
		Functions\stubTranslationFunctions();
		Functions\when( 'wp_is_valid_icon_name' )->justReturn( true );
		Functions\expect( 'wp_register_icon_collection' )->once()->with( 'tomorrow-forms', [ 'label' => 'Tomorrow Forms', 'public' => false ] );
		Functions\expect( 'wp_register_icon' )->once()->andReturnUsing( function ( string $name, array $icon ): bool {
			$this->assertSame( 'tomorrow-forms/form', $name );
			$this->assertStringContainsString( '<svg', (string) file_get_contents( $icon['file_path'] ) );

			return true;
		} );

		$this->assertSame( 'tomorrow-forms/form', MenuIcon::name() );
	}

	public function test_a_refused_icon_falls_back_to_the_dashicon(): void {
		Functions\stubTranslationFunctions();
		Functions\when( 'wp_is_valid_icon_name' )->justReturn( true );
		Functions\when( 'wp_register_icon_collection' )->justReturn( true );
		Functions\when( 'wp_register_icon' )->justReturn( false );

		$this->assertSame( 'dashicons-list-view', MenuIcon::name() );
	}
}
