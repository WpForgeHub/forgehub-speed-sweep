=== ForgeHub Speed & DB Sweep ===
Contributors: wpforgehub
Tags: database cleanup, speed optimization, revisions, autoload, google fonts
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Clean database bloat, limit post revisions, disable unused scripts, inspect autoloaded options, and self-host Google Fonts with zero server bloat.

== Description ==

**ForgeHub Speed & DB Sweep** keeps your database lean and your frontend fast from day one—without heavy caching suites, third-party SaaS accounts, or server overhead.

Over time, every site accumulates thousands of post revisions, expired transients, orphaned postmeta rows, and unnecessary frontend scripts like emojis, oEmbeds, and Dashicons. ForgeHub Speed & DB Sweep gives you granular, one-click control over database hygiene and frontend bloat in one clean dashboard.

### Key Features (Free Version)
* **Live Database Health & Autoload Monitor**: Instant counts of post revisions, auto-drafts, trashed posts, spam/trashed comments, expired transients, orphaned postmeta, and total `options` autoload size.
* **One-Click Granular Database Sweep**: Select the exact categories to clean and remove bloat safely in batched AJAX runs with live before-and-after counts.
* **Frontend Bloat Remover**: Independently disable Emojis, oEmbed discovery links, RSD/WLW/Shortlink tags, version generator tags, guest Dashicons, static asset `?ver=` query strings, and self-pingbacks.
* **Post Revision Limiter**: Cap stored post revisions per post (0, 3, 5, 10, or 20) to prevent unbounded database growth.
* **Heartbeat API Control**: Slow down or disable Heartbeat requests on the frontend and admin dashboard to cut background CPU usage.

### Pro Features (Separate Commercial Plugin)
Need deeper performance governance and GDPR-friendly font hosting? The separate commercial Pro edition is available at [WPForgeHub](https://wpforgehub.com/product/speed-sweep/) and is not bundled in this free plugin:
* **Autoloaded Options Inspector & One-Click Toggle**: View the top 15 largest autoloaded options and safely toggle bloated plugin rows off while keeping core options protected.
* **Local Google Fonts Self-Hoster (GDPR Ready)**: Automatically downloads and serves Google Fonts (`.woff2`) locally from your own uploads folder with one-click cache purge.
* **Granular Heartbeat & Cron Event Manager**: Custom Heartbeat intervals (15s/30s/60s/120s) for the post editor, plus a live cron inspector to run hooks on demand or remove orphaned third-party events.
* **Scheduled Automatic DB Sweep**: Weekly or monthly background cleanup via local cron.

== Installation ==

1. Upload the `forgehub-speed-sweep` folder to the `/wp-content/plugins/` directory.
2. Activate the plugin through the **Plugins** menu.
3. Navigate to **Settings > Speed & DB Sweep**.
4. Review your live database metrics, select cleanup categories, or enable frontend bloat toggles and click **Save Speed & Sweep Settings**.

== Frequently Asked Questions ==

= Does database cleanup touch my published posts or pages? =
No. Cleanup only targets revisions, auto-drafts, trashed posts, spam/trashed comments, expired transients, and orphaned postmeta whose parent post no longer exists.

= Are core options protected in the Autoload Inspector? =
Yes. Critical core options such as `siteurl`, `home`, `active_plugins`, `rewrite_rules`, and user roles are locked with a Core Protected badge and cannot be disabled.

= How does Local Google Fonts work? =
When enabled in Pro, enqueued `fonts.googleapis.com` stylesheets are fetched once, their `.woff2` files are stored in `uploads/forgehub-fonts/`, and visitors load fonts directly from your own domain.

= Does this plugin send any data to external servers? =
No. All database cleanups, bloat toggles, and inspectors run 100% locally inside your server.

== Screenshots ==

1. Speed & DB Sweep settings panel showing live database health metrics, one-click sweep controls, frontend bloat toggles, revision limits, and Pro performance suite.

== Changelog ==

= 1.0.0 =
* Initial stable release with live database health dashboard, one-click granular DB sweep, frontend bloat remover, revision limiter, Heartbeat control, and Pro autoload inspector, Local Google Fonts, cron manager, and scheduled auto-sweep.
