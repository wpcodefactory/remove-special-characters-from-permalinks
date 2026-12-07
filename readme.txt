=== Remove Special Characters From Permalinks: Transliteration, Redirects & AI Slugs ===
Contributors: wpcodefactory, omardabbas, karzin, anbinder, kousikmukherjeeli
Tags: remove, special, characters, permalink
Stable tag: 1.1.2
Requires at least: 4.4
Tested up to: 7.1
Requires PHP: 5.6.0
License: GNU General Public License v3.0
License URI: http://www.gnu.org/licenses/gpl-3.0.html

Removes special characters from permalinks

== Description ==

If you are using pretty permalinks, you may have noticed WordPress sanitizes it removing accents and some special characters.

However some of these characters are not sanitized by default, meaning they can be added to some of your post URLs, like a trademark symbol(®), a copyright symbol(©) or even a [UTF-8 symbol](https://www.utf8icons.com/) like ⛓.

Although it may not hurt you at first, it may let users confused and it can cause some problems when interacting with some third party API that is not prepared to read such characters.

This plugin Removes special characters from permalinks when the post is created or updated.

== How to use it? ==

All you have to do is saving/updating your post and you will notice special characters will be swiped out from the permalink.

== Pro Version ==

Enjoying the free version of this plugin?

We have a Pro version that allows removing characters from all permalinks of your site with just one click, including posts, pages and custom post types.
We also offer support if you have some sort of problem.

[Update to PRO](https://wpfactory.com/item/remove-special-characters-from-permalinks-wordpress-plugin/) for a better plugin and helping maintaining the development of this plugin

== Frequently Asked Questions ==

= How can I contribute? Is there a github repository? =
If you are interested in contributing - head over to the [Remove Special Characters From Permalinks](https://github.com/wpcodefactory/remove-special-characters-from-permalinks) plugin GitHub Repository to find out how you can pitch in.

== Installation ==

1. Upload the entire 'remove-special-characters-from-permalinks' folder to the '/wp-content/plugins/' directory.
2. Activate the plugin through the 'Plugins' menu in WordPress.

== Screenshots ==

== External services ==

This plugin can use WPFactory AI (https://ai.wpfactory.com), a service by WPFactory, for its AI features, paid with WPFactory credits. Nothing is sent until a site administrator connects the site on the AI Credits screen with an email address and a 6-digit code sent to it. When connecting, the site address and that email address are sent. After that, the text of each AI request the plugin makes is sent when a user starts it; WPFactory AI passes it to Anthropic, its AI provider, to produce the answer. WPFactory AI keeps only numbers about each request (tokens, credits, time), never its content. Terms: https://wpfactory.com/terms-conditions/#wpfactory-ai Privacy: https://wpfactory.com/privacy-policy/#wpfactory-ai

For links, the text of a request is the title, the content type and the language of each item, and the post or term ID to match the answer. Content, excerpts, authors, customer and order data are never sent. Nothing is sent when a post is saved: only when someone presses a "Write with AI" button.

== Changelog ==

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

= 1.0.0 =
* Initial Release.