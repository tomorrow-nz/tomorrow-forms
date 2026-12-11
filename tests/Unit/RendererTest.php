<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use DOMDocument;
use DOMXPath;
use Mockery;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use ReflectionProperty;
use Timber\Loader;
use Tomorrow\Forms\FieldType;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\FormRepository;
use Tomorrow\Forms\Forms;
use Tomorrow\Forms\Renderer;
use Tomorrow\Forms\Restrictions;
use Tomorrow\Forms\SignedArgs;
use Tomorrow\Forms\ValidationNotice;
use Tomorrow\Tests\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
class RendererTest extends TestCase {

	private array $options = [];

	const FORM_KEY = 'form_contact';

	const PAGE_URL = 'https://example.test/contact/?a=1&b=2';

	private array $fields = [];

	private ?string $restriction = null;

	private array $enqueued = [];

	private array $styles = [];

	private bool $head_printed = false;

	protected function setUp(): void {
		parent::setUp();

		if ( ! defined( 'WP_CONTENT_DIR' ) ) {
			define( 'WP_CONTENT_DIR', dirname( Forms::path() ) );
		}

		$this->stubWordPress();
		$this->stubCollaborators();

		Functions\when( 'get_field' )->alias( fn( string $name ) => $this->options[ $name ] ?? null );
	}

	public function test_the_form_says_how_a_failed_submit_is_announced(): void {
		$form = $this->query( Renderer::render( self::FORM_KEY ), '//form' )->item( 0 );

		$this->assertSame( 'toast', $form->getAttribute( 'data-validation' ) );
		$this->assertSame( 'There are %d problems with this form.', $form->getAttribute( 'data-problems-many' ) );

		$this->options = [
			'af_validation_display'      => 'bar',
			'af_validation_message_many' => ' Please fix %d fields. ',
		];

		$form = $this->query( Renderer::render( self::FORM_KEY ), '//form' )->item( 0 );

		$this->assertSame( 'bar', $form->getAttribute( 'data-validation' ) );
		$this->assertSame( 'There is 1 problem with this form.', $form->getAttribute( 'data-problems-one' ) );
		$this->assertSame( 'Please fix %d fields.', $form->getAttribute( 'data-problems-many' ) );
	}

	public function test_a_forms_own_validation_settings_beat_the_sites(): void {
		$this->options = [ 'af_validation_display' => 'bar', 'af_validation_message_one' => 'Site says one.' ];

		$own = ValidationNotice::attributes( Form::fromArray( [
			'key'        => self::FORM_KEY,
			'validation' => [ 'display' => 'toast', 'one' => '', 'many' => 'Fix %d things.' ],
		] ) );

		$this->assertSame( 'toast', $own['data-validation'] );
		$this->assertSame( 'Site says one.', $own['data-problems-one'] );
		$this->assertSame( 'Fix %d things.', $own['data-problems-many'] );

		$inherited = ValidationNotice::attributes( Form::fromArray( [ 'key' => self::FORM_KEY, 'validation' => [ 'display' => '' ] ] ) );

		$this->assertSame( 'bar', $inherited['data-validation'] );
	}

	public function test_unknown_form_renders_nothing(): void {
		$this->assertSame( '', Renderer::render( 'form_missing' ) );
	}

	public function test_shortcode_needs_a_form_and_passes_the_other_attributes_on(): void {
		$this->assertSame( '', Renderer::shortcode( '' ) );

		$html = Renderer::shortcode( [ 'form' => self::FORM_KEY, 'submit_text' => 'Send it', 'honeypot' => 'false' ] );

		$this->assertSame( 'Send it', trim( $this->query( $html, '//button[@type="submit"]' )->item( 0 )->textContent ) );
		$this->assertCount( 0, $this->query( $html, '//input[@name="email_for_non_humans"]' ) );
	}

	public function test_render_action_echoes_the_form(): void {
		ob_start();
		Renderer::output( self::FORM_KEY, [] );

		$this->assertStringContainsString( '<form', ob_get_clean() );
	}

	public function test_form_element_posts_to_the_rest_route(): void {
		$form = $this->query( Renderer::render( self::FORM_KEY ), '//form' )->item( 0 );

		$this->assertSame( 'af-form acf-form', $form->getAttribute( 'class' ) );
		$this->assertSame( self::FORM_KEY, $form->getAttribute( 'id' ) );
		$this->assertSame( self::FORM_KEY, $form->getAttribute( 'data-key' ) );
		$this->assertSame( 'post', $form->getAttribute( 'method' ) );
		$this->assertSame( 'https://example.test/wp-json/tomorrow/v1/forms/form_contact', $form->getAttribute( 'action' ) );
		$this->assertSame( 'multipart/form-data', $form->getAttribute( 'enctype' ) );
		$this->assertTrue( $form->hasAttribute( 'novalidate' ) );
		$this->assertFalse( $form->hasAttribute( 'data-nonce' ) );
	}

