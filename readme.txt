=== SubtleForms License Server ===
Contributors: subtleforms
Tags: license, woocommerce, updates
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 1.17.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Sells SubtleForms Pro licenses through WooCommerce, connects customer sites, runs the members area and serves Pro updates.

== Description ==

Private plugin for subtleforms.com. See README.md for setup.

* One-click account connection for SubtleForms Pro (/connect-site/).
* WooCommerce My Account: Licenses dashboard, Pro downloads and a summary on the account dashboard.
* Licenses › Products creates every license product from one form.
* Pricing, changelog, latest version and account link blocks (and shortcodes) for the marketing site.
* Renewal reminder emails, renew and prorated upgrades from the account.
* Rate-limited license API with an activation log and single-use download links.
* Pro release management: every uploaded version is kept and stays downloadable, with stable and beta channels, drafts, yank and pin, download counts and per-version signed links.
* Git and CI/CD: a token-authenticated release API for CI, a GitHub release webhook, and WP-CLI release commands.
* Pay with Paddle: a WooCommerce payment gateway for license products. WooCommerce runs the cart and checkout, Paddle Billing takes the payment as merchant of record, with yearly subscriptions that renew automatically, renewal orders, refunds and billing emails.

== Changelog ==

= 1.17.1 - 2026-12-23 =
* Security: Proxy and CDN addresses are now a list; forwarded visitor addresses are read only from those.
* Security: The Paddle and GitHub integration settings are stored sealed when SFLS_SECRETS_KEY is defined, and the settings screens no longer show them.
* Security: Requests with a license key that does not exist share one limit per address.

= 1.17.0 - 2026-12-11 =
* New: Licenses > Release history lists every release upload and action for Pro and the add-ons, with its source, actor and result, including refused and failed ones.

= 1.16.1 - 2026-12-03 =
* Fix: The package file can be read without streaming, so a site that hosts the licence server can update itself (needs Pro 2.14.1).

= 1.16.0 - 2026-12-02 =
* New: Unfinished entries (partials) are listed as a feature of the Pro and Agency plans.

= 1.15.1 - 2026-11-30 =
* Change: WPML and Polylang support is included in the Pro plan.

= 1.15.0 - 2026-11-30 =
* New: The license server distributes extensions: a catalog of extensions with a plan each, the extensions a license may use in its signed answer, a public signed catalog, downloads and update checks for every product in one request, and releases kept per product.
* New: Each extension can have an image chosen from the media library, shown in the Extensions list and added to the catalog as `image`, with its own column in the list.
* New: An Extensions screen under Licenses: choose the plans that include each extension, publish it, manage its releases and see its change history; extensions now list their plans instead of a minimum plan.
* Fix: Re-adding a yanked release with --replace now stores the new package, clears the yank and publishes it again with --publish.
* Fix: `wp sfls extension add|update --image-id` is no longer rejected as an unknown parameter.

= 1.14.1 - 2026-11-16 =
* Fix: Dashboard and report amounts show their real cents (−$2.95, not −$3) even when WooCommerce displays prices without decimals.
* Fix: $0 orders (old free trial checkouts) no longer count as paid orders in order counts, refund rate or paying customers.

= 1.14.0 - 2026-11-16 =
* Fix: The dashboard headline is now Net earnings from Paddle's payout figures (gross sales − refunds − tax − Paddle fees). A refunded order no longer counts as revenue; a fee Paddle retains on a refund shows as a loss.
* New: Paddle payout figures (fee, tax, earnings, retained fee on refunds) are stored on every order and refund. Existing orders: run "wp sfls finance backfill" or press "Sync Paddle figures" on the dashboard (read-only calls to Paddle).
* Fix: Active licenses exclude refunded, suspended and canceled licenses; paying customers exclude manually issued licenses; MRR and ARR exclude canceling subscriptions; renewal forecast for the next 30/60/90 days from real renewal dates; rates and changes show "—" when there is nothing to measure. Revenue reports use the same figures.
* New: Redesigned dashboard: net earnings with breakdown, KPI cards, renewal forecast, plan mix, earnings and license charts, upcoming renewals, failed payments, refunds and admin changes.
* Fix: The current License Server menu item is highlighted again.

