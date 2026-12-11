<?php

namespace Tomorrow\Tests\Unit;

use Brain\Monkey\Functions;
use Tomorrow\Forms\Uploads;
use Tomorrow\Tests\TestCase;

class UploadsTest extends TestCase {

	const BYTES_PER_MB = 1048576;

	private string $path;

	protected function setUp(): void {
		parent::setUp();

		$this->path = (string) tempnam( sys_get_temp_dir(), 'upl' );
		file_put_contents( $this->path, str_repeat( 'a', 2048 ) );

		Functions\when( '__' )->returnArg();
		Functions\when( 'acf_get_filesize' )->alias( fn ( mixed $size ): float => (float) $size * self::BYTES_PER_MB );
		Functions\when( 'acf_format_filesize' )->alias( fn ( mixed $size ): string => "{$size} MB" );
	}

	protected function tearDown(): void {
		unlink( $this->path );

		parent::tearDown();
	}

	public function test_only_files_for_allow_listed_file_fields_are_collected(): void {
		$files = [
			'name'     => [ 'field_cv' => 'cv.pdf', 'field_name' => 'x.pdf', 'field_other' => 'y.pdf', 'field_empty' => '', 'field_many' => [ 'a.pdf' ] ],
			'tmp_name' => [ 'field_cv' => '/tmp/a', 'field_name' => '/tmp/b', 'field_other' => '/tmp/c', 'field_empty' => '', 'field_many' => [ '/tmp/d' ] ],
			'error'    => [ 'field_cv' => 0, 'field_name' => 0, 'field_other' => 0, 'field_empty' => UPLOAD_ERR_NO_FILE, 'field_many' => [ 0 ] ],
		];
		$fields = [
			[ 'key' => 'field_cv', 'type' => 'file' ],
			[ 'key' => 'field_name', 'type' => 'text' ],
			[ 'key' => 'field_empty', 'type' => 'file' ],
			[ 'key' => 'field_many', 'type' => 'file' ],
		];

		$this->assertSame(
			[ 'field_cv' => [ 'name' => 'cv.pdf', 'tmp_name' => '/tmp/a', 'error' => 0 ] ],
			Uploads::collect( $fields, $files )
		);
	}

	public function test_php_upload_errors_are_reported(): void {
		$this->assertSame( 'The file is too large.', Uploads::check( [], self::upload( UPLOAD_ERR_INI_SIZE ) ) );
		$this->assertSame( 'The file could not be uploaded. Please try again.', Uploads::check( [], self::upload( UPLOAD_ERR_PARTIAL ) ) );
	}

	public function test_a_path_php_did_not_upload_is_refused(): void {
		$upload = [ 'name' => 'passwd.txt', 'tmp_name' => $this->path, 'error' => UPLOAD_ERR_OK ];

		$this->assertSame( 'The file could not be uploaded. Please try again.', Uploads::check( [], $upload ) );
	}

	public function test_size_limits_of_the_field_apply(): void {
		Functions\when( 'wp_check_filetype_and_ext' )->justReturn( [ 'ext' => 'pdf', 'type' => 'application/pdf', 'proper_filename' => false ] );

		$this->assertSame( 'File size must be at least 1 MB.', Uploads::violation( [ 'min_size' => 1 ], $this->path, 'cv.pdf' ) );
		$this->assertSame( 'File size must not exceed 0.001 MB.', Uploads::violation( [ 'max_size' => 0.001 ], $this->path, 'cv.pdf' ) );
		$this->assertNull( Uploads::violation( [ 'min_size' => '', 'max_size' => 1 ], $this->path, 'cv.pdf' ) );
	}

	public function test_types_wordpress_does_not_allow_are_refused(): void {
		Functions\when( 'wp_check_filetype_and_ext' )->justReturn( [ 'ext' => false, 'type' => false, 'proper_filename' => false ] );

		$this->assertSame( 'This file type is not allowed.', Uploads::violation( [], $this->path, 'shell.php' ) );
	}