	public function test_hidden_inputs_carry_a_valid_token_and_the_origin(): void {
		$html  = Renderer::render( self::FORM_KEY, [ 'redirect' => '/thanks/', 'exclude_fields' => 'phone, field_fax', 'licensee' => 7 ] );
		$token = $this->query( $html, '//input[@name="_args"]' )->item( 0 )->getAttribute( 'value' );
		$args  = SignedArgs::decode( self::FORM_KEY, $token );

		$this->assertSame( '/thanks/', $args['redirect'] );
		$this->assertSame( [ 'phone', 'field_fax' ], $args['exclude_fields'] );
		$this->assertSame( 7, $args['licensee'] );
		$this->assertTrue( $args['honeypot'] );
		$this->assertArrayNotHasKey( 'echo', $args );
		$this->assertSame( self::PAGE_URL, $this->query( $html, '//input[@name="_origin"]' )->item( 0 )->getAttribute( 'value' ) );
	}

	public function test_honeypot_is_off_screen_and_hidden_from_assistive_tech(): void {
		$html  = Renderer::render( self::FORM_KEY );
		$input = $this->query( $html, '//input[@name="email_for_non_humans"]' )->item( 0 );

		$this->assertSame( '-1', $input->getAttribute( 'tabindex' ) );
		$this->assertSame( 'true', $input->parentNode->getAttribute( 'aria-hidden' ) );
		$this->assertStringContainsString( 'left:-9999px', $input->parentNode->getAttribute( 'style' ) );
	}

	public function test_title_and_description_are_opt_in_and_escaped(): void {
		$html = Renderer::render( self::FORM_KEY );

		$this->assertStringNotContainsString( 'af-title', $html );
		$this->assertStringNotContainsString( 'af-description', $html );

		$html = Renderer::render( self::FORM_KEY, [ 'display_title' => true, 'display_description' => true ] );

		$this->assertStringContainsString( '<h1 class="af-title">Contact &lt;us&gt;</h1>', $html );
		$this->assertStringContainsString( '<div class="af-description">Say <strong>hi</strong>x</div>', $html );
	}

	public function test_restriction_message_replaces_the_fields(): void {
		$this->restriction = 'Sorry, <strong>closed</strong>.';
		$this->fields      = [ $this->field() ];

		$html = Renderer::render( self::FORM_KEY );

		$this->assertStringContainsString( '<div class="af-restricted-message">Sorry, <strong>closed</strong>.</div>', $html );
		$this->assertCount( 0, $this->query( $html, '//input' ) );
		$this->assertCount( 0, $this->query( $html, '//button' ) );
	}

	public function test_a_second_instance_of_a_form_gets_its_own_ids(): void {
		$this->fields = [
			$this->field( [ 'instructions' => 'Help' ] ),
			$this->field( [ 'key' => 'field_pick', 'name' => 'pick', 'type' => 'radio', 'choices' => [ 'a' => 'A' ] ] ),
		];

		$first  = Renderer::render( self::FORM_KEY );
		$second = Renderer::render( self::FORM_KEY );
		$third  = Renderer::render( self::FORM_KEY, [ 'id' => 'sidebar-contact' ] );

		$this->assertCount( 1, $this->query( $first, '//form[@id="form_contact"]//input[@id="acf-field_name"]' ) );
		$this->assertCount( 1, $this->query( $first, '//input[@id="af_email_for_non_humans_form_contact"]' ) );

		$input = $this->query( $second, '//form[@id="form_contact-2"]//input[@id="acf-field_name-2"]' )->item( 0 );

		$this->assertSame( 'acf[field_name]', $input->getAttribute( 'name' ) );
		$this->assertSame( 'acf-field_name-2-instructions acf-field_name-2-error', $input->getAttribute( 'aria-describedby' ) );
		$this->assertCount( 1, $this->query( $second, '//label[@for="acf-field_name-2"]' ) );
		$this->assertCount( 1, $this->query( $second, '//p[@id="acf-field_name-2-instructions"]' ) );
		$this->assertCount( 1, $this->query( $second, '//p[@id="acf-field_name-2-error"]' ) );
		$this->assertCount( 1, $this->query( $second, '//label[@for="acf-field_pick-2-0"]/input[@id="acf-field_pick-2-0"]' ) );
		$this->assertCount( 1, $this->query( $second, '//label[@for="af_email_for_non_humans_form_contact-2"]' ) );
		$this->assertCount( 0, $this->query( $second, '//*[@id="acf-field_name" or @id="acf-field_name-error" or @id="form_contact"]' ) );

		$this->assertCount( 1, $this->query( $third, '//form[@id="sidebar-contact"]//input[@id="acf-field_name-3"]' ) );
	}

