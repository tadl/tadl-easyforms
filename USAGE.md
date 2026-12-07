# WP EasyForms user guide

## Install WP EasyForms

Install and activate [WP Site Versions](https://wordpress.tools.tadl.org/plugins/wp-site-versions) before installing or updating WP EasyForms. WP EasyForms requires WordPress 6.5 or later.

Download the published ZIP from this catalog page. In WordPress, open **Plugins → Add New Plugin → Upload Plugin**, choose the ZIP and select **Install Now**, then **Activate Plugin**.

## Build a form

1. Open **EasyForms → Forms → Add New** in the WordPress dashboard. Choose a blank form or a starter for contact, feedback, event registration, or volunteer interest. Name the form and review its fields and notifications before publishing.
2. Add fields, set their labels and choices, and mark required questions. Use the move buttons or drag fields into order. Put instructions in the description so they stay available while visitors answer. Under **Personal information purpose**, choose the matching value for fields asking for a visitor’s own name, email, postal address, or other listed information.
3. To show a follow-up question only for certain answers, configure a conditional display rule on that field. Choose whether all or any of the rules must match.
4. Set a confirmation message or a redirect to a page on the same site. Save the form as **Published**.

To reuse a saved form, choose **Duplicate to draft** next to it in **EasyForms → Forms**. The copy has a new shortcode and starts with an empty entry list. Review the notifications and confirmation before publishing it.

## Split a long form into steps

Add a **Page break** between two fields where you want a new step to begin. Give the new step an optional title in the page break settings. To title the first step, move another page break above the first field. Put any question that controls a follow-up on the same or an earlier step.

Visitors select **Next** to move forward and **Back** to review or edit earlier answers. EasyForms validates the current step before advancing and saves the entry when the visitor submits the last step. A step is skipped if conditional display hides all of its questions.

## Add Turnstile spam protection

Open **Turnstile setup** under **Form settings** in the builder. A site administrator saves the keys once, and form editors choose which forms to protect.

1. In Cloudflare, go to [Turnstile](https://dash.cloudflare.com/?to=/:account/turnstile) and choose **Add widget**. Give it a name, such as **EasyForms**.
2. Under **Hostname Management**, enter the public hostname shown in the builder. Enter the hostname only (for example, `www.example.org`).
3. Select **Managed**, leave **Skip future security rule challenges for verified visitors** (pre-clearance) off, and choose **Create**.
4. Copy the **Site key** and **Secret key** to **EasyForms → Turnstile** in WordPress and save.
5. In the builder, check **Protect this form with Turnstile** and select **Save Form**. Purge any page cache for pages that embed the form and submit a test entry while signed out.

Turnstile loads when a visitor submits a protected form. Cloudflare receives verification data such as browser and network signals. The form answers stay in WordPress. Add this use of Turnstile to your site’s privacy notice. [Cloudflare Turnstile Privacy Addendum](https://www.cloudflare.com/turnstile-privacy-policy/)

Place an accessible way to send the same request, such as an email link or phone number, alongside a protected form. Check the published page with the site’s theme and a screen reader, including the security check and the alternate way to submit.

## Route notifications

Add a notification route for each recipient or team. Choose fixed recipient addresses and use conditions to select the route, such as a department chosen on the form. Each route has its own sender, reply-to address, subject and message. Add `{all_fields}` for a summary or `{entry_url}` for a link staff can open after signing in. A validated email field can supply the reply-to address.

## Place a form on a page

Copy the shortcode from **EasyForms → Forms**, paste it into a Shortcode block or the classic editor, then publish the page. Replace `123` with the form ID. Include `title="true"` to display the form title.

```text
[easyform id="123" title="true"]
```

Submit a test entry and check the confirmation, notification and stored entry. If the site caches form pages, keep their cache lifetime below seven days and purge the cache after editing a form.

## Review submissions

Open **EasyForms → Entries**, choose a form, and select **View**. Use **Search answers** to find text within a submitted answer. Use **From date** or **Through date** to filter by submission date in the site's time zone. The through date includes the entire day.

Select **Export matching entries (CSV)** with filters applied, or **Clear filters** to return to all entries. Open an individual submission to review its answers or delete it. Only users with the `manage_easyforms` capability can manage forms and entries. Activating the plugin grants this capability to the Administrator role.

For personal-data requests, review form entries in **EasyForms → Entries**. Verify which information belongs to the requester and redact other people's information before sharing a copy. Review the site's retention policy before deleting an entry. Handle these entries alongside WordPress's personal-data export and erasure tools.

## Updating WP EasyForms

**Sites running 0.1.10 or earlier** need one manual ZIP replacement to start receiving TADL updates. Repeat these steps on each WordPress installation that has an older copy.

1. Download the published WP EasyForms ZIP (0.1.11 or later) from [TADL WordPress Tools](https://wordpress.tools.tadl.org/plugins/wp-easyforms).
2. In WordPress, open **Plugins → Add New Plugin → Upload Plugin**. Choose the ZIP and click **Install Now**.
3. Check the installed and uploaded versions, then click **Replace current with uploaded**. This updates the plugin files in place and keeps your forms and entries.
4. Under **Plugins → Installed Plugins**, verify that WP EasyForms is active and shows the uploaded version.

**For subsequent releases**, keep WP EasyForms active. After a new version is published, open **Dashboard → Updates → Check again**. Under **Plugins → Installed Plugins**, click **Update now** on the WP EasyForms row. You can also select WP EasyForms on **Dashboard → Updates** and click **Update Plugins**. To have WordPress install later releases automatically, select **Enable auto-updates** on the plugin row.
