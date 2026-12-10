=== Lightweight Site Essentials ===
Contributors: xllentech
Tags: contact form, smtp, cookie consent, hide login, redirect
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.6.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Contact form with enquiries inbox, SMTP, cookie consent for Google Analytics, hide login, redirects, 404 log and revision cleanup in one small plugin.

== Description ==

**Lightweight Site Essentials** replaces seven separate plugins with one small, fast plugin. There's no bloat, no ads, no upsells, and nothing loads on the front end unless a feature needs it.

= Contact form, spam protection and enquiries inbox =
* `[lse_contact_form]` shortcode with a field picker: show/hide, required, label, placeholder, half or full width, order. Fields include name, email, company, phone, subject, a topic dropdown, message and a consent checkbox.
* Selectable designs, themed with CSS variables (`--lse-cf-*`).
* Spam protection with no CAPTCHA: honeypot, signed timestamp (works with page caching), per-IP rate limit using the real visitor IP behind Cloudflare, input checks and length limits, plus optional Cloudflare Turnstile. Counters, status and a technical reference are shown in a Spam protection tab.
* Every message is saved to an **Enquiries** inbox before it is emailed, so nothing is lost if email fails. The inbox has an unread counter, email delivery status, Reply by email, **Excel (.xlsx) and CSV export**, auto-delete after N days, and WordPress personal data export/erase.

= 1. SMTP email delivery =
* Send all WordPress email through any SMTP server: Google Workspace, Microsoft 365, Hostinger, SendGrid, Mailgun, Amazon SES and more.
* Site-wide sender name and address, replacing `wordpress@yourdomain`, with an optional force override.
* Password stored encrypted (AES-256), or define `LSE_SMTP_PASS` in wp-config.php.
* Test email with clear error messages.

= 2. Cookie consent, Google Analytics and ad tracking =
* **Two tracking levels:**
  * **Analytics only:** Google Analytics with a simple Accept / Reject. Advertising signals are always denied.
  * **Analytics + Advertising:** Google Consent Mode v2 ad signals, optional Google Ads, Meta Pixel and LinkedIn Insight tags, and separate Analytics and Marketing choices in a "Manage preferences" panel.
* Optional Google Advanced consent mode (cookieless pings before consent, for conversion modelling).
* Share consent with subdomains (e.g. your app) through a cookie domain setting. `window.lseConsent` and the `lse:consent` event let other scripts follow the choice.
* **Region-aware:** visitors from the EU/EEA, UK and Switzerland (editable list) must opt in before Google Analytics loads. Visitors elsewhere get analytics with an opt-out notice.
* Or choose opt-in for everyone, or an opt-out notice for everyone. Google Consent Mode v2 signals are sent.
* Equal-weight Accept and Reject buttons, a "Cookie Settings" link to change consent, and Analytics cookies deleted when consent is withdrawn.
* Respects Global Privacy Control. Logged-in users are never tracked. Works with page caching.
* About 3 KB inline. Easy to theme with CSS variables, and fires a `lse:consent` JavaScript event.

= 3. Custom login URL (hide login) =
* Move the login page to a secret address such as `/team-entrance/`.
* `wp-login.php` and logged-out `/wp-admin/` return "not found", which stops most automated login attacks.
* Password reset emails, logout links and password-protected posts keep working.
* The new address is emailed to the site admin. If you're locked out, use `define( 'LSE_DISABLE_HIDE_LOGIN', true );`.
* **Login page logo:** replace the WordPress logo with your brand logo (your site logo or any image) and link it to your website instead of wordpress.org.

= 4. Redirects =
* 301, 302 and 307 redirects from old URLs to new pages, posts or other sites, plus 410 Gone for deliberately deleted content.
* Wildcards for whole sections: `/old-blog/*` → `/blog/*`. The query string is passed on.
* Add redirects one at a time or in bulk (paste lines or CSV), and export to CSV. Hit counts and last-used dates.
* One click from the 404 log creates a redirect for a missing URL.
* Rules are cached, so there's no database query per page view. Loop protection is built in.