	public function test_a_logged_in_native_post_carries_the_rest_nonce(): void {
		$this->assertCount( 0, $this->query( Renderer::render( self::FORM_KEY ), '//input[@name="_wpnonce"]' ) );

		Functions\when( 'is_user_logged_in' )->justReturn( true );
		Functions\when( 'wp_create_nonce' )->alias( fn( string $action ) => "nonce-for-{$action}" );

		$html = Renderer::render( self::FORM_KEY );

		$this->assertSame( 'nonce-for-wp_rest', $this->query( $html, '//input[@type="hidden"][@name="_wpnonce"]' )->item( 0 )->getAttribute( 'value' ) );
		$this->assertSame( 'nonce-for-wp_rest', $this->query( $html, '//form' )->item( 0 )->getAttribute( 'data-nonce' ) );
	}

	public function test_password_values_stay_out_of_the_token(): void {
		$this->fields = [ $this->field(), $this->field( [ 'key' => 'field_pass', 'name' => 'pass', 'type' => 'password' ] ) ];

		$html  = Renderer::render( self::FORM_KEY, [ 'values' => [ 'name' => 'Ada', 'pass' => 'hunter2', 'field_pass' => 'hunter3' ] ] );
		$token = $this->query( $html, '//input[@name="_args"]' )->item( 0 )->getAttribute( 'value' );

		$this->assertSame( [ 'name' => 'Ada' ], SignedArgs::decode( self::FORM_KEY, $token )['values'] );
		$this->assertStringNotContainsString( 'hunter', $html );
	}

	public function test_the_token_lists_the_fields_this_render_showed(): void {
		$this->fields = [
			$this->field( [ 'key' => 'field_staff', 'name' => 'staff_notes' ] ),
			$this->field(),
			$this->field( [ 'key' => 'field_email', 'name' => 'email' ] ),
		];

		Filters\expectApplied( 'af/field/before_render/name=staff_notes' )->andReturn( false );
		Filters\expectApplied( 'af/form/args' )->andReturnUsing( fn( array $args ) => [ '_fields' => [ 'field_staff' ] ] + $args );

		$html  = Renderer::render( self::FORM_KEY );
		$token = $this->query( $html, '//input[@name="_args"]' )->item( 0 )->getAttribute( 'value' );

		$this->assertSame( [ 'field_email', 'field_name' ], SignedArgs::decode( self::FORM_KEY, $token )['_fields'] );
	}

	public function test_integrations_can_sign_what_this_render_requires(): void {
		$this->fields = [ $this->field() ];

		Filters\expectApplied( 'af/form/before_render' )->andReturnUsing( fn( array $form ) => [ 'recaptcha' => true ] + $form );
		Filters\expectApplied( 'tomorrow/forms/signed_args' )
			->once()
			->with( Mockery::type( 'array' ), Mockery::on( fn( array $form ) => true === $form['recaptcha'] ) )
			->andReturnUsing( fn( array $signed ) => [ '_recaptcha' => true, '_fields' => [] ] + $signed );

		$html  = Renderer::render( self::FORM_KEY );
		$token = $this->query( $html, '//input[@name="_args"]' )->item( 0 )->getAttribute( 'value' );
		$args  = SignedArgs::decode( self::FORM_KEY, $token );

		$this->assertTrue( $args['_recaptcha'] );
		$this->assertSame( [ 'field_name' ], $args['_fields'] );
	}

	public function test_scripts_are_enqueued_for_the_form_as_filtered_for_this_render(): void {
		Filters\expectApplied( 'af/form/before_render' )->andReturnUsing( fn( array $form ) => [ 'recaptcha' => true ] + $form );
		Actions\expectDone( 'af/form/enqueue' )->once()->with( Mockery::on( fn( array $form ) => true === ( $form['recaptcha'] ?? null ) ), [] );

		Renderer::render( self::FORM_KEY );
	}

	public function test_a_required_unsupported_field_closes_the_form(): void {
		$this->fields = [ $this->field(), $this->field( [ 'key' => 'field_consent', 'name' => 'consent', 'label' => 'Consent <b>', 'type' => 'gallery', 'required' => 1 ] ) ];

		$html = Renderer::render( self::FORM_KEY );

		$this->assertStringContainsString( '<div class="af-restricted-message">This form is not available.</div>', $html );
		$this->assertCount( 0, $this->query( $html, '//input' ) );
		$this->assertCount( 0, $this->query( $html, '//button' ) );

		Functions\when( 'current_user_can' )->justReturn( true );

		$html = Renderer::render( self::FORM_KEY );

		$this->assertStringContainsString( 'Consent &lt;b&gt; (field_consent, gallery)', $html );
		$this->assertCount( 0, $this->query( $html, '//input' ) );
	}

