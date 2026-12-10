<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Tomorrow\Forms\Integrations\MailchimpFieldPicker;
use Tomorrow\Tests\TestCase;

class MailchimpFieldPickerTest extends TestCase {

	const FIELD = [
		'id'           => 'acf-field_form_mailchimp_email_field',
		'name'         => 'acf[field_form_mailchimp_email_field]',
		'label'        => 'Email field',
		'required'     => 1,
		'allow_null'   => 1,
		'allow_custom' => 1,
		'placeholder'  => 'None',
		'value'        => [ 'field' => 'field_email', 'format' => '{field:email}"' ],
	];

	private MailchimpFieldPicker $picker;

	public static function setUpBeforeClass(): void {
		if ( ! class_exists( 'acf_field' ) ) {
			require_once __DIR__ . '/fixtures/acf-field.php';
		}
	}

	protected function setUp(): void {
		parent::setUp();

		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		Functions\when( 'sanitize_text_field' )->alias( fn( string $text ) => trim( strip_tags( $text ) ) );
		Functions\when( 'get_post' )->justReturn( (object) [ 'ID' => 12, 'post_type' => 'af_form' ] );
		Functions\when( 'get_post_meta' )->justReturn( 'form_newsletter' );
		Functions\when( 'acf_get_field_groups' )->justReturn( [ [ 'key' => 'group_newsletter', 'location' => [ [ [ 'param' => 'af_form', 'operator' => '==', 'value' => 'form_newsletter' ] ] ] ] ] );
		Functions\when( 'acf_get_fields' )->justReturn( [
			[ 'key' => 'field_email', 'name' => 'email', 'label' => 'Email <address>', 'type' => 'email' ],
		] );

		$this->picker = new MailchimpFieldPicker();
		$this->picker->initialize();
	}

	public function test_type_is_private_to_the_plugin(): void {
		$this->assertSame( 'mailchimp_field_picker', $this->picker->name );
		$this->assertFalse( $this->picker->public );
	}

	public function test_render_posts_the_legacy_field_and_format_pair(): void {
		$html = $this->rendered( self::FIELD );

		$this->assertStringContainsString( '<select id="acf-field_form_mailchimp_email_field" name="acf[field_form_mailchimp_email_field][field]">', $html );
		$this->assertStringContainsString( '<option value="">- None -</option>', $html );
		$this->assertStringContainsString( '<option value="custom">Custom format</option>', $html );
		$this->assertStringContainsString( '<option value="field_email" selected>Email &lt;address&gt;</option>', $html );
		$this->assertStringContainsString( 'name="acf[field_form_mailchimp_email_field][format]" value="{field:email}&quot;"', $html );
	}

	public function test_a_picker_without_custom_formats_has_no_format_input(): void {
		$html = $this->rendered( [ 'allow_custom' => 0 ] + self::FIELD );

		$this->assertStringNotContainsString( '[format]', $html );
		$this->assertStringNotContainsString( 'value="custom"', $html );
	}

	public function test_a_required_picker_needs_a_field(): void {
		$this->assertSame( 'Email field value is required', $this->picker->validate_value( true, [ 'field' => '', 'format' => '' ], self::FIELD, '' ) );
		$this->assertTrue( $this->picker->validate_value( true, [ 'field' => 'field_email' ], self::FIELD, '' ) );
		$this->assertTrue( $this->picker->validate_value( true, '', [ 'required' => 0 ] + self::FIELD, '' ) );
	}

	public function test_only_the_pair_is_saved_and_returned(): void {
		$saved = $this->picker->update_value( [ 'field' => ' field_email ', 'format' => '<b>x</b>', 'more' => 1 ], 12, self::FIELD );

		$this->assertSame( [ 'field' => 'field_email', 'format' => 'x' ], $saved );
		$this->assertSame( [ 'field' => '', 'format' => '' ], $this->picker->format_value( false, 12, self::FIELD ) );
	}

	private function rendered( array $field ): string {
		ob_start();

		$this->picker->render_field( $field );

		return (string) ob_get_clean();
	}
}
