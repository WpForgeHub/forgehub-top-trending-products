=== ForgeHub Top Trending Products ===
Contributors: wpforgehub
Tags: woocommerce, trending products, popular products, sidebar widget, shortcode
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Display top trending WooCommerce products anywhere with composite trend scoring, manual pinning, and customizable sidebar or grid layouts.

== Description ==

**ForgeHub Top Trending Products** turns your blog sidebars, landing pages, and content areas into high-converting product discovery zones without external services or heavy scripts.

Instead of manually updating static promotional banners, the plugin calculates a transparent, local WooCommerce trend score (combining sales, product page views, customer ratings, featured status, and recency) and lets you pin priority products to the top in any order you choose.

### Key Features (Free Version)
* **Composite Trend Scoring Engine**: Automatically ranks published WooCommerce products by sales, lightweight view tracking, ratings, featured status, and recency—or switch to Best Sellers, Most Viewed, Top Rated, Newest, or Manual Only.
* **Manual Product Pinning & Ordering**: Pin flagship products to the top in exact order and exclude specific product IDs.
* **Shortcode, Block & Classic Widget**: Embed anywhere via `[forgehub_trending_products]`, the dynamic `Top Trending Products` block, or the classic sidebar widget.
* **Granular Design Controls**: Choose between Sidebar List, Cards Grid (1–4 columns), or Compact Pills, with accessible Dark, Light, or Custom color palettes and border radius controls.
* **Zero Bloat & Transient Caching**: Frontend CSS loads only where the widget is rendered, and queries are cached via WordPress transients with instant cache invalidation.
* **Live Admin Ranking Preview**: Inspect the exact ranked list, sales, views, and scores right inside **Settings > Top Trending Products**.

### Pro Features (Separate Commercial Plugin)
Need rolling time-window momentum and click-through analytics? The separate commercial Pro edition is available at [WPForgeHub](https://wpforgehub.com/product/top-trending-products/) and is not bundled in this free plugin:
* **Rolling Time-Window Velocity (7d / 14d / 30d)**: Rank products by recent daily view velocity rather than all-time totals.
* **Custom Score Weight Multipliers**: Fine-tune individual weights for sales, window views, widget clicks, and ratings.
* **Click-Through Tracking (CTR)**: Lightweight REST beacon tracking clicks on trending product cards.
* **Category-Aware Blog Boost**: Automatically boost trending products whose categories or tags match the current blog post.

== Installation ==

1. Upload the `forgehub-top-trending-products` folder to the `/wp-content/plugins/` directory.
2. Activate the plugin through the **Plugins** menu in WordPress (requires WooCommerce).
3. Configure ranking, pinned products, and design under **Settings > Top Trending Products**.
4. Place `[forgehub_trending_products]` in any sidebar, template part, post, or page.

== Frequently Asked Questions ==

= Does this plugin require WooCommerce? =
Yes. ForgeHub Top Trending Products queries and ranks published WooCommerce products using native WooCommerce APIs.

= Does it send any store data to external servers? =
No. All view counting, trend scoring, and caching run 100% locally inside your WordPress database.

= Can I override settings for a specific sidebar or page? =
Yes. Pass attributes directly to the shortcode, for example: `[forgehub_trending_products limit="5" layout="sidebar-list" color_scheme="dark" category="plugins"]`.

= Can I pin specific products to always appear at #1 and #2? =
Yes. Select and reorder pinned products under **Settings > Top Trending Products** or pass `pinned="12,34"` in the shortcode.

== Screenshots ==

1. Admin settings panel with ranking mode, pinned product manager, design controls, and live ranking preview.

== Changelog ==

= 1.0.1 =
* Standardize Upgrade to Pro links to canonical `#pricing` product URL.

= 1.0.0 =
* Initial stable release with composite WooCommerce trend scoring, manual product pinning, customizable layouts and palettes, shortcode, block, classic widget, and transient caching.
