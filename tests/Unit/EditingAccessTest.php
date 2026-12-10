<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Filters;
use Tomorrow\Forms\Editing\Access;

class EditingAccessTest extends EditingTestCase {

	const OWN_POSTS = [ 'edit_own_posts' => [ 'message' => 'Only the author may edit this.' ] ];

	public function test_authorship_alone_does_not_allow_an_update(): void {
		$this->logIn( self::AUTHOR );

		$this->assertSame( 'You are not allowed to edit this content.', Access::denial( $this->form( $this->postSettings() ), [ 'post' => self::POST_ID ] ) );
	}

	public function test_an_author_only_form_lets_the_author_update_without_the_capability(): void {
		$this->logIn( self::AUTHOR );

		$this->assertNull( Access::denial( $this->form( $this->postSettings(), false, self::OWN_POSTS ), [ 'post' => self::POST_ID ] ) );
	}

	public function test_a_stranger_cannot_update_someone_elses_post(): void {
		$this->logIn( self::STRANGER );

		$this->assertSame( 'You are not allowed to edit this content.', Access::denial( $this->form( $this->postSettings() ), [ 'post' => self::POST_ID ] ) );
	}

	public function test_a_visitor_cannot_update_any_post(): void {
		$this->assertNotNull( Access::denial( $this->form( $this->postSettings() ), [ 'post' => self::POST_ID ] ) );
	}

	public function test_a_user_who_can_edit_the_post_may_update_it(): void {
		$this->logIn( self::EDITOR, [ 'edit_post:' . self::POST_ID ] );

		$this->assertNull( Access::denial( $this->form( $this->postSettings() ), [ 'post' => (string) self::POST_ID ] ) );
	}

	public function test_a_post_of_another_type_is_refused_even_for_its_author(): void {
		$this->logIn( self::AUTHOR, [ 'edit_post:' . self::POST_ID ] );

		$this->assertNotNull( Access::denial( $this->form( $this->postSettings( [ 'post_type' => 'page' ] ) ), [ 'post' => self::POST_ID ] ) );
		$this->assertNotNull( Access::denial( $this->form( $this->postSettings( [ 'post_type' => '' ] ) ), [ 'post' => self::POST_ID ] ) );
		$this->assertNotNull( Access::denial( $this->form( $this->postSettings( [ 'post_type' => 'page' ] ), false, self::OWN_POSTS ), [ 'post' => self::POST_ID ] ) );
	}

	public function test_a_missing_or_trashed_post_is_refused(): void {
		$this->logIn( self::AUTHOR, [ 'edit_post:41', 'edit_post:999' ] );
		$this->posts[41] = $this->post( 41, self::AUTHOR, 'listing', 'trash' );

		foreach ( [ [], self::OWN_POSTS ] as $restrictions ) {
			$form = $this->form( $this->postSettings(), false, $restrictions );

			$this->assertNotNull( Access::denial( $form, [ 'post' => 41 ] ) );
			$this->assertNotNull( Access::denial( $form, [ 'post' => 999 ] ) );
		}
	}

	public function test_author_only_forms_refuse_editors_with_the_saved_message(): void {
		$this->logIn( self::EDITOR, [ 'edit_post:' . self::POST_ID ] );

		$form = $this->form( $this->postSettings(), false, self::OWN_POSTS );

		$this->assertSame( 'Only the author may edit this.', Access::denial( $form, [ 'post' => self::POST_ID ] ) );

		$this->logIn( self::AUTHOR );

		$this->assertNull( Access::denial( $form, [ 'post' => self::POST_ID ] ) );
	}

	public function test_an_author_only_form_without_a_message_still_refuses(): void {
		$this->logIn( self::EDITOR, [ 'edit_post:' . self::POST_ID ] );

		$form = $this->form( $this->postSettings(), false, [ 'edit_own_posts' => [ 'message' => '' ] ] );

		$this->assertSame( 'You can only edit your own content.', Access::denial( $form, [ 'post' => self::POST_ID ] ) );
	}

	public function test_creating_a_post_needs_no_account(): void {
		$this->assertNull( Access::denial( $this->form( $this->postSettings() ), [ 'post' => 'new' ] ) );
	}

