<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Tomorrow\Forms\PostTypes;
use Tomorrow\Tests\TestCase;

class PostTypesTest extends TestCase {

	public function test_both_post_types_register_as_private_admin_types(): void {
		$registered = $this->register();

		$this->assertSame( [ 'af_form', 'af_entry' ], array_keys( $registered ) );
		$this->assertFalse( $registered['af_form']['public'] );
		$this->assertTrue( $registered['af_form']['show_in_menu'] );
		$this->assertSame( 'edit.php?post_type=af_form', $registered['af_entry']['show_in_menu'] );
		$this->assertSame( 'Add New Entry', $registered['af_entry']['labels']['add_new_item'] );
		$this->assertSame( 'page', $registered['af_entry']['capability_type'] );
	}

	public function test_the_admin_can_be_hidden(): void {
		Filters\expectApplied( 'af/settings/show_admin' )->once()->andReturn( false );

		$registered = $this->register();

		$this->assertFalse( $registered['af_form']['show_ui'] );
		$this->assertFalse( $registered['af_entry']['show_ui'] );
	}

	private function register(): array {
		$registered = [];

		Functions\when( 'register_post_type' )->alias( function ( string $type, array $args ) use ( &$registered ) {
			$registered[ $type ] = $args;
		} );

		PostTypes::register();

		return $registered;
	}
}