= 1.13.0 - 2026-11-16 =
* New: Dashboard (first item under Licenses): KPI cards with change vs the previous period (active and new licenses, revenue, net revenue, MRR, ARR, renewal rate, churn, refund rate, dunning and amount at risk, active sites), charts and lists of renewals due, dunning, refunds and admin changes. Cached for 15 minutes, with a Refresh button.
* New: Reports: 13 standard reports (revenue, licenses, renewal cohorts, refunds, dunning, activations, customer lifetime value) with charts and CSV export.
* New: Custom report builder: choose a dataset, up to two group-by fields, measures and filters; save reports privately or shared; CSV export; weekly or monthly email with the CSV attached; REST endpoint sfls/v1/reports/<id>. Queries use a fixed whitelist of fields and prepared SQL.
* Dev: Schema 14 adds report indexes and the sfls_reports table. Capability filter sfls_reports_capability.

= 1.12.0 - 2026-11-16 =
* New: Email templates (license key, welcome, renewal notice, payment succeeded, payment failed, canceled) live in templates/emails/ and can be overridden from the theme in subtleforms-license-server/emails/. Settings shows a preview of each with sample data.
* New: Refreshed admin screens: consistent page headers, status badges, cards, empty states and a two-column license editor.
* Fix: Translations load (load_plugin_textdomain on init).
* Fix: Expired claim user meta is cleaned up by the daily job.
* Dev: PHPCS (WordPress Coding Standards) and PHPStan level 5 run in CI against baselines; README documents why license keys are stored in plain text.

= 1.11.1 - 2026-11-16 =
* Fix: A partial refund sent to Paddle from WooCommerce that crosses the suspend threshold now waits for Paddle to approve it before suspending the license and cancelling the subscription. A rejected refund leaves the license untouched.
* Dev: CI and bin/test-env seed the test site from one shared script (tests/bin/seed-site.php).

= 1.11.0 - 2026-11-16 =
* New: Partial refunds. New setting "Suspend the license when refunds reach N% of the order" (default 100%, unchanged behaviour). Every partial refund adds an order note with the refunded share; crossing the threshold suspends the license and, for a Paddle renewal, cancels the subscription.
* Fix: Paddle adjustment webhooks that arrive out of order are ignored instead of overwriting a newer refund state.
* Fix: The update package and download routes answer 503 signing_unavailable when the signing key is missing; releases can't be published unsigned.
* New: Admin: resend license email, bulk suspend, resume, extend 12 months and export, a customer view (all licenses, orders, subscriptions and sites for an email), and an audit log of every admin change (administrators only). Schema 13 adds the sfls_audit_log table.
* Tests: composer.json, bin/test-env and a CI run on WooCommerce 11.3.0.

= 1.10.1 - 2026-11-15 =
* Change: Failures in payment paths (Paddle lookups, order polling, webhook database writes, account creation) are now written to the WooCommerce log under the source sfls-paddle and, where an order exists, to a private order note.
* Fix: A license whose Paddle renewal payment failed now keeps working while Paddle retries it (30 days by default, set under Settings), and My Account tells the customer to update their card.
* Fix: A billing or reminder email is marked as sent only after it was sent; a failed billing email is tried again by the daily job, and after three failures the admin sees a notice and the order gets a private note.

= 1.10.0 - 2026-11-15 =
* Removed: Free trials of paid plans. The free WordPress.org plugin is the trial now. Checkout is always a paid purchase: old links with sfls_trial=1 or 0 still work and add the plan as a normal paid item. The eligibility route (POST /paddle/eligibility), the email code step, the trial reminder and trial emails, the plan trial fields and the trial email settings are gone. A subscription that still arrives from Paddle with the trialing status is handled like an active one. The update drops the wp_sfls_trial_claims and wp_sfls_trial_codes tables, the trial, trial_started_at and trial_ends_at columns of wp_sfls_licenses, and the trial settings (schema 12).
* Fix: A fully refunded Paddle renewal order now suspends its license and cancels the Paddle subscription at once, so the subscription stops billing. Partial refunds are unchanged.

