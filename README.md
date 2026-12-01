# WP EasyForms

WP EasyForms is a self-hosted WordPress form builder for organizations that need control of their submission data. It provides a visual form editor, conditional fields, stored entries, conditional email routing, CSV export, and accessible responsive forms without a hosted form service.

## Why this exists

We built WP EasyForms because too many WordPress form plugins are either unnecessarily complicated or reserve practical features—such as stored entries, conditional fields, and useful notification routing—for recurring paid plans. We wanted a small, understandable plugin that covers the features our websites actually need, keeps submission data on our servers, and does not depend on a subscription or hosted form service.

This is not an attempt to reproduce every feature, integration, or upsell found in a large commercial form platform. The goal is a focused, secure, accessible form builder that is straightforward to operate and maintain.

## Current feature set

- Drag-and-drop (plus keyboard-friendly click and move button) form builder.
- Text, email, paragraph, dropdown, radio, checkbox, number, phone, URL, date, and hidden fields.
- Multi-rule `all`/`any` conditional display with show and hide actions.
- Multiple email routes, each with its own multi-rule conditions, recipients, sender, reply-to, subject, and message.
- Merge tags: `{all_fields}`, `{field:field_key}`, `{entry_id}`, `{entry_url}`, `{form_id}`, `{form_title}`, and `{site_name}`.
- Private server-side entry storage, protected individual entry links, paginated entry browsing, deletion, and CSV export.
- Success messages or same-site redirect confirmations.
- Public forms rendered with `[easyform id="123"]` (add `title="true"` to show the form title), with high-contrast WCAG-oriented defaults, prominent keyboard focus, and generous control targets.
- Schema-based server validation, allow-listed choices, capability checks, signed submission tokens, a honeypot, and anonymous rate limiting.

This is an initial focused release, not feature parity with every WPForms Pro add-on. Payments, uploads, signatures, surveys, multi-page forms, integrations, entry editing, and reusable templates are not implemented yet.

## Installation and use

1. Copy the `wp-easyforms` directory to `wp-content/plugins/` and activate **WP EasyForms**.
2. Open **EasyForms → Add New**. Add fields, configure any conditional display rules, and save as Published.
3. Add notification routes. Each route should use fixed recipient addresses; use conditions such as “department equals IT” to route to the right team.
4. Copy the shortcode from **EasyForms → Forms** into a page or post.
5. View or export submissions under **EasyForms → Entries**.

Only users with the `manage_easyforms` capability can manage forms and entries. Activation grants that capability to the Administrator role; it can be delegated through a role-management plugin or custom code.

## Updating WP EasyForms

**Sites running 0.1.10 or earlier** need one manual ZIP replacement to start receiving TADL updates. Repeat these steps on each WordPress installation that has an older copy.

1. Download the published WP EasyForms ZIP (0.1.11 or later) from [TADL WordPress Tools](https://wordpress.tools.tadl.org/plugins/wp-easyforms).
2. In WordPress, open **Plugins → Add New Plugin → Upload Plugin**. Choose the ZIP and click **Install Now**.
3. Check the installed and uploaded versions, then click **Replace current with uploaded**. This updates the plugin files in place and keeps your forms and entries.
4. Under **Plugins → Installed Plugins**, verify that WP EasyForms is active and shows the uploaded version.

**For subsequent releases**, keep WP EasyForms active. After a new version is published, open **Dashboard → Updates → Check again**. Under **Plugins → Installed Plugins**, click **Update now** on the WP EasyForms row. You can also select WP EasyForms on **Dashboard → Updates** and click **Update Plugins**. To have WordPress install later releases automatically, select **Enable auto-updates** on the plugin row.

## Security and privacy notes

- Form definitions are non-public WordPress posts. Entry data is stored in the prefixed `easyforms_entries` table and is never exposed through a public read route.
- Recipient fields accept only configured email addresses. Submission values cannot control recipients, which prevents email-relay abuse. A submitted email can be used as `Reply-To` after validation.
- Each route can set a fixed From email and name. A blank From email uses the WordPress administrator email, and a mail-delivery plugin may override it with its authenticated sender.
- The rate-limit key uses a salted one-way hash of the request address; raw IP addresses and user agents are not stored with entries.
- Entries participate in WordPress core's personal-data export and erasure tools when the requested email appears as an exact stored value.
- Form pages cached for more than seven days can serve an expired submission token. Purge the page cache after form changes and configure page-cache lifetime below seven days for pages containing forms.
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

The next useful increments are file uploads with private storage, automatic retention policies, multi-page forms, reusable templates, entry search, and delivery logging/retry support. Payment and marketing integrations should be separate add-ons so the core plugin remains auditable and lightweight.
