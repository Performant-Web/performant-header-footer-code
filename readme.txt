=== Performant Header Footer Code ===
Contributors: performantweb
Tags: header code, footer code, tracking code, site verification, google tag manager
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add tracking and verification tags to your site's head, body or footer. Never runs PHP. Every change is logged and can be undone.

== Description ==

Performant Header Footer Code adds the tags your tools ask for to your site's head, to the line right after `<body>` opens, or to the footer. Paste the code, pick where it goes and which pages it is for, and switch it on. It prints exactly what you typed, and nothing else.

Use it to add code to head or footer for Google Analytics, Google Tag Manager, a Meta pixel, a Google Search Console verification tag or a chat widget, with header and footer scripts without PHP and without a theme edit.

**What you can do**

* Add up to 100 snippets, each with a title, its code, a spot (in `<head>`, right after `<body>` opens, or before `</body>`), the pages it is for and an order.
* Choose the pages: everywhere, the home page only, only chosen posts or pages, everything except chosen posts or pages, posts of chosen post types, posts and archives of chosen categories, tags or other terms, archive pages by kind (term, author, date, post type), only the newest 1 to 20 posts, or only these addresses, each exact or ending in `*`. Choose the visitors: everyone, or logged-out visitors only (handy for keeping your own visits out of analytics).
* A "Header and footer code" box in the post editor lists the snippets set for that page and starts a new one for it.
* Export every snippet as a file, and import one by pasting it. Imported snippets arrive off, each with its own history entry.
* See every change in the History tab: who, when, what changed, and the code before and after. "Open in the editor" puts any earlier version back in the editor, which is how you undo a change, and it answers "who changed my header code?"
* Get an email on every change. Change alerts are off until you switch them on.
* Read from the command line with WP-CLI: list snippets, show one, see the history, and turn snippets off.
* See which hosts each snippet's code loads from, right in the list.

**What it never does**

* Never runs PHP. Code containing `<?php` or `<?=` is refused, and saved code is only ever printed, never run or included.
* Writes no file, anywhere.
* Adds nothing of its own to your pages: no comment, wrapper, script, style or request. A page with no snippet that applies is byte for byte the page without the plugin.
* Prints nothing in the admin, on the login page, in feeds, in the REST API or in other places that are not pages visitors see.
* Makes no request of its own to any other site, and sends no data about you or your visitors anywhere.
* Lets nobody add or change code unless WordPress lets them post unfiltered HTML.
* Never hides itself from the Plugins screen, and never changes a snippet without a history entry.

It does not catch everything. See "Is the code I add safe?" below for what it cannot see.

= For developers =

Filters:

* `perfhfc_print( bool $print, array $snippet )`: return false to stop a snippet from printing on this request. It can only stop one: it is offered only the snippets whose rules apply, and it cannot change the code.
* `perfhfc_hook_priority( int $priority, string $spot )`: the priority of a spot's printer (`head` and `body_open` 1, `footer` 100). A value that is not an integer is ignored.
* `perfhfc_capability`: the capability that lets a user view the screen. It never lets anyone edit; that always needs `manage_options` and unfiltered HTML.
* `perfhfc_max_snippets`: how many snippets are allowed. Default 100, kept between 1 and 500.
* `perfhfc_history_days`: how many days the history is kept. Default 365, kept between 30 and 3,650.
* `perfhfc_history_max_rows`: how many history entries are kept. Default 1,000, kept between 100 and 10,000.

Action:

* `perfhfc_changed( string $action, int $snippet_id, int $history_id )`: fired after a change is committed.

No filter can change a snippet's code at print time.

== Installation ==

1. Install the plugin from the Plugins screen, or upload the `performant-header-footer-code` folder to `/wp-content/plugins/`.
2. Activate it.
3. Go to Settings → Header & Footer Code, choose "Add snippet", paste your code, choose where it goes and which pages it is for, and turn it on.

Activating adds no snippet and shows no notice. The plugin needs WordPress 6.8 or later and PHP 8.0 or later.

== Frequently Asked Questions ==

= Is the code I add safe? =

Only add code from a source you trust. It runs in every visitor's browser on the pages you choose.

