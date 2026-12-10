<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Tomorrow\Forms\SignedArgs;
use Tomorrow\Tests\TestCase;

class SignedArgsTest extends TestCase {

	const ARGS = [
		'redirect'       => '/thanks/',
		'exclude_fields' => [ 'phone' ],
		'licensee'       => 42,
		'honeypot'       => true,
	];

	protected function setUp(): void {
		parent::setUp();

		Functions\when( 'wp_salt' )->justReturn( 'secret-salt' );
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
	}

	public function test_args_round_trip(): void {
		$token = SignedArgs::encode( 'form_contact', self::ARGS );

		$this->assertSame( self::ARGS, SignedArgs::decode( 'form_contact', $token ) );
	}

	public function test_token_is_safe_in_a_url_and_an_attribute(): void {
		$token = SignedArgs::encode( 'form_contact', [ 'submit_text' => '<b>Send?</b> >>>' ] );

		$this->assertMatchesRegularExpression( '/^[A-Za-z0-9_-]+\.[a-f0-9]{64}$/', $token );
	}

	public function test_token_is_bound_to_the_form(): void {
		$token = SignedArgs::encode( 'form_contact', self::ARGS );

		$this->assertNull( SignedArgs::decode( 'form_quote', $token ) );
	}

	public function test_changed_payload_is_rejected(): void {
		[ , $signature ] = explode( '.', SignedArgs::encode( 'form_contact', self::ARGS ) );

		$forged = rtrim( strtr( base64_encode( json_encode( [ 'redirect' => 'https://evil.test' ] ) ), '+/', '-_' ), '=' );

		$this->assertNull( SignedArgs::decode( 'form_contact', $forged . '.' . $signature ) );
	}

	public function test_changed_signature_is_rejected(): void {
		$token = SignedArgs::encode( 'form_contact', self::ARGS );

		$this->assertNull( SignedArgs::decode( 'form_contact', substr( $token, 0, -1 ) . ( str_ends_with( $token, '0' ) ? '1' : '0' ) ) );
	}

	public function test_malformed_tokens_are_rejected(): void {
		$this->assertNull( SignedArgs::decode( 'form_contact', '' ) );
		$this->assertNull( SignedArgs::decode( 'form_contact', 'no-separator' ) );
		$this->assertNull( SignedArgs::decode( 'form_contact', 'a.b.c' ) );
	}

	public function test_a_different_salt_invalidates_the_token(): void {
		$token = SignedArgs::encode( 'form_contact', self::ARGS );

		Functions\when( 'wp_salt' )->justReturn( 'another-salt' );

		$this->assertNull( SignedArgs::decode( 'form_contact', $token ) );
	}
}
