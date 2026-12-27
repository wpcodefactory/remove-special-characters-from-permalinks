=== Remove Special Characters From Permalinks: Transliteration, Redirects & AI Slugs ===
Contributors: wpcodefactory, omardabbas, karzin, anbinder, kousikmukherjeeli
Tags: permalink, slug, transliteration, redirect, cyrillic
Stable tag: 2.1.1
Requires at least: 5.3
Tested up to: 7.2
Requires PHP: 7.4
License: GNU General Public License v3.0
License URI: http://www.gnu.org/licenses/gpl-3.0.html

Turn titles in any language into clean, readable links, keep old links working with redirects, and write links with AI.

== Description ==

WordPress builds a post's link from its title. Symbols, emoji and letters from other alphabets end up in the link as long codes such as `%e2%98%95` or `%d0%bf%d1%80%d0%b8`, which look broken when people share them and can trip up other tools that read your links.

This plugin gives every post, page, product, category and tag a clean, readable link, and keeps every old link working.

* "Café ☕ Shop" becomes `cafe-shop`
* "Привет мир" becomes `privet-mir`
* "½ Price Sale × 2" becomes `price-sale-x-2`

= What you get =

* **Clean links when you save.** New posts, pages, products, categories and tags get a clean link, also when they come from an importer, the REST API or WooCommerce. Drafts and scheduled posts are cleaned when they are published.
* **Letters from other alphabets in Latin letters.** Cyrillic (with a table for Russian, Ukrainian, Belarusian, Bulgarian, Serbian, Macedonian and Kazakh, picked by your site language), Greek, Georgian and Armenian. Add your own letters in Settings.
* **Fix existing links.** See every link that can be cleaned, check the new links in a preview, change any of them, then fix them in batches. Stop at any time, and put a single link or a whole run back with one click.
* **Old links keep working.** When a link changes, visitors on the old one are sent to the new one, pages, child pages, categories and tags included. Shared links and search results never end on Page not found.
* **Recent changes.** Every link the plugin changed: when, how, and whether the old link still works.
* **Write with AI.** For titles with no Latin form, such as Chinese, Japanese, Hebrew or Arabic, AI writes a readable link in the block and classic editors, Quick Edit, the category screens and Fix existing links. Paid with WPFactory AI credits, with 100 free credits a month. Nothing is sent until someone presses an AI button, and never when a post is saved.
* **Try a title** on the Overview to see the link it gets before you change anything.
* **You choose** which content types get clean links, and who can use the tools and AI.
* **WP-CLI** for large sites: `wp clean-links preview`, `wp clean-links fix` and `wp clean-links undo`.

Works on any WordPress site, with or without WooCommerce, with pretty permalinks.

= Pro =

