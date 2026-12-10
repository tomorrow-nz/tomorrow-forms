<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Tomorrow\Forms\Editing\Prefill;

class EditingPrefillTest extends EditingTestCase {

	protected function setUp(): void {
		parent::setUp();

		Functions\when( 'acf_get_value' )->alias( fn( mixed $object_id, array $field ) => "{$object_id}:{$field['name']}" );
	}

	public function test_an_author_who_lost_the_right_to_edit_sees_nothing(): void {
		$this->logIn( self::AUTHOR );

		$this->assertSame( '', Prefill::fill( '', $this->field( 'field_body', '' ), $this->form( $this->postSettings() ), [ 'post' => self::POST_ID ] ) );
	}

	public function test_an_editor_of_the_post_sees_it_in_the_fields(): void {
		$this->logIn( self::AUTHOR, [ 'edit_post:' . self::POST_ID ] );

		$form = $this->form( $this->postSettings() );
		$args = [ 'post' => self::POST_ID ];

		$this->assertSame( 'Tom & Jerry', Prefill::fill( '', $this->field( 'field_title', '' ), $form, $args ) );
		$this->assertSame( 'Secret draft', Prefill::fill( '', $this->field( 'field_body', '' ), $form, $args ) );
		$this->assertSame( '40:price', Prefill::fill( '', $this->field( 'field_price', '' ), $form, $args ) );
	}

	public function test_prefill_is_withheld_from_a_stranger(): void {
		$this->logIn( self::STRANGER );

		$form = $this->form( $this->postSettings() );
		$args = [ 'post' => self::POST_ID ];

		foreach ( [ 'field_title', 'field_body', 'field_price' ] as $key ) {
			$this->assertSame( 'default', Prefill::fill( 'default', $this->field( $key, '' ), $form, $args ), $key );
		}
	}

	public function test_prefill_is_withheld_from_a_visitor_and_for_the_wrong_post_type(): void {
		$args = [ 'post' => self::POST_ID ];

		$this->assertSame( '', Prefill::fill( '', $this->field( 'field_body', '' ), $this->form( $this->postSettings() ), $args ) );

		$this->logIn( self::AUTHOR );

		$this->assertSame( '', Prefill::fill( '', $this->field( 'field_body', '' ), $this->form( $this->postSettings( [ 'post_type' => 'page' ] ) ), $args ) );
	}

	public function test_only_mapped_fields_are_read_from_the_post(): void {
		$this->logIn( self::AUTHOR, [ 'edit_post:' . self::POST_ID ] );

		$form = $this->form( $this->postSettings( [ 'map_all_fields' => false, 'custom_fields' => [ 'field_price' ] ] ) );
		$args = [ 'post' => self::POST_ID ];

		$this->assertSame( '40:price', Prefill::fill( '', $this->field( 'field_price', '' ), $form, $args ) );
		$this->assertSame( 'kept', Prefill::fill( 'kept', $this->field( 'field_notes', '' ), $form, $args ) );
	}

	public function test_a_user_sees_their_own_details(): void {
		$this->logIn( self::AUTHOR );

		$form = $this->form( false, $this->userSettings() );
		$args = [ 'user' => self::AUTHOR ];

		$this->assertSame( 'author@example.com', Prefill::fill( '', $this->field( 'field_email', '' ), $form, $args ) );
		$this->assertSame( 'Ada', Prefill::fill( '', $this->field( 'field_first', '' ), $form, $args ) );
		$this->assertSame( 'user_7:phone', Prefill::fill( '', $this->field( 'field_phone', '' ), $form, $args ) );
	}

	public function test_another_users_details_are_withheld(): void {
		$this->logIn( self::STRANGER );

		$form = $this->form( false, $this->userSettings() );
		$args = [ 'user' => self::AUTHOR ];

		$this->assertSame( '', Prefill::fill( '', $this->field( 'field_email', '' ), $form, $args ) );
		$this->assertSame( '', Prefill::fill( '', $this->field( 'field_phone', '' ), $form, $args ) );
	}

	public function test_a_password_field_is_never_prefilled(): void {
		$this->logIn( self::AUTHOR );

		$form = $this->form( $this->postSettings(), $this->userSettings() );
		$args = [ 'post' => self::POST_ID, 'user' => self::AUTHOR ];

		$this->assertSame( '', Prefill::fill( '', $this->field( 'field_pass', '', 'password' ), $form, $args ) );
	}

	public function test_a_new_post_is_not_prefilled(): void {
		$this->logIn( self::AUTHOR );

		$this->assertSame( 'default', Prefill::fill( 'default', $this->field( 'field_title', '' ), $this->form( $this->postSettings() ), [ 'post' => 'new' ] ) );
	}
}