	public function test_text_field_markup(): void {
		$this->fields = [
			$this->field( [
				'required'     => 1,
				'placeholder'  => 'Jane "JD" Doe',
				'instructions' => 'Your full name',
				'wrapper'      => [ 'width' => '50', 'class' => '', 'id' => '' ],
			] ),
		];

		$html    = Renderer::render( self::FORM_KEY );
		$wrapper = $this->query( $html, '//div[@data-key="field_name"]' )->item( 0 );
		$input   = $this->query( $html, '//input[@id="acf-field_name"]' )->item( 0 );

		$this->assertSame( '-c0 af-field af-field-type-text af-field-name acf-field acf-field-text acf-field-name af-field-required', $wrapper->getAttribute( 'class' ) );
		$this->assertSame( 'width:50%', $wrapper->getAttribute( 'style' ) );
		$this->assertSame( 'name', $wrapper->getAttribute( 'data-name' ) );
		$this->assertSame( 'text', $wrapper->getAttribute( 'data-type' ) );

		$this->assertSame( 'acf[field_name]', $input->getAttribute( 'name' ) );
		$this->assertSame( 'Jane "JD" Doe', $input->getAttribute( 'placeholder' ) );
		$this->assertTrue( $input->hasAttribute( 'required' ) );
		$this->assertSame( 'acf-field_name-instructions acf-field_name-error', $input->getAttribute( 'aria-describedby' ) );

		$this->assertCount( 1, $this->query( $html, '//label[@for="acf-field_name"]' ) );
		$this->assertCount( 1, $this->query( $html, '//p[@id="acf-field_name-instructions"]' ) );
		$this->assertTrue( $this->query( $html, '//p[@id="acf-field_name-error"]' )->item( 0 )->hasAttribute( 'hidden' ) );
		$this->assertStringNotContainsString( 'onclick', $html );
	}

	public function test_values_are_escaped(): void {
		$this->fields = [
			$this->field( [ 'default_value' => '"><script>alert(1)</script>' ] ),
			$this->field( [ 'key' => 'field_notes', 'name' => 'notes', 'type' => 'textarea', 'default_value' => '</textarea><script>alert(2)</script>' ] ),
			$this->field( [ 'key' => 'field_pick', 'name' => 'pick', 'type' => 'select', 'choices' => [ '"><b>' => '<i>Label</i>' ] ] ),
		];

		$html = Renderer::render( self::FORM_KEY );

		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringNotContainsString( '<i>Label</i>', $html );
		$this->assertSame( '"><script>alert(1)</script>', $this->query( $html, '//input[@id="acf-field_name"]' )->item( 0 )->getAttribute( 'value' ) );
		$this->assertSame( '</textarea><script>alert(2)</script>', $this->query( $html, '//textarea' )->item( 0 )->textContent );
	}

	public function test_prefill_order_is_default_then_name_then_key_then_filter(): void {
		$this->fields = [ $this->field( [ 'default_value' => 'default' ] ) ];

		$this->assertSame( 'default', $this->renderedValue( [] ) );
		$this->assertSame( 'by name', $this->renderedValue( [ 'values' => [ 'name' => 'by name' ] ] ) );
		$this->assertSame( 'by key', $this->renderedValue( [ 'values' => [ 'name' => 'by name', 'field_name' => 'by key' ] ] ) );

		Filters\expectApplied( 'af/field/prefill_value/key=field_name' )->andReturnUsing( fn( $value ) => $value . ' filtered' );

		$this->assertSame( 'by key filtered', $this->renderedValue( [ 'values' => [ 'field_name' => 'by key' ] ] ) );
	}

	public function test_excluded_fields_are_left_out_by_name_or_key(): void {
		$this->fields = [
			$this->field(),
			$this->field( [ 'key' => 'field_phone', 'name' => 'phone' ] ),
			$this->field( [ 'key' => 'field_fax', 'name' => 'fax' ] ),
		];

		$html = Renderer::render( self::FORM_KEY, [ 'exclude_fields' => 'phone, field_fax' ] );

		$this->assertCount( 1, $this->query( $html, '//div[contains(@class,"af-field ")]' ) );
	}

	public function test_before_render_returning_false_removes_the_field(): void {
		$this->fields = [ $this->field() ];

		Filters\expectApplied( 'af/field/before_render/name=name' )->andReturn( false );

		$this->assertCount( 0, $this->query( Renderer::render( self::FORM_KEY ), '//div[@data-key="field_name"]' ) );
	}

