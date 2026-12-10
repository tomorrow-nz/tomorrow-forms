# Tomorrow Forms

Front-end forms for WordPress built from Advanced Custom Fields field groups. A form is a set of ACF field groups plus settings for notifications, entries, restrictions and integrations.

- Forms render from Twig templates with one small ES module: no jQuery and no ACF admin assets on the front end.
- Submissions go to a REST endpoint and only accept the fields that belong to the form.
- Entries are saved as posts, notification emails are sent after the response, and both are logged on the entry.
- Integrations: Mailchimp and reCAPTCHA v2 (invisible).
- Forms can create or edit posts and users, with capability checks.

## Requirements

- PHP 8.4
- Advanced Custom Fields Pro 6.8 or later
- Timber 2 loaded by the theme

## Installation

Clone the repository into `wp-content/plugins/tomorrow-forms` and activate it, or install it with Composer:

```bash
composer require tomorrow/forms
```

The plugin has no runtime Composer dependencies and runs from a plain checkout.

## Usage

Create a form under **Forms** in the admin, assign field groups to it with the **Form** location rule, then render it:

```php
tomorrow_form( 'form_contact', [ 'submit_text' => 'Send' ] );
```

```twig
{{ function('tomorrow_form', 'form_contact') }}
```

```
[tomorrow_form form="form_contact"]
```

Supported field types: text, textarea, number, range, email, url, password, select, checkbox, radio, button group, true/false, date picker, file and message.

### Multi-page forms

Add a **Page** field to a field group: every field after it, up to the next Page field, is one page. The first Page field sets the Previous and Next button text and whether the steps are numbered. Next checks the current page on the server before moving on, and without JavaScript the form shows as one page.

The form fires `af:page-changed` with `detail.page` and `detail.previous`. The `af/form/previous_button_atts` and `af/form/next_button_atts` filters change the buttons' attributes.

### Calculated fields

Add a **Calculated** field to a field group, then set what it shows on the **Calculated** tab of the form's settings, using merge tags such as `{field:quantity}`. The content is worked out on the server as the visitor fills in the form and again when the form is submitted, so it can be used in emails and is saved with the entry.

```php
add_filter( 'af/field/calculate_value/name=total', fn ( $value ) => '$' . ( 25 * (int) af_get_field( 'quantity' ) ) );
```

Each update fires `af:calculated` with `detail.key`, `detail.name` and `detail.value`. Dispatch `af:calculate` on the form to refresh after changing a value in script.

A theme can override any template by adding a file with the same name under its own `views/forms/` directory.

## Styling

A page with a form loads `assets/forms.css`: a small baseline that honours each ACF field's width (floats, with row starts worked out on the server, so a theme that makes `.af-fields` a flex or grid container takes over), makes inputs full width and styles validation errors and the multi-page steps. It keeps the field padding and label spacing ACF's stylesheet gave a front-end form, so a theme styled on top of Advanced Forms looks the same.

The rules sit at or below the specificity of ACF's own, so theme rules written against ACF still win. Spacing and the error colour are custom properties on `.af-form`: `--af-field-padding`, `--af-label-gap` and `--af-error-color`.

To ship no styles at all:

```php
add_filter( 'tomorrow/forms/enqueue_style', '__return_false' );
```

## Date picker

A date field shows a text input in the field's ACF display format with a small calendar, in place of jQuery UI's. It has no dependencies, works from the keyboard (arrows, Page Up/Down, Enter, Escape) and posts the same value as before. Without JavaScript the browser's own date input is used. To always use the browser's:

```php
add_filter( 'tomorrow/forms/date_picker', '__return_false' );
```

## Compatibility

The plugin stores forms and entries in the `af_form` and `af_entry` post types and provides the `af/…` hooks, the `af_*` functions and the `advanced_form()` function and shortcode, so sites built on the Advanced Forms plugin keep their forms, settings, entries and theme code. It does nothing while that plugin is active.

## Development

```bash
composer install
composer test
node --test tests/js/*.test.mjs
```

## License

GPL-2.0-or-later
