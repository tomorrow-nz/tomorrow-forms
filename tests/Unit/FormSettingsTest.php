<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Mockery;
use Tomorrow\Forms\Admin\FormSettings;
use Tomorrow\Tests\TestCase;

class FormSettingsTest extends TestCase {

	private bool $mayExport = false;

	protected function setUp(): void {
		parent::setUp();
		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
	}

	public function test_field_group_passes_through_the_settings_filter(): void {
		Filters\expectApplied( 'af/form/settings_fields' )
			->once()
			->andReturnUsing( fn( array $group ) => [ 'fields' => [] ] + $group );

		Functions\expect( 'acf_add_local_field_group' )
			->once()
			->with( Mockery::on( fn( array $group ) => 'group_form_settings' === $group['key'] && [] === $group['fields'] ) );

		FormSettings::registerFields();
	}

	public function test_new_form_gets_a_generated_key(): void {
		Functions\when( 'metadata_exists' )->justReturn( false );

		Functions\expect( 'add_post_meta' )
			->once()
			->with( 5, 'form_key', Mockery::pattern( '/^form_[a-f0-9]{13}$/' ), true );

		FormSettings::addFormKey( 5 );
	}

	public function test_existing_key_is_never_replaced(): void {
		Functions\when( 'metadata_exists' )->justReturn( true );
		Functions\expect( 'add_post_meta' )->never();
		Functions\expect( 'update_post_meta' )->never();

		FormSettings::addFormKey( 5 );
	}

	public function test_second_key_is_refused_for_a_form(): void {
		Functions\when( 'get_post_type' )->justReturn( 'af_form' );
		Functions\when( 'metadata_exists' )->justReturn( true );

		$this->assertFalse( FormSettings::keepFormKey( null, 5, 'form_key' ) );
	}

	public function test_first_key_and_other_meta_are_allowed(): void {
		Functions\when( 'get_post_type' )->justReturn( 'af_form' );
		Functions\when( 'metadata_exists' )->justReturn( false );

		$this->assertNull( FormSettings::keepFormKey( null, 5, 'form_key' ) );
		$this->assertNull( FormSettings::keepFormKey( null, 5, 'form_description' ) );
	}

	public function test_form_key_meta_on_other_post_types_is_ignored(): void {
		Functions\when( 'get_post_type' )->justReturn( 'page' );
		Functions\expect( 'metadata_exists' )->never();

		$this->assertNull( FormSettings::keepFormKey( null, 5, 'form_key' ) );
	}

	public function test_emails_are_loaded_onto_the_form(): void {
		$emails = [ [ 'name' => 'Admin', 'active' => true ] ];

		Functions\expect( 'get_field' )->once()->with( 'field_form_emails', 9 )->andReturn( $emails );

		$form = FormSettings::loadEmails( [ 'key' => 'form_a', 'emails' => false ], (object) [ 'ID' => 9 ] );

		$this->assertSame( $emails, $form['emails'] );
	}

	public function test_form_without_emails_is_unchanged(): void {
		Functions\when( 'get_field' )->justReturn( false );

		$form = [ 'key' => 'form_a', 'emails' => false ];

		$this->assertSame( $form, FormSettings::loadEmails( $form, (object) [ 'ID' => 9 ] ) );
	}

	public function test_shortcode_and_key_are_shown_escaped(): void {
		$this->editing( 'af_form', 'form_<b>x' );

		$message = FormSettings::showShortcode( [ 'key' => 'field_form_shortcode_message' ] )['message'];

		$this->assertStringContainsString( '<code>[tomorrow_form form=&quot;form_&lt;b&gt;x&quot;]</code><button', $message );
		$this->assertStringNotContainsString( '<b>', $message );

		$this->expectOutputString( '<p class="af-form-key"><strong>Form key:</strong> form_&lt;b&gt;x</p>' );

		FormSettings::showKey();
	}

	public function test_unsaved_form_is_told_to_save_first(): void {
		Functions\when( 'get_post' )->justReturn( null );

		$this->assertSame( 'Save the form to get its shortcode.', FormSettings::showShortcode( [] )['message'] );
	}

	public function test_current_key_is_empty_away_from_a_form(): void {
		$this->editing( 'page', 'form_abc' );

		$this->assertSame( '', FormSettings::currentKey() );
	}

	public function test_entries_link_is_added_to_the_instructions(): void {
		$this->editing( 'af_form', 'form_abc' );

		Functions\when( 'admin_url' )->alias( fn( string $path ) => 'https://site.test/wp-admin/' . $path );
		Functions\when( 'add_query_arg' )->alias( fn( array $args, string $url ) => $url . '?' . http_build_query( $args ) );

		Functions\when( 'get_post_type_object' )->justReturn( (object) [ 'cap' => (object) [ 'edit_others_posts' => 'edit_others_pages' ] ] );
		Functions\when( 'current_user_can' )->alias( fn( string $capability ) => $this->mayExport && 'edit_others_pages' === $capability );
		Functions\when( 'wp_create_nonce' )->justReturn( 'abc123' );

		$this->mayExport = false;

		$this->assertStringNotContainsString( 'Export entries', FormSettings::linkEntries( [ 'instructions' => 'Intro.' ] )['instructions'] );

		$this->mayExport = true;

		$field = FormSettings::linkEntries( [ 'instructions' => 'Intro.' ] );

		$this->assertStringContainsString( 'af_export=csv', $field['instructions'] );
		$this->assertStringContainsString( '_wpnonce=abc123', $field['instructions'] );
		$this->assertStringContainsString( 'Export entries as CSV</a>', $field['instructions'] );
		$this->assertStringStartsWith( 'Intro. <a href="', $field['instructions'] );
		$this->assertStringContainsString( 'post_type=af_entry', $field['instructions'] );
		$this->assertStringContainsString( 'entry_form=form_abc', $field['instructions'] );
	}

	private function editing( string $post_type, string $form_key ): void {
		Functions\when( 'get_post' )->justReturn( (object) [ 'ID' => 5, 'post_type' => $post_type ] );
		Functions\when( 'get_post_meta' )->justReturn( $form_key );
	}
}