	public function test_unsupported_types_are_skipped_with_a_note_for_editors_only(): void {
		$this->fields = [ $this->field( [ 'type' => 'flexible_content' ] ) ];

		$html = Renderer::render( self::FORM_KEY );

		$this->assertStringNotContainsString( 'repeater', $html );

		Functions\when( 'current_user_can' )->justReturn( true );

		$html = Renderer::render( self::FORM_KEY );

		$this->assertStringContainsString( '<!-- Form field "name" was skipped: the "flexible_content" field type is not supported. -->', $html );
		$this->assertCount( 0, $this->query( $html, '//div[@data-key="field_name"]' ) );
	}

	public function test_a_theme_can_buffer_and_rewrite_a_field_between_its_hooks(): void {
		$this->fields = [ $this->field(), $this->field( [ 'key' => 'field_email', 'name' => 'email', 'type' => 'email' ] ) ];

		Actions\expectDone( 'af/field/before_field/key=field_email' )->whenHappen( fn() => ob_start() );
		Actions\expectDone( 'af/field/after_field/key=field_email' )->whenHappen( function ( array $field ): void {
			echo str_replace( 'id="acf-' . $field['key'] . '"', 'id="acf-' . $field['key'] . '" autocomplete="email"', ob_get_clean() );
		} );

		$html = Renderer::render( self::FORM_KEY );

		$this->assertSame( 'email', $this->query( $html, '//input[@id="acf-field_email"]' )->item( 0 )->getAttribute( 'autocomplete' ) );
		$this->assertFalse( $this->query( $html, '//input[@id="acf-field_name"]' )->item( 0 )->hasAttribute( 'autocomplete' ) );
	}

	public function test_hook_output_lands_in_document_order(): void {
		$this->fields = [ $this->field() ];

		foreach ( [ 'before_title', 'before_fields', 'hidden_fields', 'after_fields', 'after' ] as $hook ) {
			Actions\expectDone( "af/form/{$hook}" )->whenHappen( function () use ( $hook ): void {
				echo "[{$hook}]";
			} );
		}

		Actions\expectDone( 'af/field_group/before_field_group' )->whenHappen( function (): void {
			echo '[before_group]';
		} );

		$html      = Renderer::render( self::FORM_KEY );
		$positions = array_map(
			fn( string $marker ) => strpos( $html, $marker ),
			[ '<form', '[before_title]', '[before_fields]', '[hidden_fields]', '[before_group]', 'data-key="field_name"', '[after_fields]', '<button', '</form>', '[after]' ]
		);

		$sorted = $positions;
		sort( $sorted );

		$this->assertNotContains( false, $positions );
		$this->assertSame( $sorted, $positions );
	}

	public function test_attribute_filters_apply_to_form_field_and_button(): void {
		$this->fields = [ $this->field() ];

		Filters\expectApplied( 'af/form/attributes' )->andReturnUsing( fn( $attributes ) => [ 'data-track' => 'contact' ] + $attributes );
		Filters\expectApplied( 'af/form/field_attributes' )->andReturnUsing( fn( $attributes ) => [ 'data-reveal' => true ] + $attributes );
		Filters\expectApplied( 'af/form/button_attributes' )->andReturnUsing( fn( $attributes ) => [ 'class' => 'btn af-submit-button' ] );

		$html = Renderer::render( self::FORM_KEY );

		$this->assertSame( 'contact', $this->query( $html, '//form' )->item( 0 )->getAttribute( 'data-track' ) );
		$this->assertTrue( $this->query( $html, '//div[@data-key="field_name"]' )->item( 0 )->hasAttribute( 'data-reveal' ) );
		$this->assertSame( 'btn af-submit-button', $this->query( $html, '//button' )->item( 0 )->getAttribute( 'class' ) );
	}

	public function test_instruction_placement_can_be_moved_under_the_field(): void {
		$this->fields = [ $this->field( [ 'instructions' => 'Help' ] ) ];

		$label = $this->query( Renderer::render( self::FORM_KEY ), '//p[@id="acf-field_name-instructions"]' )->item( 0 );

		$this->newPage();

		$field = $this->query( Renderer::render( self::FORM_KEY, [ 'instruction_placement' => 'field' ] ), '//p[@id="acf-field_name-instructions"]' )->item( 0 );

		$this->assertStringContainsString( 'af-label', $label->parentNode->getAttribute( 'class' ) );
		$this->assertStringContainsString( 'af-field ', $field->parentNode->getAttribute( 'class' ) );
		$this->assertSame( 'af-field-instructions -placement-field', $field->getAttribute( 'class' ) );
	}

