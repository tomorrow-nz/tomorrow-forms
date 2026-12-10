<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\Reply;
use Tomorrow\Forms\Responder;
use Tomorrow\Forms\Submission;
use Tomorrow\Tests\TestCase;

class ResponderTest extends TestCase {

	const SITE = 'https://example.test';

	const OFF_SITE = 'https://evil.test/phish';

	/**
	 * What WordPress answers for each URL these tests ask it about: the policy is WordPress's, not the tests'.
	 */
	const WORDPRESS_ALLOWS = [
		'/thanks'                 => true,
		self::SITE . '/ok'        => true,
		self::SITE . '/contact'   => true,
		self::OFF_SITE            => false,
		'//evil.test'             => false,
	];

	protected function setUp(): void {
		parent::setUp();

		Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
		Functions\when( 'wp_sanitize_redirect' )->returnArg();
		Functions\when( 'wp_validate_redirect' )->alias(
			fn ( string $url, string $fallback ): string => self::WORDPRESS_ALLOWS[ $url ] ? $url : $fallback
		);
	}

	public function test_a_signed_redirect_on_this_site_is_followed(): void {
		$reply = Responder::success( self::form(), [ 'redirect' => '/thanks' ] );

		$this->assertSame( Reply::OK, $reply->status );
		$this->assertSame( [ 'type' => 'redirect', 'redirect_url' => '/thanks' ], $reply->body );
		$this->assertSame( '/thanks', $reply->redirectUrl() );
	}

	public function test_off_site_urls_are_not_safe(): void {
		$this->assertSame( '', Responder::safeUrl( self::OFF_SITE ) );
		$this->assertSame( '', Responder::safeUrl( '//evil.test' ) );
		$this->assertSame( '', Responder::safeUrl( [ 'https://example.test/' ] ) );
		$this->assertSame( '', Responder::safeUrl( '  ' ) );
		$this->assertSame( self::SITE . '/contact', Responder::safeUrl( self::SITE . '/contact' ) );
	}

	public function test_a_filter_cannot_send_the_visitor_off_site(): void {
		Functions\when( 'wp_kses_post' )->returnArg();
		Filters\expectApplied( 'af/form/ajax/response/post=7' )->once()->andReturn( [ 'type' => 'redirect', 'redirect_url' => self::OFF_SITE ] );

		$reply = Responder::success( self::form(), [ 'redirect' => '/thanks' ] );

		$this->assertSame( '', $reply->redirectUrl() );
		$this->assertSame( 'success_message', $reply->body['type'] );
		$this->assertStringNotContainsString( 'evil.test', json_encode( $reply->body ) );
	}

	public function test_a_filter_can_change_the_redirect_to_another_url_wordpress_allows(): void {
		Filters\expectApplied( 'af/form/ajax/response/post=7' )->once()->andReturn( [ 'type' => 'redirect', 'redirect_url' => self::SITE . '/ok', 'extra' => 1 ] );

		$reply = Responder::success( self::form(), [ 'redirect' => '/thanks' ] );

		$this->assertSame( [ 'type' => 'redirect', 'redirect_url' => self::SITE . '/ok', 'extra' => 1 ], $reply->body );
	}

	public function test_the_key_filter_has_the_last_word_as_in_the_plugin(): void {
		Functions\when( 'wp_kses_post' )->returnArg();
		Filters\expectApplied( 'af/form/ajax/response/post=7' )->once()->andReturn( [ 'type' => 'redirect', 'redirect_url' => self::SITE . '/ok' ] );
		Filters\expectApplied( 'af/form/ajax/response/key=form_contact' )
			->once()
			->with( [ 'type' => 'redirect', 'redirect_url' => self::SITE . '/ok' ], \Mockery::type( 'array' ), [] )
			->andReturn( [ 'type' => 'none' ] );

		$this->assertSame( [ 'type' => 'none' ], Responder::success( self::form(), [] )->body );
	}

	public function test_the_response_filters_get_the_legacy_arguments(): void {
		$form = self::form();

		foreach ( [ 'af/form/ajax/response', 'af/form/ajax/response/post=7', 'af/form/ajax/response/key=form_contact' ] as $hook ) {
			Filters\expectApplied( $hook )->once()->with( \Mockery::type( 'array' ), $form->toArray(), [ 'redirect' => '/thanks' ] );
		}

		Responder::success( $form, [ 'redirect' => '/thanks' ] );
	}

	public function test_without_a_redirect_the_success_message_is_returned(): void {
		Functions\when( 'wp_kses_post' )->returnArg();
		Filters\expectApplied( 'af/form/success_message/key=form_contact' )->once()->andReturn( '<p>Cheers</p>' );

		$reply = Responder::success( self::form(), [ 'redirect' => self::OFF_SITE ], new Submission( self::form(), [], [] ) );

		$this->assertSame(
			[ 'type' => 'success_message', 'success_message' => '<div class="af-success" role="status"><p>Cheers</p></div>' ],
			$reply->body
		);
		$this->assertSame( '', $reply->redirectUrl() );
	}

	public function test_validation_errors_are_plain_text_keyed_by_field(): void {
		$submission = new Submission( self::form(), [], [] );
		$submission->addError( '<strong>Closed</strong> &amp; gone' );
		$submission->addFieldError( 'field_email', 'Not an <em>email</em>' );

		$reply = Responder::invalid( $submission );

		$this->assertSame( Reply::INVALID, $reply->status );
		$this->assertSame(
			'{"errors":{"fields":{"field_email":"Not an email"},"form":["Closed & gone"]}}',
			json_encode( $reply->body )
		);
		$this->assertSame( [ 'Closed & gone', 'Not an email' ], $reply->errorMessages() );
	}

	public function test_a_failure_keeps_the_error_shape_with_no_fields(): void {
		$reply = Responder::failure( Reply::FORBIDDEN, 'Form closed' );

		$this->assertFalse( $reply->succeeded() );
		$this->assertSame( '{"errors":{"fields":{},"form":["Form closed"]}}', json_encode( $reply->body ) );
		$this->assertSame( '', $reply->redirectUrl() );
	}

	private static function form(): Form {
		return new Form( key: 'form_contact', postId: 7, successMessage: 'Thanks' );
	}
}
