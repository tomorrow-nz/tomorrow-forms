<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Tomorrow\Forms\Acf\LocationRule;
use Tomorrow\Tests\TestCase;

class LocationRuleTest extends TestCase {

	const RULE = [ 'param' => 'af_form', 'operator' => '==', 'value' => 'form_contact' ];

	public function test_rule_type_is_registered_under_the_legacy_param(): void {
		Functions\stubTranslationFunctions();

		$this->assertSame( [ 'Forms' => [ 'af_form' => 'Form' ] ], LocationRule::types( [] ) );
	}

	public function test_form_screen_matches_its_own_key_only(): void {
		$this->assertTrue( LocationRule::matches( false, self::RULE, [ 'af_form' => 'form_contact' ] ) );
		$this->assertFalse( LocationRule::matches( false, self::RULE, [ 'af_form' => 'form_other' ] ) );
	}

	public function test_entry_matches_by_its_entry_form_meta(): void {
		Functions\expect( 'get_post_meta' )->twice()->with( 7, 'entry_form', true )->andReturn( 'form_contact', 'form_other' );

		$screen = [ 'post_type' => 'af_entry', 'post_id' => 7 ];

		$this->assertTrue( LocationRule::matches( false, self::RULE, $screen ) );
		$this->assertFalse( LocationRule::matches( false, self::RULE, $screen ) );
	}

	public function test_not_equal_inverts_on_form_screens(): void {
		$rule = [ 'operator' => '!=' ] + self::RULE;

		$this->assertFalse( LocationRule::matches( false, $rule, [ 'af_form' => 'form_contact' ] ) );
		$this->assertTrue( LocationRule::matches( false, $rule, [ 'af_form' => 'form_other' ] ) );
	}

	public function test_screens_without_a_form_are_left_alone(): void {
		$rule = [ 'operator' => '!=' ] + self::RULE;

		$this->assertFalse( LocationRule::matches( false, $rule, [ 'post_type' => 'page', 'post_id' => 3 ] ) );
		$this->assertFalse( LocationRule::matches( false, self::RULE, [] ) );
	}

	public function test_entry_without_a_form_is_left_alone(): void {
		Functions\when( 'get_post_meta' )->justReturn( '' );

		$this->assertFalse( LocationRule::matches( false, [ 'operator' => '!=' ] + self::RULE, [ 'post_type' => 'af_entry', 'post_id' => 7 ] ) );
	}
}
