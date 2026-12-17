=== Web-rAIdy - LLM Markdown Exposer ===
Contributors: matthieublanchart
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 8.1
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Expose WordPress content as optimized Markdown for LLMs and AI agents, via HTTP Content Negotiation.

== Description ==

Web-rAIdy exposes your WordPress content (posts, pages and custom post types) as clean, LLM-friendly Markdown using standard HTTP Content Negotiation — no extra URLs or endpoints needed to read a page.

**Key features:**

* **HTTP Content Negotiation** – serve HTML or Markdown from the same canonical URL
* **LLM-optimized Markdown** – strips menus, scripts and tracking elements
* **Smart caching** – stored in `wp-content/cache/web-raidy/`, invalidated automatically on content changes
* **`/llms.txt` index** – Markdown index of the 100 most recent public, unprotected items
* **HTTP Link headers** – discovery of the index and Markdown version
* **Content Signals** – configurable content-use preferences in the virtual robots.txt

**How it works:**

1. A regular request returns HTML as usual:
   `curl https://example.com/articles/my-post`
2. An `Accept: text/markdown` header returns optimized Markdown:
   `curl -H "Accept: text/markdown" https://example.com/articles/my-post`
3. The Markdown index lists recent public content:
   `curl https://example.com/llms.txt`
Index links use the `web_raidy_format=markdown` query parameter to serve Markdown directly.
The regular URLs also support the `Accept: text/markdown` header.
Content Signals can be configured under Settings → Web-rAIdy. By default no preference is
published. The plugin does not add bot access rules or edit a physical robots.txt.
If another Content-signal directive is present, the plugin does not add conflicting signals.
Check the public robots.txt after saving; site or server caches may need clearing.
Content Signals express voluntary preferences and do not enforce access restrictions.

== Installation ==

1. Copy the `web-raidy` folder into `wp-content/plugins/`.
2. Activate the plugin in WordPress.
3. Configure settings under **Settings → Web-rAIdy**.

Previous settings are not migrated and must be configured again after installation.

**Requirements:** PHP 8.1+ (no external dependencies: the HTML to Markdown converter is native).

== Frequently Asked Questions ==

= Does it change my URLs? =

No. Content stays at its canonical URL; only the response format changes based on the `Accept` header.

= Which content types are exposed? =

Posts and pages by default. You can add custom post types from **Settings → Web-rAIdy**. Only published content is exposed, respecting WordPress permissions.

== Changelog ==

= 1.0.1 =

* Fixed: content could be silently removed when a CSS class name contained the substring "ad" (for example in "heading", "shadow" or "lazyload"), truncating the Markdown served to AI systems on themes such as Avada and Kadence.
* Added: a warning is now logged when cleaning removes an implausible share of a post's text, so regressions are visible instead of silent.
* Note: after updating, use Settings → Web-rAIdy → Clear Cache so pages cached by the previous version are regenerated.

= 1.0.0 =

* Initial release.
