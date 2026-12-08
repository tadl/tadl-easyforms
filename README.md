# TADL EasyForms

TADL EasyForms is a self-hosted WordPress form builder for organizations that need control of their submission data. It provides a visual form editor, conditional fields, stored entries, conditional email routing, CSV export, and accessible responsive forms without a hosted form service.

## Why this exists

We built TADL EasyForms because too many WordPress form plugins are either unnecessarily complicated or reserve practical features—such as stored entries, conditional fields, and useful notification routing—for recurring paid plans. We wanted a small, understandable plugin that covers the features our websites actually need, keeps submission data on our servers, and does not depend on a subscription or hosted form service.

This is not an attempt to reproduce every feature, integration, or upsell found in a large commercial form platform. The goal is a focused, secure, accessible form builder that is straightforward to operate and maintain.

## Current feature set

- Drag-and-drop (plus keyboard-friendly click and move button) form builder.
- Ready-to-edit contact, feedback, event registration, and volunteer interest templates, plus duplication to a new draft.
- Text, email, paragraph, dropdown, radio, checkbox, number, phone, URL, date, and hidden fields.
- Multi-step forms with optional step titles, progress, and validation between steps.
- Multi-rule `all`/`any` conditional display with show and hide actions.
- Multiple email routes, each with its own multi-rule conditions, recipients, sender, reply-to, subject, and message.
- Merge tags: `{all_fields}`, `{field:field_key}`, `{entry_id}`, `{entry_url}`, `{form_id}`, `{form_title}`, and `{site_name}`.
- Private server-side entry storage, protected individual entry links, paginated browsing, search by answer, date filtering, deletion, and CSV export.
- Success messages or same-site redirect confirmations.
- Public forms rendered with `[easyform id="123"]` (add `title="true"` to show the form title), with high-contrast WCAG-oriented defaults, prominent keyboard focus, and generous control targets.
- Schema-based server validation, allow-listed choices, capability checks, signed submission tokens, a honeypot, and anonymous rate limiting.
- Optional Cloudflare Turnstile protection per form, with setup instructions in the builder.

Every built-in feature is included with the plugin and available as soon as it is activated.

## Installation and use

Follow the usage guide to install the ZIP, build and embed a form, route email notifications, and manage entries. [Usage guide](https://github.com/tadl/tadl-easyforms/blob/main/USAGE.md)

## Plugin updates

Check for new releases under **Dashboard → Updates** in WordPress. [Update instructions](https://github.com/tadl/tadl-easyforms/blob/main/USAGE.md#updating-tadl-easyforms)

## Security and privacy notes

- Form definitions are non-public WordPress posts. Entry data is stored in the prefixed `easyforms_entries` table and is never exposed through a public read route.
- Recipient fields accept only configured email addresses. Submission values cannot control recipients, which prevents email-relay abuse. A submitted email can be used as `Reply-To` after validation.
- Each route can set a fixed From email and name. A blank From email uses the WordPress administrator email, and a mail-delivery plugin may override it with its authenticated sender.
- The rate-limit key uses a salted one-way hash of the request address; raw IP addresses and user agents are not stored with entries.
- Review EasyForms entries manually when handling personal-data requests. Form answers may mention other people. Verify what belongs to the requester before sharing or deleting an entry.
- Form pages cached for more than seven days can serve an expired submission token. Purge the page cache after form changes and configure page-cache lifetime below seven days for pages containing forms.
- Protected forms load Cloudflare Turnstile on submission. Sites with a restrictive content security policy should allow the Turnstile script and frame. [Cloudflare content security policy guide](https://developers.cloudflare.com/turnstile/reference/content-security-policy/)
- CSV values beginning with spreadsheet formula characters are prefixed with an apostrophe.
- Deactivation and uninstall do not remove forms or entries. Data removal is intentionally explicit to avoid accidental loss.
- Form entries can contain personal data. Site owners should set an appropriate retention policy and disclose collection in their privacy notice.

Filters for host-specific rate-limit handling:

```php
add_filter( 'wp_easyforms_rate_limit_max', fn() => 60 );
add_filter( 'wp_easyforms_rate_limit_identifier', function ( $address, $form_id ) {
	return $address; // Return a trusted, normalized client identifier.
}, 10, 2 );
```

Never trust a forwarded-IP header unless the web server has validated it against a known proxy.

## Development

Requirements: PHP 8.1+ and Composer. Composer resolves development dependencies against PHP 8.1 so the lockfile remains installable on the production runtime.

```sh
composer install
composer check
node --check assets/admin.js
node --check assets/public.js
```

The dependency-free behavior suite can also be run directly with `php tests/run.php`.

Every feature or behavior change must include a version bump in the plugin header, asset version constant, WordPress stable tag, and changelog. Use a patch release for backward-compatible fixes and small improvements, a minor release for substantial backward-compatible features, and a major release for breaking changes.

Important extension hooks:

- `wp_easyforms_submission_created` receives the entry ID, form definition, and sanitized values.
- `wp_easyforms_notification_failed` receives the form ID, entry ID, route, and failure reason.
- `wp_easyforms_rate_limit_max` changes the default 30 submissions/minute limit per form and identifier.
- `wp_easyforms_rate_limit_identifier` allows a trusted reverse-proxy setup to supply a normalized client identifier.

## Roadmap

Planned improvements include file uploads with private storage, automatic retention policies, and delivery logging and retries.