= 5. 404 error log =
* See which missing URLs visitors and crawlers request, with hit counts, first and last seen dates, referrer and user agent.
* Search, sort by most hits, delete entries and export to CSV. Ignore patterns for noisy bot probes.
* One row per URL and automatic daily pruning, so the table stays small. No IP addresses are stored.

= 6. Revisions cleanup =
* See how many revisions each content type has, and the space they use.
* Keep the latest N revisions per page or post and delete the rest, now or automatically every week.
* Optionally limit new revisions to the same number. Unsaved autosaves are never deleted.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/` and activate it.
2. Go to **Site Essentials** in the admin menu and configure the sections you need. Every feature except the 404 log is off until you set it up.
3. Optionally, add `[lse_cookie_settings]` (or any link to `#cookie-settings`) to your footer.

== Frequently Asked Questions ==

= I forgot my custom login address =
Check the email sent to the site admin when it was set. Or add `define( 'LSE_DISABLE_HIDE_LOGIN', true );` to wp-config.php and log in at `wp-login.php`.

= How is the visitor's country detected for cookie consent? =
In the browser, from Cloudflare's `/cdn-cgi/trace` endpoint on your own domain, so the site must be proxied through Cloudflare. Otherwise the "Country unknown" setting applies.

= Is this legal advice? =
No. Check the privacy requirements that apply to your business with a qualified adviser.

== Screenshots ==

1. The contact form on the front end (Design 1).
2. Contact form settings: design, and which fields to show, require and order.
3. Spam protection: counters and how each layer works.

== External services ==

This plugin connects to the following third-party services, only when you turn on the feature that needs them. Nothing is sent to XllenTech.