= 1.9.2 - 2026-11-09 =
* New: Cancel auto-renew opens Paddle's cancellation flow (survey and offer) on live accounts; falls back to the direct cancel if the flow cannot load.
* New: The server now checks its signing key every day, when a Licenses screen opens, on any admin screen (at most every five minutes) while a failure notice is showing, and from a check that a refused signed route schedules. If SFLS_SIGNING_SECRET_KEY is missing, malformed, damaged or does not belong to the public key Pro ships, an error notice stays on the admin screens and the admin address gets one email a day ("SubtleForms license server: signing key check failed"), and one more when it is fixed. Overlapping requests send one email each. While the key is unusable the signed routes answer 503 signing_unavailable instead of an unsigned 200, so Pro sites keep their last known license state. This fails closed: run wp sfls signing status on production before deploying (see the README, section 10).
* Fix: The versions list and the My Account downloads page no longer offer stable versions above the version made the latest with "Make this the latest", and a download link signed before that rollback no longer serves a version above it (410, check for updates again). A My Account button that still names such a version goes back to the downloads page with a notice and signs nothing.
* Fix: The package address in an update check now names the version it offers, so a site that checked for updates before a new release was published downloads the version it was offered. A version that was yanked, unpublished to a draft, rolled back below with "Make this the latest", or is on another update channel answers "check for updates again" (410) instead of a package that does not match, and a stable site can no longer fetch a beta by editing the version in the address.
* Fix: Switching a license key is no longer refused by the shared request limit when several sites on one host switch at once: freeing the old key has its own, higher limit.
* Fix: A seat is now kept for a site address with its path, so a copy of a site in a subdirectory (example.com/staging) no longer shares the seat of the site at the root, and deactivating one leaves the other. A host-only seat that exists when the server updates is marked as a legacy seat once, by the update itself, and never again from the version a site reports; a stored plugin version never goes down. One host/path site may join a legacy seat and share it, any further path on that host takes a seat of its own, and a legacy seat that has been quiet for 36 hours is handed to the subdirectory site that sends its path (deactivating never does that) or dropped by the daily job once its joined site holds the seat, never when the seat count is read. A site removed in the account or in wp-admin is told so (site_removed) for 30 days, and a connect code for a site with a percent-encoded path now works.

= 1.9.1 - 2026-11-07 =
* Licenses: several licenses show as an accordion, one open at a time.
* Fix: wp sfls create --user accepts a user ID, login or email, and the license gets that user and their email.
* Fix: Site limit wording is the same in the admin, the account area and emails. Each plan shows its real default, and "Unlimited" appears only when the limit is set to 0.
* Fix: Long Paddle IDs wrap inside the Billing card on the license screen.
* Fix: The order received panel shows "renewal date confirming" until the Paddle subscription is active.
* Change: The trial email code is skipped only on local and development environments, through the sfls_trial_skip_email_code filter. Staging and production always ask for it.
* Change: Copy buttons announce "Copied" to screen readers and keep focus.
* Change: Customer styles use logical properties for right-to-left languages, and every color, radius, font and shadow is an --sfls-* custom property (see README).

= 1.9.0 - 2026-10-23 =
* New: The server signs release packages and license answers with an ed25519 key, set up with the sfls signing commands.
* New: Replacing a published release zip needs explicit confirmation, and each replacement is logged.
* Change: New licenses get 25 sites by default, and the license editor needs an explicit site limit.
* Fix: Extending a key changes only its expiry, and resume only applies to suspended keys.
* Fix: Uninstall, domain and signature column leftovers from the review are fixed.
* Security: Signed packages and answers let SubtleForms Pro refuse a tampered download or a forged license answer.

= 1.8.1 - 2026-10-23 =
* Change: The plan lists now name Salesforce, Pipedrive, Close, Make and n8n next to the other integrations.

= 1.8.0 - 2026-10-21 =
* New: My Account > Branding lets a customer with an active Agency license set the plugin name, menu name, logo, support address, credits, License screen restriction and Plugins screen details once for all client sites, with a live preview, the client sites and the version each fetched, and the last ten versions with Restore.
* New: The license screen in wp-admin shows the branding version, the client sites that fetched it and its revisions for support.
* New: Branding is stored per license (profile, version and the last ten revisions), and sites fetch it with POST /sfls/v1/branding. License validation and status answers include branding_version so a site learns about changes in its daily check.
* New: The plan table lists "MCP server for AI assistants" with the items every Pro plan includes, and the Agency plan mentions the branding portal for clients' sites.
* Fix: A valid license key can activate a new site while it has free seats even after others sent failing requests for the key from other addresses and sites. Failures are now budgeted per key, address and site, with a separate high ceiling per key.

