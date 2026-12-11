<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use DateTimeImmutable;
use DateTimeZone;
use ReflectionProperty;
use Tomorrow\Forms\AfterResponse;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\FormRepository;
use Tomorrow\Forms\Forms;
use Tomorrow\Forms\Preview\Access;
use Tomorrow\Forms\Preview\AdminLinks;
use Tomorrow\Forms\Preview\Lifted;
use Tomorrow\Forms\Preview\Page;
use Tomorrow\Forms\Preview\Preview;
use Tomorrow\Forms\Preview\Submissions;
use Tomorrow\Forms\SignedArgs;
use Tomorrow\Forms\Submission;
use Tomorrow\Forms\SubmissionController;
use Tomorrow\Forms\SubmissionPipeline;
use Tomorrow\Tests\TestCase;
use WP_REST_Request;

class PreviewTest extends TestCase {

	const POST_ID = 7;

	const KEY = 'form_contact';

	const NONCE = 'good-nonce';

	const FIELDS = [
		[
			'key'      => 'field_name',
			'name'     => 'name',
			'label'    => 'Name',
			'type'     => 'text',
			'required' => 1,
		],
	];

	private bool $can_edit = true;

	public static function setUpBeforeClass(): void {
		require_once dirname( __DIR__ ) . '/stubs/rest.php';
	}

	protected function setUp(): void {
		parent::setUp();

		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( 'wp_salt' )->justReturn( 'salt' );
		Functions\when( 'is_user_logged_in' )->justReturn( true );
		Functions\when( 'get_post_type' )->alias( fn ( $post_id ) => self::POST_ID === $post_id ? 'af_form' : 'post' );
		Functions\when( 'current_user_can' )->alias( fn ( $capability, $post_id ) => $this->can_edit && 'edit_post' === $capability && self::POST_ID === $post_id );
		Functions\when( 'wp_verify_nonce' )->alias( fn ( $nonce, $action ) => self::NONCE === $nonce && 'tomorrow_form_preview_' . self::POST_ID === $action ? 1 : false );
	}

	protected function tearDown(): void {
		new ReflectionProperty( Page::class, 'form' )->setValue( null, null );
		new ReflectionProperty( Forms::class, 'submission' )->setValue( null, null );
		AfterResponse::dispatch();

		parent::tearDown();
	}

	public function test_a_logged_out_visitor_cannot_open_a_preview(): void {
		Functions\when( 'is_user_logged_in' )->justReturn( false );

		$this->assertSame( Access::LoggedOut, Access::check( self::POST_ID, self::NONCE ) );
	}

	public function test_only_form_posts_can_be_previewed(): void {
		$this->assertSame( Access::Missing, Access::check( 99, self::NONCE ) );
		$this->assertSame( Access::NOT_FOUND, Access::Missing->status() );
	}

	public function test_a_user_who_cannot_edit_the_form_is_refused(): void {
		$this->can_edit = false;

		$this->assertSame( Access::Forbidden, Access::check( self::POST_ID, self::NONCE ) );
		$this->assertSame( Access::FORBIDDEN, Access::Forbidden->status() );
	}

	public function test_a_bad_nonce_is_refused(): void {
		$this->assertSame( Access::Expired, Access::check( self::POST_ID, 'forged' ) );
		$this->assertSame( Access::FORBIDDEN, Access::Expired->status() );
	}

	public function test_an_editor_with_a_valid_link_may_preview(): void {
		$this->assertSame( Access::Allowed, Access::check( self::POST_ID, self::NONCE ) );
	}

	public function test_the_preview_url_carries_the_form_and_a_nonce_for_it(): void {
		Functions\when( 'home_url' )->justReturn( 'https://example.test/' );
		Functions\when( 'add_query_arg' )->alias( fn ( array $args, string $url ) => $url . '?' . http_build_query( $args ) );
		Functions\expect( 'wp_create_nonce' )->once()->with( 'tomorrow_form_preview_7' )->andReturn( 'abc123' );

		$this->assertSame( 'https://example.test/?tomorrow_form_preview=7&_wpnonce=abc123', Preview::url( self::POST_ID ) );
	}

	public function test_requests_without_a_preview_are_left_alone(): void {
		Functions\expect( 'wp_die' )->never();
		Functions\expect( 'auth_redirect' )->never();
		Filters\expectAdded( 'template_include' )->never();

		$_GET = [ Preview::QUERY_VAR => [ '7' ] ];

		Page::serve();

		$_GET = [];
	}

