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

A theme can override any template by adding a file with the same name under its own `views/forms/` directory.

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
