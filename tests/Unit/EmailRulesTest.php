<?php

namespace Tomorrow\Tests\Unit;

use ArrayObject;
use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use Tomorrow\Forms\EmailRules;
use Tomorrow\Forms\Emails;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\Forms;
use Tomorrow\Forms\MergeTags;
use Tomorrow\Forms\Submission;
use Tomorrow\Tests\TestCase;

class EmailRulesTest extends TestCase {

	const FIELDS = [
		[ 'key' => 'field_department', 'name' => 'department', 'type' => 'select', '_input' => 'sales' ],
		[ 'key' => 'field_message', 'name' => 'message', 'type' => 'textarea', '_input' => 'Please call me back' ],
		[ 'key' => 'field_budget', 'name' => 'budget', 'type' => 'number', '_input' => '1500' ],
		[ 'key' => 'field_topics', 'name' => 'topics', 'type' => 'checkbox', '_input' => [ 'Pricing', 'Support' ] ],
		[ 'key' => 'field_none', 'name' => 'none', 'type' => 'checkbox', '_input' => '' ],
		[ 'key' => 'field_agree', 'name' => 'agree', 'type' => 'true_false', '_input' => 1 ],
		[ 'key' => 'field_date', 'name' => 'date', 'type' => 'date_picker', '_input' => '20261211' ],
		[
			'key'        => 'field_contact',
			'name'       => 'contact',
			'type'       => 'group',
			'_input'     => [ 'field_city' => 'Wellington' ],
			'sub_fields' => [ [ 'key' => 'field_city', 'name' => 'city', 'type' => 'text' ] ],
		],
		[
			'key'        => 'field_people',
			'name'       => 'people',
			'type'       => 'repeater',
			'_input'     => [ [ 'field_person' => 'Ada' ], [ 'field_person' => 'Grace' ] ],
			'sub_fields' => [ [ 'key' => 'field_person', 'name' => 'person', 'type' => 'text' ] ],
		],
	];

	const EMAIL = [
		'name'             => 'Sales',
		'active'           => true,
		'recipient_type'   => 'custom',
		'recipient_custom' => 'sales@example.com',
		'subject'          => 'Enquiry',
		'content'          => 'Hello',
	];

	public function test_an_email_without_rules_passes(): void {
		$this->assertTrue( EmailRules::passes( self::EMAIL, self::FIELDS ) );
		$this->assertTrue( EmailRules::passes( [ EmailRules::RULES => false ] + self::EMAIL, self::FIELDS ) );
		$this->assertTrue( EmailRules::passes( [ EmailRules::RULES => [ [ 'field' => '' ], 'junk' ] ] + self::EMAIL, self::FIELDS ) );
	}

	#[DataProvider( 'operators' )]
	public function test_operator( string $field, string $operator, string $value, bool $passes ): void {
		$this->assertSame( $passes, $this->passes( [ $this->rule( $field, $operator, $value ) ] ) );
	}

	public static function operators(): array {
		return [
			'is'                        => [ 'field_department', 'is', 'Sales', true ],
			'is, not matching'          => [ 'field_department', 'is', 'support', false ],
			'is not'                    => [ 'field_department', 'is_not', 'support', true ],
			'is not, matching'          => [ 'field_department', 'is_not', 'sales', false ],
			'contains'                  => [ 'field_message', 'contains', 'CALL', true ],
			'contains, not matching'    => [ 'field_message', 'contains', 'email', false ],
			'contains nothing'          => [ 'field_message', 'contains', '', false ],
			'is empty'                  => [ 'field_none', 'empty', '', true ],
			'is empty, filled'          => [ 'field_message', 'empty', '', false ],
			'is not empty'              => [ 'field_message', 'not_empty', '', true ],
			'greater than'              => [ 'field_budget', 'greater', '1000', true ],
			'greater than, not'         => [ 'field_budget', 'greater', '2000', false ],
			'less than'                 => [ 'field_budget', 'less', '2000', true ],
			'less than, not'            => [ 'field_budget', 'less', '1500', false ],
			'greater than text'         => [ 'field_message', 'greater', '1', false ],
			'a ticked true / false'     => [ 'field_agree', 'is', '1', true ],
			'a date after a day'        => [ 'field_date', 'greater', '2026-12-01', true ],
			'a date before a day'       => [ 'field_date', 'less', '2026-12-01', false ],
			'an unknown operator is is' => [ 'field_department', 'like', 'sales', true ],
		];
	}

	#[DataProvider( 'arrays' )]
	public function test_array_values( string $operator, string $value, bool $passes ): void {
		$this->assertSame( $passes, $this->passes( [ $this->rule( 'field_topics', $operator, $value ) ] ) );
	}

	public static function arrays(): array {
		return [
			'is one of the choices'       => [ 'is', 'support', true ],
			'is not one of the choices'   => [ 'is', 'Billing', false ],
			'is not, when chosen'         => [ 'is_not', 'Pricing', false ],
			'is not, when not chosen'     => [ 'is_not', 'Billing', true ],
			'contains a chosen value'     => [ 'contains', 'Pricing', true ],
			'contains matches whole only' => [ 'contains', 'Pric', false ],
			'is not empty'                => [ 'not_empty', '', true ],
			'counts as greater than'      => [ 'greater', '1', true ],
			'counts as less than'         => [ 'less', '2', false ],
		];
	}

	public function test_a_missing_field_reads_as_empty(): void {
		$this->assertTrue( $this->passes( [ $this->rule( 'field_gone', 'empty' ) ] ) );
		$this->assertTrue( $this->passes( [ $this->rule( 'field_gone', 'is_not', 'x' ) ] ) );
		$this->assertFalse( $this->passes( [ $this->rule( 'field_gone', 'is', 'x' ) ] ) );
		$this->assertFalse( $this->passes( [ $this->rule( 'field_gone', 'greater', '0' ) ] ) );
	}

