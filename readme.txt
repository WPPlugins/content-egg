=== Content Egg – Affiliate Product Importer & Price Comparison ===
Contributors: keywordrush
Tags: affiliate marketing, price comparison, csv import, affiliate links, gutenberg blocks
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 12.2.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Import affiliate products, compare prices, and publish product reviews with 25+ editorial Gutenberg blocks.

== Description ==

Content Egg is an affiliate marketing plugin for WordPress and WooCommerce. It pulls live product data — prices, availability, images, offers — from affiliate networks, supplier feeds and almost any online store, keeps it current on a schedule, and publishes it in your posts as editorial blocks, comparison tables and price lists.

Two things make it more than a shortcode-and-table plugin:

* **25+ Egg Blocks** — labelled, schema-ready article sections (FAQ, pros & cons, methodology, comparison table, verdict) wired straight to your product data. These are the self-contained chunks AI search engines quote.
* **AI Agents** — connect ChatGPT, Claude, or any assistant that can call an API, then work in plain language: *"Add a live price list of the Ninja air fryer to my review."*

Every feature is in the free version. PRO adds more affiliate networks, more feed slots, and write access for AI agents.

= What is this plugin for? =

✔ Product reviews & niche blogs
✔ Price comparison sites
✔ Automated affiliate sites
✔ WooCommerce listings
✔ Daily deals & coupons

