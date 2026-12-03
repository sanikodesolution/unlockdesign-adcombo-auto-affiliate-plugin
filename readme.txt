=== UnlockDesign AdCombo Auto Affiliate ===
Requires at least: 6.2
Requires PHP: 7.4
Stable tag: 1.2.3
License: GPL-2.0-or-later

== Installation ==

1. Open WordPress Admin → Plugins → Add New → Upload Plugin. Upload the ZIP and activate it.
2. Open AdCombo Affiliate in the sidebar. The default AdCombo Offers API URL is https://api.adcombo.com/offer/info/?per_page=100&page=1 with `api_key` query authentication. Enter the AdCombo, OpenAI and Gemini API keys. OpenAI is the default primary provider, and Gemini takes over if OpenAI returns an error or unusable copy. You can reverse the order.
3. Save settings and run each connection test. The AI tests make small generation requests. Test AdCombo reports how many non-Bangladesh offer-country entries on the configured page have tracking links.
4. Generate a test draft. Review the language, price, image, affiliate disclosure, CTA and Rank Math metadata. Rank Math is required to display and use its SEO fields.
5. Choose an author who can publish posts and a start time, enable Daily Automation, then save. The default start time is 09:00 in the site's time zone. WP-Cron checks every 10 minutes and publishes up to three scheduled posts per site date. The manual test always creates a draft. Scheduled runs depend on WordPress receiving requests or on a host running WP-Cron.
6. When upgrading from 1.0.0, check Daily Automation. An enabled schedule will now publish automatically. Previously generated drafts keep their status.

== Offers and tracking ==

Use the HTTPS JSON GET offer feed supplied for your AdCombo publisher account. The default AdCombo endpoint is scanned in batches of up to five pages per cron check. Larger catalogs can take multiple checks before the first post is published. The completed catalog is reused for six hours. Custom feed URLs use the configured response. Connection tests and manual drafts use the configured page.

The feed must provide an offer ID, product name and ISO two-letter country code. It can also provide a description, language, image, product price, currency, status and an affiliate tracking URL. Use a published tracking URL copied from your AdCombo campaign when the feed does not provide one. Add it to Tracking link overrides as 12345=https://your-tracking-domain.example/path or 12345:MX=https://your-tracking-domain.example/path. Each offer and market needs a tracking link before it can be used. Bangladesh (`BD`) is excluded from both scheduled and manual generation.

The plugin recognizes common field names. Set an optional JSON field map for a different response. The `list` path starts at the response root. Other paths are relative to each offer row. Supported keys are `list`, `id`, `name`, `country`, `tracking_url`, `image`, `price`, `currency`, `description`, `language`, `status`, `sales`, `conversion_rate`, and `approval_rate`.

Example: {"list":"data.results","id":"offerId","name":"product.title","country":"geo.code","tracking_url":"tracking.link","image":"product.photo","price":"retail.amount","currency":"retail.currency"}

The plugin ranks offers by positive sales totals, conversion rates and approval rates when these data are available in the feed. With no performance data, it prioritizes offers with complete descriptions, images and prices. This fallback ranks the quality of the available listing data. It does not measure or predict sales.

Country language overrides change the language for listed countries. Other eligible countries remain available. Enter one pair per line, such as MX=Spanish. The default language comes from the feed or built-in country defaults, with English used when no country default is available. A feed should provide country-specific rows or use country-specific overrides when prices or tracking links differ by country.

Prices come from the offers feed. Each new post requires 3,500 words of article copy, three distinct product images and a reachable affiliate tracking URL. The first product photo is also the featured image. Each photo gets a descriptive media filename, title, alt text and caption. Use Product image overrides for approved campaign images absent from the feed. Keep URL Shortener enabled in SEO Campaign Hub. Each generated post places three to four buttons across the article, all pointing to one SEO Campaign Hub short link. When PHP can read the main photo, the button background uses a color sampled from its center. Generated posts of the same offer ID and country are skipped while the original post still exists, including in Trash.

== API keys and data ==

Settings and the latest 100 generation and error entries are stored on the WordPress site. API keys entered in Settings are stored in the database and are not rendered back into the page. For server-side configuration, define `UDACA_ADCOMBO_KEY`, `UDACA_OPENAI_KEY` and `UDACA_GEMINI_KEY` in wp-config.php. A defined constant takes precedence over the corresponding stored key. The active AI provider receives the product name, offer description, market and language to write the draft.

To update existing affiliate buttons, select posts in Posts and apply the Update AdCombo affiliate buttons bulk action. The action checks the original sponsored CTA, tracking destination and product image. It skips Totalok and posts it cannot safely update. Use the AdCombo Affiliate posting history to see why a post was skipped.