	public function test_all_rules_must_match_by_default(): void {
		$rules = [ $this->rule( 'field_department', 'is', 'sales' ), $this->rule( 'field_budget', 'greater', '5000' ) ];

		$this->assertFalse( $this->passes( $rules ) );
		$this->assertFalse( $this->passes( $rules, 'all' ) );
		$this->assertTrue( $this->passes( [ $rules[0], $this->rule( 'field_budget', 'greater', '500' ) ] ) );
	}

	public function test_any_rule_may_match(): void {
		$rules = [ $this->rule( 'field_department', 'is', 'support' ), $this->rule( 'field_budget', 'greater', '1000' ) ];

		$this->assertTrue( $this->passes( $rules, 'any' ) );
		$this->assertFalse( $this->passes( [ $rules[0], $this->rule( 'field_budget', 'less', '1000' ) ], 'any' ) );
	}

	public function test_a_group_sub_field_is_named_by_key(): void {
		$this->assertTrue( $this->passes( [ $this->rule( 'field_city', 'is', 'wellington' ) ] ) );
		$this->assertFalse( $this->passes( [ $this->rule( 'field_city', 'is', 'Auckland' ) ] ) );
	}

	public function test_a_repeater_is_compared_by_its_rows(): void {
		$this->assertTrue( $this->passes( [ $this->rule( 'field_people', 'greater', '1' ) ] ) );
		$this->assertFalse( $this->passes( [ $this->rule( 'field_person', 'is', 'Ada' ) ] ) );
	}

	public function test_a_code_registered_rule_may_name_a_field(): void {
		$this->assertTrue( $this->passes( [ $this->rule( 'department', 'is', 'sales' ) ] ) );
	}

	public function test_a_failing_email_is_announced_as_skipped(): void {
		$form       = Form::fromArray( [ 'key' => 'form_contact' ] );
		$submission = new Submission( $form, [], self::FIELDS );
		$email      = [ EmailRules::RULES => [ $this->rule( 'field_department', 'is', 'support' ) ] ] + self::EMAIL;

		Forms::begin( $submission );

		Actions\expectDone( EmailRules::SKIPPED )->once()->with( $email, $form, $submission );

		$this->assertFalse( EmailRules::allow( $email, $form, self::FIELDS ) );
	}

	public function test_a_passing_email_is_not_announced(): void {
		Actions\expectDone( EmailRules::SKIPPED )->never();

		$this->assertTrue( EmailRules::allow( self::EMAIL, Form::fromArray( [ 'key' => 'form_contact' ] ), self::FIELDS ) );
	}

	public function test_the_email_guard_holds_back_an_email_before_its_filters(): void {
		$sent = $this->stubMail();

		Filters\expectApplied( 'af/form/email/recipient' )->never();
		Actions\expectDone( EmailRules::SKIPPED )->once();

		$this->sendEmail( [ EmailRules::RULES => [ $this->rule( 'field_department', 'is', 'support' ) ] ] + self::EMAIL );

		$this->assertSame( [], $sent->getArrayCopy() );
	}

	public function test_the_email_guard_lets_a_matching_email_through(): void {
		$sent = $this->stubMail();

		Actions\expectDone( EmailRules::SKIPPED )->never();

		$this->sendEmail( [ EmailRules::RULES => [ $this->rule( 'field_department', 'is', 'sales' ) ] ] + self::EMAIL );

		$this->assertSame( 'sales@example.com', $sent[0][0] );
	}

	public function test_an_inactive_email_is_not_announced_as_skipped(): void {
		Actions\expectDone( EmailRules::SKIPPED )->never();

		$this->sendEmail( [ 'active' => false, EmailRules::RULES => [ $this->rule( 'field_department', 'is', 'support' ) ] ] + self::EMAIL );
	}

	public function test_init_registers_the_settings(): void {
		EmailRules::init();

		$this->assertNotFalse( has_filter( 'af/form/settings_fields', 'Tomorrow\Forms\Admin\EmailRuleFields::add' ) );
		$this->assertNotFalse( has_filter( 'acf/prepare_field/key=field_form_email_condition_field', 'Tomorrow\Forms\Admin\EmailRuleFields::fieldChoices' ) );
	}

	private function passes( array $rules, ?string $match = null ): bool {
		$email = [ EmailRules::RULES => $rules ] + self::EMAIL;

		if ( null !== $match ) {
			$email[ EmailRules::MATCH ] = $match;
		}

		return EmailRules::passes( $email, self::FIELDS );
	}

	private function rule( string $field, string $operator, string $value = '' ): array {
		return [
			'field'    => $field,
			'operator' => $operator,
			'value'    => $value,
		];
	}

	private function stubMail(): ArrayObject {
		$sent = new ArrayObject();

		Functions\stubEscapeFunctions();
		Functions\stubTranslationFunctions();
		Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
		Functions\when( 'is_email' )->returnArg();
		Functions\when( 'wp_mail' )->alias( function ( ...$mail ) use ( $sent ) {
			$sent[] = $mail;

			return true;
		} );

		Filters\expectApplied( MergeTags::RESOLVE )->andReturnUsing( fn( $output, $tag, $fields ) => MergeTags::field( $output, $tag, $fields ) );

		return $sent;
	}

	private function sendEmail( array $email ): void {
		$form = Form::fromArray( [ 'key' => 'form_contact', 'post_id' => 7, 'emails' => [ $email ] ] );

		Forms::begin( new Submission( $form, [], self::FIELDS ) );

		Emails::send( $email, $form->toArray(), self::FIELDS, [] );
	}
}
