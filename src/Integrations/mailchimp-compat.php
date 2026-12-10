<?php

use Tomorrow\Forms\Integrations\MailchimpClient;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( '_af_mailchimp_api_key' ) ) {
	function _af_mailchimp_api_key() {
		return MailchimpClient::apiKey();
	}
}

if ( ! function_exists( '_af_mailchimp_data_center' ) ) {
	function _af_mailchimp_data_center() {
		return MailchimpClient::dataCenter() ?: false;
	}
}

if ( ! function_exists( '_af_mailchimp_lists' ) ) {
	function _af_mailchimp_lists() {
		return MailchimpClient::lists() ?? false;
	}
}
