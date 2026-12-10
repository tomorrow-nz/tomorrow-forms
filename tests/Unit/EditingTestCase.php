<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\Forms;
use Tomorrow\Forms\Submission;
use Tomorrow\Tests\TestCase;

abstract class EditingTestCase extends TestCase {

	const FORM_KEY = 'form_edit';

	const AUTHOR = 7;

	const STRANGER = 8;

	const EDITOR = 9;

	const POST_ID = 40;

	const TITLE = [ 'field' => 'field_title', 'format' => false ];

	const CONTENT = [ 'field' => 'field_body', 'format' => false ];

	const NO_PICK = [ 'field' => false, 'format' => false ];

	protected int $currentUser = 0;

	protected array $capabilities = [];

	protected array $posts = [];

	protected array $users = [];

	protected array $roles = [];

	protected array $savedValues = [];

	protected function setUp(): void {
		parent::setUp();

		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();

		$this->roles = [
			'subscriber'    => [ 'read' => true ],
			'administrator' => [ 'read' => true, 'manage_options' => true, 'create_users' => true ],
			'shop_manager'  => [ 'read' => true, 'edit_users' => true ],
			'demoted'       => [ 'read' => true, 'promote_users' => false ],
		];

		$this->posts = [
			self::POST_ID => $this->post( self::POST_ID, self::AUTHOR ),
		];

		$this->users = [
			self::AUTHOR   => $this->user( self::AUTHOR, 'author@example.com' ),
			self::STRANGER => $this->user( self::STRANGER, 'stranger@example.com' ),
		];

		$GLOBALS['wpdb'] = (object) [ 'base_prefix' => 'wp_' ];

		Functions\when( 'remove_accents' )->alias( fn( string $text ) => strtr( $text, [ 'é' => 'e' ] ) );
		Functions\when( 'get_current_user_id' )->alias( fn() => $this->currentUser );
		Functions\when( 'current_user_can' )->alias( fn( string $capability, mixed ...$args ) => in_array( trim( $capability . ':' . ( $args[0] ?? '' ), ':' ), $this->capabilities, true ) );
		Functions\when( 'get_post' )->alias( fn( mixed $id ) => $this->posts[ $id ] ?? null );
		Functions\when( 'get_userdata' )->alias( fn( mixed $id ) => $this->users[ $id ] ?? false );
		Functions\when( 'get_role' )->alias( fn( string $role ) => isset( $this->roles[ $role ] ) ? (object) [ 'capabilities' => $this->roles[ $role ] ] : null );
		Functions\when( 'wp_roles' )->alias( fn() => (object) [ 'roles' => $this->roles ] );
		Functions\when( 'get_option' )->justReturn( 'subscriber' );
		Functions\when( 'is_email' )->alias( fn( string $email ) => (bool) filter_var( $email, FILTER_VALIDATE_EMAIL ) );
		Functions\when( 'is_wp_error' )->alias( fn( mixed $thing ) => $thing instanceof \Exception );
		Functions\when( 'wp_slash' )->alias( [ self::class, 'slash' ] );
		Functions\when( 'wp_strip_all_tags' )->alias( fn( string $text ) => trim( strip_tags( $text ) ) );
		Functions\when( 'sanitize_text_field' )->alias( fn( string $text ) => trim( strip_tags( $text ) ) );
		Functions\when( 'wp_kses_post' )->alias( fn( string $html ) => preg_replace( '#<script.*?</script>#s', '', $html ) );
		Functions\when( 'wp_specialchars_decode' )->alias( fn( string $text ) => htmlspecialchars_decode( $text, ENT_QUOTES ) );
		Functions\when( 'acf_update_value' )->alias( function ( mixed $value, mixed $object_id, array $field ): bool {
			$this->savedValues[ $object_id ][ $field['key'] ] = $value;

			return true;
		} );
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );

		parent::tearDown();
	}

	public static function slash( mixed $value ): mixed {
		if ( is_array( $value ) ) {
			return array_map( [ self::class, 'slash' ], $value );
		}

		return is_string( $value ) ? addslashes( $value ) : $value;
	}

	protected function logIn( int $user_id, array $capabilities = [] ): void {
		$this->currentUser  = $user_id;
		$this->capabilities = $capabilities;
	}

	protected function post( int $id, int $author, string $type = 'listing', string $status = 'publish' ): object {
		return (object) [
			'ID'           => $id,
			'post_author'  => (string) $author,
			'post_type'    => $type,
			'post_status'  => $status,
			'post_title'   => 'Tom &amp; Jerry',
			'post_content' => 'Secret draft',
		];
	}

	protected function user( int $id, string $email ): object {
		return (object) [
			'ID'         => $id,
			'user_email' => $email,
			'first_name' => 'Ada',
			'last_name'  => 'Lovelace',
		];
	}

	protected function postSettings( array $overrides = [] ): array {
		return $overrides + [
			'post_type'      => 'listing',
			'post_status'    => 'pending',
			'post_title'     => self::TITLE,
			'post_content'   => self::CONTENT,
			'map_all_fields' => true,
		];
	}

	protected function userSettings( array $overrides = [] ): array {
		return $overrides + [
			'role'              => 'subscriber',
			'email'             => [ 'field' => 'field_email', 'format' => false ],
			'username'          => [ 'field' => 'same_as_email', 'format' => false ],
			'first_name'        => [ 'field' => 'field_first', 'format' => false ],
			'last_name'         => self::NO_PICK,
			'password'          => [ 'field' => 'field_pass', 'format' => false ],
			'send_notification' => false,
			'map_all_fields'    => true,
		];
	}

	protected function form( array|false $post = false, array|false $user = false, array $restrictions = [] ): array {
		return Form::fromArray( [
			'key'          => self::FORM_KEY,
			'post_id'      => 3,
			'editing'      => [
				'user' => $user,
				'post' => $post,
				'term' => false,
			],
			'restrictions' => $restrictions,
		] )->toArray();
	}

	protected function field( string $key, mixed $input, string $type = 'text' ): array {
		return [
			'key'    => $key,
			'name'   => substr( $key, strlen( 'field_' ) ),
			'label'  => ucfirst( substr( $key, strlen( 'field_' ) ) ),
			'type'   => $type,
			'_input' => $input,
			'value'  => $input,
		];
	}

	protected function begin( array $form, array $args, array $fields ): Submission {
		$submission = new Submission( Form::fromArray( $form ), $args, $fields );

		Forms::begin( $submission );

		return $submission;
	}
}
