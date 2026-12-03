=== UnlockDesign AdCombo Auto Affiliate ===
Requires at least: 6.2
Requires PHP: 7.4
Stable tag: 1.4.0
License: GPL-2.0-or-later

== Start ==
1. Install or replace the ZIP. Existing settings and posts stay in WordPress.
2. Keep SEO Campaign Hub's URL Shortener and Rank Math active. Enter the AdCombo and Gemini API keys in AdCombo Affiliate. Image generation uses the Gemini image model and can incur charges. The text provider uses the existing primary and fallback settings.
3. Run Test AdCombo. The approval shortlist shows candidate offer IDs, markets and available performance figures. Request approval in AdCombo yourself.
4. Generate a draft. The test uses the configured feed page. Check the article, product packaging in each generated image and Rank Math in the editor.

== Offer access and ranking ==
The plugin uses positive sales, conversion and approval figures from the feed when available. Offers with missing metrics are ranked using available listing data. These signals help prioritize candidates and do not predict sales. Performance fields are optional.
Only explicitly approved, regular or no-approval-required offers may enter draft generation. If the feed does not include access status, use AdCombo access confirmed by you after checking the account. Enter one verified OFFER_ID:CC per line. Explicitly pending, denied or disabled offers are held back. Totalok and the Bangladesh market are excluded.
The optional Offer JSON field map has string dot paths relative to each offer row. Keys are list, id, name, country, tracking_url, image, price, currency, description, language, status, approval, offer_type, requires_approval, sales, conversion_rate and approval_rate.
Tracking link overrides and Product image overrides accept OFFER_ID=URL or OFFER_ID:CC=URL. Multiple image lines can share an ID. Use the original campaign photo. Existing settings written by earlier versions are kept.

== Drafts and scheduled publishing ==
The plugin checks the tracked product page and includes a limited text extract in the 3500-word article generation input. The article uses three generated variants of the same original packshot. Each image is marked with localized alt text and a caption. It saves Product Reviews, product tags and the Rank Math title, description and focus keyword. Three or four buttons point to one SEO Campaign Hub short URL. The plugin samples the CTA color from the original image when possible.
Daily automation scans the catalog in batches and prepares up to three drafts per site date. To keep requests shorter, it prepares the text first and generates one image per later WordPress check. WP-Cron checks approximately every ten minutes when the site runs cron jobs.
Open a scheduled draft in the WordPress editor. Check the actual Rank Math score and save it with at least 95. The next daily run rechecks the offer, score, content, images and short link before it can publish. Automatic publishing also limits publication to three posts per site date. Manual test drafts stay drafts for review.
Rank Math's generated score is neither fabricated nor written by this plugin. If the score is missing or stale, resave the current draft from the editor with Rank Math active. Review Edit Post and the AdCombo Affiliate posting history if a draft stays in review.

== Existing posts ==
To update existing affiliate buttons, select posts in Posts and apply the Update AdCombo affiliate buttons bulk action. The action checks the original sponsored CTA, tracking destination and product image. It skips Totalok and posts it cannot safely update.

== API keys and data ==
Keys are not rendered back into the admin page. Set UDACA_ADCOMBO_KEY, UDACA_OPENAI_KEY or UDACA_GEMINI_KEY in wp-config.php to override saved values. The active text provider receives the product name, offer description, a limited landing-page extract, market and language. Gemini receives the original product image for creating variations.
