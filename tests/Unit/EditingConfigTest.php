<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Tomorrow\Forms\Editing\Config;
use Tomorrow\Tests\TestCase;

class EditingConfigTest extends TestCase {

	public function test_every_form_gets_the_legacy_defaults(): void {
		$form = Config::defaults( [ 'key' => '' ] );

		$this->assertSame( [ 'user' => false, 'post' => false, 'term' => false ], $form['editing'] );
		$this->assertFalse( $form['restrictions']['edit_own_posts'] );
	}

	public function test_a_form_without_editing_loads_as_disabled(): void {
		Functions\when( 'get_field' )->justReturn( false );

		$form = Config::load( [ 'key' => 'form_a', 'restrictions' => [ 'user' => false ] ], (object) [ 'ID' => 3 ] );

		$this->assertSame( [ 'user' => false, 'post' => false, 'term' => false ], $form['editing'] );
		$this->assertSame( [ 'user' => false, 'edit_own_posts' => false ], $form['restrictions'] );
	}

	public function test_post_settings_load_in_the_legacy_shape(): void {
		$this->stubFields( [
			'form_editing_posts_enabled'          => true,
			'form_editing_post_type'              => 'listing',
			'form_editing_post_status'            => '',
			'form_editing_post_title'             => [ 'field' => 'field_title', 'format' => '' ],
			'form_editing_post_content'           => [ 'field' => 'custom', 'format' => '{field:body}' ],
			'form_editing_posts_map_all_fields'   => false,
			'form_editing_posts_custom_fields'    => [ 'field_price' ],
		] );

		$this->assertSame(
			[
				'post_type'      => 'listing',
				'post_status'    => 'publish',
				'post_title'     => [ 'field' => 'field_title', 'format' => false ],
				'post_content'   => [ 'field' => 'custom', 'format' => '{field:body}' ],
				'map_all_fields' => false,
				'custom_fields'  => [ 'field_price' ],
			],
			Config::load( [], (object) [ 'ID' => 3 ] )['editing']['post']
		);
	}

	public function test_user_settings_load_in_the_legacy_shape(): void {
		$this->stubFields( [
			'form_editing_users_enabled'          => true,
			'form_editing_user_role'              => 'subscriber',
			'form_editing_user_email'             => [ 'field' => 'field_email', 'format' => '' ],
			'form_editing_user_username'          => [ 'field' => 'same_as_email' ],
			'form_editing_user_first_name'        => false,
			'form_editing_user_last_name'         => null,
			'form_editing_user_password'          => [ 'field' => 'generate' ],
			'form_editing_user_send_notification' => true,
			'form_editing_users_map_all_fields'   => true,
		] );

		$this->assertSame(
			[
				'role'              => 'subscriber',
				'email'             => [ 'field' => 'field_email', 'format' => false ],
				'username'          => [ 'field' => 'same_as_email', 'format' => false ],
				'first_name'        => [ 'field' => false, 'format' => false ],
				'last_name'         => [ 'field' => false, 'format' => false ],
				'password'          => [ 'field' => 'generate', 'format' => false ],
				'send_notification' => true,
				'map_all_fields'    => true,
			],
			Config::load( [], (object) [ 'ID' => 3 ] )['editing']['user']
		);
	}

	public function test_the_author_restriction_loads_with_its_message(): void {
		$this->stubFields( [
			'field_form_restriction_edit_own_posts'         => true,
			'field_form_restriction_edit_own_posts_message' => 'Not yours',
		] );

		$form = Config::load( [], (object) [ 'ID' => 3 ] );

		$this->assertSame( [ 'message' => 'Not yours' ], $form['restrictions']['edit_own_posts'] );
		$this->assertSame( 'Not yours', Config::ownPostsMessage( $form ) );
	}

	public function test_disabled_settings_read_as_null(): void {
		$form = Config::defaults( [] );

		$this->assertNull( Config::post( $form ) );
		$this->assertNull( Config::user( $form ) );
		$this->assertNull( Config::ownPostsMessage( $form ) );
		$this->assertNull( Config::post( [] ) );
	}

	private function stubFields( array $values ): void {
		Functions\when( 'get_field' )->alias( fn( string $name ) => $values[ $name ] ?? null );
	}
}