[Official website](https://www.keywordrush.com/contentegg "Content Egg WP Plugin") · [Egg Blocks demo article](https://demo.keywordrush.com/best-noise-cancelling-headphones/ "Egg Blocks demo article") · [Documentation](https://ce-docs.keywordrush.com/ "Content Egg Documentation")

= Egg Blocks — 25+ Editorial Gutenberg Blocks for Affiliate Content =

Stop building product reviews from generic paragraphs and shortcodes. Egg Blocks are 25+ purpose-built Gutenberg blocks designed for affiliate content — each one semantically labelled, schema-ready, and wired directly to your Content Egg products.

**Article structure:** intro, conclusion, section header, table of contents, FAQ, callout, step list

**Editorial insights:** key takeaways, criteria, methodology, definitions, myth vs fact, pros & cons

**Product & commerce:** product card, editorial product, quick picks, where to buy, comparison table, verdict, rating breakdown, specifications

**Conversion & social proof:** contextual CTA, pricing, testimonial, trust signals

**Navigation:** related posts

The **editorial product** block is the quiet one: a real product shown as part of the article, with no price, rating or buy button, so a guide can cite products and still read like a guide.

**Why it matters for SEO:** AI search engines (Google AI Overviews, Perplexity, ChatGPT) cite chunks of content, not whole pages. Egg Blocks break your article into self-contained, machine-readable sections — a labeled FAQ block, a methodology block, a pros/cons section — each one a candidate for AI citation and rich results. The FAQ block emits FAQPage structured data automatically.

**EggBlocks Writer:** a free external skill you paste into ChatGPT, Claude, or any capable AI chat. Ask for a full article and the AI outputs ready-to-paste Gutenberg markup using real Egg Blocks. Copy, paste into the WordPress Code Editor, assign your Content Egg products, publish.

= AI Agents — Run Content Egg from ChatGPT or Claude =

Connect ChatGPT, Claude, Claude Code, Cursor, or anything that can call an API, then just ask in plain language. Your assistant talks to your site directly over the WordPress REST API — no middleman service, no API keys to manage. Set-up is a WordPress application password, and every action your assistant takes is logged. Requires WordPress 6.9 or newer.

**Free version** — your assistant can research, compose and preview. Content Egg's own write actions are PRO:

* "Which modules are active, and did my CSV feed import last night?"
* "Search my feeds for robot vacuums under $300."
* "Find 3 YouTube videos and 5 images for my air fryer post."
* "What products and blocks are already on 'Best Air Fryers'?"
* "Compose a roundup of the 5 best countertop blenders with Egg Blocks and show me a preview."

You get the rendered preview plus the finished block markup — paste it into the editor yourself, or let your assistant create the draft through WordPress's own REST API. Editorial blocks land ready to publish; blocks that display products stay empty until products are attached, which is a PRO action.

**PRO** — your assistant does the work on your site, from one message:

* "Create a full roundup article of the 5 best countertop blenders."
* "Add an FAQ section to my post 'Best Air Fryers'."
* "Drop a live price list of the Ninja air fryer into my review."
* "Rewrite this post with Egg Blocks."
* "Refresh the prices on my Ninja review and set its featured image."
* "Connect this feed to my site: example.com/products.csv"
* "Activate the Amazon module and set price updates every 24 hours."

Behind those prompts: attach products (including custom ones you describe), edit, reorder and remove them, refresh prices, add images, videos and coupons, insert blocks, create a full draft page, publish or schedule it, and manage modules, settings, feeds and new affiliate shops.

[youtube https://www.youtube.com/watch?v=E_7tw4ACbH0]

▶ [Claude Scheduled Tasks for WordPress: Automate Article Publishing](https://www.youtube.com/watch?v=du__HYrMnuU)

Both videos show the PRO workflow end to end. Full set-up guide: [AI Agents](https://ce-docs.keywordrush.com/ai-agents).

= Import Products from CSV, XML and JSON Feeds =

Paste a supplier feed URL and the setup wizard detects the format, encoding, currency and CSV settings, lets you map fields against real sample data, then imports in the background with live progress. Feeds are cached between syncs and re-import on the schedule you set — including into WooCommerce.

[youtube https://www.youtube.com/watch?v=jYOmV3vXu0Y]

= Create Product Posts and WooCommerce Products =

No more copy-pasting product details. Turn imported data into posts or WooCommerce products in one click — ready to publish and monetize. Bulk keyword import creates a post per keyword, and product prefill monetizes the posts you already have.

[youtube https://www.youtube.com/watch?v=4EI_WLQaWPc]

= Price Comparison for WordPress =

* **Price Blocks**: Combine offers from multiple networks into one block.
* **Historical Price Data**: Display past prices to help users find the best purchase times.
* **Dynamic Charts**: Create charts showing price changes over time.
* **Price Drop Alerts**: Email alerts for price drops.
* **EAN Search**: Merge products into a single comparison list using EANs.

= Deals Websites =

Run a deals site on your own WordPress install: every deal is a post with its own page, and Content Egg keeps its price current.

* **Deal pages** with price, old price, discount, store, coupon code, a countdown and "checked 2 hours ago".
* **Automatic expiry:** a deal expires when the product goes out of stock or its price rises, and comes back when it recovers.
* **Community voting** with a "Hot" badge, sorting by newest, biggest discount, popular or ending soon.
* **Store and category pages** with breadcrumbs, plus a Deals block for your homepage.
* **Import deals** from a list of product links, or automatically with a minimum-discount rule.

= AI Content Generation for Product Reviews =

Write from the product data you imported — title, specs, offers, attributes — instead of from a blank prompt. One click per section:

* Product reviews
* How-to-use instructions
* Buyer’s guides
* Product descriptions
* Translations, summaries and rewrites

Every prompt is editable and takes dynamic variables for product fields. Works with the current OpenAI (GPT-5.x) and Anthropic (Claude) models.

= Bridge Pages =

Create clean, product-focused landing pages on your site before sending visitors to merchants. Bridge Pages keep users engaged longer, improve SEO with targeted keywords, and boost affiliate conversions.

* **1-Click setup:** Instantly build from Content Egg offers.
* **Flexible layouts:** Use as product, review, or comparison pages.
* **SEO control:** Set global or post-specific canonical options.

▶ [Watch Bridge Pages in action](https://www.youtube.com/watch?v=N4QbbYcBu_k)

= How It Works =

* **Activate the modules** you need
* **Add or import products** from supported networks and stores
* **Publish content and start earning** affiliate commissions

= Plugin Features =

**Import & sync:** one-click feed import for full supplier catalogs · scheduled auto-import at custom intervals · bulk keyword import to create product posts · CSV, XML and JSON feeds · WooCommerce sync and autoblogging · Affiliate Egg integration for stores without an API · official network APIs

**Prices & offers:** automatic price updates with tracker & alerts · price comparison blocks with multiple offers · historical prices and charts · add offers by keyword or product URL · EAN matching · auto-insert affiliate IDs in links

**Publish:** 25+ Egg Blocks for reviews, roundups and buying guides · high-conversion product templates (ready-made or custom) · create custom templates with ChatGPT · shortcodes for flexible placement · images, videos, news and coupons · works with any WordPress theme · multi-language

**Automate & measure:** AI Agents (ChatGPT, Claude, MCP) · AI content generation · product prefill for existing posts · Bridge Pages · clicks statistics reports

= Free Version vs Content Egg PRO =

Every feature is in the free version — feed imports, price comparison and price history, AI content generation, Egg Blocks, Bridge Pages, clicks statistics, WooCommerce sync and autoblogging. PRO widens the reach rather than unlocking the basics:

* **32 more network modules** — Amazon, eBay, AliExpress, Walmart, AWIN, CJ, Rakuten and more
* **50 feed modules** instead of 3
* **Write access for AI agents** — your assistant builds and edits pages instead of only researching them
* **Fully automatic AI prefill** — monetize existing posts unattended, start to finish

**Free version modules:**
Includes `CSV-XML Feed`, `CJ Links`, `Coupon`, `GdeSlon`, `Google Images`, `Offer`, `Pexels`, `Pexels Videos`, `Pixabay`, `Related Keywords`, `RSS Fetcher`, `Skimlinks Coupons`, `Sovrn`, `Unsplash`, `YouTube`.

**PRO adds:**
Includes `Aliexpress`, `AllKeyShop`, `Amazon`, `Amazon NoAPI`, `Avantlink`, `AWIN`, `BestBuy`, `Billigerde`, `Bol.com`, `CJ Products`, `CityAds.com`, `Clickwise`, `Coupang`, `eBay`, `Envato`, `Flipkart`, `Geizhalsde`, `Impact Radius`, `Kelkoogroup`, `Kieskeurig.nl`, `Linkwise`, `Lomadee.com`, `Magalu`, `Paytm.com`, `Rakuten (LinkShare)`, `Shopee`, `Tradedoubler`, `TradeTracker`, `Trovaprezzi`, `Walmart`, `Webgains`.

➡️ Visit us at [www.keywordrush.com/contentegg](https://www.keywordrush.com/contentegg "Content Egg PRO")

= Demos & Guides =

Official website: [www.keywordrush.com/contentegg](https://www.keywordrush.com/contentegg "Content Egg Pro WP Plugin")
Egg Blocks demo: [best-noise-cancelling-headphones](https://demo.keywordrush.com/best-noise-cancelling-headphones/ "Egg Blocks demo article")
Product templates demo: [content-egg-pro-output-demo](https://demo.keywordrush.com/content-egg-pro-output-demo/ "Content Egg product templates demo")
Documentation: [ce-docs.keywordrush.com](https://ce-docs.keywordrush.com/ "Content Egg Documentation")
Video Guides: [YouTube Playlist](https://www.youtube.com/playlist?list=PLGL4BDiCFIaoOUj8DrbjOF1q3u5Xct5_a "Content Egg Video Tutorials")
AI Power: [www.keywordrush.com/toomuchniche](https://www.keywordrush.com/toomuchniche "Too Much Niche WP Plugin")

== Installation ==

**Requirements**

* PHP version 8.0 or higher.
* WordPress 6.9 or higher.

Installation Instructions

1. Upload the content-egg folder to the /wp-content/plugins/ directory.
1. Activate the plugin through the 'Plugins' menu in WordPress.
1. Configure the plugin settings.
1. For detailed configuration instructions, refer to the [Content Egg User Guide](https://ce-docs.keywordrush.com/)

== Frequently Asked Questions ==

= What's in the free version? =

Every feature: feed and product import, price comparison and price history, AI content generation, all 25+ Egg Blocks, Bridge Pages, WooCommerce sync, autoblogging, clicks statistics, and AI Agents.

PRO adds 32 more affiliate network modules (Amazon, eBay, AliExpress, Walmart and others), 50 feed modules instead of 3, write access for AI agents, and fully automatic AI prefill.

= Can I use ChatGPT or Claude to run the plugin? =

Yes. Turn on AI Agents, create a WordPress application password, and connect your assistant — the screen gives you the guide link, the text to paste into a ChatGPT project, and an MCP endpoint for Claude Desktop, Codex, Cursor and similar tools. ChatGPT Work, Claude, Claude Code, scripts and any HTTP client need no set-up beyond the guide link and your credentials.

Your assistant calls your own site over the WordPress REST API, so no third-party service sits in between, and every Content Egg action is logged on the AI Agents screen. Requires WordPress 6.9 or newer.

In the free version your assistant can read everything and compose a complete page, but Content Egg's write actions — attaching products, inserting blocks, changing modules, settings and feeds — need PRO. An application password is a WordPress credential, so the assistant still has whatever core REST access that user has, including creating and editing posts. Read the [AI Agents guide](https://ce-docs.keywordrush.com/ai-agents).

= What if my advertiser is not yet supported? =

If your advertiser isn't listed among our supported modules, we offer several flexible solutions:

* **Feed Modules**: Work with any CSV or XML product feeds.
* **Offer Module**: Manually add any products.
* **Affiliate Egg Integration**: Use custom Affiliate Egg parsers for additional support.

For more information, read: [My network isn't listed](https://ce-docs.keywordrush.com/modules/my-network-isnt-listed).

= How many individual Feed modules can I create? =

* **Free Version**: Create up to 3 separate feed modules.
* **Pro Version**: Create up to 50 separate feed modules.

Additionally, you can use merged feeds for multiple merchants, as many affiliate networks provide this option.

= Is Amazon supported? =

Amazon is supported in the Pro version with two available modules:

* **Amazon via official API**: Connect with the Amazon Creators API — the current integration, created in Associates Central → Tools → Creators API.
* **NoAPI Module**: Designed for beginners, this module allows you to make your first sales and gain API access.

= Can I create custom output templates? =

Yes, you can create custom templates. Here are two ways to do it:

1. **Manual Customization**: You'll need skills in PHP, HTML, and CSS. The default templates use the Bootstrap CSS framework.
2. **AI Assistance**: Use a specially trained ChatGPT to create a custom template. Simply describe what you need, and the AI will generate the code for you instantly.

= What's the difference between Content Egg and Affiliate Egg? =

* **Content Egg**: Operates through official product APIs and offers numerous modules for various affiliate networks. Ideal for product review blogs, price comparison websites, and daily deals websites.

* **Affiliate Egg**: Functions as a web parser, requiring no API access. It allows you to use Affiliate Egg parsers as separate modules within the Content Egg plugin.

For more details, read: [Content Egg vs. Affiliate Egg](https://ei-docs.keywordrush.com/integration/ei-vs-ce-vs-ae).

== Screenshots ==

1. Modules dashboard
2. Product import tools
3. Product search — add products by keyword or URL
4. Product block demo — product card
5. Product block demo — price comparison
6. Egg Blocks demo — product card, pros & cons, verdict
7. Egg Blocks demo — where to buy, product card, rating breakdown
8. Egg Blocks demo — comparison table
9. Egg Blocks demo — quick picks, conclusion


== Changelog ==

= 12.2.1 =

* Fix: AI — support for the current OpenAI GPT-6 and Claude 5.5 models; retired models are replaced automatically.
* Fix: Scheduled tasks (price updates, autoblogging, imports) run once even when WP-Cron starts them several times at the same moment, so products are not requested from the API twice.
* Fix: Feed Import — products queued by Import All failed with "No products found" when their link had a space, a comma or non-Latin characters. Each task now finds its product by its feed ID.
* Fix: Feed modules — a feed row missing a required field, such as the image link, no longer stops the import.
* Fix: Feed modules — category paths whose ">" separator is HTML-encoded in the feed are split into levels, so nested categories are created and category mapping rules match.
* Fix: Feed modules — deleting a feed module updates its WooCommerce products right away and runs in steps, so large sites don't hit a server timeout.

= 12.2.0 =

* New: Price drops — a new block, the [content-egg-price-drops] shortcode and the widget list the products that cost less than they usually do. The discount is counted against the usual price of the 90 days before the drop, so a price that was briefly high is no sale.
* New: Price drops — four templates (Grid, Chart, Verdict, List), one card per product, a "Lowest in 90 days" badge, an optional 30-day chart, and filters by category, tag, module and minimum discount.
* New: Price drops — choose where the title and picture link: the post with the product or the shop. The button always opens the shop. The old [content-egg-price-movers] shortcode and widget keep linking to the shop.
* New: Price history — the Price History block has a new design: a verdict on today's price (low, typical or high), period tabs for 30 days to 1 year, a line for each shop and shaded periods when a product was out of stock.
* New: Price history — a Price History block for the block editor. Choose the products, the period it opens on and which parts to show.
* New: Price history — a Price History screen under Content Egg shows every point of a product. Hide, restore or delete a wrong price, clear the history, or download it as CSV.
* New: Price history — a price that jumps far for one update and then comes back is hidden automatically, so it no longer counts as the lowest price or triggers an alert.
* New: Price history — the best price line can be switched off: visitors click it in the legend, and hide=best (or the Best price line option of the block) starts the chart on the shop lines.
* New: Price history — a Modules panel on the Price History screen turns price tracking off for a module, such as Amazon, whose program does not allow price history or price alerts, and deletes the data stored for it. A module with tracking off saves no prices, sends no alerts and is left out of the Price History block, the alert form and Price drops.
* New: Price alerts — a Modern design with branded emails, a new sign-up form with any-drop and back-in-stock alerts, and a "manage my alerts" page for subscribers. Existing sites keep their current emails and form until you switch the design to Modern under Settings > Price alerts. Subscribers keep their alerts when you switch.
* New: Price alerts — a Price Alerts screen under Content Egg lists subscribers and shows alert statistics.
* New: Price alerts — edit the email text with the tag buttons, see a preview and send yourself a test email before it goes to subscribers.
* New: Price alerts — set the subject of the activation, price drop and back-in-stock emails under Settings > Price alerts.
* New: Price alerts — the price drop email has an "Alert me if it drops further" link. One click on the page it opens starts a new alert from the current price.
* New: Price alerts — subscribers can confirm a waiting alert and change their target price on their alerts page.
* New: Price alerts — emails now go out through a background queue. A failed send is retried later instead of being lost.
* New: New in feeds — turn on tracking for a feed to see the products that appear in it later. Filter by feed, period or text, or search by title, brand, EAN or feed ID.
* New: New in feeds — export the current list to CSV.
* New: New in feeds — optional email notifications (off by default): one email after every sync, or a daily digest, each with the true count and a few examples per feed.
* New: Feed modules — optional second import filter, "Or filter by". A product is imported if it matches either list, for example category `Pokémon` or title `Riftbound`.
* New: Feed modules — search products by any column of your feed, such as an MPN, an SKU or a merchant ID: type column:value, for example mpn:ABC123. The match is exact and uses the column name from your feed.
* New: Feed Import — `wp cegg sync-feed <module_id>|--all` lets server cron trigger a feed sync directly, for sites with too little traffic to trigger it on a page view. Respects the feed's sync interval; `--force` bypasses it.
* New: WooCommerce — external gallery images can be edited in the product editor. Remove or reorder them in the Product gallery box, or add another image with the new "Add external image URL" link. Your changes are kept when the product syncs again.
* New: WooCommerce — an external featured image can be removed or replaced in the Product image box, with a file from the media library or with the new "Set external image URL" link. Sync does not bring the old image back.
* New: Settings — Frontend Texts are sorted into groups with a search box, and the groups for the newest features start collapsed.
* New: Deeplinks — in a [regex] rule, {{urlencode:$1}} and {{rawurlencode:$1}} encode a single captured group, for networks that want only the URL-encoded path of the page.
* New: New in feeds — your AI agent can ask for new products directly with the find-new-feed-items ability, instead of downloading the feed.
* New: AI agents — the price-drops and get-price-history abilities read the same data.
* New: WP-CLI `wp cegg keywords get|set|clear` and PHP `UpdateSettingsService::setKeywordRows()` to read and write a post's auto-update keywords and product groups from code. Up to 1000 keywords per post when each has a group.
* New: Developer — the filters cegg_price_tracked_items and cegg_price_drop_post_for let a plugin track a virtual offer (for example a set of products) in price history, price alerts and Price drops. Nothing changes unless a plugin uses them.
* Improvement: WooCommerce — Description and Short Description sync are now two separate settings. Short Description can be filled only when empty or replaced on every sync. Your current setting is carried over.
* Fix: Feed Import — Import All queues products with a product URL longer than 255 characters, such as tracking links. They were skipped while the notice still said the jobs had been added. Products that cannot be queued are now counted in the notice.
* Fix: Bulk Import — keywords and URLs up to 2,048 characters are queued. The limit was 255, and a longer line was dropped while the success message still showed. A line over the limit is now reported.
* Fix: Updating from a very old version no longer takes the admin area down with an "Allowed memory size exhausted" error on sites with many products. The offers count for existing posts is now filled in the background.
* Fix: Price alerts — the sign-up form works on cached pages.
* Fix: Price alerts — unsubscribing needs a confirmation, so email scanners no longer remove alerts by opening the link.
* Fix: Price alerts — price alert data is included in WordPress personal data export and erasure.
* Fix: Price history — prices are stored exactly (159999.99 was saved as 159999.98), the history keeps the price in force when the saved period starts, and a product that sold out no longer shows as in stock on the chart. The default for Price History is now 365 days.
* Fix: Price Movers — the widget and the [content-egg-price-movers] shortcode compare with the usual price instead of the highest price of the last 90 days, and show one card per product.
* Fix: WooCommerce — the brand sync adds a brand only to a product that has none, so a brand you choose by hand is no longer replaced on every save.

= 12.1.0 =

* New: AI agents can look up your deals: whether a product already has a deal (by product, link or GTIN), or a list of deals by status, store, category or end date. Creating and changing deals through an agent is part of Content Egg PRO.
* New: Feed module — this site's WooCommerce products can be the product source instead of a feed file. Your own catalog becomes searchable in Content Egg and usable as the product source for Too Much Niche e-commerce plans.
* Improvement: Settings → Deals links to your deals archive.
* Fix: WooCommerce — removing or reordering external gallery images in the product editor broke the gallery.
* Fix: Deals — imports with a Deal preset no longer create a second deal for a product that already has one.
* Fix: Deals block — styles in the block editor, card titles the same size as on the site, and clicking a card in the editor no longer leaves the editor or casts a vote.
* Security: Hardened permission checks.

= 12.0.0 =

* Deals are off by default: nothing changes on your site until you turn them on in Settings → Deals.
* New: Deals. Turn on Settings → Deals to get a Deal post type with ready-made deal pages (price, old price, discount, store, "checked N hours ago", lowest-price-in-30-days badge, countdown, voting), a /deals/ archive with sorting and store/category filters, and a Deals block. Deals expire on their own when the product goes out of stock, its price rises, or its end date passes, and come back when the product does.
* New: Deals → Add deals creates deals from a list of product links.
* New: A coupon code per deal, with a one-click Copy button on the deal page, a "Coupon" label on cards, a "With coupon" filter and a coupon-only option in the Deals block.
* New: Store and category pages for deals — breadcrumbs with BreadcrumbList markup, a store header with logo, deal count and store link, category links, and a link to the store's Cashback Tracker page when Cashback Tracker is installed.
* New: "Hot" badge for deals whose vote score reaches Settings → Deals → Hot deal score (default 50), with cegg_deal_hot_score and cegg_deal_is_hot filters.
* New: Deal button text setting, "Get deal at {store}" by default.
* New: Auto-import rules can require a minimum discount and in-stock products.
* New: "Used and Refurbished Offers" setting (General settings). When enabled, used and refurbished offers no longer set the best price, the WooCommerce price, price history or price alerts, and they get a "Used" or "Refurbished" label. An offer with "Renewed", "Refurbished" or a similar word in its title counts as refurbished even when the shop lists it as new. Enabled by default on new installations; existing sites keep their current behavior until you turn it on.
* New: WooCommerce "Automatic Synchronization Scope". Sync product prices from all modules and exclude the ones you don't want, or keep syncing only the selected modules. New installations sync from all modules; existing sites keep their current setting. A notice now tells you when automatic sync is off because no module is selected.
* New: Comparable prices with and without VAT. Set each shop's VAT basis and rate in Shops, then choose Excluding or Including VAT in Settings → Normalize Shop Prices. Prices are converted before they are saved, so price history, charts and price alerts stay consistent. Existing data is recalculated in the background.
* New: Default shipping cost per shop by price range, used when a product has no shipping cost from its source.
* New: Optional shipping line (visible=shipping_cost) in the Price comparison widget, Price comparison card and Sorted offers list with product images templates.
* New: Feed modules — "condition" column in the feed mapping.
* New: Feed modules — search by the feed's own product ID with "id:12345" to add an exact offer. Works in the editor search, Prefill and auto-update keywords; separate several IDs with commas (id:123,id:456).
* New: Prefill — "Values are feed product IDs" option for the Custom Field source. Plain feed product IDs saved in a custom field are matched exactly, one per field value or comma-separated.
* New: AI agents see which modules can search by EAN, URL or product ID and get the product identifiers needed to compare offers. The agent guide is now split into topics, including a new price comparison topic.
* New: ChatGPT connects through ChatGPT Work and a ChatGPT project, with scheduled tasks that run in the cloud. The AI Agents screen shows the new steps; Custom GPTs, which OpenAI is retiring, are no longer needed.
* Improved: Merchant logos work again without an API key. The default logo source is now the shop's website icon, since Clearbit no longer provides logos.
* Improved: Every shop now gets its logo from the Logo Source setting, so all logos look the same; your own logos still take priority. When Brandfetch or Logo.dev has no logo for a shop, or no key is set, the shop's website icon is used instead.
* Improved: Changing Logo Source now replaces the logos Content Egg downloaded before; logos you placed in the ce-logos folder yourself are kept. A logo that could not be downloaded is tried again after 7 days.
* Improved: Prefill no longer sends an EAN to modules that can't search by EAN.
* Improved: Content Egg now bundles Action Scheduler, so background tasks run reliably even when no other plugin provides it.
* Improved: Block styles now load only on pages that use the blocks.
* Improved: Price comparison and price history templates fit mobile screens.
* Improved: Price history chart dates no longer overlap.
* Improved: Sorted and filtered deal archive pages are no longer indexed by search engines.
* Fixed: Feed modules — an offer stayed out of stock for good once the merchant re-listed the product under a new ID. The update now falls back to the EAN within the same shop and reconnects the offer on a single unambiguous match, refreshing price, stock, image and links while keeping the saved product data and price history.
* Fixed: Sovrn — offers from many shops had no logo. They now get the logo Sovrn provides, and Target, The Home Depot, Lowe's, Ace Hardware, Wayfair, REI and other shops are matched to their website.
* Fixed: Large product feeds served through a redirect could exhaust PHP memory before the import started.
* Fixed: Products stayed unticked under Post Types when WooCommerce was installed after Content Egg's settings had been saved. Activating WooCommerce now turns them on, and saving the settings while WooCommerce is inactive no longer unticks them.
* Fixed: Sorting by highest price, and the "Maximum Price" WooCommerce sync, put out-of-stock offers first.
* Fixed: WooCommerce product schema (AggregateOffer) included out-of-stock offers.
* Fixed: WooCommerce attributes were re-synced for every offer marked for attribute sync instead of only the first.
* Fixed: The currency option did not convert shipping costs.
* Fixed: Price statistics showed the wrong product name for the lowest price.
* Fixed: Price history chart not showing in blocks rendered via AJAX (async or lazy load).
* Fixed: Clearing a product price in the editor was undone on save.
* Fixed: PHP 8.4 deprecation notices.
* Fixed: Codex could not use the MCP endpoint on sites with WooCommerce, and asked to approve every call.

= 11.9.0 =

* New: Shop badge — a badge text and color on each shop's Content Egg > Shops page, shown automatically on every offer from that domain unless the offer already has its own badge.
* New: Update keywords by group — one keyword per row with an optional product group, so a single post refreshes several CE Products blocks at once: one EAN per group, one group per block.
* New: Paste a list into product search — one keyword, product URL or EAN per line — instead of searching for five products one at a time. Results are grouped under the line that found them, each group with its own "Add all", so a URL that finds nothing is one line's problem rather than a failed search.
* Fixed: Feed setup wizard — analysing a large feed always failed with a 30-second timeout when the feed host ignores range requests, as Admitad and other on-the-fly feed generators do. The analysis now ends the download itself once it has the sample it needs, whatever the feed's size.
* Fixed: sort=price in a block shortcode was ignored whenever the products carried a manual order (drag-and-drop, the Order field, or a [1] title prefix). An explicit sort now takes priority over that order.
* Fixed: Security hardening and fixes.
* Changed: Affiliate modules now default to Cron Job updates instead of Page View, so every post refreshes on the same schedule instead of waiting for a visitor to arrive.

Older versions are listed in changelog.txt in the plugin folder.
