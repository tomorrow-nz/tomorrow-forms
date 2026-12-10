<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Tomorrow\Forms\Editing\Target;
use Tomorrow\Forms\Editing\TargetResolver;

class EditingTargetTest extends EditingTestCase {

	protected function tearDown(): void {
		$_GET = [];

		parent::tearDown();
	}

	public function test_arguments_parse_into_targets(): void {
		$this->assertTrue( Target::fromArg( 'new' )->creates() );
		$this->assertSame( 12, Target::fromArg( '12' )->id );
		$this->assertTrue( Target::fromArg( 12 )->exists() );

		foreach ( [ null, false, 'current', 'param', '', '0', 0, -4, '12abc', '1e3', '-1', 1.5, [ 3 ] ] as $unusable ) {
			$this->assertTrue( Target::fromArg( $unusable )->isNone(), var_export( $unusable, true ) );
		}
	}

	public function test_post_and_user_default_to_new_when_the_form_edits_them(): void {
		$args = TargetResolver::resolve( [], $this->form( $this->postSettings(), $this->userSettings() ) );

		$this->assertSame( [ 'post' => 'new', 'user' => 'new' ], $args );
	}

	public function test_a_form_without_editing_leaves_the_arguments_alone(): void {
		$this->assertSame( [ 'post' => 'current' ], TargetResolver::resolve( [ 'post' => 'current' ], $this->form() ) );
	}

	public function test_current_resolves_to_the_queried_post_and_the_logged_in_user(): void {
		Functions\when( 'get_the_ID' )->justReturn( self::POST_ID );
		$this->logIn( self::AUTHOR );

		$args = TargetResolver::resolve( [ 'post' => 'current', 'user' => 'current' ], $this->form( $this->postSettings(), $this->userSettings() ) );

		$this->assertSame( [ 'post' => self::POST_ID, 'user' => self::AUTHOR ], $args );
	}

	public function test_current_stays_unresolved_for_a_visitor(): void {
		Functions\when( 'get_the_ID' )->justReturn( false );

		$args = TargetResolver::resolve( [ 'post' => 'current', 'user' => 'current' ], $this->form( $this->postSettings(), $this->userSettings() ) );

		$this->assertSame( [ 'post' => 'current', 'user' => 'current' ], $args );
		$this->assertTrue( Target::fromArg( $args['user'] )->isNone() );
	}

	public function test_param_reads_a_numeric_id_from_the_query_string(): void {
		Functions\when( 'wp_unslash' )->returnArg();

		$form = $this->form( $this->postSettings() );

		$_GET['post'] = '40';
		$this->assertSame( 40, TargetResolver::resolve( [ 'post' => 'param' ], $form )['post'] );

		$_GET['post'] = '40 OR 1=1';
		$this->assertSame( 'param', TargetResolver::resolve( [ 'post' => 'param' ], $form )['post'] );

		$_GET['post'] = [ '40' ];
		$this->assertSame( 'param', TargetResolver::resolve( [ 'post' => 'param' ], $form )['post'] );
	}

	public function test_the_query_parameter_name_is_filterable_per_form(): void {
		Functions\when( 'wp_unslash' )->returnArg();

		$form = $this->form( $this->postSettings() );
		$args = [ 'post' => 'param' ];

		Filters\expectApplied( 'af/form/editing/query_param' )->once()->with( 'post', $form, $args )->andReturn( 'listing' );
		Filters\expectApplied( 'af/form/editing/query_param/id=3' )->once()->with( 'listing', $form, $args )->andReturn( 'listing' );
		Filters\expectApplied( 'af/form/editing/query_param/key=form_edit' )->once()->with( 'listing', $form, $args )->andReturn( 'listing' );

		$_GET = [ 'post' => '1', 'listing' => '40' ];

		$this->assertSame( 40, TargetResolver::resolve( $args, $form )['post'] );
	}

	public function test_an_id_from_a_shortcode_is_cast(): void {
		$this->assertSame( 40, TargetResolver::resolve( [ 'post' => '40' ], $this->form( $this->postSettings() ) )['post'] );
	}
}
