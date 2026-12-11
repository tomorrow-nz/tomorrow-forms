<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset=".github/logo-dark.svg">
    <img src=".github/logo-light.svg" alt="tomorrow" width="420">
  </picture>
</p>

<h1 align="center">Tomorrow Forms</h1>

<p align="center">
  Front-end forms for WordPress, built from Advanced Custom Fields field groups.
</p>

<p align="center">
  <a href="https://packagist.org/packages/tomorrow/forms"><img src="https://img.shields.io/packagist/v/tomorrow/forms?label=version&color=111111" alt="Latest version"></a>
  <img src="https://img.shields.io/badge/php-8.4-111111" alt="PHP 8.4">
  <img src="https://img.shields.io/badge/acf%20pro-6.8%2B-111111" alt="ACF Pro 6.8 or later">
  <img src="https://img.shields.io/badge/license-GPL--2.0--or--later-111111" alt="GPL-2.0-or-later">
</p>

<p align="center">
  <a href="#installation">Installation</a> ·
  <a href="#usage">Usage</a> ·
  <a href="#styling">Styling</a> ·
  <a href="#compatibility">Compatibility</a>
</p>

---

A form is a set of ACF field groups plus settings for notifications, entries, restrictions and integrations.

| | |
|---|---|
| **Light front end** | Twig templates and one small ES module. No jQuery, no ACF admin assets. |
| **Strict submissions** | A REST endpoint that only accepts the fields the form showed. |
| **Entries and email** | Entries saved as posts; notifications sent after the response and logged on the entry. |
| **Integrations** | Mailchimp, reCAPTCHA v2 (invisible), Cloudflare Turnstile and webhooks. |
| **Editing** | Forms can create or edit posts and users, with capability checks. |
| **Drop-in** | Keeps Advanced Forms' forms, entries, hooks and functions. |

## Requirements

- PHP 8.4
- Advanced Custom Fields Pro 6.8 or later
- Timber 1 or 2 loaded by the theme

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

Supported field types: text, textarea, number, range, email, url, password, select, checkbox, radio, button group, true/false, date picker, file, image, group, repeater and message.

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

### Validation messages

Each field shows its own error, the first one takes focus, and an alert region tells a screen reader how many fields need fixing. On a form's Validation tab, choose whether that count is also shown as a toast (the default), as a notification bar above the form that links to each field, or both, and change its wording; `{count}` in the message becomes the number.

A required field says "<Label> is required" unless the field's Validation tab in ACF gives it a Required message.

### Stats

Each form counts its views, starts, pages reached, completions and the fields that fail validation, as daily totals. No cookies, IP addresses or per-visitor rows are stored, and visits from people who can edit forms are not counted. The **Stats** box on a form's edit screen shows the last 7, 30 or 90 days, and the forms list shows each form's conversion. `tomorrow/forms/stats/enabled` (`$enabled`, `$form_key`) turns counting off.

### Entries

The entries list filters by form, month and read state, and its search matches submitted values. New entries start unread. **Export CSV** downloads the entries matching the current filters for one form; the same export is linked from a form's Entries tab and from the forms list. Cells a spreadsheet would read as a formula are prefixed with `'`.

Every notification sent for an entry is logged on it (name, recipient, subject, time, outcome; never the body). The **Notifications** box on an entry lists the log and offers **Send again** and **Resend all**.

### Entry retention

**Forms → Settings → Privacy → Delete entries after** sets a number of days after which entries are permanently deleted; blank keeps them forever. A form's Entries tab can override it (0 keeps that form's entries forever). A daily clean-up deletes expired entries with the files that submission uploaded, unless something else still uses a file. `tomorrow/forms/entry_retention_days` has the last word.

### Conditional notifications and webhooks

Each email can have **Only send when** rules (field, operator, value; match all or any). A form's Integrations tab takes webhooks: once the visitor has their response, each active webhook is posted the submission as JSON, signed with `X-Tomorrow-Forms-Signature: sha256=…` when it has a secret. Addresses must be https. Filters: `tomorrow/forms/webhook/payload`, `tomorrow/forms/webhook/args`.

### Spam protection

Every form has a honeypot. A form's Integrations tab can also turn on Google reCAPTCHA (v2 invisible), Cloudflare Turnstile (keys under **Forms → Settings**), and **Reject submissions faster than N seconds**. On a cached page the fill-time check only catches bots in the first seconds after the cache refreshes.

### Save and resume

**Save progress in the visitor's browser** on a form's Display tab keeps what a visitor has entered in their browser's `localStorage` for 14 days (`tomorrow/forms/draft_days`), restores it on their next visit and offers **Start over**. Files and passwords are never kept, and nothing is sent to the server until the form is submitted.

### Previewing a form

**Preview** on a form's edit screen and in the forms list opens the form on the front end for someone who can edit it, drafts included. A preview submission is validated and shows the success message, but nothing is saved or sent.

### Updates

The plugin updates itself from its [GitHub releases](https://github.com/tomorrow-nz/tomorrow-forms/releases): a new release shows on the Plugins screen like any other update, and installs in the background within about twelve hours. Pre-releases are ignored, so a version can be tried on staging before it reaches other sites. Auto-updates are switched on when the plugin first runs and can be turned off with the usual toggle on the Plugins screen. To decide it in code instead, which locks the toggle:

```php
add_filter( 'tomorrow/forms/auto_update', '__return_false' );
```

Do not also install the plugin through Composer on a site that updates this way: the next `composer install` would put the locked version back.

### Custom field types

A field type the theme registers with ACF itself, such as a signature pad, is shown once the theme lists it. It prints with its own `render_field()` under the name the form posts, its value is saved as posted, and emails show what its `format_value()` returns.

```php
add_filter( 'tomorrow/forms/custom_field_types', fn ( $types ) => [ ...$types, 'signature' ] );
```

### Repeaters

A repeater shows its rows with a remove button each and an add button, held to the field's minimum and maximum. Rows are reordered by dragging the handle, or with the up and down arrow keys while it has focus. Sub-fields can be any supported type except file, image, page, calculated and password, and conditional logic works within a row. A group takes file and image fields too. The form fires `af:rows-changed` with `detail.repeater` when a row is added, removed or moved.

### Editing posts and users

A form set to edit a post checks `edit_post` for the visitor. To let someone edit a post WordPress would not, such as a retailer and the one store their account is tied to:

```php
add_filter( 'tomorrow/forms/editing/may_edit_post', fn ( $allowed, $post_id ) => $allowed || owns_store( $post_id ), 10, 2 );
```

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