= 1.7.0 - 2026-10-20 =
* Change: License status and update checks also accept POST, so SubtleForms Pro 2.4.1 sends the license key in the request body instead of the address.
* Fix: A Paddle purchase made with the email of an existing account is no longer linked to that account until its owner confirms the address.
* Fix: Licenses belong to the account that bought them, so changing an account email to a buyer's address no longer shows their licenses, and a license bought as a guest is added to an account only after the buyer confirms the address through an emailed link.
* Fix: A guest who buys a license gets a link in the order email and on the thank-you page that downloads Pro and adds the license to an account for 30 days, without an account.
* Fix: Refunding or cancelling a renewal order removes the time it added, and refunding an upgrade order moves the license back to its previous plan, site limit and expiry, while partial refunds change nothing.
* Fix: Renewal products can only be bought for a license in the buyer's account and never issue a new key.
* Fix: Someone who knows a license key can no longer lock its connected sites out of validation and updates, and licenses on many sites no longer hit the rate limit when they update at once.
* Change: Only local hosts and known staging hosts of hosting companies are free, so production sites on *.wpengine.com, *.kinsta.cloud or dev. subdomains use a seat, and the staging hosts can be edited in Licenses › Settings.
* Fix: Release zips are stored under random file names, so they cannot be fetched directly even when the server ignores the .htaccess rule.
* Fix: A Paddle event that happened after an order was linked to its subscription is applied instead of being skipped as out of date.
* Fix: Connecting a site needs https unless it is a local development site.
* Change: The activation log and Paddle events are deleted after 365 days (Licenses › Settings), uninstall also removes the plugin's user meta and lock options, and download links no longer contain the license key.
* New: The [sfls_renewal_note] shortcode prints the renewal prices and discount from the yearly and renewal products, so the pricing page can no longer promise a discount the products do not give.
* New: Issue license has an option to email the key to the customer, with a link to the license page and Pro download and the install steps.
* Fix: The license CSV export reads activations in bulk, so 10,000 licenses export in a few seconds instead of timing out on large stores.
* Fix: License API errors all carry valid, reason and error, and a missing key, a missing site or an unusable site_url each get their own message.
* Fix: License-only orders get a completed email subject about the license instead of "Your order is on its way!", and a renewal or upgrade order page says the key stays the same.
* Fix: Release sizes under 1 KB show whole bytes, such as 478 B.
* Fix: The update check sends a bulleted changelog as a list, so the WordPress update screen shows list items instead of asterisks.
* Fix: Renewal and trial reminders go out for every due license on the same day instead of stopping at 500 per run.
* Fix: Pro downloads says Not available yet for a version without a package and Renew to download only when no license covers it, install steps mention the Download Pro button only where one is shown, and the account link shows an initial when the profile photo does not load.