	public function test_a_form_without_post_editing_ignores_the_post_argument(): void {
		$this->assertNull( Access::denial( $this->form(), [ 'post' => self::POST_ID ] ) );
		$this->assertNull( Access::denial( $this->form(), [ 'post' => 'param' ] ) );
		$this->assertNull( Access::denial( $this->form(), [] ) );
	}

	public function test_the_author_only_restriction_holds_without_post_editing(): void {
		$form = $this->form( false, false, self::OWN_POSTS );
		$args = [ 'post' => (string) self::POST_ID ];

		$this->assertSame( 'Only the author may edit this.', Access::restrict( false, $form, $args ) );

		$this->logIn( self::EDITOR, [ 'edit_post:' . self::POST_ID ] );
		$this->assertSame( 'Only the author may edit this.', Access::restrict( false, $form, $args ) );

		$submission = $this->begin( $form, $args, [] );
		Access::guard( $form, [], $args );
		$this->assertSame( [ 'Only the author may edit this.' ], $submission->errors );

		$this->logIn( self::AUTHOR );
		$this->assertFalse( Access::restrict( false, $form, $args ) );
		$this->assertFalse( Access::restrict( false, $form, [ 'post' => 'new' ] ) );
		$this->assertFalse( Access::restrict( false, $form, [] ) );
	}

	public function test_a_requested_post_that_did_not_resolve_closes_the_form(): void {
		$this->logIn( self::AUTHOR, [ 'edit_post:' . self::POST_ID ] );

		$form = $this->form( $this->postSettings() );

		foreach ( [ 'param', 'current', '', '12abc', null ] as $unresolved ) {
			$this->assertSame( 'This form is not available.', Access::restrict( false, $form, [ 'post' => $unresolved ] ), var_export( $unresolved, true ) );
		}

		$this->assertSame( 'This form is not available.', Access::denial( $form, [] ) );
	}

	public function test_a_requested_user_that_did_not_resolve_closes_the_form(): void {
		$form = $this->form( false, $this->userSettings() );
		$args = [ 'user' => 'current' ];

		$this->assertSame( 'This form is not available.', Access::restrict( false, $form, $args ) );

		$submission = $this->begin( $form, $args, [] );
		Access::guard( $form, [], $args );

		$this->assertSame( [ 'This form is not available.' ], $submission->errors );
	}

	public function test_a_user_may_update_themselves_only(): void {
		$this->logIn( self::STRANGER );

		$form = $this->form( false, $this->userSettings() );

		$this->assertNull( Access::denial( $form, [ 'user' => self::STRANGER ] ) );
		$this->assertSame( 'You are not allowed to edit this account.', Access::denial( $form, [ 'user' => self::AUTHOR ] ) );
	}

	public function test_a_visitor_cannot_update_any_user(): void {
		$this->assertNotNull( Access::denial( $this->form( false, $this->userSettings() ), [ 'user' => self::AUTHOR ] ) );
	}

	public function test_a_user_who_can_edit_users_may_update_another(): void {
		$this->logIn( self::EDITOR, [ 'edit_user:' . self::AUTHOR ] );

		$this->assertNull( Access::denial( $this->form( false, $this->userSettings() ), [ 'user' => self::AUTHOR ] ) );
	}

	public function test_a_missing_user_is_refused(): void {
		$this->logIn( self::EDITOR, [ 'edit_user:999' ] );

		$this->assertNotNull( Access::denial( $this->form( false, $this->userSettings() ), [ 'user' => 999 ] ) );
	}

	public function test_a_visitor_can_register_into_an_allowed_role_only(): void {
		$this->assertNull( Access::denial( $this->form( false, $this->userSettings() ), [ 'user' => 'new' ] ) );

		foreach ( [ 'administrator', 'shop_manager', 'demoted', 'no_such_role' ] as $role ) {
			$form = $this->form( false, $this->userSettings( [ 'role' => $role ] ) );

			$this->assertSame( 'This form cannot create accounts.', Access::denial( $form, [ 'user' => 'new' ] ), $role );
		}
	}

