<?php

namespace Tomorrow\Forms\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether an entry has been opened, as the list filters, row actions and bulk actions name it.
 */
enum ReadState: string {

	case Read   = 'read';
	case Unread = 'unread';

	const QUERY_VAR = 'entry_read';

	const ACTION_PREFIX = 'af_mark_';

	/**
	 * The state asked for in the list's Read/Unread filter, or null for all entries.
	 */
	public static function requested(): ?self {
		$requested = $_GET[ self::QUERY_VAR ] ?? '';

		return is_string( $requested ) ? self::tryFrom( $requested ) : null;
	}

	public static function fromAction( string $action ): ?self {
		if ( ! str_starts_with( $action, self::ACTION_PREFIX ) ) {
			return null;
		}

		return self::tryFrom( substr( $action, strlen( self::ACTION_PREFIX ) ) );
	}

	public function action(): string {
		return self::ACTION_PREFIX . $this->value;
	}

	public function opposite(): self {
		return self::Read === $this ? self::Unread : self::Read;
	}

	/**
	 * The meta query clause that keeps only entries in this state.
	 */
	public function clause(): array {
		return [
			'key'     => ReadStatus::META,
			'compare' => self::Unread === $this ? 'EXISTS' : 'NOT EXISTS',
		];
	}

	public function label(): string {
		return self::Read === $this ? __( 'Read', 'tomorrow-forms' ) : __( 'Unread', 'tomorrow-forms' );
	}

	public function actionLabel(): string {
		return self::Read === $this ? __( 'Mark as read', 'tomorrow-forms' ) : __( 'Mark as unread', 'tomorrow-forms' );
	}
}
