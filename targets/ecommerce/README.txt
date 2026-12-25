=== Quiz Builder for WooCommerce - Product Recommendations ===
Contributors: revenuehunt
Donate link: https://revenuehunt.com/
Tags: quiz, product recommendation, woocommerce, ecommerce, personalization
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 3.0.4
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Turn WooCommerce shoppers into leads and buyers with an interactive product recommendation quiz builder.

== Description ==

Build beautiful, high-converting product recommendation quizzes — no coding needed.  
RevenueHunt helps you guide every shopper to their perfect product, collect valuable data, and drive measurable results across your WooCommerce store and marketing channels.

[youtube https://www.youtube.com/watch?v=a3KnrwSooao]

Create quizzes with our **AI-powered quiz builder**, gain insights into your customers’ preferences, and sync results with your mailing list or CRM to launch high-ROI marketing campaigns.  
Start creating personalized shopping experiences that boost engagement, conversions, and loyalty.

**WHAT YOU'LL ACHIEVE**

1. **Boost sales** by guiding customers to their perfect products on the first visit.  
2. **Recover abandoned carts** by sending personalized quiz results straight to their inbox.  
3. **Grow your audience** by capturing and syncing leads with your mailing list or CRM.  
4. **Save time on support** by helping shoppers understand your products before they buy.
5. **Reduce returns** by helping customers choose the products that truly fit their needs.  

**HOW IT WORKS**

Think of it as having a **digital personal shopper** in your WooCommerce store. The quiz asks customers a few tailored questions, analyzes their responses, and recommends the best products — complete with personalized explanations that build trust and increase conversions.

Our top-performing merchants use the quiz as the **first step of their automated sales funnel**. It helps them capture leads, segment their audience, and send targeted campaigns that drive repeat purchases. (Highly segmented campaigns can deliver over [3x more revenue per recipient](https://www.klaviyo.com/marketing-resources/segmentation-benchmark-report "Klaviyo Segmentation Benchmark Report") than unsegmented ones!)

**EASY TO SET UP AND CUSTOMIZE**

With our visual quiz builder, you can:

* Define your own questions and answers  
* Personalize product recommendations and messages  
* Style your quiz to match your brand  
* Display it as a popup, inline block, or automatic embed  

**FEATURES THAT DRIVE RESULTS**

* **Plug & Play** – Install and start converting more visitors in minutes.  
* **Conditional Logic** – Ask only the most relevant questions to each customer.  
* **Lead Capture** – Collect emails and sync them automatically with your CRM.  
* **Integrations** – Connect to Klaviyo, HubSpot, Mailchimp, Google Analytics, Zapier, and more.  
* **Mobile Ready** – Works perfectly across all devices and browsers.  

**PERFECT FOR**

* Skincare, Beauty & Cosmetics  
* Nutrition, Vitamins & Supplements  
* Apparel, Jewelry & Accessories  
* Sports, Outdoor & Lifestyle Brands  
* Gifts, Specialty & Subscription Products  

**INTEGRATIONS**

Easily connect with your favorite tools like Google Analytics, Klaviyo, HubSpot, Mailchimp, and hundreds more via [Zapier](https://zapier.com/ "Connect your apps and automate workflows").

== See the plugin in action ==

See how your customers will experience it in our [product recommendation quiz demo store](https://productrecommendationquiz.com/ "Demo Product Recommendation Quiz Store").  

== Installation ==

**MINIMUM REQUIREMENTS**

* The [WooCommerce](https://wordpress.org/plugins/woocommerce/ "Open-source eCommerce for WordPress") plugin must be installed and activated.  
* Works with WooCommerce version 3.5 or higher.  
* Your site must have a valid HTTPS/SSL certificate.  
* Not compatible with local/development environments.  

**WALKTHROUGH**

1. Install and activate WooCommerce.  
2. Install and activate this plugin through the “Plugins” screen in WordPress.  
3. In your dashboard, open the **Product Quiz** tab.  
4. Grant permissions to connect with your WooCommerce store.  
5. Follow the **Success Checklist** to create and publish your quiz.  
6. Share your quiz and start turning visitors into customers.  

**MANUAL INSTALLATION**

Download the latest version [here](https://revenuehunt.com/product-recommendation-quiz-woocommerce/ "Product Recommendation Quiz for eCommerce").  
Upload the ZIP file via **Plugins → Add New → Upload Plugin → Install Now** in your WordPress dashboard.  

== Frequently Asked Questions ==

Visit our [FAQs page](https://revenuehunt.com/faqs/ "Frequently Asked Questions") for setup guidance and troubleshooting.

== Screenshots ==

1. Quiz Builder – Create questions that guide your customers to the right products.  
2. Design – Match your quiz to your store’s look and feel.  
3. Publish – Embed the quiz as a popup, inline, or automatic display.  
4. Integrate – Connect your quiz to CRMs, mailing lists, or Zapier.  
5. Analytics – Review responses and export results as CSV.  
6. Mobile friendly – Looks great on all devices and browsers.  
7. Lead capture – Collect emails and grow your audience.  
8. Cart integration – Link recommendations directly to your WooCommerce cart.

== External services ==

This plugin connects to RevenueHunt to build and serve your product recommendation quiz. It relies on these external services:

1. Quiz on your storefront — The quiz script ships with the plugin (front/js/embed.js, readable source). It shows each quiz in a frame loaded from https://preview.revenuehunt.com. When a shopper takes a quiz, their answers (and an email address, if your quiz asks for one) are sent to RevenueHunt to compute and display product recommendations. Errors in the quiz script are reported to https://api.revenuehunt.com so we can fix them. The script is not loaded on cart or checkout pages.
2. Tracking you set up — If you turn on Meta Pixel, Google Analytics or Klaviyo in a quiz, quiz events (and, for Klaviyo, the email a shopper enters) are passed to the Meta Pixel, Google tag or Klaviyo script your site already loads. The plugin never loads those scripts itself.
3. RevenueHunt app — The plugin's admin page shows the RevenueHunt app in a frame from https://admin.revenuehunt.com. Opening that page signs you in by sending your store's name, domain, admin email, country, currency, language and plugin version, and the email, name, roles and language of the WordPress user who opened it, who is added as a contact of your RevenueHunt account. In the block editor, the quiz block's preview shows the quiz in a frame from https://admin.revenuehunt.com. Nothing else is sent from admin pages.
4. Connection check — From the plugin's admin page only, your store domain is sent to https://api.revenuehunt.com/api/v1/woocommerce/check to verify that your store's REST API is reachable during setup.
5. Account connection — During setup, your store's WooCommerce API credentials and connection identifiers are exchanged with RevenueHunt's servers to link your store to your RevenueHunt account.

Stores connected to the new RevenueHunt app use these services instead of the quiz widget above. The storefront code ships inside the plugin; nothing is loaded from RevenueHunt to run it.

4. RevenueHunt app — In WordPress admin, the plugin's page shows the RevenueHunt app from https://admin.revenuehunt.com/v2, where you build quizzes and assistants.
5. Quiz and assistant copies — When you publish, RevenueHunt sends a copy of each published quiz and assistant, and your storefront settings, to your store's REST API (signed requests). The plugin stores them in your uploads folder, and tells RevenueHunt where quizzes and assistants are placed on your site. For each new or updated order, WooCommerce sends the order's ID to https://backend.revenuehunt.com (a webhook the plugin creates when you connect). If a quiz or assistant led to the order, its total and the ID of that quiz response or chat are included, so RevenueHunt can credit the sale. Customer details are not sent.
6. Shopper answers, assistant messages and visits — When a shopper takes a quiz or chats with an assistant, their answers, messages, the page address and anonymous visit and click events are sent to https://backend.revenuehunt.com to compute recommendations, write the assistant's replies and show your analytics.
7. Error reports — If the quiz or assistant fails to load, the error, your store's RevenueHunt ID and the page address are sent to Sentry (https://sentry.io), which RevenueHunt uses to fix problems. Nothing is sent while things work. Sentry's privacy policy: https://sentry.io/privacy/.
8. Fonts and images — A quiz whose design uses a Google font loads it from Google Fonts (https://fonts.googleapis.com; privacy policy: https://policies.google.com/privacy). A product with no image shows a placeholder image, and a phone number field shows country flags, both from https://cdn.shopify.com (privacy policy: https://www.shopify.com/legal/privacy).

Data is sent to RevenueHunt only as needed to provide the quiz. For details, see RevenueHunt's Privacy Policy (https://revenuehunt.com/privacy/), Terms of Service (https://revenuehunt.com/tos/), and Security overview (https://revenuehunt.com/security/).

== Changelog ==

= 3.0.4 =
* Security - Post content can no longer use the quiz scripts to run its own code on your store.
* Security - A quiz with custom code turned off no longer runs any script, and quiz links open only safe addresses.
* Security - Adding media from a web address refuses more addresses inside your host's own network.
* Fix - With a cookie banner that uses the WP Consent API, the quiz passes a shopper's email to the Klaviyo script on your page only after marketing consent, and counts quiz visits only after statistics consent. Klaviyo set up inside your quiz works as before.
* Fix - An unreadable link or an empty quiz widget on a page no longer stops the popups and other quizzes there.
* Fix - Extra parameters after the code of a quiz link reach the quiz, and a custom cart page can be a full address on your store.
* Improvement - In quizzes made with the new RevenueHunt app, the progress bar starts at 0%, and a retake starts empty when "Pre-fill answers on retake" is off. Prices whose WooCommerce format the quiz can't copy now follow your site's language.

= 3.0.3 =
* Improvement - Order webhooks now send RevenueHunt only what is needed to credit a sale: the order ID, its total and the quiz or assistant that led to it.
* Security - Hardened the signed connection and the store address check.
* Fix - Order tracking restarts by itself after this plugin or WooCommerce was turned off and on again, or after WooCommerce disabled it because of failed deliveries. If it had already stopped after you reactivated the plugin, deactivate and activate the plugin once more.
* Fix - Order tracking keeps working when the user who connected the store is deleted.
* Fix - Connecting your store twice at the same moment no longer leaves extra order webhooks active in WooCommerce.
* Fix - The product sync no longer stops for good after an interrupted sync, and custom fields chosen during a sync are included.
* Fix - Deleting the plugin removes its settings, connection and published copies, also after switching back to the previous app and on every site of a multisite network.

= 3.0.2 =
* Security - Only a store administrator can now set up or change the connection between your store and RevenueHunt.

= 3.0.1 =
* Security - Hardened the connection between your store and RevenueHunt.
* Fix - A copy of your site that WordPress marks as staging, development or local (WP_ENVIRONMENT_TYPE) no longer takes over your live store's RevenueHunt connection.

= 3.0.0 =
* New - Works with the new RevenueHunt admin: build quizzes and store assistants on the plugin's Product Quiz page, with RevenueHunt's menu in the WordPress admin.
* New - With the new admin, published quizzes and store assistants are kept on your site and served from it, with a RevenueHunt Assistant block for pages.
* New - With the new admin, your WooCommerce catalogue syncs to RevenueHunt every night and on demand, through WooCommerce's scheduled actions.
* New - With the new admin, quiz and assistant images can come from your WordPress Media Library.
* New - Quiz pixel events (Google Analytics, Meta Pixel) wait for the visitor's marketing consent through the WP Consent API, and are not sent when the browser signals Global Privacy Control.
* Dev - The storefront quiz script now ships with the plugin instead of loading from RevenueHunt's servers. It no longer loads Meta's Pixel script; quiz events go to the Pixel your site already loads.
* Dev - The plugin no longer loads RevenueHunt's quiz script on WordPress admin pages.
* Dev - The WordPress user who opens the RevenueHunt page is added as a contact when they open it, no longer in the background on other admin pages. See External services.
* Dev - Tested up to WordPress 7.2 and WooCommerce 11.3.2.
* Fix - Block settings are sanitized before the new admin's quiz button, popup, link and assistant blocks render them.

= 2.5.6 =
* Dev - Marked the quiz block and shortcode rendering as reviewed for the security scanner; attributes are sanitized and output-escaped (no functional change).

= 2.5.1 =
* Fix - Sanitize quiz block and shortcode attributes at render time to harden against potential cross-site scripting.

= 2.5.0 =
* New - Capture the connecting store operator (the logged-in WordPress admin) as a contact, in addition to the store email.

= 2.4.0 =
* New - Place the quiz inline anywhere with the [product_recommendation_quiz] shortcode or the new "Product Recommendation Quiz" block in the block editor.
* New - "Full width quiz" option on the inline block/shortcode makes a placed quiz break out of the content column and span the full width of the screen.
* New - WordPress Site Health now reports the plugin's prerequisites (permalink structure, HTTPS, WPML compatibility and REST API reachability), so issues are easy to spot in the standard place.
* Dev - Declared compatibility with the WooCommerce Cart and Checkout Blocks, so the plugin shows as compatible and is not flagged.
* Dev - Placement is built on a delivery-agnostic seam and a pluggable connection layer that future editions reuse.

= 2.3.10 =
* New - The plugin's admin screens, setup flow and error notices are now fully translatable, so they display in your WordPress language wherever a translation exists (community translations via translate.wordpress.org).
* Dev - Internationalization pass: admin sentences are now single, whole translatable strings (no fragments), the translation template regenerates from source in the build, and CI guards translation freshness.

= 2.3.9 =
* Fix - Hardened rate limiting on the connection endpoints (throttle by server-verified IP; ignore the spoofable X-Forwarded-For header unless a proxy is explicitly trusted; no fail-open when the IP is unknown)
* Fix - Deactivating the plugin no longer deletes your connection credentials; only uninstalling does
* Fix - Connection credentials are now format-validated, and the plugin sends a fixed user-agent to its API instead of forwarding the visitor's
* Dev - The WordPress and WooCommerce editions now build from a single shared source; external services are now documented in the readme

= 2.3.7 =
* Dev - Refreshed plugin intro video on the WordPress.org listing

= 2.3.6 =
* Dev - Tested up to WooCommerce 10.7.0

= 2.3.5 =
* Dev - Replace raw cURL with WordPress HTTP API (wp_remote_post) for better hosting compatibility
* Dev - Use wp_parse_url() for cross-PHP-version URL parsing consistency
* Dev - Prefix REST API callback functions to align with WordPress.org naming conventions

= 2.3.4 =
* Dev - tested up to WP 7.0
* Dev - PHP 8.5 compatibility (avoid redundant curl_close on PHP 8.5+)

= 2.3.3 =
* Fix - Skip loading embed.js on WooCommerce checkout and cart pages to prevent connection timeouts from blocking critical shopping pages
* Fix - Load embed.js with async attribute so a slow or failed connection to RevenueHunt servers never blocks page rendering

= 2.3.2 =
* Fix - Exclude .dev TLD from local development detection patterns (.dev is a legitimate production domain owned by Google)

= 2.3.1 =
* Fix - OAuth authorization showing localhost.run URL on production sites when WP_ENVIRONMENT_TYPE is set to 'development' or 'local'

= 2.3.0 =
* Refactor - Code refactoring, security improvements, and enhanced maintainability

= 2.2.14 =
* Dev - tested up to WP 6.8.3 and WooCommerce up to Version 10.2.2

= 2.2.13 =
* Dev - tested up to WP 6.8.1 and WooCommerce up to Version 9.8.5

= 2.2.12 =
* Dev - improve compatibility

= 2.2.11 =
* Dev - tested up to WP 6.7.2 and WooCommerce up to Version 9.7.1

= 2.2.10 =
* Dev - tested up to WP 6.7.1

= 2.2.9 =
* Fix - page level auth

= 2.2.8 =
* Dev - tested up to WP 6.6.1

= 2.2.7 =
* Dev - tested up to WP 6.5.2

= 2.2.6 =
* Fix - http_build_query bug

= 2.2.5 =
* Dev - Check WPML version

= 2.2.4 =
* Dev - Plain permalinks warning

= 2.2.3 =
* Dev - link to FAQs article

= 2.2.2 =
* Fix - vulnerability issue

= 2.1.2 =
* Fix - vulnerability issue

== Upgrade Notice ==

= 3.0.4 =
Recommended for all stores. Closes ways for users who can write posts to run code through the quiz scripts.

= 3.0.3 =
Recommended for stores on the new RevenueHunt app. Order tracking now recovers by itself after an interruption.

= 3.0.2 =
Security update, recommended for all stores. Setting up or changing your store's RevenueHunt connection now requires a store administrator.

= 3.0.1 =
Security update, recommended for all stores. Updating from 2.x: existing quizzes keep working, but the plugin no longer loads Meta's Pixel, so quiz events reach Meta only if your site loads the Pixel itself.

= 3.0.0 =
Required for the new RevenueHunt admin; existing quizzes keep working. The quiz script now ships with the plugin and no longer loads Meta's Pixel: quiz events reach Meta only if your site loads the Pixel itself.

= 2.3.0 =
Major refactor release with code refactoring, security improvements, and enhanced maintainability. Recommended for all users.

= 2.2.14 =
Tested up to WP 6.8.3 and WooCommerce up to Version 10.2.2. Recommended update for compatibility.