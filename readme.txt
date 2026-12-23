=== Performant Header Footer Code ===
Tags: header code, footer code, tracking code, site verification, google tag manager
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add tracking and verification tags to your site's head, body or footer. Never runs PHP. Every change is logged and can be undone.

== Description ==

Performant Header Footer Code is in development and not yet released.

= For developers =

* `perfhfc_print( bool $print, array $snippet )`: return false to stop a snippet from printing on this request. It can only stop one: it is offered only the snippets whose rules apply, and it cannot change the code.
* `perfhfc_hook_priority( int $priority, string $spot )`: the priority of a spot's printer (`head` and `body_open` 1, `footer` 100). A value that is not an integer is ignored.

== Frequently Asked Questions ==

= Is there a WP-CLI command? =

Yes, `wp performant-hfc` has four: `list` (snippets, with `--status` and `--format`), `show <id>` (a snippet's code exactly as stored), `off <id>...` (turns snippets off; needs `--user` naming someone who can manage snippets) and `history` (`--snippet`, `--limit`, `--format`). No command adds, edits or turns on code. Exit codes: 0 done, 1 an error or no usable `--user`, 2 a value we refuse (such as a snippet that doesn't exist).

== Changelog ==

= 0.1.0 =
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
