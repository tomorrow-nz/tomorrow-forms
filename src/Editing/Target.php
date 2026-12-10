<?php

namespace Tomorrow\Forms\Editing;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What a form's `post` or `user` argument points at: a new object, an existing ID, or nothing usable.
 */
final readonly class Target {

	const CREATE = 'new';

	const CURRENT = 'current';

	const PARAM = 'param';

	private function __construct(
		public TargetKind $kind,
		public int $id = 0,
	) {
	}

	public static function fromArg( mixed $arg ): self {
		if ( self::CREATE === $arg ) {
			return new self( TargetKind::Create );
		}

		$id = self::id( $arg );

		return $id ? new self( TargetKind::Existing, $id ) : new self( TargetKind::None );
	}

	/**
	 * A positive whole number from a shortcode attribute, query string or signed argument, else 0.
	 */
	public static function id( mixed $value ): int {
		if ( is_int( $value ) ) {
			return max( 0, $value );
		}

		return is_string( $value ) && ctype_digit( $value ) ? (int) $value : 0;
	}

	public function creates(): bool {
		return TargetKind::Create === $this->kind;
	}

	public function exists(): bool {
		return TargetKind::Existing === $this->kind;
	}

	public function isNone(): bool {
		return TargetKind::None === $this->kind;
	}
}