	public function test_choice_groups_are_labelled_lists_in_acf_markup(): void {
		$this->fields = [
			$this->field( [
				'key'               => 'field_topics',
				'name'              => 'topics',
				'label'             => 'Topics',
				'type'              => 'checkbox',
				'required'          => 1,
				'choices'           => [ 'a' => 'Sheds', 'b' => 'Barns' ],
				'default_value'     => [ 'b' ],
				'conditional_logic' => [ [ [ 'field' => 'field_name', 'operator' => '!=empty' ] ] ],
			] ),
		];

		$html    = Renderer::render( self::FORM_KEY );
		$group   = $this->query( $html, '//div[@data-key="field_topics"]/div[@role="group"]' )->item( 0 );
		$boxes   = $this->query( $html, '//ul[contains(@class,"acf-checkbox-list")]/li/label/input[@type="checkbox"]' );
		$wrapper = $this->query( $html, '//div[@data-key="field_topics"]' )->item( 0 );
		$label   = $this->query( $html, '//div[contains(@class,"acf-label")]/label[@id="acf-field_topics-label"]' )->item( 0 );

		$this->assertSame( 'acf-field_topics-error', $group->getAttribute( 'aria-describedby' ) );
		$this->assertSame( 'acf-field_topics-label', $group->getAttribute( 'aria-labelledby' ) );
		$this->assertStringContainsString( 'Topics', $label->textContent );
		$this->assertCount( 1, $this->query( $html, '//label/span[@role="img"][@aria-label="required"]' ) );
		$this->assertSame( 'af-choice selected', $boxes->item( 1 )->parentNode->getAttribute( 'class' ) );
		$this->assertCount( 2, $boxes );
		$this->assertSame( 'acf[field_topics][]', $boxes->item( 0 )->getAttribute( 'name' ) );
		$this->assertFalse( $boxes->item( 0 )->hasAttribute( 'checked' ) );
		$this->assertTrue( $boxes->item( 1 )->hasAttribute( 'checked' ) );
		$this->assertCount( 1, $this->query( $html, '//label[@for="acf-field_topics-1"]' ) );
		$this->assertSame( '[[{"field":"field_name","operator":"!=empty"}]]', $wrapper->getAttribute( 'data-conditions' ) );
	}

	public function test_every_supported_type_has_a_template_that_renders(): void {
		$this->fields = array_map(
			fn( FieldType $type ) => $this->field( [
				'key'     => "field_{$type->value}",
				'name'    => $type->value,
				'type'    => $type->value,
				'choices' => [ 'a' => 'A', 'Group' => [ 'b' => 'B' ] ],
				'message' => 'Message',
				'prepend' => '$',
				'append'  => 'NZD',
			] ),
			$types = array_filter( FieldType::cases(), fn( FieldType $type ) => ! in_array( $type, [ FieldType::Page, FieldType::Custom ], true ) )
		);

		$html = Renderer::render( self::FORM_KEY );

		foreach ( $types as $type ) {
			$this->assertFileExists( Forms::path( "views/forms/fields/{$type->value}.twig" ) );
			$this->assertCount( 1, $this->query( $html, "//div[@data-key='field_{$type->value}']" ), $type->value );
		}

		$this->assertCount( 1, $this->query( $html, '//input[@type="date"][@name="acf[field_date_picker]"]' ) );
		$this->assertCount( 1, $this->query( $html, '//input[@type="file"][@name="acf[field_file]"]' ) );
		$this->assertCount( 1, $this->query( $html, '//select[@id="acf-field_select"]/optgroup[@label="Group"]/option[@value="b"]' ) );
		$this->assertCount( 1, $this->query( $html, '//input[@type="hidden"][@name="acf[field_true_false]"][@value="0"]' ) );
		$this->assertCount( 1, $this->query( $html, '//input[@type="checkbox"][@id="acf-field_true_false"][@value="1"]' ) );
		$this->assertCount( 1, $this->query( $html, '//input[@type="radio"][@name="acf[field_button_group]"]' ) );
		$this->assertCount( 0, $this->query( $html, '//div[@data-key="field_message"]//label' ) );
	}