	public function test_scriptable_types_are_refused_even_when_the_site_allows_them(): void {
		Functions\when( 'wp_check_filetype_and_ext' )->justReturn( [ 'ext' => 'svg', 'type' => 'image/svg+xml', 'proper_filename' => false ] );

		$this->assertSame( 'This file type is not allowed.', Uploads::violation( [], $this->path, 'logo.svg' ) );
	}

	public function test_the_fields_own_type_list_applies_to_the_detected_extension(): void {
		Functions\when( 'wp_check_filetype_and_ext' )->justReturn( [ 'ext' => 'png', 'type' => 'image/png', 'proper_filename' => 'cv.png' ] );

		$this->assertSame( 'File type must be pdf, docx.', Uploads::violation( [ 'mime_types' => 'PDF, .docx' ], $this->path, 'cv.pdf' ) );
		$this->assertNull( Uploads::violation( [ 'mime_types' => 'pdf,png' ], $this->path, 'cv.pdf' ) );
		$this->assertNull( Uploads::violation( [ 'mime_types' => '' ], $this->path, 'cv.pdf' ) );
	}

	public function test_an_image_field_takes_only_images_within_its_pixel_limits(): void {
		Functions\when( 'wp_check_filetype_and_ext' )->justReturn( [ 'ext' => 'png', 'type' => 'image/png', 'proper_filename' => false ] );
		Functions\when( 'wp_getimagesize' )->justReturn( [ 800, 600 ] );

		$this->assertNull( Uploads::violation( [ 'type' => 'image', 'min_width' => 800, 'max_height' => '' ], $this->path, 'a.png' ) );
		$this->assertSame( 'Image width must be at least 1600px.', Uploads::violation( [ 'type' => 'image', 'min_width' => 1600 ], $this->path, 'a.png' ) );
		$this->assertSame( 'Image height must not exceed 500px.', Uploads::violation( [ 'type' => 'image', 'max_height' => 500 ], $this->path, 'a.png' ) );
		$this->assertNull( Uploads::violation( [ 'type' => 'file', 'min_width' => 1600 ], $this->path, 'a.png' ) );

		Functions\when( 'wp_getimagesize' )->justReturn( false );

		$this->assertSame( 'Please choose an image.', Uploads::violation( [ 'type' => 'image' ], $this->path, 'a.png' ) );
	}

	public function test_a_file_inside_a_group_is_collected_under_its_input_name(): void {
		$inner  = [ 'key' => 'field_inner', 'name' => 'inner', 'type' => 'group', 'sub_fields' => [ [ 'key' => 'field_cv', 'name' => 'cv', 'type' => 'file' ] ] ];
		$fields = [ [ 'key' => 'field_docs', 'name' => 'docs', 'type' => 'group', 'sub_fields' => [ $inner, [ 'key' => 'field_note', 'name' => 'note', 'type' => 'text' ] ] ] ];
		$files  = [
			'name'     => [ 'field_docs' => [ 'field_inner' => [ 'field_cv' => 'cv.pdf' ], 'field_note' => 'sneaky.pdf' ] ],
			'tmp_name' => [ 'field_docs' => [ 'field_inner' => [ 'field_cv' => '/tmp/php1' ], 'field_note' => '/tmp/php2' ] ],
			'error'    => [ 'field_docs' => [ 'field_inner' => [ 'field_cv' => UPLOAD_ERR_OK ], 'field_note' => UPLOAD_ERR_OK ] ],
		];

		$this->assertSame(
			[ 'acf[field_docs][field_inner][field_cv]' => [ 'name' => 'cv.pdf', 'tmp_name' => '/tmp/php1', 'error' => UPLOAD_ERR_OK ] ],
			Uploads::collect( $fields, $files )
		);
	}

	private static function upload( int $error ): array {
		return [
			'name'     => 'cv.pdf',
			'tmp_name' => '',
			'error'    => $error,
		];
	}
}
