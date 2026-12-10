<?php

use Tomorrow\Forms\AcfWriter;
use Tomorrow\Forms\Entries;
use Tomorrow\Forms\FieldType;
use Tomorrow\Forms\FieldScope;
use Tomorrow\Forms\Form;
use Tomorrow\Forms\FormRepository;
use Tomorrow\Forms\Forms;
use Tomorrow\Forms\Hooks;
use Tomorrow\Forms\LegacyPlugin;
use Tomorrow\Forms\MergeTags;
use Tomorrow\Forms\Renderer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'AF' ) ) {
	function AF(): LegacyPlugin {
		static $plugin = null;

		return $plugin ??= new LegacyPlugin();
	}
}

if ( ! function_exists( 'advanced_form' ) ) {
	function advanced_form( $form_id_or_key, $args = [] ) {
		ob_start();
		do_action( 'af/form/render', $form_id_or_key, $args );
		$output = (string) ob_get_clean();

		if ( $args['echo'] ?? true ) {
			echo $output;
		}

		return $output;
	}
}

if ( ! function_exists( 'af_is_valid_form_key' ) ) {
	function af_is_valid_form_key( $key ) {
		return FormRepository::isKey( $key );
	}
}

if ( ! function_exists( 'af_get_valid_form' ) ) {
	function af_get_valid_form( $form ) {
		if ( ! isset( $form['key'] ) ) {
			return false;
		}

		return FormRepository::withDefaults( (array) $form );
	}
}

if ( ! function_exists( 'af_form_from_key' ) ) {
	function af_form_from_key( $key ) {
		return FormRepository::isKey( $key ) ? af_get_form( $key ) : false;
	}
}

if ( ! function_exists( 'af_form_from_post' ) ) {
	function af_form_from_post( $form_post ) {
		$post_id = is_object( $form_post ) ? $form_post->ID ?? 0 : $form_post;

		return is_numeric( $post_id ) ? af_get_form( (int) $post_id ) : false;
	}
}

if ( ! function_exists( 'af_form_post_from_key' ) ) {
	function af_form_post_from_key( $key ) {
		return FormRepository::post( (string) $key ) ?? false;
	}
}

if ( ! function_exists( 'af_enqueue' ) ) {
	function af_enqueue() {
		Renderer::enqueue();
	}
}

if ( ! function_exists( 'af_assets_url' ) ) {
	function af_assets_url( $path = '' ) {
		return Forms::url( 'assets/' . $path );
	}
}

if ( ! function_exists( 'af_form_instance_hash' ) ) {
	function af_form_instance_hash( $form_key, $args ) {
		$args         = (array) $args;
		$args['form'] = $form_key;

		ksort( $args );

		return md5( (string) wp_json_encode( $args ) );
	}
}

if ( ! function_exists( 'af_pick_sub_field' ) ) {
	function af_pick_sub_field( $field, $selector ) {
		while ( ! empty( $selector ) && $field && isset( $field['sub_fields'] ) ) {
			$field = acf_search_fields( array_shift( $selector ), $field['sub_fields'] );
		}

		return $field;
	}
}

if ( ! function_exists( 'af_pick_sub_field_value' ) ) {
	function af_pick_sub_field_value( $field, $selector ) {
		$value = $field['value'];

		foreach ( (array) $selector as $name ) {
			if ( ! isset( $value[ $name ] ) ) {
				return false;
			}

			$value = $value[ $name ];
		}

		return $value;
	}
}

if ( ! function_exists( 'af_get_form' ) ) {
	function af_get_form( $form_id_or_key ) {
		if ( ! is_string( $form_id_or_key ) && ! is_int( $form_id_or_key ) ) {
			return false;
		}

		return FormRepository::find( $form_id_or_key )?->toArray() ?? false;
	}
}

if ( ! function_exists( 'af_get_forms' ) ) {
	function af_get_forms() {
		return array_map( fn( Form $form ) => $form->toArray(), FormRepository::all() );
	}
}

if ( ! function_exists( 'af_register_form' ) ) {
	function af_register_form( $form ) {
		return FormRepository::register( (array) $form )?->toArray() ?? false;
	}
}

if ( ! function_exists( 'af_get_form_field_groups' ) ) {
	function af_get_form_field_groups( $form_key ) {
		return FormRepository::fieldGroups( (string) ( $form_key['key'] ?? $form_key ) );
	}
}

