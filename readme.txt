=== WP EasyForms ===
Tags: forms, form builder, conditional logic, entries, email
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.3.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Secure, self-hosted forms with a visual builder, conditional fields, stored entries, and conditional email routing.

== Description ==

WP EasyForms provides built-in templates, a drag-and-drop builder, multi-step forms, conditional fields and email routing, private entry storage, entry search, and CSV export. Every built-in feature is available on activation.

Use `[easyform id="123"]` to embed a published form.

== Installation ==

Install and activate [WP Site Versions](https://wordpress.tools.tadl.org/plugins/wp-site-versions) before installing or updating WP EasyForms.

1. Upload the plugin directory to `/wp-content/plugins/`.
2. Activate WP EasyForms.
3. Create and publish a form under EasyForms in the WordPress admin.
4. Place the form shortcode on a page.

= Updating WP EasyForms =

**Sites running 0.1.10 or earlier** need one manual ZIP replacement to start receiving TADL updates. Repeat these steps on each WordPress installation that has an older copy.

1. Download the published WP EasyForms ZIP (0.1.11 or later) from [TADL WordPress Tools](https://wordpress.tools.tadl.org/plugins/wp-easyforms).
2. In WordPress, open **Plugins → Add New Plugin → Upload Plugin**. Choose the ZIP and click **Install Now**.
3. Check the installed and uploaded versions, then click **Replace current with uploaded**. This updates the plugin files in place and keeps your forms and entries.
4. Under **Plugins → Installed Plugins**, verify that WP EasyForms is active and shows the uploaded version.

**For subsequent releases**, keep WP EasyForms active. After a new version is published, open **Dashboard → Updates → Check again**. Under **Plugins → Installed Plugins**, click **Update now** on the WP EasyForms row. You can also select WP EasyForms on **Dashboard → Updates** and click **Update Plugins**. To have WordPress install later releases automatically, select **Enable auto-updates** on the plugin row.

== Changelog ==

= 0.3.1 =
* Verify compatibility with WordPress 7.2.

= 0.3.0 =
* Start with a built-in template or duplicate an existing form as a draft.
* Break longer forms into steps with titles, progress, and validation as visitors advance.
* Search entries by answer, filter by submission date, and export matching entries to CSV.

= 0.2.3 =
* Require WP Site Versions and WordPress 6.5 or later for native plugin dependency controls.

= 0.2.2 =
* Add linked validation feedback, screen-reader-friendly submission progress, and required-choice instructions.
* Preserve keyboard focus in the builder and label field actions and conditional rules.
* Let editors declare personal information purpose and improve layouts for narrow screens.
* Let staff review an entry before permanently deleting it.

= 0.2.1 =
* Apply EasyForms permissions to form records in WordPress core and extend CSV text protection.
* Handle personal data requests for form entries through staff review.

= 0.2.0 =
* Add optional Cloudflare Turnstile protection with site-wide keys and setup instructions in the form builder.

= 0.1.12 =
* Confirm compatibility with WordPress 7.1.5.

= 0.1.11 =
* Check TADL WordPress Tools for new releases and support manual and automatic updates from WordPress.

= 0.1.10 =
* Reorganize the builder so form settings have a dedicated sidebar card and field-only tools hide outside the Fields tab.

= 0.1.9 =
* Keep the EasyForms menu expanded and Forms highlighted while using the hidden form builder.

= 0.1.8 =
* Restore access to the form builder while keeping its redundant submenu item hidden.

= 0.1.7 =
* Simplify form navigation with a Back to Forms action and consistent Forms menu highlighting.

= 0.1.6 =
* Add protected, linkable entry views, an entry URL notification merge tag, and paginated entry browsing.

= 0.1.5 =
* Add high-contrast accessible form defaults, stronger keyboard focus, larger targets, and improved submission announcements.

= 0.1.4 =
* Add configurable From email and name fields to notification routes, defaulting to the site administrator.

= 0.1.3 =
* Keep choice values synchronized with choice label changes while preserving conditional references.

= 0.1.2 =
* Replace the choice textarea with individual label and value fields and add/remove controls.

= 0.1.1 =
* Keep field keys synchronized with label changes while preserving rule and merge-tag references.

= 0.1.0 =
* Initial development release.