The plugin asks for that above every code box, names the hosts each snippet loads from, and records every change. It cannot make a script safe. What it does not catch:

* Someone with access to the site's database or files can change, add or turn on snippets without the plugin noticing: no history entry and no alert. They can also change or delete the history, and switch alerts off or point them elsewhere.
* The history records only changes made through the plugin's screen or WP-CLI.
* A person with database access can make themselves an administrator and then change snippets through the screen; the history and the alert show that only while they are left in place.
* A script injected into any admin screen, ours or another plugin's, can save code as the administrator viewing it.
* A page cache keeps serving a deleted or turned-off snippet until the cache is purged.
* A page cache keeps serving a "newest posts" snippet on a post that has left the list until the cache is purged.
* A person with an account that can edit can change snippets like the owner; the history and the alert make it visible, not impossible.
* The hosts list may be incomplete: code can build an address while it runs. It applies to imported code as to typed code.
* The plugin cannot tell whether pasted text was altered after it was exported.

= Who can add or change code? =

Only a user WordPress lets post unfiltered HTML. On a single site that is an administrator. On a multisite network it is a super admin only. When `DISALLOW_UNFILTERED_HTML` is set, nobody can, and snippets that are on keep printing until someone turns them off. On multisite, a site administrator can view the snippets and turn them off, but not add or change code. WP-CLI can never add, edit or turn on code.

= Where do I get the code for Google Analytics (Google tag)? =

Copy the tag from Google's own install instructions for your property and paste it whole. Choose the spot "In `<head>`" and the pages "Everywhere".

= Where do I get the code for Google Tag Manager? =

Copy both parts from Tag Manager's own install instructions and paste each whole, as two snippets. The `<script>` part goes in a snippet with the spot "In `<head>`". The `<noscript>` part goes in a second snippet with the spot "Right after `<body>` opens". Use "Everywhere" for both.

= Where do I get the code for a Meta pixel? =

Copy the pixel code from Meta's own install instructions and paste it whole. Choose the spot "In `<head>`".

= Where do I get the Google Search Console verification tag? =

In Search Console, choose the HTML tag verification method, copy the tag and paste it whole. Choose the spot "In `<head>`" and the pages "Home page".

= Where do I get the code for a chat widget? =

Copy the snippet from the chat service's own install instructions and paste it whole. Choose the spot "Before `</body>`".

= Why isn't my snippet printed right after `<body>`? =

Your theme doesn't support "Right after `<body>` opens". A theme has to call `wp_body_open()` for that spot to work. When it doesn't, those snippets are not printed anywhere else, and the status line at the top of the screen tells you how many are affected: move them to the head or the footer.

= Does it wait for cookie consent? =

No. The plugin does not decide consent and does not set cookies. It prints your code on every page the snippet's rules match, whatever a visitor has accepted or refused in a consent banner. The tags you add (analytics, ad pixels, chat widgets) may set cookies and send visitor data to the companies that made them. Whether that needs consent, and how to ask for it, is your decision and your consent tool's job. If your consent tool documents a way to write a tag so that it waits for consent, paste the tag that way and the plugin prints it exactly as written.

Version 0.1 does not integrate with the WP Consent API. It is not part of WordPress, it does not block services itself, and checking it on the server would give one cached page the consent of whichever visitor caused it to be cached.

= What does "Logged-out visitors only" do with a page cache? =

It prints the snippet only when the visitor is not logged in. A page cache that serves a cached copy to logged-in users serves whatever that copy holds. A page cache also keeps serving a deleted or turned-off snippet until the cache is purged, so purge it after a change.

= Why was my code refused? =

The plugin refuses code on save for these reasons:

* It contains PHP: "This code contains PHP (`<?php`). This plugin never runs PHP: remove it, or put PHP code in a child theme or a must-use plugin."
* It is too long: "This code is <n> KB. The limit is 32 KB." (n is the size, rounded up.)
* The snippet limit is reached: "100 snippets is the limit. Delete a snippet, or raise it with the perfhfc_max_snippets filter."

= What happens when I deactivate or delete it? =

Deactivating removes your tags from every page until you activate it again. Your snippets and history stay.

