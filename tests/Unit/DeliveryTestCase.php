<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Tomorrow\Forms\FormRepository;
use Tomorrow\Forms\MergeTags;
use Tomorrow\Tests\TestCase;

/**
 * A saved entry of a code-registered form, with its stored values and delivery log held in memory.
 */
abstract class DeliveryTestCase extends TestCase {

	const ENTRY_ID = 31;

	const FORM_KEY = 'form_delivery';

	const ADMIN_EMAIL = [
		'name'             => 'Admin',
		'active'           => true,
		'recipient_type'   => 'custom',
		'recipient_custom' => 'office@example.com',
		'subject'          => 'Enquiry from {field:name}',
		'content'          => 'Hello {field:name}',
	];

	const USER_EMAIL = [
		'name'            => 'User',
		'active'          => true,
		'recipient_type'  => 'field',
		'recipient_field' => 'field_email',
		'subject'         => 'Thanks',
		'content'         => 'We got it',
	];

	const FIELDS = [
		[ 'key' => 'field_name', 'name' => 'name', 'label' => 'Name', 'type' => 'text' ],
		[ 'key' => 'field_email', 'name' => 'email', 'label' => 'Email', 'type' => 'email' ],
		[ 'key' => 'field_secret', 'name' => 'secret', 'label' => 'Password', 'type' => 'password' ],
		[ 'key' => 'field_hidden', 'name' => 'hidden', 'label' => 'Hidden', 'type' => 'text' ],
		[ 'key' => 'field_intro', 'name' => 'intro', 'label' => 'Intro', 'type' => 'message' ],
	];

	const STORED = [
		'name'   => 'Ada',
		'email'  => 'ada@example.com',
		'secret' => 'hunter2',
	];

	protected array $log = [];

	protected array $sent = [];

	protected string $entryType = 'af_entry';

	protected function setUp(): void {
		parent::setUp();

		Functions\when( 'get_post_stati' )->justReturn( [ 'publish' => 'publish', 'draft' => 'draft' ] );

		$this->log       = [];
		$this->sent      = [];
		$this->entryType = 'af_entry';

		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		Functions\when( 'wp_parse_args' )->alias( fn ( array $args, array $defaults ) => array_merge( $defaults, $args ) );
		Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
		Functions\when( 'is_email' )->alias( fn ( string $email ): string|false => preg_match( '/^[\w.+-]+@[\w-]+(\.[\w-]+)+$/', $email ) ? $email : false );
		Functions\when( 'acf_get_field_groups' )->justReturn( [ [ 'key' => 'group_delivery', 'location' => [ [ [ 'param' => 'af_form', 'operator' => '==', 'value' => self::FORM_KEY ] ] ] ] ] );
		Functions\when( 'acf_get_fields' )->justReturn( self::FIELDS );
		Functions\when( 'get_post_type' )->alias( fn ( int $id ) => self::ENTRY_ID === $id ? $this->entryType : false );
		Functions\when( 'get_post_meta' )->alias( $this->meta( ... ) );
		Functions\when( 'metadata_exists' )->alias( fn ( string $type, int $id, string $key ) => self::ENTRY_ID === $id && isset( self::STORED[ $key ] ) );
		Functions\when( 'acf_get_value' )->alias( fn ( int $id, array $field ) => self::STORED[ $field['name'] ] ?? null );
		Functions\when( 'acf_format_value' )->alias( fn ( mixed $value, int $id, array $field ) => self::ENTRY_ID === $id ? $value : null );
		Functions\when( 'add_post_meta' )->alias( function ( int $id, string $key, array $row ): int {
			$this->log[] = $row;

			return count( $this->log );
		} );
		Functions\when( 'wp_mail' )->alias( function ( ...$mail ): bool {
			$this->sent[] = $mail;

			return true;
		} );

		Filters\expectApplied( MergeTags::RESOLVE )->andReturnUsing( fn ( $output, $tag, $fields ) => MergeTags::field( $output, $tag, $fields ) );

		FormRepository::register( [ 'key' => self::FORM_KEY, 'create_entries' => true, 'emails' => [ self::ADMIN_EMAIL, self::USER_EMAIL, [ 'active' => false ] + self::ADMIN_EMAIL ] ] );
	}

	private function meta( int $id, string $key, bool $single = false ): mixed {
		if ( self::ENTRY_ID !== $id ) {
			return $single ? '' : [];
		}

		return match ( $key ) {
			'entry_form'      => self::FORM_KEY,
			'entry_email_log' => $this->log,
			default           => $single ? '' : [],
		};
	}
}
