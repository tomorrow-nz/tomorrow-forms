<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Tomorrow\Forms\Editing\Prefill;
use Tomorrow\Forms\Editing\UserMeta;
use Tomorrow\Forms\Editing\UserWriter;
use Tomorrow\Forms\Form;

class EditingUserMetaTest extends EditingTestCase {

	const PROTECTED_NAMES = [
		'wp_capabilities',
		'wp_user_level',
		'wp_2_capabilities',
		'wp_14_user_level',
		'WP_Capabilities',
		'wp_capabilitiés',
		'session_tokens',
		'_application_passwords',
		'application_passwords',
	];

	const ORDINARY_NAMES = [ 'capabilities', 'user_level', 'phone', 'wp_x_capabilities', 'wp_capabilities_note', 'other_capabilities' ];

	public function test_it_knows_the_meta_wordpress_keeps_roles_and_logins_in(): void {
		foreach ( self::PROTECTED_NAMES as $name ) {
			$this->assertTrue( UserMeta::isProtected( $name ), $name );
		}

		foreach ( self::ORDINARY_NAMES as $name ) {
			$this->assertFalse( UserMeta::isProtected( $name ), $name );
		}
	}

	public function test_a_field_named_like_protected_meta_is_never_saved_to_the_user(): void {
		$this->logIn( self::AUTHOR );

		$form   = $this->form( false, $this->userSettings() );
		$args   = [ 'user' => self::AUTHOR ];
		$fields = [ $this->field( 'field_phone', '021' ) ];

		foreach ( self::PROTECTED_NAMES as $index => $name ) {
			$fields[] = [ 'name' => $name ] + $this->field( "field_evil{$index}", [ 'administrator' => true ] );
		}

		Functions\when( 'wp_update_user' )->justReturn( self::AUTHOR );

		UserWriter::write( Form::fromArray( $form ), $args, $this->begin( $form, $args, $fields ) );

		$this->assertSame( [ 'user_' . self::AUTHOR => [ 'field_phone' => '021' ] ], $this->savedValues );
	}

	public function test_a_field_named_like_protected_meta_is_never_prefilled_from_the_user(): void {
		$this->logIn( self::AUTHOR );

		Functions\when( 'acf_get_value' )->justReturn( 'stored' );

		$form = $this->form( false, $this->userSettings() );
		$args = [ 'user' => self::AUTHOR ];

		foreach ( self::PROTECTED_NAMES as $name ) {
			$this->assertSame( '', Prefill::fill( '', [ 'name' => $name ] + $this->field( 'field_evil', '' ), $form, $args ), $name );
		}

		$this->assertSame( 'stored', Prefill::fill( '', $this->field( 'field_phone', '' ), $form, $args ) );
	}
}