= 1.6.0 - 2026-10-14 =
* New: Pro releases are stored in their own database table, with no limit on how many versions are kept. Each version has a channel (stable or beta), a status (draft, published or yanked), its size, SHA-256 checksum, requirements, changelog, source (upload, CI API, GitHub or WP-CLI), Git tag and commit, private notes and a download count. The releases from 1.5 are copied over automatically on the first request after updating.
* New: zip files are never deleted unless you delete that release. Uploading a version again replaces its package only when you tick "Replace the package", and the old zip is kept until the release is deleted.
* New: Licenses › Pro releases lists every version with its channel, status, date, size, short checksum, downloads, the sites running it and its Git tag or commit (linked to GitHub when a repository is set). Row actions: Download zip, Publish, Unpublish to draft, Yank with a reason, Make this the latest and Unpin, Edit and Delete.
* New: the update API offers the highest published stable version. Drafts and yanked versions are never offered, so yanking a bad version makes the previous one the latest again. "Make this the latest" pins an older version until you unpin it. Sites can ask for the beta channel with channel=beta on update/check and update/package. Pro sends nothing today, so it stays on stable.
* New: My Account › Pro downloads shows the latest release and an "Older versions" list with every published version, its changelog and a download button. Each button creates a fresh signed link for that license and version that works once within 15 minutes. A license that expired or was suspended keeps the versions released while it was valid.
* New: GET /wp-json/sfls/v1/update/versions lists the versions a license may download, and update/package accepts a version. Signed download links now include the version; links handed out by 1.5 still work for the current release.
* New: the [sfls_downloads] shortcode and the SubtleForms Pro downloads block show the same download list on any page.
* New: Licenses › Settings › Releases has deploy tokens for CI (shown once, stored as a hash, with last use and revoke), the release API endpoint with an "Auto publish CI releases" option, and the GitHub connection (repository, token, webhook secret, asset name pattern, auto publish, Test connection and Import a release by tag).
* New: release API for CI at /wp-json/sfls/v1/releases with a deploy token: upload a zip or a package_url on GitHub, list, show, publish, yank and delete. Sending the same version and checksum again returns the existing release, and a different package for a published version needs replace=true. It requires https outside local sites and blocks an IP after repeated failed tokens.
* New: GitHub webhook at /wp-json/sfls/v1/github/webhook. It checks the signature, answers ping, and imports the zip attached to a published GitHub release after checking that the tag matches the plugin version. Pre-releases go to the beta channel. The last 20 deliveries are listed with a Retry button.
* New: WP-CLI commands wp sfls release list, add, publish, yank, latest and delete, and wp sfls release token create, list and revoke.
* New: docs/CI.md explains both ways to publish from CI, and the SubtleForms Pro repository has a GitHub Actions workflow that builds the zip on every v* tag and publishes it here.
* Changed: a version lower than the latest release is no longer refused. It is listed as an older version and never becomes the latest by itself.

= 1.5.1 - 2026-10-12 =
* Changed: Pay with Paddle now shows the Paddle payment form inline, right under the payment method on the checkout page, instead of sending the customer to a separate payment page with a popup. The form opens with the customer's email and country already filled in, so the customer only adds a card or picks PayPal, Apple Pay or Google Pay. Works in the Checkout block and the classic checkout.
* Changed: while the form is open, Paddle's Pay button replaces Place order and the details above are locked. "Change details" closes the form without charging anything, and placing the order again reuses the same order.
* Changed: the order payment page (My Account › Orders › Pay) shows the same inline form instead of the overlay.
* New: Paddle.js loads on the checkout page, so Paddle's emailed payment links (?_ptxn=…) open there when the checkout page is the Paddle default payment link.

= 1.5.0 - 2026-10-12 =
* New: Pay with Paddle is a WooCommerce payment gateway. Customers use the WooCommerce cart and checkout, and pay in the Paddle overlay by card, PayPal, Apple Pay or Google Pay. It works in the classic checkout and the Checkout block, and is offered only for carts that hold a SubtleForms license.
* New: Licenses › Settings › Paddle › Sell licenses with now offers "WooCommerce checkout with Paddle payments (recommended)", "WooCommerce with other gateways" and "Paddle overlay (legacy)". Shops that sold with Paddle in 1.4.0 move to the recommended mode once, and the gateway is switched on.
* New: Place order creates the order as Pending and a Paddle transaction from it, with the plan's price (or its trial price), the customer's email and country, the order details in custom data, and WooCommerce coupons as a discount on the first payment only. A Paddle price that does not match the cart is refused before the customer pays.
* New: the order's payment page opens the Paddle overlay. Closing it keeps the order pending, and the customer can pay later from the same page or from My Account.
* New: the Paddle webhook completes the order after checking the order key, currency and amount, adds Paddle's sales tax or VAT as a fee line so the order total matches the payment, and issues the license once. The license follows the Paddle subscription, so trials, automatic renewals, reminders, past due, cancel, resume and the customer portal work as before.
* New: the order received page shows "Confirming your payment" until Paddle confirms, asks Paddle directly every few seconds, and then shows the license key.
* New: free trials are $0 orders with a "Free for 14 days, then $79/year" line. Paddle still collects the card. One trial per email, company domain and site is checked at checkout, with a link to buy without the trial.
* New: every Paddle renewal is recorded as a completed WooCommerce order linked to the first order, so reports and the customer's Orders list show each payment. Renewals extend the existing license and never issue a new key. A failed renewal adds a note to the first order and sends the past due email.
* New: refunds from WooCommerce are sent to Paddle as full or partial refunds, and refunds or chargebacks made in Paddle are recorded as WooCommerce refunds once approved. Nothing is refunded twice. A fully refunded first order cancels its Paddle subscription.
* New: upgrades paid with Paddle update the existing subscription with a prorated charge on the saved card, keep the key, and are recorded as an order with Paddle's amount. During a trial the upgrade costs nothing until the trial ends.
* New: lifetime licenses and upgrades of licenses not billed by Paddle are one-time Paddle charges. Renewing a license sold through WooCommerce turns it into a yearly Paddle subscription.
* New: license products carry no WooCommerce tax while Paddle takes the payment, and the checkout says that Paddle calculates sales tax or VAT.
* New: the pricing block's Buy and Start trial buttons go to the WooCommerce cart in the recommended mode.
* New: the plugin declares compatibility with WooCommerce order storage (HPOS) and the Cart and Checkout blocks.
* Changed: the webhook also handles adjustment.created and adjustment.updated. Add them to the Paddle notification destination.

