=== LLMs Ledger – llms.txt Generator ===
Contributors: mobilizecloud
Tags: llms.txt, ai, seo, llm, generative engine optimization
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Publish an llms.txt file for your site, built from your pages and posts and kept up to date. Follows the llms.txt proposal v2.1.

== Description ==

llms.txt is a short Markdown file at yoursite.com/llms.txt that gives AI assistants and agents a summary of your website and links to its most useful pages. This plugin builds that file from your WordPress content and keeps it current, with no file uploads or FTP.

**What it does**

* Serves a valid llms.txt at `/llms.txt`, following the current llms.txt proposal (v2.1, November 2026).
* Builds it from your site name, tagline, the pages you choose and your latest posts.
* Finds custom post types too, such as services, locations, team members, portfolio items or products, and gives each its own section. Choose all, the newest few, or just the ones you tick.
* Uses the meta descriptions from Yoast SEO, Rank Math or All in One SEO as link notes when you have them, and falls back to your excerpts.
* Pre-fills your address, phone, email and opening hours from Rank Math, Yoast Local SEO or All in One SEO, so you only have to check them.
* Rebuilds the file automatically when you publish, update or delete content.
* Adds a `rel="describedby"` link to every page so AI agents can find the file (part of llms.txt v2). You can turn this off.
* Lets you write the whole file yourself instead, if you prefer.
* A two-minute guided setup in plain English for non-technical site owners, or a technical view with every setting.
* Shows a live preview with quick checks, and warns you if an old llms.txt file in your root folder would block it.

**Honest expectations**

Google has said its search features don't use llms.txt, so this plugin won't change your Google rankings. Its value is with AI assistants, AI agents and coding tools that do read the file. It takes a minute to set up and costs nothing to run.

**Privacy**

The plugin doesn't collect or send any data. The "Check it" button on the settings page opens the free validator on llmsledger.com in a new tab, only when you click it. To warn you if something else answers at your llms.txt address, the settings page asks your own site for that address (at most once an hour, and never on your public pages).

Built by [Mobilize Cloud](https://www.mobilizecloud.com/), the team behind [LLMs Ledger](https://llmsledger.com/), a free llms.txt validator and directory of real llms.txt files.

== Installation ==

1. Install and activate the plugin from Plugins > Add New.
2. The guided setup opens. Choose "Guide me through it" (or "I'm technical" for every setting).
3. Answer three quick questions: what your business does, which pages matter most, and anything else a customer should know. Then publish.
4. Open yoursite.com/llms.txt to see the file, and use "Check it with the free LLMs Ledger validator" to confirm it's valid.

== Frequently Asked Questions ==

= Where does the file live? =

At https://yoursite.com/llms.txt. If WordPress is installed in a subfolder, the file is at that folder's address (for example /blog/llms.txt), which the llms.txt proposal treats as covering the pages under it.

= My site already has an llms.txt file. Will this replace it? =

If there's a real llms.txt file in your site's root folder, your web server sends that file and this plugin's version is never reached. The settings page warns you when that happens. Rename or delete the old file to use this plugin.

= Yoast SEO, Rank Math or All in One SEO can also make llms.txt. Should I use both? =

Use one. This plugin answers /llms.txt requests early, so turn off the llms.txt feature in your SEO plugin to avoid confusion. If that feature wrote a real llms.txt file into your root folder, delete it afterwards; the settings page tells you if something other than this plugin is answering at your llms.txt address.

= Does llms.txt help my Google rankings? =

No. Google says its search features don't use llms.txt. It's for AI assistants and agents.

= What happened to the "Optional" section? =

Version 2 of the llms.txt proposal removed its special meaning, so this plugin uses a plain "More" heading for nice-to-have links like your privacy policy and sitemap.

= Does it include custom post types? =

Yes. Every public post type with published content gets its own section, for example "## Services" or "## Locations". Small types are listed in full by default and larger ones list their newest items. Page-builder templates and other internal types are skipped.

= Can I change the generated file in code? =

Yes. `llms_ledger_lines` receives the array of lines before they're joined. `llms_ledger_sources` lets you add, change or remove content sources (each becomes a section), `llms_ledger_source_items` changes the items one section lists, and `llms_ledger_skip_post_types` changes which post types are ignored.

== Screenshots ==

1. Guided setup: choose the simple, plain-English path or go straight to every setting.
2. Pick what a new customer needs most: pages, services, locations and any other content type, with good choices ticked for you.
3. Review the file and the quick checks, then publish with one click.
4. The simple dashboard: your file's address, a quick check and a one-click score from the free LLMs Ledger validator.
5. The technical view: one section per content type, with its own heading and list setting, next to the live file.
6. The generated llms.txt served at yoursite.com/llms.txt.

== Changelog ==

= 1.0.1 =
* The sitemap link uses WordPress's own sitemap address, so it's right with plain permalinks too.
* The "something else is serving llms.txt" warning now checks your site's real llms.txt address, so it works when WordPress is installed in a subfolder or a separate directory, and also spots another llms.txt plugin.

= 1.0.0 =
* First release. Follows the llms.txt proposal v2.1.

== Upgrade Notice ==

= 1.0.1 =
More reliable sitemap link and conflict warning on every kind of WordPress install.

= 1.0.0 =
First release.