Deleting the plugin deletes every snippet and the history, unless "Keep snippets and history when the plugin is deleted" is ticked on the Snippets tab.

Before going back to an older version, export your snippets.

= How do I move snippets to another site? =

On the old site, open Settings → Header & Footer Code, go to the Snippets tab and use "Export and import" at its foot to export every snippet as a file. On the new site, open the same section, paste the file's text into "Paste an export here" and choose "Check and import". Every imported snippet is off until you turn it on. An import of posts, pages or terms that don't exist on the new site is refused and names the snippet; edit its text and try again. "This isn't an export from this plugin." means the text is not an export. "An import takes 1 to 20 snippets." No file is uploaded: the text you paste is read by the plugin on your own site.

= Is there a WP-CLI command? =

Yes, `wp performant-hfc` has four: `list` (snippets, with `--status` and `--format`), `show <id>` (a snippet's code exactly as stored), `off <id>...` (turns snippets off; needs `--user` naming someone who can manage snippets) and `history` (`--snippet`, `--limit`, `--format`). No command adds, edits or turns on code. Exit codes: 0 done, 1 an error or no usable `--user`, 2 a value we refuse (such as a snippet that doesn't exist).

== External services ==

This plugin connects to no outside service. The code you add may load scripts from other companies in your visitors' browsers; the plugin's screen lists the hosts each snippet names.

Change alerts are sent only when you switch them on, through your site's own email (`wp_mail()`), to the address you set. The code is never in the email.

== Privacy ==

The history keeps the user ID and login of whoever made each change, and the change-alert addresses, for 365 days at most. No visitor data is stored. WordPress's Export Personal Data and Erase Personal Data tools cover it, and the plugin suggests text for your privacy policy. The tags you add may set cookies and send visitor data to the companies that made them; list those in your privacy policy.

== Changelog ==

= 0.2.0 =
* Page rules: posts and archives of chosen categories, tags or other terms, and archive pages by kind (term, author, date, post type).
* Page rule: only the newest 1 to 20 posts.
* Page rule: only these addresses, each exact or ending in `*`.
* A "Header and footer code" box in the post editor lists and adds the snippets for that page.
* Export every snippet as a file; import one by pasting it, every imported snippet off until you turn it on.
* Accessibility: in the code field, Escape then Tab (or Shift+Tab) now moves to the next (or previous) field instead of staying put, and screen readers announce the field as "Code". Snippet titles in the list are larger click and tap targets.

= 0.1.0 =
* Readme: what the plugin does, the FAQ, and what it does not catch.
* In development.
* Privacy: WordPress's Export and Erase Personal Data tools now cover the change history (who made each change, and change-alert addresses), and the plugin suggests privacy-policy text. Erasing changes no snippet.
* Copy diagnostics at the foot of the Snippets tab, and the same lines in Site Health → Info: versions, counts, settings and the last 20 event-log lines. No code, titles, user names or email addresses. Nothing is sent anywhere.
* WP-CLI: `wp performant-hfc list`, `show`, `off` and `history`. No command adds or changes code.
* Snippets that are on print on the front end where their rules apply: in the head, right after the body opens, or in the footer, each exactly as typed followed by a line break.
* Settings → Header & Footer Code: the Snippets list (where, pages, visitors, order, status, the hosts each snippet names, last changed) with All, On and Off filters, and the editor, using WordPress's own code editor.
* The History tab: every change, newest first, with when, who, what was done to which snippet and the fields changed, 50 a page and filtered by snippet (deleted ones too). "Show the code" puts the code before and after side by side.
* A status line at the top of both tabs says what needs attention first: the plugin's tables could not be created, unfiltered HTML is turned off, you can view but not edit, your theme doesn't print snippets right after the body opens, or the snippet limit is reached; otherwise how many snippets are on and off.
* Change alerts: while alerts are on, every change to a snippet, and every change to the alert settings or "Keep data", sends one plain-text email through your site's own mail, never with the code. A failed send is noted for the status line and nothing is retried.
* The foot of the Snippets tab: one offer to turn on change alerts (answer it once), the Alerts switch and address, and "Keep snippets and history when the plugin is deleted". If the last alert could not be sent, the status line says so.
