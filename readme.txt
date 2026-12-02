=== UnlockDesign AdCombo Auto Affiliate ===
Requires at least: 6.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0-or-later

== Installation ==

1. Open WordPress Admin → Plugins → Add New → Upload Plugin. Upload the ZIP and activate it.
2. Open AdCombo Affiliate in the sidebar. Enter your publisher account's AdCombo Offers API URL and authentication details. Enter the OpenAI and Gemini API keys. OpenAI is the default primary provider, and Gemini takes over if OpenAI returns an error or unusable copy. You can reverse the order.
3. Save settings and run each connection test. The AI tests make small generation requests. AdCombo Test shows how many offers are available and how many have a language and tracking link.
4. Generate a test draft. Review the language, price, image, affiliate disclosure, CTA and Rank Math metadata. Rank Math is required to display and use its SEO fields.
5. Choose a post author and start time, enable Daily Automation, then save. The default start time is 09:00 in Settings → General's site time zone. WP-Cron checks every 10 minutes and creates one draft at a time, up to three successful scheduled drafts per site date. Manual drafts are additional. Scheduled runs depend on WordPress receiving requests or on a host running WP-Cron.

== Offers and tracking ==

Use the HTTPS JSON GET offer feed supplied for your AdCombo publisher account. The API endpoint, authentication scheme and account access must be confirmed for your account. Supply the key in the separate field and choose query parameter, bearer token, named header or no authentication. If the provider uses pagination, the plugin processes the response at the configured URL. Configure feed filters or page size in the URL as needed.

The feed must provide an offer ID, product name and ISO two-letter country code. It can also provide a description, language, image, product price, currency, status and an affiliate tracking URL. Use a published tracking URL copied from your AdCombo campaign when the feed does not provide one. Add it to Tracking link overrides as 12345=https://your-tracking-domain.example/path or 12345:BD=https://your-tracking-domain.example/path. Each offer/market needs a tracking link and language before a draft can be generated. Open the publisher account's Offers tab to locate campaign tracking links.

The plugin recognizes common field names. Set an optional JSON field map for a different response. The `list` path starts at the response root. Other paths are relative to each offer row. Supported keys are `list`, `id`, `name`, `country`, `tracking_url`, `image`, `price`, `currency`, `description`, `language`, and `status`.

Example: {"list":"data.results","id":"offerId","name":"product.title","country":"geo.code","tracking_url":"tracking.link","image":"product.photo","price":"retail.amount","currency":"retail.currency"}

The country/language field optionally restricts which countries are eligible. Enter one pair per line, such as BD=Bengali or MX=Spanish. With no custom map, the plugin uses the feed's language when available and otherwise uses built-in country defaults. A feed should provide country-specific rows when an offer has different prices or tracking links by country.

Prices are taken from the offers feed. Images are fetched into the media library when an eligible image URL is provided. Check use rights and review generated copy, offer pricing and availability before publishing. Drafts of the same offer ID and country are skipped while the original post still exists, including in Trash.

== API keys and data ==

Settings and the latest 100 generation and error entries are stored on the WordPress site. API keys entered in Settings are stored in the database and are not rendered back into the page. For server-side configuration, define `UDACA_ADCOMBO_KEY`, `UDACA_OPENAI_KEY` and `UDACA_GEMINI_KEY` in wp-config.php. A defined constant takes precedence over the corresponding stored key. The active AI provider receives the product name, offer description, market and language to write the draft.