= 1.4.0 - 2026-10-12 =
* New: licenses can be sold with Paddle Billing. Licenses › Settings › Paddle has a "Sell licenses with: Paddle or WooCommerce" choice, the sandbox or live environment, the API key, client-side token and webhook secret, a Test connection button, the webhook URL to paste into Paddle, and a Sync products helper to map each plan to its Paddle prices. WooCommerce stays for My Account, and licenses sold through WooCommerce keep working.
* New: free trials of 7 or 14 days per plan. The customer pays nothing today, Paddle collects the card and charges when the trial ends. A trial license covers 1 site and gets the plan's full site limit when the first payment goes through.
* New: one free trial per email address, per company email domain (only the exact address on Gmail, Outlook, Yahoo, Hotmail, iCloud, Proton and other free mail) and per site. The pricing cards check this before the checkout opens, and the webhook checks it again: a second trial that slips through is canceled in Paddle before any charge and the customer gets an email.
* New: every Paddle plan renews automatically each year. Customers get emails before the trial ends (3 days), before each renewal (14 and 3 days, configurable), when a payment goes through, when a payment fails (with a link to update the card), when auto-renew is turned off and when the license ends. Every email can be sent as a test from Licenses › Settings.
* New: the pricing block and shortcode open the Paddle overlay checkout. Plans with a trial show "Start 14-day free trial" and "Then $79/year, cancel anytime". Customers who already had a trial see "Buy now" and the reason.
* New: /license-welcome/ (or a page with the [sfls_license_welcome] shortcode) waits for the license after a Paddle checkout, then shows the key, Download Pro, the install steps and the trial end date.
* New: My Account › Licenses shows the billing state of Paddle licenses (Trial ends on, Renews on, Cancels on, Past due) with Update payment method, Cancel auto-renew, Resume and Upgrade buttons. Upgrades charge the prorated difference at once, keep the key and raise the limits right away.
* New: webhook endpoint POST /wp-json/sfls/v1/paddle/webhook checks the Paddle-Signature header, refuses old timestamps, handles every event once and skips events that arrive out of order. The last events are listed in Licenses › Settings › Paddle.
* New: Licenses › Products can create the Paddle products and yearly prices, with or without a trial, from the WooCommerce yearly prices.
* New: license responses include trial, trial_ends_at, renews_at, cancels_at, billing, billing_status, renewal_amount and manage_url. During a trial the license is valid with status "valid", so older Pro versions keep working.
* New: the license editor shows the billing source, the Paddle subscription and the trials a license used, with Allow another trial. The licenses list marks trials, past due and canceling subscriptions.
* Changed: renewal reminders for manual renewals are no longer sent for Paddle licenses, which renew by themselves.