	public function test_page_fields_split_the_form_into_steps(): void {
		$this->fields = [
			$this->field( [ 'key' => 'field_intro', 'name' => 'intro' ] ),
			$this->field( [ 'key' => 'field_page_a', 'name' => '', 'type' => 'page', 'label' => 'You & <em>yours</em>', 'show_numbering' => 1, 'next_text' => 'On <b>wards</b>' ] ),
			$this->field(),
			$this->field( [ 'key' => 'field_page_empty', 'name' => '', 'type' => 'page', 'label' => 'Nothing' ] ),
			$this->field( [ 'key' => 'field_page_b', 'name' => '', 'type' => 'page', 'label' => 'Contact' ] ),
			$this->field( [ 'key' => 'field_email', 'name' => 'email', 'type' => 'email' ] ),
		];

		$html  = Renderer::render( self::FORM_KEY );
		$steps = $this->query( $html, '//nav[@class="af-page-wrap"][@hidden]/button[@type="button"][@class="af-page-button"][@disabled]' );

		$this->assertCount( 2, $steps );
		$this->assertSame( [ '0', 'field_page_a' ], [ $steps->item( 0 )->getAttribute( 'data-index' ), $steps->item( 0 )->getAttribute( 'data-key' ) ] );
		$this->assertSame( '2', $this->query( $html, '//button[@data-key="field_page_b"]/span[@class="index"]' )->item( 0 )->textContent );
		$this->assertCount( 1, $this->query( $html, '//button[@data-key="field_page_a"]/span[@class="title"]/em' ) );

		$this->assertFalse( $this->query( $html, '//div[@data-key="field_intro"]' )->item( 0 )->hasAttribute( 'data-page' ) );
		$this->assertSame( '0', $this->query( $html, '//div[@data-key="field_name"]' )->item( 0 )->getAttribute( 'data-page' ) );
		$this->assertSame( '1', $this->query( $html, '//div[@data-key="field_email"]' )->item( 0 )->getAttribute( 'data-page' ) );
		$this->assertCount( 0, $this->query( $html, '//div[contains(@class,"af-field-type-page")]' ) );

		$buttons = $this->query( $html, '//div[contains(@class,"af-submit")]/button' );

		$this->assertSame( [ 'af-previous-button', 'af-next-button', 'acf-button af-submit-button' ], array_map( fn( $button ) => $button->getAttribute( 'class' ), iterator_to_array( $buttons ) ) );
		$this->assertTrue( $buttons->item( 0 )->hasAttribute( 'hidden' ) && $buttons->item( 1 )->hasAttribute( 'hidden' ) );
		$this->assertFalse( $buttons->item( 2 )->hasAttribute( 'hidden' ) );
		$this->assertSame( 'On <b>wards</b>', $buttons->item( 1 )->textContent );
	}

	public function test_a_form_without_pages_has_no_step_buttons(): void {
		$this->fields = [ $this->field(), $this->field( [ 'key' => 'field_total', 'name' => 'total', 'type' => 'calculated' ] ) ];

		$html = Renderer::render( self::FORM_KEY );

		$this->assertCount( 1, $this->query( $html, '//div[contains(@class,"af-submit")]/button' ) );
		$this->assertCount( 0, $this->query( $html, '//nav' ) );
		$this->assertCount( 1, $this->query( $html, '//div[@data-type="calculated"]//div[@class="af-calculated-content"][@aria-live="polite"]' ) );
		$this->assertCount( 0, $this->query( $html, '//div[@data-type="calculated"]//label' ) );
	}

	public function test_script_module_is_enqueued_unless_the_theme_opts_out(): void {
		Renderer::render( self::FORM_KEY );

		Filters\expectApplied( 'tomorrow/forms/enqueue_script' )->andReturn( false );

		Renderer::render( self::FORM_KEY );

		$this->assertCount( 1, $this->enqueued );
		$this->assertSame( 'tomorrow-forms', $this->enqueued[0][0] );
		$this->assertSame( 'https://example.test/wp-content/plugins/tomorrow-forms/assets/forms.js', $this->enqueued[0][1] );
	}

	public function test_stylesheet_is_enqueued_unless_the_theme_opts_out(): void {
		Renderer::render( self::FORM_KEY );

		Filters\expectApplied( 'tomorrow/forms/enqueue_style' )->andReturn( false );

		Renderer::render( self::FORM_KEY );

		$this->assertCount( 1, $this->styles );
		$this->assertSame( 'https://example.test/wp-content/plugins/tomorrow-forms/assets/forms.css', $this->styles[0][1] );
	}

	public function test_form_rendered_after_the_head_carries_the_stylesheet(): void {
		$this->assertStringStartsWith( '<form', trim( Renderer::render( self::FORM_KEY ) ) );

		$this->head_printed = true;

		$this->assertStringStartsWith( '<link rel="stylesheet" id="tomorrow-forms-css">', Renderer::render( self::FORM_KEY ) );
	}

	public function test_library_views_are_the_last_timber_location(): void {
		$locations = Renderer::addViewsLocation( [ Loader::MAIN_NAMESPACE => [ '/theme/', '/theme/views/' ] ] );

		$this->assertSame( [ '/theme/', '/theme/views/', Forms::path( 'views/' ) ], $locations[ Loader::MAIN_NAMESPACE ] );
	}

	private function newPage(): void {
		new ReflectionProperty( Renderer::class, 'formInstances' )->setValue( null, [] );
		new ReflectionProperty( Renderer::class, 'formIds' )->setValue( null, [] );
	}