[Remove Special Characters From Permalinks Pro](https://wpfactory.com/item/remove-special-characters-from-permalinks-wordpress-plugin/) adds:

* Link rules: the most words in a link, words to leave out, replacements (such as + to plus) and items left alone, per content type
* A redirect manager: add and edit redirects, visit counts, chain and loop checks, CSV import and export, and a list of old links that got Page not found
* A health scan on a schedule that emails you which links need attention

== Frequently Asked Questions ==

= Will my existing links change when I install it? =

No. Links change only when you save an item, or when you run Fix existing links and confirm the preview. Every change is listed in Recent changes and can be put back.

= What happens to links people already shared? =

They keep working. The old link sends visitors to the new one. You can turn this off in Settings, but we recommend keeping it on.

= I already use this plugin. Does anything change for me? =

Your settings and links stay as they are. Writing other letters in Latin letters is off on sites that had the plugin before, so your links are cleaned exactly as before until you turn it on in Settings.

= My titles are in Chinese, Japanese, Hebrew or Arabic. =

These have no letter table, so the plugin keeps their link as it is. Use Write with AI to get a readable link, or type one yourself.

= What does AI cost? =

About 1 credit for a link in the editor, and about 1 credit for 25 links in Fix existing links. Connecting your site gives you 100 free credits a month. See External services below for what is sent.

= What happens when I delete the plugin? =

Your links always stay as they are. Redirect records for old links are kept, ready if you install the plugin again, unless you turn on "Delete redirect records too" in Settings.

= Does it work with Plain permalinks? =

With Plain permalinks every link is `?p=123`, so there is nothing to clean. The plugin tells you so on the Overview.

= Is there a GitHub repository? =

Yes: [Remove Special Characters From Permalinks on GitHub](https://github.com/wpcodefactory/remove-special-characters-from-permalinks).

== Installation ==

1. Install the plugin from Plugins > Add New, or upload the `remove-special-characters-from-permalinks` folder to `/wp-content/plugins/`.
2. Activate it in Plugins.
3. Open WPFactory > Remove Special Characters and try a title on the Overview.

== Screenshots ==

1. Overview: how many links can be cleaned, a title to try, AI links and recent changes.
2. Fix existing links: every new link in a preview, ready to change, before anything is saved.
3. A finished fix run: old links redirect, and the whole run can be put back.
4. Recent changes: every changed link and whether its old link still works.
5. Settings: letters, your own letters and what gets clean links.
6. Write with AI in the block editor, for a title with no Latin letters.

== External services ==

This plugin can use WPFactory AI (https://ai.wpfactory.com), a service by WPFactory, for its AI features, paid with WPFactory credits. Nothing is sent until a site administrator connects the site on the AI Credits screen with an email address and a 6-digit code sent to it. When connecting, the site address and that email address are sent. After that, the text of each AI request the plugin makes is sent when a user starts it; WPFactory AI passes it to Anthropic, its AI provider, to produce the answer. WPFactory AI keeps only numbers about each request (tokens, credits, time), never its content. Terms: https://wpfactory.com/terms-conditions/#wpfactory-ai Privacy: https://wpfactory.com/privacy-policy/#wpfactory-ai

For links, the text of a request is the title, the content type and the language of each item, and the post or term ID to match the answer. Content, excerpts, authors, customer and order data are never sent. Nothing is sent when a post is saved: only when someone presses a "Write with AI" button.

== Changelog ==

= 2.1.1 - 27/12/2026 =
* Fix - Old links - The old link of a page, category or tag keeps working when you change its link by hand or with AI. Recent changes lists the change, with Undo.
* Fix - Fix existing links - The preview no longer misses links to fix on sites with thousands of links in Chinese, Japanese or other letters it keeps.
* Fix - Letter table - The German table (ü as ue) now works for new links on sites in another language too.
* Fix - Your own letters - A digit in the list no longer changes other digits, and accented letters in the list now work.
* Fix - Multisite - Activating the plugin for the whole network sets up every site, and sites added later.
* Fix - WP-CLI - Links fixed from the command line show as "command line" in Recent changes.
* Fix - Saving a post no longer stops with an error on WordPress 5.3 to 5.4.0.
* Fix - Uninstall - With "Delete redirect records too" on, deleting the plugin also removes the record of the last fix run.

= 2.1.0 - 26/12/2026 =
* Tweak - Admin - New light design in the WordPress style. Screens, settings and features stay the same.
* Fix - AI links - The editor said a title has no Latin letters when only its old link had emoji or symbols. The hint now looks at the title too.

= 2.0.1 - 20/12/2026 =
* Tweak - Admin - Free: Pro link rules, the health scan and emails show as disabled fields on Settings with a "You will need Pro" note.

= 2.0.0 - 12/12/2026 =
* New - One plugin screen under WPFactory > Remove Special Characters: Overview, Fix existing links, Recent changes and Settings.
* New - Fix existing links: a preview of every new link, change any of them, fix in batches, stop at any time, put one link or a whole run back.
* New - Letters from other alphabets written in Latin letters: Cyrillic (a table for Russian, Ukrainian, Belarusian, Bulgarian, Serbian, Macedonian and Kazakh), Greek, Georgian and Armenian. On for new sites; sites that had the plugin keep their links as before until they turn it on.
* New - Old links keep working: a changed link sends visitors to the new one, pages, child pages, categories and tags included.
* New - Categories and tags get clean links when they are created.
* New - Write with AI: readable links for titles in any language, in the editors, Quick Edit, category screens and Fix existing links, paid with WPFactory AI credits (100 free credits a month). Never runs on save.
* New - Recent changes: every link the plugin changed and whether its old link still works.
* New - Try a title on the Overview; your own letters; a choice of content types and of who can use the tools and AI.
* New - WP-CLI: `wp clean-links preview`, `fix` and `undo`.
* Improved - Works on any WordPress site, WooCommerce no longer needed.
* Improved - Items made by importers, the REST API and WooCommerce get clean links when they are created.
* Improved - Deleting the plugin keeps your links; redirect records are kept unless you choose to delete them.
* Fix - A cleaned link no longer takes the link of another item: it gets its own, such as `cafe-2`.
* Fix - Activating the free plugin next to Pro no longer causes an error.
* Fix - Scheduled posts no longer record their temporary `?p=` address as an old link.
* Dev - Requires WordPress 5.3 and PHP 7.4.
* Dev - Tested up to: 7.2.

= 1.1.2 - 29/09/2026 =
* Dev - Code refactoring (PHPCS fixes).
* Tested up to: 7.1.

= 1.1.1 - 24/05/2026 =
* Tested up to: 7.0.

= 1.1.0 - 11/09/2025 =
* Tested up to: 6.8.

= 1.0.9 - 31/07/2024 =
* Tested up to: 6.6.

= 1.0.8 - 26/09/2023 =
* Tested up to: 6.3.
* Update plugin icon, banner.

= 1.0.7 - 19/06/2023 =
* Tested up to: 6.2.

= 1.0.6 - 09/03/2023 =
* Dev - Improve notice.
* Tested up to: 6.1.
* Move to WPFactory.

= 1.0.5 - 22/12/2020 =
* Fix markdown getting lost on post update.
* Tested up to: 5.6

= 1.0.4 - 10/10/2020 =
* Replace `sanitize_title` by 'save_post' hook.
* Improve special characters replacing function.
* Tested up to: 5.5

= 1.0.3 - 19/10/2018 =
* Check if permalink seems utf8 before removing characters
* Inform about pro version

= 1.0.2 - 22/09/2018 =
* Handle localization
* Fix domain path

= 1.0.1 - 22/09/2018 =
* Handle localization

= 1.0.0 - 12/09/2018 =
* Initial Release.

== Upgrade Notice ==

= 2.0.0 =
A new plugin screen, letters from other alphabets in Latin letters, redirects for old links and AI links. Your links and settings are kept. Requires WordPress 5.3 and PHP 7.4.

= 1.0.0 =
* Initial Release.