= 1.3.0 - 2026-10-11 =
* Fixed: paid license orders now complete on their own. When every item in an order is a license product, payment moves it straight to Completed, whether or not the products are marked downloadable. Paid orders that also contain other items issue their keys at Processing. An order never issues keys twice.
* Fixed: the cart holds one plan at a time. A Buy button replaces any other plan in the cart, adding a license another way swaps it with the notice "You can buy one plan at a time. We swapped your cart to (plan).", and the checkout order summary has a Change plan link to the pricing page.
* Fixed: every plan feature has a label, so the Products screen no longer shows stray commas.
* Fixed: before the first Pro release, the latest version shortcode and the My Account dashboard say Coming soon, and every Licenses screen in wp-admin warns that customers cannot download Pro yet.
* Fixed: the support email defaults to support@ your site domain on activation instead of the admin's own address, the Settings screen warns when it is a Gmail, Outlook or Yahoo address, and it is the Reply-To (and the From address when it is on your domain) of every license email.
* New: My Account hides the Addresses and Downloads tabs for customers whose orders only contain licenses. Turn it off in Licenses › Settings.
* New: checkout asks only for name, email and country when the cart holds only licenses, in the Checkout block and the classic checkout. Turn it off in Licenses › Settings.
* New: each active license in My Account › Licenses has a Download Pro button, and the page shows three steps to install Pro.
* New: the order received page and the order emails show the license key, a Download Pro button and the three install steps.
* Changed: upgrading from My Account charges only the difference between the plans for the time left on the license, keeps the same key and renewal date, raises the site limit and features at once and adds an order note.
* New: Licenses › Products shows which WooCommerce product each price belongs to, with a link and a Published, Draft or Missing status. Saving never creates a second product.
* New: Pro releases read Version, Requires at least, Tested up to and Requires PHP from the uploaded zip, check that it contains subtleforms-pro/subtleforms-pro.php, and refuse a version lower than the current one.
* New: the licenses list filters by plan, status and expiry within 30 days, searches by key, email or site domain, and exports the results as CSV.
* New: Send test reminder in Licenses › Settings emails an example renewal reminder to you without touching any license.
* New: Pricing, Changelog and Latest version blocks with settings for the highlighted plan, renewal note, yearly or lifetime first and button labels. The shortcodes keep working.
* New: Account link block that shows Sign in to visitors and My licenses with the customer's avatar once they are signed in.
* New: license activate, validate and status requests are limited to 30 per 10 minutes per IP and per key, and answer 429 with Retry-After when the limit is reached.
* New: every activation and deactivation is logged with the site, IP address and time, and shown on the license screen.
* Changed: signed update download links expire after 15 minutes and work only once. The update check now returns a package address that hands out a fresh link when the update is downloaded.
* New: license responses include is_local, so SubtleForms Pro can tell customers when a site is recognised as staging and does not use a seat.

= 1.2.0 - 2026-10-11 =
* Pricing cards list each plan's real features: WooCommerce checkout and integrations on Pro, white label and translation on Agency, and the features every plan shares

= 1.1.0 =
* New: account connection flow at /connect-site/ with a one-time code exchanged at POST /sfls/v1/connect/exchange.
* New: My Account › Licenses rebuilt as a dashboard with copy key, connected sites, Deactivate, Renew, Upgrade and Download Pro.
* New: My Account › Pro downloads with the latest release, its changelog and older versions.
* New: SubtleForms Pro summary on the My Account dashboard.
* New: Licenses › Products setup wizard that creates yearly, renewal and lifetime products per plan.
* New: renewals and upgrades started from the account apply to the exact license chosen.
* New: [sfls_pricing], [sfls_changelog] and [sfls_latest_version] shortcodes.
* New: license editor, search, status filters, pagination and overview cards in Licenses.
* New: Licenses › Settings (pricing page, reminder days, lapsed reminder, support email, delete data on uninstall).
* New: daily renewal reminder emails.
* New: release history, so older Pro versions stay downloadable.
* Changed: release uploads use wp_handle_upload(); SQL uses the table prefix directly.
* Added uninstall.php (removes data only when enabled in settings).

= 1.0.0 =
* First release: licenses, WooCommerce delivery, My Account page, activation API, signed update downloads, admin screens and WP-CLI.
