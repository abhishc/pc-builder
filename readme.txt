=== PC Builder ===
Contributors: pcbuilder
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 8.0
Stable tag: 1.0.0
License: GPLv2 or later

Compatible PC builder powered by BuildCores OpenDB.

== Description ==

PC Builder adds a shortcode-based configurator:

* `[pc_builder]` renders the public builder form.
* Users select a CPU first. Other line items then show only compatible parts.
* Changing a selected part keeps the same family so the rest of the build stays valid.
* Reset clears the form for a different platform.
* A shareable URL is created only after the visitor submits name and phone. Email, city, and timeframe are optional.
* OpenDB data is stored in WordPress tables and refreshed weekly with WP-Cron.

BuildCores OpenDB is licensed under CC BY-NC-SA 4.0. Commercial use requires a separate license from BuildCores.

== Installation ==

1. Upload the plugin folder to `wp-content/plugins/pc-builder`.
2. Activate PC Builder.
3. Go to PC Builder in WP Admin and click Sync OpenDB now.
4. Create a page that contains `[pc_builder]`.

== Changelog ==

= 1.0.0 =
* Initial release.