	public function test_a_refused_preview_dies_with_its_status(): void {
		Functions\expect( 'wp_die' )->once()->with( 'This preview link has expired. Open the preview again from the form.', 'Form preview', [ 'response' => 403 ] );
		Filters\expectAdded( 'template_include' )->never();

		$_GET = [ Preview::QUERY_VAR => '7', Preview::NONCE_PARAM => 'forged' ];

		Functions\when( 'wp_unslash' )->returnArg();
		Functions\when( 'sanitize_text_field' )->returnArg();

		Page::serve();

		$_GET = [];
	}

	public function test_a_logged_out_preview_goes_to_the_login_screen(): void {
		Functions\when( 'is_user_logged_in' )->justReturn( false );
		Functions\when( 'wp_unslash' )->returnArg();
		Functions\when( 'sanitize_text_field' )->returnArg();
		Functions\expect( 'auth_redirect' )->once();
		Functions\expect( 'wp_die' )->never();

		$_GET = [ Preview::QUERY_VAR => '7', Preview::NONCE_PARAM => self::NONCE ];

		Page::serve();

		$_GET = [];
	}

	public function test_the_previewed_form_is_signed_as_a_preview_without_its_redirect(): void {
		$this->preview( self::form() );

		$signed = Page::sign( [ 'redirect' => '/thanks/', 'honeypot' => true ], self::form()->toArray() );

		$this->assertSame( self::POST_ID, $signed[ Preview::SIGNED_ARG ] );
		$this->assertNull( $signed['redirect'] );
		$this->assertTrue( $signed['honeypot'] );
	}

	public function test_a_preview_mark_passed_to_any_other_render_is_stripped(): void {
		$signed = [ Preview::SIGNED_ARG => self::POST_ID, 'redirect' => '/thanks/' ];

		$this->assertSame( [ 'redirect' => '/thanks/' ], Page::sign( $signed, self::form()->toArray() ) );

		$this->preview( self::form() );

		$this->assertSame( [ 'redirect' => '/thanks/' ], Page::sign( $signed, [ 'key' => 'form_newsletter' ] ) );
	}

	public function test_the_preview_mark_cannot_be_stripped_from_the_token(): void {
		$token           = SignedArgs::encode( self::KEY, [ Preview::SIGNED_ARG => self::POST_ID, 'a' => 1 ] );
		[ , $signature ] = explode( '.', $token );
		$stripped        = rtrim( strtr( base64_encode( json_encode( [ 'a' => 1 ] ) ), '+/', '-_' ), '=' );

		$this->assertSame( self::POST_ID, SignedArgs::decode( self::KEY, $token )[ Preview::SIGNED_ARG ] );
		$this->assertNull( SignedArgs::decode( self::KEY, $stripped . '.' . $signature ) );
	}

	public function test_only_the_previewed_form_renders_past_its_restrictions(): void {
		$restricted = [ 'key' => self::KEY, 'restrictions' => [ 'entries' => false, 'user' => [ 'message' => 'Log in' ], 'schedule' => false ] ];
		$other      = [ 'key' => 'form_newsletter' ] + $restricted;

		$this->assertSame( $restricted, Page::lift( $restricted ) );

		$this->preview( self::form() );

		$this->assertSame( Form::NO_RESTRICTIONS, Page::lift( $restricted )['restrictions'] );
		$this->assertSame( $other, Page::lift( $other ) );
	}

	public function test_notes_name_each_restriction_a_visitor_would_meet(): void {
		Functions\when( 'wp_timezone' )->alias( fn () => new DateTimeZone( 'Pacific/Auckland' ) );
		Functions\when( 'current_datetime' )->alias( fn () => new DateTimeImmutable( '2026-06-15 12:00:00', new DateTimeZone( 'Pacific/Auckland' ) ) );

		$GLOBALS['wpdb'] = new class() {
			public string $posts = 'wp_posts';
			public string $postmeta = 'wp_postmeta';

			public function prepare( string $query ): string {
				return $query;
			}

			public function get_var(): int {
				return 3;
			}
		};

		$form = new Form( key: self::KEY, restrictions: [
			'entries'  => [ 'max_entries' => 3, 'message' => '<p>Full up</p>' ],
			'user'     => [ 'message' => '' ],
			'schedule' => [ 'start' => '2026-07-01 00:00:00', 'end' => '', 'message_before' => 'Opens in July', 'message_after' => '' ],
		] );

		$this->assertSame(
			[
				'Entry limit reached. Visitors see: Full up',
				'Login required. Logged-out visitors see: This form is not available.',
				'Outside the form’s schedule. Visitors see: Opens in July',
			],
			Lifted::notes( $form )
		);
		$this->assertSame( [], Lifted::notes( self::form() ) );

		unset( $GLOBALS['wpdb'] );
	}

	public function test_the_banner_says_nothing_is_saved_or_sent(): void {
		$this->preview( self::form() );

		ob_start();
		Page::printBanner();
		$banner = (string) ob_get_clean();

		$this->assertStringContainsString( 'Preview: submissions are not saved or sent.', $banner );
	}

