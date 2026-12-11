<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Actions;
use Brain\Monkey\Functions;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\Submission;
use Tomorrow\Forms\Validator;
use Tomorrow\Tests\TestCase;

class ValidatorTest extends TestCase {

	private array $acfErrors = [];

	private array $acfRejects = [];

	protected function setUp(): void {
		parent::setUp();

		$this->acfErrors  = [];
		$this->acfRejects = [];

		Functions\when( '__' )->returnArg();
		Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );

		Functions\when( 'acf_reset_validation_errors' )->alias( function (): void {
			$this->acfErrors = [];
		} );
		Functions\when( 'acf_get_validation_errors' )->alias( fn (): array|false => $this->acfErrors ?: false );
		Functions\when( 'acf_add_validation_error' )->alias( function ( string $input, string $message ): void {
			$this->acfErrors[] = [ 'input' => $input, 'message' => $message ];
		} );
		Functions\when( 'acf_validate_value' )->alias( function ( mixed $value, array $field, string $input ): bool {
			if ( ! isset( $this->acfRejects[ $field['key'] ] ) ) {
				return true;
			}

			acf_add_validation_error( $input, $this->acfRejects[ $field['key'] ] );

			return false;
		} );
	}

	public function test_a_valid_submission_has_no_errors(): void {
		$submission = self::submission( [ self::field( 'field_name', 'text', 'Nick', [ 'required' => 1 ] ) ] );

		Validator::validate( $submission );

		$this->assertFalse( $submission->failed() );
	}

	public function test_group_sub_fields_take_their_own_errors(): void {
		$this->acfRejects = [ 'field_email' => 'Not an email' ];

		$group = self::field( 'field_contact', 'group', [ 'field_phone' => '', 'field_email' => 'nope' ], [
			'sub_fields' => [
				[ 'key' => 'field_phone', 'name' => 'phone', 'label' => 'Phone', 'type' => 'text', 'required' => 1 ],
				[ 'key' => 'field_email', 'name' => 'email', 'label' => 'Email', 'type' => 'email' ],
			],
		] );

		$submission = self::submission( [ $group ] );

		Validator::validate( $submission );

		$this->assertSame( [ 'field_phone' => 'Phone is required', 'field_email' => 'Not an email' ], $submission->fieldErrors );
		$this->assertSame( [], $submission->errors );
	}

	public function test_repeater_rows_are_validated_one_by_one(): void {
		$this->acfRejects = [ 'field_info' => 'Too long' ];

		$sub_fields = [
			[ 'key' => 'field_header', 'name' => 'header', 'label' => 'Header', 'type' => 'text', 'required' => 1 ],
			[ 'key' => 'field_info', 'name' => 'info', 'label' => 'Info', 'type' => 'textarea' ],
		];
		$rows       = [ [ 'field_header' => 'A', 'field_info' => '' ], [ 'field_header' => '', 'field_info' => 'x' ] ];

		$submission = self::submission( [
			self::field( 'field_dates', 'repeater', $rows, [ 'sub_fields' => $sub_fields ] ),
			self::field( 'field_more', 'repeater', [], [ 'sub_fields' => $sub_fields, 'required' => 1, 'label' => 'More' ] ),
		] );

		Validator::validate( $submission );

		$this->assertSame(
			[ 'field_dates/1/field_header' => 'Header is required', 'field_more' => 'More is required', 'field_dates/0/field_info' => 'Too long', 'field_dates/1/field_info' => 'Too long' ],
			$submission->fieldErrors
		);
		$this->assertSame( [], $submission->errors );
	}

	public function test_required_fields_are_enforced_on_the_server(): void {
		$submission = self::submission( [
			self::field( 'field_name', 'text', '', [ 'required' => 1 ] ),
			self::field( 'field_agree', 'true_false', 0, [ 'required' => 1 ] ),
			self::field( 'field_tags', 'checkbox', '', [ 'required' => 1 ] ),
			self::field( 'field_cv', 'file', '', [ 'required' => 1 ] ),
			self::field( 'field_count', 'number', '0', [ 'required' => 1 ] ),
			self::field( 'field_note', 'text', '' ),
		] );

		Validator::validate( $submission );

		$this->assertSame( [ 'field_name', 'field_agree', 'field_tags', 'field_cv' ], array_keys( $submission->fieldErrors ) );
		$this->assertSame( 'Label field_name is required', $submission->fieldErrors['field_name'] );
	}

	public function test_a_field_can_word_its_own_required_message(): void {
		$submission = self::submission( [
			self::field( 'field_name', 'text', '', [ 'required' => 1, 'required_message' => ' Tell us your <b>name</b>. ' ] ),
			self::field( 'field_note', 'text', '', [ 'required' => 1, 'required_message' => '' ] ),
		] );

		Validator::validate( $submission );

		$this->assertSame( 'Tell us your name.', $submission->fieldErrors['field_name'] );
		$this->assertSame( 'Label field_note is required', $submission->fieldErrors['field_note'] );
	}

	public function test_a_required_file_is_satisfied_by_the_one_already_stored(): void {
		$submission = self::submission( [ self::field( 'field_cv', 'file', 42, [ 'required' => 1 ] ) ] );

		Validator::validate( $submission );

		$this->assertFalse( $submission->failed() );
	}

	public function test_choices_must_be_ones_the_field_offers(): void {
		$choices    = [ 'choices' => [ 'red' => 'Red', 'Cool' => [ 'blue' => 'Blue' ], 5 => 'Five' ] ];
		$submission = self::submission( [
			self::field( 'field_ok', 'select', 'blue', $choices ),
			self::field( 'field_number', 'radio', '5', $choices ),
			self::field( 'field_bad', 'radio', 'green', $choices ),
			self::field( 'field_mixed', 'checkbox', [ 'red', 'green' ], $choices ),
			self::field( 'field_group', 'button_group', 'Cool', $choices ),
		] );

		Validator::validate( $submission );

		$this->assertSame( [ 'field_bad', 'field_mixed', 'field_group' ], array_keys( $submission->fieldErrors ) );
	}

	public function test_custom_choices_are_refused_because_no_control_offers_them(): void {
		$choices    = [ 'choices' => [ 'red' => 'Red' ] ];
		$submission = self::submission( [
			self::field( 'field_custom', 'checkbox', [ 'anything' ], $choices + [ 'allow_custom' => 1, 'save_custom' => 1 ] ),
			self::field( 'field_other', 'radio', 'anything', $choices + [ 'other_choice' => 1 ] ),
			self::field( 'field_created', 'select', 'anything', $choices + [ 'create_options' => 1 ] ),
		] );

		Validator::validate( $submission );

		$this->assertSame( [ 'field_custom', 'field_other', 'field_created' ], array_keys( $submission->fieldErrors ) );
	}

	public function test_a_range_is_held_to_the_bounds_and_step_it_was_rendered_with(): void {
		$default = [ 'min' => '', 'max' => '', 'step' => '' ];
		$tenths  = [ 'min' => 1, 'max' => 2, 'step' => 0.1 ];

		$submission = self::submission( [
			self::field( 'field_ok', 'range', '100', $default ),
			self::field( 'field_over', 'range', '101', $default ),
			self::field( 'field_under', 'range', '-1', $default ),
			self::field( 'field_off_step', 'range', '2.5', $default ),
			self::field( 'field_junk', 'range', 'lots', $default ),
			self::field( 'field_tenth', 'range', '1.3', $tenths ),
			self::field( 'field_off_tenth', 'range', '1.35', $tenths ),
			self::field( 'field_blank', 'range', '', $default ),
		] );

		Validator::validate( $submission );

		$this->assertSame( [ 'field_over', 'field_under', 'field_off_step', 'field_junk', 'field_off_tenth' ], array_keys( $submission->fieldErrors ) );
	}

	public function test_dates_must_be_real(): void {
		$submission = self::submission( [
			self::field( 'field_good', 'date_picker', '20260228' ),
			self::field( 'field_bad', 'date_picker', '20260231' ),
			self::field( 'field_junk', 'date_picker', 'tomorrow' ),
		] );

		Validator::validate( $submission );

		$this->assertSame( [ 'field_bad', 'field_junk' ], array_keys( $submission->fieldErrors ) );
	}

	public function test_acf_errors_are_mapped_back_to_field_keys_as_plain_text(): void {
		$this->acfRejects = [ 'field_email' => "'&lt;b&gt;x' is <em>not</em> a valid email address" ];
		$submission       = self::submission( [ self::field( 'field_email', 'email', '<b>x' ) ] );

		Validator::validate( $submission );

		$this->assertSame( [ 'field_email' => "'<b>x' is not a valid email address" ], $submission->fieldErrors );
		$this->assertSame( [], $submission->errors );
	}

	public function test_acf_is_not_asked_about_a_field_that_already_failed(): void {
		$this->acfRejects = [ 'field_name' => 'ACF says no' ];
		$submission       = self::submission( [ self::field( 'field_name', 'text', '', [ 'required' => 1 ] ) ] );

		Validator::validate( $submission );

		$this->assertSame( 'Label field_name is required', $submission->fieldErrors['field_name'] );
	}

	public function test_theme_validators_add_errors_through_acf(): void {
		$submission = self::submission( [ self::field( 'field_name', 'text', 'Nick' ) ] );

		Actions\expectDone( 'af/form/validate' )
			->once()
			->with( $submission->form->toArray(), [ 'honeypot' => true ] )
			->whenHappen( function (): void {
				acf_add_validation_error( 'acf[field_name]', 'Not that name' );
				acf_add_validation_error( 'acf[field_not_submitted]', 'Hidden field problem' );
				acf_add_validation_error( '', 'General problem' );
			} );
		Actions\expectDone( 'af/form/validate/key=form_contact' )->once();
		Actions\expectDone( 'af/form/validate/id=7' )->once();

		Validator::validate( $submission );

		$this->assertSame( [ 'field_name' => 'Not that name' ], $submission->fieldErrors );
		$this->assertSame( [ 'Hidden field problem', 'General problem' ], $submission->errors );
		$this->assertSame( [], $this->acfErrors );
	}

	public function test_stale_acf_errors_do_not_leak_in(): void {
		$this->acfErrors = [ [ 'input' => 'acf[field_name]', 'message' => 'From an earlier save' ] ];
		$submission      = self::submission( [ self::field( 'field_name', 'text', 'Nick' ) ] );

		Validator::validate( $submission );

		$this->assertFalse( $submission->failed() );
	}

	private static function submission( array $fields ): Submission {
		return new Submission( new Form( key: 'form_contact', postId: 7 ), [ 'honeypot' => true ], $fields );
	}

	private static function field( string $key, string $type, mixed $input, array $settings = [] ): array {
		return $settings + [
			'key'    => $key,
			'name'   => substr( $key, 6 ),
			'label'  => "Label {$key}",
			'type'   => $type,
			'_input' => $input,
			'value'  => $input,
		];
	}
}
