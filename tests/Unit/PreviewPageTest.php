<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\FormRepository;
use Tomorrow\Forms\Preview\Page;
use Tomorrow\Forms\Preview\Preview;
use Tomorrow\Forms\Renderer;
use Tomorrow\Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
class PreviewPageTest extends TestCase {

	const POST_ID = 7;

	protected function setUp(): void {
		parent::setUp();

		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		Functions\when( 'is_user_logged_in' )->justReturn( true );
		Functions\when( 'get_post_type' )->justReturn( 'af_form' );
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'wp_verify_nonce' )->justReturn( 1 );
		Functions\when( 'wp_unslash' )->returnArg();
		Functions\when( 'sanitize_text_field' )->returnArg();
		Functions\when( 'plugins_url' )->alias( fn ( $path ) => 'https://example.test/wp-content/plugins/tomorrow-forms/' . $path );

		$_GET = [ Preview::QUERY_VAR => (string) self::POST_ID, Preview::NONCE_PARAM => 'nonce' ];
	}

	protected function tearDown(): void {
		$_GET = [];

		parent::tearDown();
	}

	public function test_an_allowed_preview_renders_the_form_privately_into_the_preview_template(): void {
		$form = new Form( key: 'form_contact', postId: self::POST_ID, title: 'Contact' );

		Mockery::mock( 'alias:' . FormRepository::class )->shouldReceive( 'find' )->with( self::POST_ID )->andReturn( $form );
		Mockery::mock( 'alias:' . Renderer::class )->shouldReceive( 'render' )->once()->with( self::POST_ID )->andReturn( '<form></form>' );

		Functions\expect( 'nocache_headers' )->once();
		Functions\expect( 'wp_enqueue_style' )->once()->with( Page::STYLE_HANDLE, Mockery::pattern( '/preview\.css$/' ), [], Mockery::type( 'string' ) );
		Functions\expect( 'wp_die' )->never();
		Filters\expectAdded( 'wp_robots' )->once()->with( 'wp_robots_no_robots' );
		Filters\expectAdded( 'template_include' )->once()->with( [ Page::class, 'template' ], Preview::LAST );
		Actions\expectAdded( 'wp_footer' )->once()->with( [ Page::class, 'printBanner' ] );

		Page::serve();

		$this->assertSame( '<form></form>', Page::form() );
		$this->assertSame( 'Preview: Contact', Page::title() );
		$this->assertTrue( defined( 'DONOTCACHEPAGE' ) );
	}

	public function test_a_form_post_without_a_form_is_not_found(): void {
		Mockery::mock( 'alias:' . FormRepository::class )->shouldReceive( 'find' )->andReturn( null );

		Functions\expect( 'wp_die' )->once()->with( 'This form does not exist.', 'Form preview', [ 'response' => 404 ] );
		Filters\expectAdded( 'template_include' )->never();

		Page::serve();
	}
}