= Cloudflare Turnstile (optional spam check on the contact form) =
Used to tell real visitors from bots when you enable Turnstile and enter your own site and secret keys under Site Essentials → Contact Form.
* On pages with the contact form, the visitor's browser loads `https://challenges.cloudflare.com/turnstile/v0/api.js`, which runs Cloudflare's check and may send Cloudflare browser and device signals.
* When the form is submitted, your server sends the Turnstile token, your secret key and the visitor's IP address to `https://challenges.cloudflare.com/turnstile/v0/siteverify` to verify it.
Cloudflare [Terms of use](https://www.cloudflare.com/website-terms/), [Privacy policy](https://www.cloudflare.com/privacypolicy/), [Turnstile privacy addendum](https://www.cloudflare.com/turnstile-privacy-policy/).

= Cloudflare country lookup (cookie consent) =
When cookie consent is set to "region-aware", the visitor's browser requests `/cdn-cgi/trace` on your own domain to read the visitor's country, which decides whether consent is required before analytics. This works only if your site is proxied through Cloudflare; the request goes to your own domain and no data is sent elsewhere by the plugin.
Cloudflare [Terms of use](https://www.cloudflare.com/website-terms/), [Privacy policy](https://www.cloudflare.com/privacypolicy/).

= Google Analytics and Google Ads (gtag.js) =
When you enter a Google Analytics measurement ID (and, optionally, a Google Ads ID), the visitor's browser loads `https://www.googletagmanager.com/gtag/js` and sends page views and Google Consent Mode signals to Google. In opt-in regions this happens only after the visitor accepts (or, with Advanced consent mode enabled, as cookieless pings before consent). Logged-in users are never tracked.
Google [Terms of service](https://policies.google.com/terms), [Privacy policy](https://policies.google.com/privacy).

= Meta Pixel (optional, "Analytics + Advertising" level only) =
When you enter a Meta Pixel ID, the visitor's browser loads `https://connect.facebook.net/en_US/fbevents.js` and sends page views to Meta, only after the visitor accepts marketing cookies.
Meta [Terms](https://www.facebook.com/legal/terms), [Privacy policy](https://www.facebook.com/privacy/policy/).

= LinkedIn Insight Tag (optional, "Analytics + Advertising" level only) =
When you enter a LinkedIn partner ID, the visitor's browser loads `https://snap.licdn.com/li.lms-analytics/insight.min.js` and sends page views to LinkedIn, only after the visitor accepts marketing cookies.
LinkedIn [User agreement](https://www.linkedin.com/legal/user-agreement), [Privacy policy](https://www.linkedin.com/legal/privacy-policy).

= Your SMTP server =
When you set up SMTP, WordPress email (including contact form messages) is sent through the mail server you enter, under that provider's terms and privacy policy.

== Changelog ==

= 1.6.3 =
* WordPress.org readiness: database queries use prepared statements for table names and ID lists, all admin output is escaped, inline scripts are printed with wp_print_inline_script_tag(), and exports use wp_delete_file().
* Contact form designs are now simply named "Design 1" and "Design 2". Use `design="d1"` or `design="d2"` in the shortcode; the older design names still work.
* Readme: "External services" section listing every third-party service and when it is used, screenshots list, shorter plugin name and summary.

= 1.6.2 =
* Fix: the reply name showed with escaped quotes in the To line when replying to a form email ("\"Jane\"" <…>). Reply-To is now Jane <jane@example.com>; commas and semicolons in names are removed so the header can't be split.

= 1.6.1 =
* New: the Spam protection tab shows the last failed Turnstile check — Cloudflare's error code, when it happened, a plain-English explanation (e.g. site key and secret key from different widgets), and when checks passed again. "Reset counters" clears it.

= 1.6.0 =
* New: Reply-To on every form email is the email the visitor entered, so "Reply" answers them directly. Forms with more than one email field (e.g. Parent 1 / Parent 2) get a per-form choice of which one replies go to, under Email / SMTP → Form replies. If the chosen field was left empty, the form's other email is used.
* New for developers: `lse_reply_to_forms` filter to list a form's email fields, `lse_reply_to_address( $form_id, $fields, $emails )` to build the header, and the `lse_reply_to_address` filter.

= 1.5.2 =
* Export: built-in columns (Name, Email, Phone…) use the label the form stored when every exported entry agrees, so theme forms export with their own headers (e.g. "Parent 1 full name").

= 1.5.1 =
* Fix: the browser tab title showed "Contact Form" on every settings section; it now shows the open section's name.
* Fix: the Enquiries screen now has a proper page heading, in line with the other sections.
* New: every Site Essentials page shows the plugin version and "by XllenTech Solutions" at the right of the page header.

= 1.5.0 =
* New: other forms (for example a theme's own client forms) can save to the Enquiries inbox with `lse_enquiry_save( $fields, $page_url, 'Form name' )`. The form name shows in a new "Form" column, the list can be filtered by form, and the export can be limited to one form.
* New: the Excel/CSV export includes every stored field as a column, not only the contact form's fields.
* New: `lse_enquiry_saved` action after an enquiry is saved.
* Fully compatible with existing sites and with callers that pass two arguments.

= 1.4.3 =
* Fix: the "Choose image" button for the login page logo didn't open the Media Library.

= 1.4.2 =
* New: brand logo and logo link on the login page (Site Essentials → Login Page).

= 1.4.1 =
* Admin: Site Essentials is now a main menu item, with Enquiries first and one item per section.
* Fix: after sending, the confirmation message is no longer hidden behind a sticky site header (`--lse-cf-scroll-offset`).
* New: "If spam starts getting through" and "Technical reference" cards in the Spam protection tab.

= 1.4.0 =
* New: contact form with a field picker and designs, spam protection with counters, and an Enquiries inbox with Excel/CSV export (moved from the VerifiableLetter theme; settings, counters and enquiries are imported automatically).

= 1.3.1 =
* Fix: the SMTP password was encrypted twice when settings were saved for the first time (or imported on activation), so email failed until the password was saved again. Settings saves now run safely once.

= 1.3.0 =
* New: "Analytics + Advertising" tracking level with Google Consent Mode v2 ad signals, Google Ads / Meta Pixel / LinkedIn Insight tags, a Manage preferences panel, Advanced consent mode and a shared cookie domain for subdomains.

= 1.2.0 =
* New: redirect manager (301/302/307/410, wildcards, bulk add, CSV export, "Redirect" button in the 404 log).

= 1.1.0 =
* Renamed from "Lightweight SMTP & Cookie Consent". Settings are imported automatically.
* New: custom login URL, 404 log and revisions cleanup.

= 1.0.0 =
* SMTP, sender override, test email, and region-aware cookie consent with Google Analytics.