	public function test_the_template_is_the_plugins_unless_a_theme_returns_a_readable_one(): void {
		$default = Forms::path( Page::TEMPLATE );
		$theme   = __FILE__;

		$this->assertSame( $default, Page::template() );

		Filters\expectApplied( Preview::TEMPLATE_FILTER )->once()->andReturn( $theme );
		$this->assertSame( $theme, Page::template() );

		Filters\expectApplied( Preview::TEMPLATE_FILTER )->once()->andReturn( '/nowhere/preview.php' );
		$this->assertSame( $default, Page::template() );
	}

	public function test_a_preview_post_reaches_the_draft_form_for_an_editor(): void {
		$draft = new Form( key: self::KEY, postId: self::POST_ID, restrictions: [ 'entries' => false, 'user' => [ 'message' => 'Log in' ], 'schedule' => false ] );

		$this->repository( $draft );

		$found = Submissions::find( null, self::KEY, self::request( [ Preview::SIGNED_ARG => self::POST_ID ] ) );

		$this->assertSame( self::POST_ID, $found->postId );
		$this->assertSame( Form::NO_RESTRICTIONS, $found->restrictions );
	}

	public function test_a_preview_post_from_someone_who_cannot_edit_gets_only_the_published_form(): void {
		$this->can_edit = false;
		$published      = self::form();

		$this->assertSame( $published, Submissions::find( $published, self::KEY, self::request( [ Preview::SIGNED_ARG => self::POST_ID ] ) ) );
		$this->assertNull( Submissions::find( null, self::KEY, self::request( [ Preview::SIGNED_ARG => self::POST_ID ] ) ) );
	}

	public function test_an_unmarked_or_mismatched_post_gets_the_published_form(): void {
		$this->repository( new Form( key: 'form_other', postId: self::POST_ID ) );

		$this->assertNull( Submissions::find( null, self::KEY, self::request( [] ) ) );
		$this->assertNull( Submissions::find( null, self::KEY, self::request( [ Preview::SIGNED_ARG => self::POST_ID ] ) ) );
		$this->assertNull( Submissions::find( null, self::KEY, new WP_REST_Request( [], [ '_args' => 'forged.token' ] ) ) );
	}

	public function test_a_preview_submission_is_rechecked_for_the_capability(): void {
		$this->can_edit = false;

		$submission = new Submission( self::form(), [ Preview::SIGNED_ARG => self::POST_ID ], [] );
		Forms::begin( $submission );

		Submissions::guard();

		$this->assertCount( 1, $submission->errors );
	}

	public function test_an_editors_preview_submission_passes_the_guard(): void {
		$submission = new Submission( self::form(), [ Preview::SIGNED_ARG => self::POST_ID ], [] );
		Forms::begin( $submission );

		Submissions::guard();

		$this->assertSame( [], $submission->errors );
	}

	public function test_a_preview_submission_validates_but_saves_and_sends_nothing(): void {
		$this->stubValidation();

		Actions\expectDone( 'af/form/validate' )->once();
		Actions\expectDone( 'af/form/before_submission' )->never();
		Actions\expectDone( 'af/form/submission' )->never();
		Actions\expectDone( 'af/form/entry_created' )->never();
		Actions\expectDone( AfterResponse::HOOK )->never();
		Functions\expect( 'media_handle_sideload' )->never();
		Functions\expect( 'wp_insert_post' )->never();
		Functions\expect( 'wp_mail' )->never();

		$submission = SubmissionPipeline::run( self::form(), [ Preview::SIGNED_ARG => self::POST_ID ], self::FIELDS, [ 'field_name' => 'Nick' ] );

		$this->assertFalse( $submission->failed() );
		$this->assertNull( $submission->entryId );
		$this->assertNull( new ReflectionProperty( AfterResponse::class, 'queued' )->getValue() );
	}

	public function test_a_preview_submission_still_reports_invalid_fields(): void {
		$this->stubValidation();

		$submission = SubmissionPipeline::run( self::form(), [ Preview::SIGNED_ARG => self::POST_ID ], self::FIELDS, [ 'field_name' => '' ] );

		$this->assertSame( [ 'field_name' => 'Name is required' ], $submission->fieldErrors );
	}

