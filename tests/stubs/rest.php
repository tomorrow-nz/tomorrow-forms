<?php

if ( ! class_exists( 'WP_REST_Request' ) ) {
	/**
	 * Just enough of the REST request for the submission endpoint, with WordPress's parameter precedence: body, query, URL.
	 */
	class WP_REST_Request {

		public function __construct(
			private array $url = [],
			private array $body = [],
			private array $files = [],
			private array $headers = [ 'accept' => 'application/json' ],
		) {
		}

		public function get_param( string $name ): mixed {
			return $this->body[ $name ] ?? $this->url[ $name ] ?? null;
		}

		public function get_url_params(): array {
			return $this->url;
		}

		public function get_body_params(): array {
			return $this->body;
		}

		public function get_file_params(): array {
			return $this->files;
		}

		public function get_header( string $name ): ?string {
			return $this->headers[ $name ] ?? null;
		}
	}
}

if ( ! class_exists( 'WP_REST_Response' ) ) {
	class WP_REST_Response {

		public function __construct(
			public mixed $data = null,
			public int $status = 200,
		) {
		}
	}
}