	public function test_the_roles_open_to_registration_are_filterable_per_form(): void {
		$form = $this->form( false, $this->userSettings( [ 'role' => 'demoted' ] ) );

		Filters\expectApplied( 'tomorrow/forms/editing/public_roles' )->once()->with( [ 'subscriber' ], $form )->andReturn( [ 'subscriber', 'demoted', 'no_such_role' ] );

		$this->assertNull( Access::denial( $form, [ 'user' => 'new' ] ) );
		$this->assertFalse( Access::mayCreateUser( 'no_such_role', $form ) );
	}

	public function test_creating_users_alone_does_not_allow_a_privileged_role(): void {
		$this->logIn( self::EDITOR, [ 'create_users' ] );

		$form = $this->form( false, $this->userSettings( [ 'role' => 'administrator' ] ) );

		$this->assertSame( 'This form cannot create accounts.', Access::denial( $form, [ 'user' => 'new' ] ) );

		$this->logIn( self::EDITOR, [ 'promote_users' ] );

		$this->assertSame( 'This form cannot create accounts.', Access::denial( $form, [ 'user' => 'new' ] ) );
	}

	public function test_someone_who_can_create_and_promote_users_may_use_a_role_they_can_assign(): void {
		$this->logIn( self::EDITOR, [ 'create_users', 'promote_users' ] );

		$this->assertNull( Access::denial( $this->form( false, $this->userSettings( [ 'role' => 'administrator' ] ) ), [ 'user' => 'new' ] ) );
	}

	public function test_a_role_outside_the_submitters_editable_roles_is_refused(): void {
		$this->logIn( self::EDITOR, [ 'create_users', 'promote_users' ] );

		Filters\expectApplied( 'editable_roles' )->andReturnUsing( fn( array $roles ) => array_diff_key( $roles, [ 'administrator' => true ] ) );

		$this->assertSame( 'This form cannot create accounts.', Access::denial( $this->form( false, $this->userSettings( [ 'role' => 'administrator' ] ) ), [ 'user' => 'new' ] ) );
		$this->assertNull( Access::denial( $this->form( false, $this->userSettings( [ 'role' => 'shop_manager' ] ) ), [ 'user' => 'new' ] ) );
		$this->assertFalse( Access::mayGrant( 'administrator' ) );
		$this->assertTrue( Access::mayGrant( 'shop_manager' ) );
	}

	public function test_a_blank_role_falls_back_to_the_site_default(): void {
		$this->assertSame( 'subscriber', Access::role( [ 'role' => '' ] ) );
		$this->assertSame( 'editor', Access::role( [ 'role' => [ 'editor' ] ] ) );
	}

	public function test_the_restriction_shows_the_denial_at_render_and_submit(): void {
		$this->logIn( self::STRANGER );

		$form = $this->form( $this->postSettings() );

		$this->assertSame( 'You are not allowed to edit this content.', Access::restrict( false, $form, [ 'post' => self::POST_ID ] ) );
		$this->assertSame( 'Closed', Access::restrict( 'Closed', $form, [ 'post' => self::POST_ID ] ) );
		$this->assertFalse( Access::restrict( false, $form, [ 'post' => 'new' ] ) );
	}

	public function test_a_token_replayed_from_another_account_is_refused(): void {
		$form = $this->form( $this->postSettings(), $this->userSettings() );
		$args = [ 'post' => self::POST_ID, 'user' => self::AUTHOR ];

		$this->logIn( self::AUTHOR, [ 'edit_post:' . self::POST_ID ] );
		$this->assertFalse( Access::restrict( false, $form, $args ) );

		$this->logIn( self::STRANGER );
		$this->assertNotFalse( Access::restrict( false, $form, $args ) );

		$submission = $this->begin( $form, $args, [] );
		Access::guard( $form, [], $args );

		$this->assertSame( [ 'You are not allowed to edit this content.' ], $submission->errors );
	}

	public function test_the_guard_lets_an_allowed_submission_through(): void {
		$this->logIn( self::AUTHOR, [ 'edit_post:' . self::POST_ID ] );

		$form       = $this->form( $this->postSettings() );
		$submission = $this->begin( $form, [ 'post' => self::POST_ID ], [] );

		Access::guard( $form, [], [ 'post' => self::POST_ID ] );

		$this->assertFalse( $submission->failed() );
	}
}