	public function test_an_editor_can_submit_a_draft_forms_preview_and_gets_its_success_message(): void {
		$this->stubValidation();
		$this->repository( new Form( key: self::KEY, postId: self::POST_ID, successMessage: 'Thanks' ) );

		Functions\when( 'wp_cache_get' )->justReturn( false );
		Functions\when( 'get_posts' )->justReturn( [] );
		Functions\when( 'wp_kses_post' )->returnArg();
		Functions\when( 'acf_get_field_groups' )->justReturn( [
			[ 'key' => 'group_a', 'location' => [ [ [ 'param' => 'af_form', 'operator' => '==', 'value' => self::KEY ] ] ] ],
		] );
		Functions\when( 'acf_get_fields' )->justReturn( self::FIELDS );
		Filters\expectApplied( 'tomorrow/forms/request_form' )->once()->andReturnUsing( [ Submissions::class, 'find' ] );

		Actions\expectDone( SubmissionPipeline::VERIFY_HOOK )->once()->whenHappen( [ Submissions::class, 'guard' ] );
		Actions\expectDone( 'af/form/submission' )->never();
		Actions\expectDone( AfterResponse::HOOK )->never();

		$token    = SignedArgs::encode( self::KEY, [ Preview::SIGNED_ARG => self::POST_ID, '_fields' => [ 'field_name' ] ] );
		$response = SubmissionController::submit( new WP_REST_Request( [ 'key' => self::KEY ], [ '_args' => $token, 'acf' => [ 'field_name' => 'Ada' ] ] ) );

		$this->assertSame( 200, $response->status );
		$this->assertStringContainsString( 'Thanks', $response->data['success_message'] );
	}

	public function test_the_forms_list_and_publish_box_link_to_the_preview(): void {
		Functions\when( 'home_url' )->justReturn( 'https://example.test/' );
		Functions\when( 'wp_create_nonce' )->justReturn( 'abc123' );
		Functions\when( 'add_query_arg' )->alias( fn ( array $args, string $url ) => $url . '?' . http_build_query( $args ) );

		$form    = (object) [ 'ID' => self::POST_ID, 'post_type' => 'af_form', 'post_status' => 'draft' ];
		$actions = AdminLinks::rowAction( [ 'edit' => 'Edit' ], $form );

		$this->assertStringContainsString( 'href="https://example.test/?tomorrow_form_preview=7&_wpnonce=abc123"', $actions['preview'] );
		$this->assertStringContainsString( 'target="_blank"', $actions['preview'] );

		ob_start();
		AdminLinks::publishButton( $form );
		$this->assertStringContainsString( 'class="preview button"', (string) ob_get_clean() );
	}

	public function test_no_preview_link_for_other_posts_unsaved_forms_or_non_editors(): void {
		$actions = [ 'edit' => 'Edit' ];

		$this->assertSame( $actions, AdminLinks::rowAction( $actions, (object) [ 'ID' => self::POST_ID, 'post_type' => 'page', 'post_status' => 'publish' ] ) );
		$this->assertSame( $actions, AdminLinks::rowAction( $actions, (object) [ 'ID' => self::POST_ID, 'post_type' => 'af_form', 'post_status' => 'trash' ] ) );

		$this->expectOutputString( '' );
		AdminLinks::publishButton( (object) [ 'ID' => self::POST_ID, 'post_type' => 'af_form', 'post_status' => 'auto-draft' ] );

		$this->can_edit = false;
		$this->assertSame( $actions, AdminLinks::rowAction( $actions, (object) [ 'ID' => self::POST_ID, 'post_type' => 'af_form', 'post_status' => 'publish' ] ) );
	}

	private function preview( Form $form ): void {
		new ReflectionProperty( Page::class, 'form' )->setValue( null, $form );
	}

	private function repository( Form $form ): void {
		Functions\when( 'get_post' )->alias( fn ( $post_id ) => self::POST_ID === $post_id ? (object) [ 'ID' => self::POST_ID, 'post_type' => 'af_form', 'post_title' => '' ] : null );
		Functions\when( 'get_post_meta' )->justReturn( $form->key );
		Functions\when( 'get_field' )->justReturn( false );
		Functions\when( 'wp_parse_args' )->alias( fn ( $args, $defaults ) => array_merge( $defaults, $args ) );
		Filters\expectApplied( 'af/form/from_post' )->andReturnUsing( fn ( array $legacy ) => $form->toArray() );
	}

	private function stubValidation(): void {
		Functions\when( 'acf_format_value' )->returnArg();
		Functions\when( 'acf_flush_value_cache' )->justReturn();
		Functions\when( 'acf_reset_validation_errors' )->justReturn();
		Functions\when( 'acf_get_validation_errors' )->justReturn( false );
		Functions\when( 'acf_validate_value' )->justReturn( true );
	}

	private static function request( array $args ): WP_REST_Request {
		return new WP_REST_Request( [ 'key' => self::KEY ], [ '_args' => SignedArgs::encode( self::KEY, $args ) ] );
	}

	private static function form(): Form {
		return new Form( key: self::KEY, postId: self::POST_ID );
	}
}