if ( ! function_exists( 'af_get_form_fields' ) ) {
	function af_get_form_fields( $form_key, $type = 'all' ) {
		$scope = 'regular' === $type ? FieldScope::Stringable : FieldScope::All;

		return FormRepository::fields( (string) ( $form_key['key'] ?? $form_key ), $scope );
	}
}

if ( ! function_exists( 'af_has_submission' ) ) {
	function af_has_submission( $hash = false ) {
		$submission = Forms::submission();

		if ( ! $submission ) {
			return false;
		}

		return ! $hash || af_form_instance_hash( $submission->form->key, $submission->args ) === $hash;
	}
}

if ( ! function_exists( 'af_submission_failed' ) ) {
	function af_submission_failed( $key = false ) {
		$submission = Forms::submission();

		if ( ! $submission || ( $key && $key !== $submission->form->key ) ) {
			return false;
		}

		return $submission->failed();
	}
}

if ( ! function_exists( 'af_get_field_object' ) ) {
	function af_get_field_object( $field_key_or_name, $fields = false ) {
		$fields = $fields ?: Forms::submission()?->fields ?? [];

		foreach ( $fields as $field ) {
			if ( $field['key'] === $field_key_or_name || $field['name'] === $field_key_or_name ) {
				return $field;
			}
		}

		return false;
	}
}

if ( ! function_exists( 'af_get_field' ) ) {
	function af_get_field( $field_key_or_name, $fields = false ) {
		$fields = $fields ?: Forms::submission()?->fields ?? [];
		$field  = af_get_field_object( $field_key_or_name, $fields );

		if ( $field ) {
			return $field['value'];
		}

		foreach ( $fields as $parent ) {
			if ( isset( $parent['sub_fields'] ) && is_array( $parent['value'] ) && array_key_exists( $field_key_or_name, $parent['value'] ) ) {
				return $parent['value'][ $field_key_or_name ];
			}
		}

		return false;
	}
}

if ( ! function_exists( 'af_save_field' ) ) {
	function af_save_field( $field_key_or_name, $object_id ) {
		$field = af_get_field_object( $field_key_or_name );

		if ( ! $field ) {
			return false;
		}

		AcfWriter::save( $field, $object_id );

		return true;
	}
}

if ( ! function_exists( 'af_save_field_to_post' ) ) {
	function af_save_field_to_post( $field_key_or_name, $post_id ) {
		_deprecated_function( __FUNCTION__, '1.3.0', 'af_save_field()' );

		af_save_field( $field_key_or_name, $post_id );
	}
}

if ( ! function_exists( 'af_save_all_fields' ) ) {
	function af_save_all_fields( $object_id, $excluded_fields = [] ) {
		$submission = Forms::submission();

		if ( ! $submission ) {
			return false;
		}

		foreach ( $submission->fields as $field ) {
			// A password is only saved by a handler that names it, through af_save_field().
			if ( FieldType::Password->value !== $field['type'] && ! in_array( $field['key'], (array) $excluded_fields, true ) ) {
				AcfWriter::save( $field, $object_id );
			}
		}

		return true;
	}
}

if ( ! function_exists( 'af_add_error' ) ) {
	function af_add_error( $field_key_or_name, $message ) {
		$field = af_get_field_object( $field_key_or_name );

		if ( $field ) {
			acf_add_validation_error( "acf[{$field['key']}]", $message );
		}
	}
}

if ( ! function_exists( 'af_add_submission_error' ) ) {
	function af_add_submission_error( $message ) {
		Forms::submission()?->addError( (string) $message );
	}
}

if ( ! function_exists( 'af_resolve_merge_tags' ) ) {
	function af_resolve_merge_tags( $input, $fields = false ) {
		if ( is_array( $fields ) ) {
			return MergeTags::resolveWith( (string) $input, $fields );
		}

		return MergeTags::resolve( (string) $input );
	}
}

if ( ! function_exists( 'af_form_success_message' ) ) {
	function af_form_success_message( $form, $args ) {
		$form = Form::fromArray( (array) $form );

		if ( ! $form ) {
			return '';
		}

		$message = Hooks::filter( 'af/form/success_message', $form, $form->successMessage, $form->toArray(), (array) $args );

		return '<div class="af-success" role="status">' . wp_kses_post( MergeTags::resolve( (string) $message ) ) . '</div>';
	}
}

if ( ! function_exists( 'af_get_entries' ) ) {
	function af_get_entries( $form_key ) {
		return Entries::forForm( (string) $form_key );
	}
}

if ( ! function_exists( 'af_get_entry_count' ) ) {
	function af_get_entry_count( $form_key ) {
		return Entries::count( (string) $form_key );
	}
}