	private function renderedValue( array $args ): string {
		$this->newPage();

		return $this->query( Renderer::render( self::FORM_KEY, $args ), '//input[@id="acf-field_name"]' )->item( 0 )->getAttribute( 'value' );
	}

	public function test_a_custom_field_type_prints_its_own_control_once_the_theme_lists_it(): void {
		Actions\expectDone( 'acf/render_field/type=signature' )->once()->whenHappen( function ( array $field ): void {
			printf( '<input type="hidden" class="pad" id="%s" name="%s" value="%s">', $field['id'], $field['name'], $field['value'] );
		} );
		Filters\expectApplied( 'tomorrow/forms/custom_field_types' )->andReturn( [ 'signature' ] );

		$this->fields = [ $this->field( [ 'key' => 'field_sign', 'name' => 'sign', 'type' => 'signature', 'value' => 'data:x' ] ) ];

		$html = Renderer::render( self::FORM_KEY );

		$this->assertCount( 1, $this->query( $html, '//div[@data-type="signature"]//input[@class="pad"][@id="acf-field_sign"][@name="acf[field_sign]"][@value="data:x"]' ) );
	}

	private function field( array $field = [] ): array {
		return $field + [
			'key'   => 'field_name',
			'name'  => 'name',
			'label' => 'Name',
			'type'  => 'text',
		];
	}

	private function query( string $html, string $expression ): iterable {
		$document = new DOMDocument();

		@$document->loadHTML( '<?xml encoding="utf-8"?><div>' . $html . '</div>', LIBXML_NOERROR );

		return ( new DOMXPath( $document ) )->query( $expression );
	}

	private function stubWordPress(): void {
		Functions\when( '__' )->returnArg();
		Functions\when( 'add_query_arg' )->alias( fn( $key, $value, $url ) => "{$url}?{$key}={$value}" );
		Functions\when( 'esc_html' )->alias( 'htmlspecialchars' );
		Functions\when( 'wp_kses_post' )->alias( fn( $html ) => strip_tags( $html, '<a><strong><em><br><p><span>' ) );
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( 'wp_salt' )->justReturn( 'salt' );
		Functions\when( 'wp_parse_args' )->alias( fn( $args, $defaults ) => array_merge( $defaults, (array) $args ) );
		Functions\when( 'wp_normalize_path' )->returnArg();
		Functions\when( 'trailingslashit' )->alias( fn( $path ) => rtrim( $path, '/' ) . '/' );
		Functions\when( 'plugins_url' )->alias( fn( $path ) => 'https://example.test/wp-content/plugins/tomorrow-forms/' . $path );
		Functions\when( 'rest_url' )->alias( fn( $path ) => 'https://example.test/wp-json/' . $path );
		Functions\when( 'acf_get_current_url' )->justReturn( self::PAGE_URL );
		Functions\when( 'acf_get_fields' )->alias( fn() => $this->fields );
		Functions\when( 'is_user_logged_in' )->justReturn( false );
		Functions\when( 'current_user_can' )->justReturn( false );
		Functions\when( 'wp_enqueue_script_module' )->alias( function ( ...$arguments ): void {
			$this->enqueued[] = $arguments;
		} );
		Functions\when( 'wp_enqueue_style' )->alias( function ( ...$arguments ): void {
			$this->styles[] = $arguments;
		} );
		Functions\when( 'did_action' )->alias( fn() => $this->head_printed ? 1 : 0 );
		Functions\when( 'wp_style_is' )->alias( fn( $handle, $status = 'enqueued' ) => 'enqueued' === $status );
		Functions\when( 'wp_print_styles' )->alias( function ( $handle ): void {
			echo "<link rel=\"stylesheet\" id=\"{$handle}-css\">";
		} );
	}

	private function stubCollaborators(): void {
		$form = new Form( key: self::FORM_KEY, postId: 12, title: 'Contact <us>', description: 'Say <strong>hi</strong><script>x</script>' );
		$twig = new Environment( new FilesystemLoader( Forms::path( 'views' ) ), [ 'autoescape' => false, 'strict_variables' => true ] );

		Mockery::mock( 'alias:' . FormRepository::class )
			->shouldReceive( 'find' )->andReturnUsing( fn( $key ) => self::FORM_KEY === $key ? $form : null )
			->shouldReceive( 'fieldGroups' )->andReturn( [ [ 'key' => 'group_contact' ] ] );

		Mockery::mock( 'alias:' . Restrictions::class )
			->shouldReceive( 'message' )->andReturnUsing( fn() => $this->restriction );

		Mockery::mock( 'alias:Timber\Timber' )
			->shouldReceive( 'compile' )->andReturnUsing( fn( string $template, array $context ) => $twig->render( $template, $context ) );
	}
}
