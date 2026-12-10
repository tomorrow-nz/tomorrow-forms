<?php

namespace Tomorrow\Forms\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stands in for the Advanced Forms objects themes reach through AF()->classes to subscribe someone or to unhook the audience lookup.
 */
final class MailchimpLegacy {

	const CLASSES = [ 'pro_core_mailchimp', 'pro_admin_integrations' ];

	private static ?self $instance = null;

	public static function instance(): self {
		return self::$instance ??= new self();
	}

	public function add_subscriber_to_list( $form, $fields, $args = [] ) {
		Mailchimp::subscribeLater( (array) $form, (array) $fields, (array) $args );
	}

	public function populate_mailchimp_list_choices( $field ) {
		return Mailchimp::audienceChoices( $field );
	}
}
