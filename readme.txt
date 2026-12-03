=== rAidy - LLM Markdown Exposer ===
Contributors: matthieublanchart
Requires at least: 6.0
Tested up to: 6.8
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Expose WordPress content as optimized Markdown for LLMs and AI agents, via HTTP Content Negotiation.

== Description ==

rAidy exposes your WordPress content (posts, pages and custom post types) as clean, LLM-friendly Markdown using standard HTTP Content Negotiation — no extra URLs or endpoints needed to read a page.

**Key features:**

* **HTTP Content Negotiation** – serve HTML or Markdown from the same canonical URL
* **LLM-optimized Markdown** – strips menus, scripts and tracking elements
* **Smart caching** – stored in `wp-content/cache/raidy/`, invalidated automatically on content changes
* **`/llm.txt` manifest** – JSON endpoint for global site discovery
* **HTTP Link headers** – automatic discovery of the Markdown version

**How it works:**

1. A regular request returns HTML as usual:
   `curl https://example.com/articles/my-post`
2. An `Accept: text/markdown` header returns optimized Markdown:
   `curl -H "Accept: text/markdown" https://example.com/articles/my-post`
3. The site manifest lists all exposed content:
   `curl https://example.com/llm.txt`

== Installation ==

1. Copy the `raidy` folder into `wp-content/plugins/`.
2. Activate the plugin in WordPress.
3. Run `composer install` inside the plugin folder to install dependencies.
4. Configure settings under **Settings → rAidy**.

**Requirements:** PHP 8.1+ and Composer (for `league/html-to-markdown`).

== Frequently Asked Questions ==

= Does it change my URLs? =

No. Content stays at its canonical URL; only the response format changes based on the `Accept` header.

= Which content types are exposed? =

Posts and pages by default. You can add custom post types from **Settings → rAidy**. Only published content is exposed, respecting WordPress permissions.

== Changelog ==

= 1.0.0 =

* Initial release.
