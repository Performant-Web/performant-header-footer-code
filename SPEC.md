# SPEC: Performant Header Footer Code

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-header-footer-code` (free on WordPress.org when checked 2026-12-17; recheck before submission) |
| Status | draft |
| Category | site-health-performance |
| Last updated | 2026-12-19 |
| Minimum versions | WordPress 6.8, PHP 8.0 (factory `research/PRODUCTION_PROFILE.md`) |
| Research | factory `research/performant-header-footer-code.md` (figures of 2026-12-17), rechecked in §4 and §16 |
| Taste and defaults | factory [`design-guidance.md`](https://github.com/Performant-Web/factory/blob/main/design-guidance.md) |
| Prefix | `perfhfc_` (options, hooks, tables, cron event); REST `performant-hfc/v1` (reserved: v0.1 registers no REST route); namespace `Performant\HeaderFooterCode`; CLI `wp performant-hfc` |

## 1. One-liner

Add tracking and verification tags to your site's head, body or footer. Never runs PHP. Every change is logged and can be undone.

(129 characters.)

## 2. The problem and who has it

A site owner needs to put a few lines of someone else's code on every page: an analytics tag, a site verification tag, a chat widget. The plugins that do this store the code in the database and print it on every page, so the stored code is a target: when a site is broken into, attackers put their own script there, and the owner finds out from a visitor, a search engine warning or a malware scanner, weeks later. Some of these plugins also run PHP that is stored in the database, so whoever can write that row can run code on the server.

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Site owner or marketer | Paste a Google tag, a Meta pixel or a verification tag and have it on the right pages | Pasted, saved, on the page in a minute; nothing else on the page changes |
| Agency or developer | Add client tags without editing the theme, and know who changed them | Every change shows who, when and what, and can be undone from the history |
| Security-minded owner | Keep stored code from becoming a way into the site | No PHP ever runs; only a user WordPress already trusts with unfiltered HTML can change code; the hosts each snippet loads from are named; an email on every change if they want one |

## 3. Evidence: the pains we fix

From the low-star reviews of the category's top five plugins (79 one- and two-star reviews, 6% of them from the last 24 months; the newest 30 read in full, factory research, 2026-12-17). The leaders are well liked (1–2★ share 5% across the category), so the pains are few. One theme stands out, and it is security. These are owners' accounts; none of them shows that the plugin itself was the way in.

| # | Pain | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | Attackers' code was stored as a snippet and printed on every page, and the owner did not know | ["Good place for malware code"](https://wordpress.org/support/topic/good-place-for-malware-code/) (malware hidden as a snippet), ["Allowed virus to be inserted in header"](https://wordpress.org/support/topic/allowed-virus-to-be-inserted-in-header/) (a snippet added without the owner's OK), ["My two websites were hacked when using this plugin"](https://wordpress.org/support/topic/my-two-websites-were-hacked-when-using-this-plugin/) | Only a user who may post unfiltered HTML can add or change code (F4). Every change made through the plugin is in the history with who, when and the code before and after (F3) and, when the owner switches it on, emailed (F5). The list names the hosts each snippet loads from, so a strange one stands out (F1). The editor tells the owner to add code only from a source they trust (F1). A change made directly in the database is not caught, and the readme says so (§13) |
| P2 | The malicious snippet also hid the plugin | ["Good place for malware code"](https://wordpress.org/support/topic/good-place-for-malware-code/) | The plugin has no way to hide itself or a snippet; every snippet is always in our list (Must never 6) |
| P3 | Code stored in the database can run on the server | Two of the top three plugins run or write stored code: one lists PHP snippets among its free features; one writes the code to files under `wp-content/uploads` (§4, §16) | No PHP is ever run and no file is ever written; code containing `<?php` or `<?=` is refused on save (Must never 1, F1) |

## 4. Competitors and our angle

Pages read on the dates in §16 (wordpress.org serves a stored copy; its date is given). Ratings are "five, four, three, two, one stars".

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [WPCode – Insert Headers and Footers + Custom Code Snippets – WordPress Code Manager](https://wordpress.org/plugins/insert-headers-and-footers/) | 3,000,000+ | 2026-12-03 (factory research); version 2.4.3, "2 weeks ago" on the copy of 2026-12-18 | 4.9/5 (1,954: 1,879, 17, 6, 9, 43; 3% are 1–2★) | The category's leader: header and footer scripts, many insert locations, conditional logic, a snippet library, import and export | Runs PHP snippets (its page lists PHP snippets and "PHP error validation" among free features); code revisions are listed as a paid feature; saving to its cloud library connects to an outside service. Requires WordPress 5.0, PHP 7.0 |
| [Header Footer Code Manager](https://wordpress.org/plugins/header-footer-code-manager/) | 600,000+ | 2026-11-26 (factory research); version 1.1.47, "7 days ago" on the copy of 2026-12-03 | 4.9/5 (309 on the copy of 2026-12-03: 297, 4, 2, 3, 3; 2% are 1–2★) | The closest product: HTML, JavaScript and CSS only; head, footer, before or after content; site-wide or chosen posts, pages, categories, tags and post types; logs who added and last edited each snippet; honours `DISALLOW_UNFILTERED_HTML` (changelog) | Its page lists no history of earlier versions, no undo and no alert on a change. Requires WordPress 6.0, PHP 7.4 |
| [Simple Custom CSS and JS](https://wordpress.org/plugins/custom-css-js/) | 600,000+ | 2026-12-05 (factory research); version 3.56, "2 weeks ago" on the copy of 2026-12-17 | 4.4/5 (104: 82, 4, 4, 2, 12; 13% are 1–2★) | CSS and JavaScript in the header or footer, front end or admin, with a highlighting editor | Writes the code to files in `wp-content/uploads/custom-css-js` (its FAQ); adds a "Web Designer" role on activation; its page lists no page rules. Requires WordPress 4.2, PHP 5.6 |

**Our angle in one sentence:** the header and footer plugin you can trust with a stored script: it never runs PHP, only someone WordPress trusts with unfiltered HTML can change it, it names the hosts each snippet loads from, and it shows every change, with undo.

**Parity with the closest competitors' free versions.** Header Footer Code Manager is the closest in scope (no PHP); WPCode is the category's leader. Both pages were read for this table (descriptions only; neither plugin was installed). Simple Custom CSS and JS rows are added where it offers something neither of the others does.

| Their free version | Ours | Where |
| --- | --- | --- |
| Unlimited snippets (both) | v0.1, up to 100 snippets, raised by a filter (STANDARDS N8 asks for a cap) | F1, §9 |
| Head and footer placement (both) | v0.1, plus "right after `<body>` opens" | F1, F2 |
| Before or after post content; before or after a paragraph (both, WPCode) | not doing: this plugin adds tags to the page, not content to posts | §7 |
| Site-wide, or chosen posts and pages (both) | v0.1: everywhere, the home page, only these posts or pages, all but these | F2 |
| Custom post types (both) | v0.1: posts of chosen viewable post types | F2 |
| Categories, tags, archive pages (both) | later | §7 |
| Latest posts only, with a count (Header Footer Code Manager) | later | §7 |
| Logged-in or logged-out visitors (WPCode) | v0.1: everyone, or logged-out visitors only | F2 |
| User roles, specific URLs, referrer (WPCode) | later for URLs; not doing for roles and referrer, which decide per visitor and so depend on how each page is cached | §7 |
| Desktop or mobile only (both) | not doing: it needs the visitor's browser to be guessed from its user agent on the server, which page caches defeat | §7 |
| Shortcodes to place a snippet (both) | not doing: it would let anyone who can edit a post place stored code | §7 |
| Label each snippet (Header Footer Code Manager) | v0.1: a title | F1 |
| Who added and last edited each snippet, and when (Header Footer Code Manager) | v0.1: a full history of every change, with what changed, and any earlier version can be opened in the editor | F3 |
| Honours `DISALLOW_UNFILTERED_HTML` (Header Footer Code Manager changelog) | v0.1 | F4 |
| Editor with syntax highlighting (WPCode; Simple Custom CSS and JS) | v0.1: WordPress's own code editor | F1 |
| PHP, JavaScript, CSS, HTML and text snippets; PHP error validation (WPCode) | v0.1 for HTML, which covers `<script>` and `<style>`; PHP: not doing (Must never 1) | F1 |
| Snippet library and snippet generator (WPCode) | not doing: a library is an outside service; the readme lists where each common tag comes from | §7 |
| Insert in the admin only, or the front end only (WPCode; Simple Custom CSS and JS) | front end only; the admin: not doing (Must never 3) | F2 |
| Snippet priority (WPCode) | v0.1: an order number | F1 |
| Page-specific snippets from the post editor (WPCode) | later | §7 |
| Import and export (WPCode) | later | §7 |
| Rich-text ad snippets in posts (WPCode) | not doing: content, not tags | §7 |
| Block editor and WooCommerce integrations (WPCode) | not doing in v1: the head, body and footer spots cover every page type | §7 |
| Save snippets to a cloud library (WPCode) | not doing: nothing leaves the site | §13 |
| Print as an external file instead of inline (Simple Custom CSS and JS) | not doing: the plugin writes no files (Must never 1) | §7 |
| *Paid in WPCode:* code revisions | **free** in ours | F3 |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | Header Footer Code |
| Tags (up to 5) | header code, footer code, tracking code, site verification, google tag manager |
| Other phrases for the readme | add code to head; insert code in header; add Google Analytics tag; add Meta pixel; Google Search Console verification tag; header and footer scripts without PHP; who changed my header code |

How these were chosen: the leading plugins are named "header(s) and footer(s)" and "header footer code" (§4), and the phrase was free as a slug (factory research). `google tag manager` names a product people paste into this plugin (NAMING rule 4); no tag names another plugin. Volumes were not measured.

## 6. Must never

On top of STANDARDS §1. Checked against §4: rule 1 drops PHP, which the leader's free version offers and the closest product does not; rule 3 drops admin-side snippets, which two of the three offer. Neither is the category's main job (header and footer tags).

1. **Run PHP, or anything stored.** The plugin's code contains no `eval`, `assert`, `create_function` or `preg_replace` with the `e` modifier; every `include` and `require` uses a path built from `__DIR__` or the plugin's own path constant, or from `ABSPATH` or `WPINC` to a WordPress core file (such as `wp-admin/includes/upgrade.php` for `dbDelta()`); and it has no `file_put_contents`, `fopen` in a writing mode, `fwrite`, `WP_Filesystem` or `move_uploaded_file`: it writes no file at all, anywhere. Saved code is only ever echoed. Code containing `<?php` or `<?=` (any case) is refused on save. Tested two ways: a static scan of the built plugin for each of those names (and the PHPCS security sniffs), and a page test in which a snippet stored with `<?php echo 'PWNED-' . ( 6 * 7 ); ?>` (written directly into the table by the lab, bypassing the save check) puts those exact characters in the page and never `PWNED-42`.
2. **Print anything of ours on the front end.** On a front-end page, the only bytes the plugin adds are the code of the snippets that apply, each followed by one line break: no comment, wrapper, script, style, attribute or request of ours. A page with no snippet that applies is byte-for-byte the page with the plugin inactive.
3. **Print in the wrong place.** Nothing is printed in the admin (including the block editor), on `wp-login.php`, `wp-signup.php` or `wp-activate.php`, in feeds, REST responses, `admin-ajax.php`, XML-RPC, cron, WP-CLI, embeds (`is_embed()`), `robots.txt`, the favicon, trackbacks or WordPress's XML sitemaps.
4. **Contact anything.** The plugin makes no HTTP request of its own, ever: not on activation, on our screen, on save, in the clean-up or on uninstall. The only thing that leaves the site because of the plugin is the change-alert email, sent through the site's own `wp_mail()` when the owner has switched alerts on (F5). The code the owner saves may make the visitor's browser contact other hosts; that is the owner's code, and our screen names those hosts (F1).
5. **Let a user without `unfiltered_html` add or change code** (F4), through the screen, WP-CLI or any other path of ours, and never when `DISALLOW_UNFILTERED_HTML` is true. WP-CLI cannot add, edit or turn on code at all.
6. **Hide.** No setting hides the plugin from the Plugins screen, and our list always shows every snippet.
7. **Change a snippet without a history entry.** Every change makes exactly one history entry, in the same database transaction as the change, so neither is ever stored without the other; and, when alerts are on, exactly one email (F5).
8. **Do unbounded work** (STANDARDS N8): 100 snippets, 32 KB of code each, 1,000 history entries for at most 365 days, each with its filter, and each filter clamped (snippets 1–500, history 100–10,000 entries and 30–3,650 days; §9). The history cap is applied by the daily clean-up. Code longer than 32 KB found in the database is shown on our screen as its size (and, in "Show the code", its first 32 KB), and is never compared in full or put in the editor (F1, F3).

## 7. Scope

| Capability | In v0.1 |
| --- | --- |
| Snippets: title, code, spot (head, right after `<body>` opens, footer), pages, visitors, order, on or off | yes, up to 100 |
| Pages: everywhere, the home page, only these posts or pages, all but these, posts of chosen post types; everyone or logged-out visitors only | yes |
| Save checks: PHP refused, size limit, unclosed `<script>` warning; the hosts the code names, shown with each snippet; a line above the code box asking for code from a trusted source | yes |
| History of every change: who, when, what changed, the code before and after; open any earlier version in the editor | yes, 1,000 entries, 365 days |
| Email alert on every change, off until switched on | yes |
| WP-CLI (read, history, turn off), Copy diagnostics, Site Health info, privacy exporter and eraser | yes |

The plugin does the whole header and footer job for one site, and all of it is free: no account, no card, no key of ours.

**Not doing (v1), and why:**
- **PHP snippets, and any code that runs on the server** (Must never 1). PHP belongs in a child theme or a must-use plugin, where it is a file under version control and not a row in the database.
- **Snippets in the admin, on the login page, in feeds or in posts' content** (Must never 3; the parity rows on content and ads). The product adds tags to the pages visitors see.
- **Device, role and referrer rules.** Each decides per visitor on the server, so a page cache that serves one copy to everyone makes them unreliable. "Logged-out visitors only" is kept because it is the common need (keeping the owner's own visits out of analytics).
- **Shortcodes.** They would let any author place stored code in a post.
- **A snippet library, cloud saving, import and export.** A library and cloud saving are outside services; import is a second way in for code and gets its own design. Each snippet's code can be selected and copied from the editor.
- **Adding or editing code from WP-CLI.** Code is added on the screen, where the trust line and the hosts it names are shown.
- **Detecting changes made directly in the database.** Someone who can write the database can usually make themselves an administrator, so a check against it would stop little; a keyed check would also stop every snippet printing whenever the site's security keys change. The readme says plainly what the plugin does not catch (§13).
- **Checking code for malware, or running it in a sandbox first.** Whether a script is safe depends on what it loads while it runs; the plugin names the hosts and asks for code from a trusted source instead.
- **Categories, tags, archives, URL patterns, latest posts and a box in the post editor:** parity rows marked later, added from support requests.
- **Waiting for a visitor's consent before printing.** The plugin prints the owner's code on every matching page; see §13 for what it does and does not do about consent.
- **Snippets for a whole multisite network.** Each site has its own snippets (§11).

## 8. User flows and acceptance criteria

Each flow says where its code lives (namespace `Performant\HeaderFooterCode`, under `src/`). v0.1 is done when every box is ticked.

**Build order.** Milestone 1: `Lifecycle` and the two tables, `Snippets`, `CodeCheck`, `Permissions`, `ChangeService` with the history writes, the screen's Snippets tab and editor, the printer (`Context`, `Rules`, `Printer`), and the lab (§12): F1, F2, F4. Milestone 2: the History tab, "Open in the editor" and the daily clean-up (F3), `ThemeSupport`, and the status header. Milestone 3: change alerts (F5). Milestone 4: WP-CLI, Copy diagnostics, the privacy exporter and eraser, the multisite suite (F6). Open question 1 touches milestone 1.

**Words used below.** A *snippet* is one row of the snippets table. Its *spot* is where it prints: `head`, `body_open` or `footer`. A *front-end page* is a request that WordPress answers through its template loader with a theme template, and is none of the places in Must never 3. A snippet *applies* to a front-end page when its status is `on` and its page and visitor rules match that request (F2). *Printed* means echoed exactly as stored. A snippet's *values* are its `title`, `code`, `spot`, `rule`, `rule_values`, `audience`, `priority`, `status` and `revision`. A *change* is anything `ChangeService` writes: a snippet added, edited, turned on or off, or deleted, or an alert or "Keep data" setting changed; each makes exactly one *history entry*. *Can view* and *can edit* are F4's two tests.

**F1 Add and edit a snippet.** Code: `Admin\Screen` (the editor view), `Admin\Actions`, `ChangeService`, `CodeCheck`, `Snippets`, `History`. On our screen (F6), "Add snippet" opens the editor; a snippet's title opens it for that snippet, filled in from the row. A snippet whose stored code is over 32 KB (only possible by a write around the plugin) does not open: the list says "This code is <n> KB, over the 32 KB limit, and can't be edited here. Turn it off or delete it." The editor is a server-rendered form with:

| Field | Column | Rules |
| --- | --- | --- |
| Title | `title` | plain text, 100 characters at most (longer is refused); empty saves as "Untitled snippet" |
| Code | `code` | required; at most 32,768 bytes; WordPress's own code editor (`wp_enqueue_code_editor()` with type `text/html`, which follows the user's "Disable syntax highlighting" profile setting); a plain textarea without JavaScript |
| Where | `spot` | `head` "In `<head>`" (default), `body_open` "Right after `<body>` opens", `footer` "Before `</body>`" |
| Pages | `rule`, `rule_values` | `everywhere` (default), `front_page`, `only_ids`, `except_ids` (a comma-separated list of post IDs, 50 at most; more is refused), `post_types` (checkboxes of the viewable post types, `is_post_type_viewable()`, 20 at most; more is refused) |
| Visitors | `audience` | `everyone` (default), `logged_out` |
| Order | `priority` | whole number 1 to 999, default 10; lower prints first within a spot; ties by id |
| On | `status` | a checkbox, ticked for a new snippet |

*The trust line.* Directly above the code box, in every editor (add, edit, and "Open in the editor"), the screen shows: "Only add code from a source you trust. It runs in every visitor's browser on the pages you choose." It is the code box's description (`aria-describedby`), shown with and without JavaScript. It is not a checkbox and does not block a save.

The form also carries the snippet's `revision` as it was when the editor opened (0 for a new snippet).

*Save* posts the `perfhfc_save` action. First the checks that read only the request, in this order, stopping at the first failure: the nonce; can edit (failure: WordPress's 403 page with "You can't change snippets on this site."); the cap for a new snippet ("<cap> snippets is the limit." and the fix, the `perfhfc_max_snippets` filter); then `CodeCheck`. Then `ChangeService::commit()` (below) locks the stored row and compares its revision with the form's: when the snippet no longer exists, nothing is saved and the editor shows "This snippet was deleted since you opened it. Your version is below: copy it and add it as a new snippet."; when the revision differs, nothing is saved and the editor shows "Someone else changed this snippet since you opened it (<login>, <time>). Your version is below: copy it, reload, and apply your change again." In both cases the submitted code stays in the field. `CodeCheck`'s refusals, each shown above the editor with the submitted values kept:

| Check | Message |
| --- | --- |
| Code empty after trimming | "Add some code, or delete this snippet." |
| Code over 32,768 bytes | "This code is <n> KB. The limit is 32 KB." (KB rounded up) |
| Code contains `<?php` or `<?=`, any case | "This code contains PHP (`<?php`). This plugin never runs PHP: remove it, or put PHP code in a child theme or a must-use plugin." |
| `only_ids` or `except_ids` with no ID of an existing post or page of a viewable post type (any status except trash and auto-draft) | "Enter at least one ID of an existing post or page." |
| `post_types` with none ticked | "Tick at least one post type." |
| A value outside its rule (an unknown spot, an order of 0, a title over 100 characters, more than 50 IDs or 20 post types, any field that is not valid UTF-8) | "<Field> has a value this plugin doesn't accept." |

IDs that don't name such a post are dropped from the list, and the saved snippet says which ("Ignored: 99999, abc"). When the checks pass, `ChangeService::commit()` writes the snippet and its history entry in one transaction, then recounts, sends the alert when alerts are on (F5), and redirects to the list with "Snippet saved.", followed by that snippet's warnings and hosts (below). A save that changes no field writes nothing and says "No changes to save." An editor save is always logged as `edited`, with `status` among the fields when the checkbox changed.

*Commit.* `ChangeService::commit()` is the one path for every change. It runs each change in one database transaction (the tables are created with `ENGINE=InnoDB`): for an existing snippet, `SELECT … FOR UPDATE` locks its row and the revision test above runs on it; then the write (a new snippet: an `INSERT` with revision 1; any other change to a snippet: an `UPDATE` of the changed columns with `revision` + 1; delete: a `DELETE`); then the history entry's `INSERT`; then `COMMIT`. On any failure: `ROLLBACK`, and the screen shows "The change could not be saved: <database error>"; nothing is half-written and no alert is sent. After the commit: `perfhfc_front['on']` is recounted (`COUNT(*)` of `on` rows), the printed set is deleted from the object cache, `perfhfc_changed` fires, and the alert is sent (F5). Changes to `perfhfc_settings` (F5, "Keep data") are written in the same transaction as their history entry, and the option's object-cache entry is deleted on a rollback.

Three warnings never block a save; they show after it and on the list row: "This code opens <n> `<script>` tags and closes <m>. Check that it was copied whole." when the counts of `<script` and `</script>` differ; "This code builds or loads addresses while it runs, so the hosts below may be incomplete." when it contains any of `import(`, `fetch(`, `atob(`, `eval(`, `new Function`, `document.write`, `createElement(` or `data:`; and the hosts.

*Hosts.* The hosts a snippet's code names are worked out from the code each time they are shown (after a save, the list, the alert email), never stored: every match of `(?:https?:)?//([a-z0-9.-]+\.[a-z]{2,}|\d{1,3}(?:\.\d{1,3}){3})` (any case: host names and IPv4 addresses), lower-cased, duplicates removed, the first 20. They are shown as "Hosts named in the code (may be incomplete): www.googletagmanager.com, connect.facebook.net", with the site's own host marked "(this site)". The list is a reading aid, not a guarantee: code can name a host in a comment, or build an address while it runs.

*Turning on and off* from the list are changes (one entry each, and the alert); on a snippet already in that status they write nothing and say "This snippet is already on." or "…already off." *Delete* asks "Delete this snippet? It stops printing now. Its last version stays in the History tab for up to 365 days (the newest 1,000 changes are kept)." and deletes the row; its last values are in the deletion's history entry. Turn on, Turn off and Delete on a snippet that no longer exists say "This snippet no longer exists." and change nothing.

- [ ] Given an administrator on a single site and the code `<script async src="https://www.googletagmanager.com/gtag/js?id=G-TEST123"></script>`, spot `head`, pages `everywhere`, when they save, then one snippet exists with status `on` and revision 1, exactly one history entry `added` whose `after` holds that code, `perfhfc_front['on']` is 1, and both the "Snippet saved." page and the list show "Hosts named in the code (may be incomplete): www.googletagmanager.com".
- [ ] Given a user who can edit, when they open "Add snippet", an existing snippet's editor, or "Open in the editor" on a history entry, then the line "Only add code from a source you trust. It runs in every visitor's browser on the pages you choose." appears exactly once, directly above the code box, and the code box's `aria-describedby` names it; the same holds with JavaScript turned off.
- [ ] Given the code `<?PHP phpinfo(); ?>`, when it is saved, then nothing is stored, no history entry is written, and the PHP message is shown with the code still in the field.
- [ ] Given 32,769 bytes of code, then the save is refused with "This code is 33 KB. The limit is 32 KB.", and 32,768 bytes save.
- [ ] Given two administrators open the same snippet at revision 3 and both save, then the first save makes revision 4, and the second is refused with the "Someone else changed this snippet" message naming the first user, and the stored code is the first user's.
- [ ] Given an administrator has a snippet's editor open at revision 3 and another turns it off (revision 4), when the first saves, then the save is refused with the "Someone else changed this snippet" message.
- [ ] Given the code `<script>a()</script><script>b()`, then it saves with the "opens 2 `<script>` tags and closes 1" warning.
- [ ] Given the cap is reached, when "Add snippet" is pressed, then the editor is not shown; the cap message and its fix are.
- [ ] Given `only_ids` with `12, 99999, abc` where 12 is a draft page and 99999 doesn't exist, then the snippet saves with `rule_values` `12` and says "Ignored: 99999, abc".
- [ ] Given the history insert fails (the lab makes it fail), when a snippet is saved, then the snippet is unchanged and the editor shows "The change could not be saved: <database error>".
- [ ] Given a snippet whose code the lab has set to 2 MB directly in the database, then its title does not open the editor, and the list shows the "over the 32 KB limit" message with Turn off and Delete.
- [ ] Empty state (no snippets): the Snippets tab says "No snippets yet. Add your first: an analytics tag, a site verification tag or a chat widget." with the "Add snippet" button (the button only for a user who can edit).

**F2 Printing on the front end.** Code: `Context`, `Rules`, `Printer`, `ThemeSupport`. On `plugins_loaded`, when `perfhfc_front['on']` is 0, the plugin adds no front-end hook at all. Otherwise, on `template_redirect` and only when `Context` says the request is a front-end page, `Printer` loads the `on` snippets (one query, kept in the object cache group `perfhfc` until the next change), keeps those whose rules match and that `perfhfc_print` does not stop, and hooks one printer per spot that has any: `wp_head` priority 1, `wp_body_open` priority 1, `wp_footer` priority 100 (filter `perfhfc_hook_priority( int $priority, string $spot )`). Each printer echoes, in order, each snippet's code followed by `"\n"`, and nothing else.

*Page rules*, against the main query:

| Rule | Applies when |
| --- | --- |
| `everywhere` | always |
| `front_page` | `is_front_page()` |
| `only_ids` | the queried object is a post in the list: `is_singular()` with `get_queried_object_id()` in the list, or `is_home()` on a site with a static posts page whose ID is in the list |
| `except_ids` | `only_ids` would not apply |
| `post_types` | `is_singular( <the ticked types> )`; a type no longer registered is ignored |

*Visitor rule:* `everyone` always; `logged_out` when `is_user_logged_in()` is false. A page cache that serves a cached copy to logged-in users serves whatever that copy holds; the readme says so.

*Body open.* `wp_body_open` (WordPress 5.2) fires only if the theme calls it. When a `body_open` snippet applies, `ThemeSupport` notes at `wp_footer` whether `wp_body_open` fired (`did_action()`), and writes it to `perfhfc_front['body_open']` (with the theme's stylesheet name) only when it differs from what is stored for the current theme, so a normal page writes nothing. When it did not fire, those snippets are not printed anywhere else; the status header says so (F6).

- [ ] Given no snippet is `on`, when 5 front-end pages of the small fixture are loaded active and inactive, then the HTML is identical and the query count difference is 0.
- [ ] Given the fixture's snippets (§12), when the home page is loaded logged out, then `<head>` contains the GA snippet's exact code, the body contains the GTM `noscript` snippet right after `<body>`, the footer contains the footer snippet, the verification tag is present (home page only), and the HTML differs from the inactive page by exactly those strings and their line breaks.
- [ ] Given the same snippets, when a single post is loaded, then the `front_page` verification tag is absent, and the `post_types` snippet for `post` is present.
- [ ] Given a snippet with `except_ids` = the "About" page, then it is on every fixture page but About.
- [ ] Given a `logged_out` snippet, then it is printed for a logged-out request and not for an administrator's.
- [ ] Given each place in Must never 3 (an admin screen, the block editor, `wp-login.php`, `wp-signup.php` and `wp-activate.php` on multisite, `/feed/`, `/wp-json/wp/v2/posts`, `admin-ajax.php`, `xmlrpc.php`, `/?embed=true` on a post, `/robots.txt`, `/wp-sitemap.xml`), then the response contains no snippet's code.
- [ ] Given the lab's persistent object cache and a printed snippet, when it is turned off through the screen, then the next page load does not print it.
- [ ] Given the lab theme without `wp_body_open` and an `on` `body_open` snippet, when a page is loaded, then the snippet is not printed, `perfhfc_front['body_open']` records `false` for that theme, and loading a second page makes no write.
- [ ] Given two snippets in `head` with orders 20 and 5, then the order-5 snippet prints first; with equal orders, the lower id first.

**F3 History.** Code: `History`, `Admin\Screen` (the History tab), `ChangeService`, `Jobs\CleanupJob`. Every change writes one row to `{prefix}perfhfc_history`, in the same transaction as the change (F1, *Commit*).

| Action (stored) | Label | When | `before` | `after` |
| --- | --- | --- | --- | --- |
| `added` | Added | a new snippet saved in the editor | empty | the snippet's values |
| `edited` | Edited | an editor save that changed at least one field | the changed fields' old values | the snippet's values |
| `on` | Turned on | "Turn on" in the list | `status` | the snippet's values |
| `off` | Turned off | "Turn off" in the list or `wp performant-hfc off` | `status` | the snippet's values |
| `deleted` | Deleted | "Delete" | the snippet's values, read from the locked row | empty |
| `alerts_on`, `alerts_off`, `alerts_to` | Alerts turned on / off / Alert address changed | F5 | the old `alerts` and `alerts_to` | the new ones |
| `keep_data` | "Keep data" changed | the uninstall setting (F6) | the old value | the new value |

`before` and `after` are JSON objects. Each row also stores the snippet's id (0 for settings), the user's id and login at that moment, the source (`screen`, `cli`), the time (UTC) and the list of changed field names.

The History tab (can view) lists entries newest first (by id), 50 a page, with a snippet filter (the snippet's title, or "Deleted: <title>"). Each line: time (site time zone), who, the action label, the snippet's title and the fields changed. "Show the code" opens the before and after code side by side through WordPress's `wp_text_diff()` (only when both sides are 32 KB or less; otherwise each side's size and the first 32 KB of each).

*Open in the editor* (can edit) is the way to go back to an earlier version. It writes nothing: it opens the editor (F1) filled with that entry's snippet values (`after`, or `before` for `deleted`), with the trust line above the code; only pressing Save there changes anything, through F1's checks. It is offered on `added`, `edited`, `on`, `off` and `deleted` entries. For a snippet that still exists, the form carries the snippet's current revision, so the save is checked against the snippet as it is now. For a deleted one, it opens "Add snippet" with the fields filled and On unticked (a new snippet, with a new id). It refuses, changing nothing, with "This version can't be opened: its record is incomplete." when the entry is of another action or its values are not a JSON object with `code`, and with "This version can't be opened: its code is over the 32 KB limit." when the code is longer.

Retention, by the daily clean-up (`perfhfc_cleanup`, a CORE C5 job): entries older than 365 days (filter `perfhfc_history_days`, 30 to 3,650) are deleted; then, above 1,000 entries (filter `perfhfc_history_max_rows`, 100 to 10,000), the oldest by id. Each of the two is one `DELETE … LIMIT 5000`; anything left goes at the next run. The cap is applied daily, so the table may pass it during a day. The History tab's foot says "History is kept for 365 days, 1,000 entries at most. It records changes made on this screen and with WP-CLI." The history is a record, not a proof: a person who can write to the database can change, add or delete its rows (§13).

- [ ] Given a snippet whose code is edited from A to B by user "maria", then one `edited` entry exists with user "maria", fields `code`, `before.code` A and `after.code` B.
- [ ] Given a snippet edited twice (A, B, C), when "Open in the editor" is pressed on the first edit's entry, then the editor shows code B and nothing is stored; pressing Save stores B as revision 4 with one `edited` entry.
- [ ] Given a deleted snippet, when "Open in the editor" is pressed on its `deleted` entry and Save is pressed, then a snippet with a new id, its old fields and status `off` exists.
- [ ] Given an entry whose `after` the lab has set to `not json`, then "Open in the editor" refuses with "its record is incomplete" and nothing is stored.
- [ ] Given 1,005 entries, when the daily clean-up runs, then 1,000 remain and the 5 oldest are gone; given an entry dated 366 days ago, it is gone after the run.
- [ ] Given a subscriber, then the History tab answers 403; given a user who can view but not edit, then the tab shows and "Open in the editor" is absent.
- [ ] Empty state: "No changes yet. Every change to a snippet will be listed here: who, when and what."

**F4 Who may do what.** Code: `Permissions`, used by every action, the screen and `Cli`. The tests read WordPress's own capabilities:

| Test | Needs | Allows |
| --- | --- | --- |
| *Can view* | `manage_options`, or the capability the `perfhfc_capability` filter returns (it may narrow or widen viewing) | our screen, the History tab, "Turn off", Copy diagnostics, WP-CLI `off` |
| *Can edit* | `manage_options` **and** `unfiltered_html`, and `DISALLOW_UNFILTERED_HTML` is not true; the filter has no effect on it | add, edit, turn on, delete, open in the editor, the alert settings, "Keep data" |

WordPress grants `unfiltered_html` to administrators and editors of a single site; on multisite only super admins have it; and when `DISALLOW_UNFILTERED_HTML` is true nobody has it, super admins included (`map_meta_cap()`, §16). So: on a single site an administrator can edit; an editor cannot open our screen (no `manage_options`) unless the filter lets them view; on multisite a site administrator can view and turn snippets off, and only a super admin can edit; with `DISALLOW_UNFILTERED_HTML` nobody can edit, and the snippets that are `on` keep printing until someone turns them off. Our screen opens for a user who can view **or** can edit, so narrowing the filter never locks out a user who can edit. Every form carries a nonce (`perfhfc_<action>_<id>`); a missing or expired one gets WordPress's "The link you followed has expired." page and nothing changes. Buttons a user may not use are not shown; for a user who can view but not edit, titles are plain text. The plugin registers no `admin_post_nopriv_*` handler, so a logged-out POST to one of its actions gets WordPress's own answer (400) and runs none of our code. WP-CLI runs the same tests against the user given with `--user` (F6).

- [ ] Given a subscriber, an editor, and a logged-out request, then our screen and every `admin-post.php` action of ours answer 403 (logged-in users) or WordPress's 400 (logged out), and nothing changes.
- [ ] Given a multisite site administrator who is not a super admin, then the screen shows the snippets with the "Only a user who may post unfiltered HTML" line, "Turn off" works, and Add, Edit, Delete and Open in the editor are absent and their actions answer 403.
- [ ] Given `DISALLOW_UNFILTERED_HTML` true and a super admin, then no write is possible except "Turn off", the `on` snippets still print, and the header shows the constant's line.
- [ ] Given `perfhfc_capability` returning `read`, then a subscriber can view and turn off, and still cannot edit; a single-site editor still cannot edit unless it also has `manage_options`.

**F5 Change alerts.** Code: `Alerts`, `ChangeService`. Off until switched on (STANDARDS N13). While alerts are off and the offer has not been dismissed, the Snippets tab opens, for a user who can edit, with a box: "Email me when a snippet changes, so I know if someone else adds a script." with an unticked box, the address (the site's admin email, editable), "Save" and "No thanks". After that, the same switch is in the "Alerts" section at the foot of the Snippets tab (shown to users who can view; changeable by users who can edit). Switching on, off and changing the address post `perfhfc_alerts` through `commit()`, which writes `perfhfc_settings` and one `alerts_*` entry; an address that `is_email()` refuses is refused with "Enter a valid email address." and nothing is stored. "No thanks" only sets `offer_dismissed`: it is not a change and writes no entry. Changing the address while alerts are off writes an `alerts_to` entry and sends nothing.

*Which changes send an email,* when alerts are on (each after its transaction commits, through `wp_mail()`): every change in F3's table sends exactly one email. Switching alerts on sends it to the new address as a confirmation ("Change alerts are on for <site>; switched on by <login>"); switching off, or changing the address while alerts are on, sends it to the old address ("Change alerts were turned off by <login>" or "…moved to <new address> by <login>").

*Content:* subject "[<site name>] Header and footer code: <action label> "<title>""; body: who, when (site time zone), the action, the snippet's title, spot and status, the hosts its code names (worked out from the code, F1), and a link to the History tab. The code itself is never in the email. When `wp_mail()` returns false, the failure goes to the event log and the status header (F6); the change stands and nothing is retried. The event log and `perfhfc_state` record that an alert was sent or failed, never its address or a title.

- [ ] Given a fresh install, then no email is sent by any change, the offer box is on the Snippets tab for an administrator and not for a multisite site administrator, and the history holds no entry until a setting or snippet is changed.
- [ ] Given alerts on to `owner@example.test`, when a snippet is edited, then exactly one email is captured, to that address, with the action, title and hosts and without the code.
- [ ] Given alerts switched on, then one confirmation goes to the new address; when switched off, one email to the old address says who, and later changes send none.
- [ ] Given alerts on to `owner@example.test`, when the address is changed to `new@example.test`, then one email goes to `owner@example.test` naming the new address, and the next edit sends one email to `new@example.test` only.
- [ ] Given the address `not-an-email`, then the save is refused with "Enter a valid email address." and no entry is written.
- [ ] Given "No thanks", then no history entry exists and the offer box is gone.
- [ ] Given the lab's mailer failing, then the change is saved and the header shows the alert line.

**F6 Screen, status, WP-CLI, diagnostics.** Code: `Admin\Screen` (CORE C3), `Admin\Actions`, `Status`, `Cli`. Settings → Header & Footer Code, one screen with two tabs, Snippets and History, rendered by the server. The list: title, spot, pages (in words: "Everywhere", "Home page", "Only 3 pages", "All but 2 pages", "Posts and products"), visitors, order, status, the hosts named in the code, last changed (time and who, from the snippet's newest history entry; "—" when it has none); filters All, On, Off. Every write is a form posted to `admin-post.php` (table in §9) that redirects back with its message. The plugin registers no REST route and no `admin-ajax.php` action.

*Status header* (`Status`), the first matching line, under the heading and above the tabs on both tabs (not in the editor or the delete confirmation); on the Snippets tab it carries the empty state, so the list prints none of its own:

| Colour | Condition | Text | Cleared when |
| --- | --- | --- | --- |
| red | a table is missing or could not be created | "The plugin's tables could not be created: <database error>" | creation succeeds (tried on each visit) |
| amber | `DISALLOW_UNFILTERED_HTML` is true | "Unfiltered HTML is turned off on this site (`DISALLOW_UNFILTERED_HTML`), so snippets can't be added or changed. The <n> snippets that are on keep printing; you can turn them off here." | the constant is removed |
| amber | the current user can view but not edit | "Only a user who may post unfiltered HTML can add or change snippets. On a multisite network, that is a super admin. You can view snippets and turn them off." | — |
| amber | an `on` `body_open` snippet exists and the current theme is recorded as not firing `wp_body_open` | "Your theme doesn't support "Right after `<body>` opens", so <n> snippets there aren't printed. Move them to the head or the footer." | the theme changes, or a page records that it fires |
| amber | the last alert email failed | "The last change alert could not be sent: the site's email isn't working." | an alert is sent, or alerts are turned off |
| amber | the cap is reached | "<cap> snippets is the limit." and the fix | fewer than the cap |
| green | at least one snippet exists | "<n> on, <m> off." | — |
| grey | otherwise | the F1 empty state | — |

Every amber and red line has a "Learn more" link to the matching guide on performantweb.com.

*Foot of the Snippets tab:* the Alerts section (F5); "Keep snippets and history when the plugin is deleted" (off), with "When this is off, deleting the plugin deletes every snippet and its history."; Copy diagnostics (CORE C8), also in Site Health → Info: plugin and WordPress versions, multisite or not, counts by status and spot, counts by page rule, how many different hosts the `on` snippets name (a count, not the names: STANDARDS §9.3), whether `DISALLOW_UNFILTERED_HTML` is set, whether the theme fires `wp_body_open`, the last clean-up's time and rows deleted, alerts on or off (not the address), history entries, and the last 20 event-log lines. No code, no titles, no user names, no email addresses.

*WP-CLI* (`Cli`). Read commands need no user; `off` needs WP-CLI's `--user` naming a user who can view, and is recorded with that user and source `cli`:
- `wp performant-hfc list [--status=on|off] [--format=table|json|csv]`: columns `id`, `title`, `spot`, `rule`, `audience`, `priority`, `status`, `hosts`, `changed` (UTC), `by`.
- `wp performant-hfc show <id>`: the code exactly as stored, nothing else.
- `wp performant-hfc off <id>...`: turns snippets off, as "Turn off" does. It processes every id given, printing one line each ("Snippet 7 turned off." or "Snippet 7 is already off.").
- `wp performant-hfc history [--snippet=<id>] [--limit=<n>] [--format=table|json|csv]`: `--limit` 1 to 1,000, default 20; columns `id`, `time` (UTC), `by`, `source`, `action`, `snippet`, `title`, `fields`.
- There is no WP-CLI command that adds, edits or turns on a snippet (§7).
- Exit codes: 0 when the command finished (an already-off snippet included); 1 when it stopped on an error (a table missing, a failed commit), or when `off` has no `--user` ("Run with --user=<a user who can manage snippets>") or that user cannot view; 2 for a value we check and refuse (an id that doesn't exist, `--limit` out of range, an unknown `--status` or `--format`). When `off` has several outcomes, 1 wins over 2. WP-CLI's own argument errors exit 1 before our code runs.

- [ ] Given each line of the status-header table, then that colour and text show, and the higher line wins when two apply.
- [ ] Given `wp performant-hfc off 7` without `--user`, then it exits 1 with the `--user` message and nothing changes; with `--user=admin`, snippet 7 is off and the `off` entry's user is `admin` and its source `cli`.
- [ ] Given `wp performant-hfc off 7 99999` where 99999 doesn't exist, then snippet 7 is off, a line names 99999, and it exits 2.
- [ ] Given `wp performant-hfc history --limit=0`, then it exits 2 with the allowed range.
- [ ] Given Copy diagnostics, then the text contains no snippet code, title, user login or email address (checked against the fixture's values).
- [ ] Given keyboard-only use and axe-core on both tabs and the editor, then there are no serious or critical violations.

## 9. Design

- **Components** (17, one job each; CORE excluded): `Lifecycle` (activation, the tables, migrations, deactivation, uninstall), `Snippets` (read and write the snippets table; the cap), `CodeCheck` (save rules, warnings, hosts), `Permissions` (F4's tests), `ChangeService` (the one path for every change: permission, transaction, the locked-row revision test, history, alert), `History` (history table reads, the "Open in the editor" values, retention), `Context` (is this a front-end page), `Rules` (page and visitor rules against the current request), `Printer` (loads and prints snippets at their spots), `ThemeSupport` (records whether the theme fires `wp_body_open`), `Alerts` (the emails), `Jobs` (CORE C5 definition of the daily `CleanupJob`), `Admin\Screen` (tabs, list, editor, history views; its views live in `Admin\ListView`, `Admin\Editor`, `Admin\HistoryView` and `Admin\SettingsView` (the alert offer and the foot sections), part of the same component, to keep files under 300 lines), `Admin\Actions` (the `admin-post.php` handlers; the alert and Keep data handlers are `Admin\SettingsActions`, part of the same component, to keep files under 300 lines), `Status` (status header, Site Health info, diagnostics content; the diagnostics lines live in `Diagnostics`, part of the same component, to keep files under 300 lines), `Cli`, `Privacy` (exporter, eraser, privacy-policy text).
- **CORE:** C1, C2 (with REST exposure off: `perfhfc_settings` is written only by `ChangeService`, never through `/wp/v2/settings`), C3, C5, C6, C8, C12, C13. Not C4 (no REST routes) and not C7 (no outside calls). How CORE reaches this repo is settled when the repo is created. The only third-party code used is WordPress's own (its code editor and `wp_text_diff()`).
- **Data.**

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| Snippets | table `{prefix}perfhfc_snippets`, cap 100 (`perfhfc_max_snippets`, clamped to 1–500) | empty | yes unless "Keep data" |
| History | table `{prefix}perfhfc_history`, 365 days and 1,000 entries (filters and their ranges in F3) | empty | yes unless "Keep data" |
| Front-end switch: `on` (count of `on` snippets, recounted on activation and by every change), `body_open` (`{ "theme": "<stylesheet>", "fires": true|false }`) | option `perfhfc_front` (autoload on; under 200 bytes) | `on` 0 | yes |
| Settings: `alerts` (bool), `alerts_to` (an email address), `offer_dismissed` (bool), `keep_data` (bool) | option `perfhfc_settings` (autoload off) | off, the admin email, false, false | yes unless "Keep data" |
| Run state: last clean-up (time UTC, rows deleted), last alert error (time and a short reason; never an address or a title) | option `perfhfc_state` (autoload off) | empty | yes unless "Keep data" |
| Schema version | option `perfhfc_db_version` (autoload on; CORE C12) | set on activation | yes |
| Daily clean-up | cron event `perfhfc_cleanup` (CORE C5) | scheduled on activation | yes, and on deactivation |
| Job runner state (CORE C5): `perfhfc_jobs`, `perfhfc_joblock_<job>` | options, autoload off | — | yes, always |
| Event log (clean-up summaries, alert sends and failures) | CORE C6, 30 days, cap 1,000 | empty | yes, always |
| Printed snippets cache | object cache group `perfhfc`, key `on`, deleted by every change | — | flushed |

Table `{prefix}perfhfc_snippets` (`ENGINE=InnoDB`): `id` BIGINT UNSIGNED primary key auto-increment; `title` VARCHAR(100); `code` MEDIUMTEXT; `spot` VARCHAR(10) (`head`, `body_open`, `footer`); `rule` VARCHAR(12) (`everywhere`, `front_page`, `only_ids`, `except_ids`, `post_types`); `rule_values` TEXT (comma-separated IDs or post type names; empty for the first two rules); `audience` VARCHAR(10) (`everyone`, `logged_out`); `priority` SMALLINT UNSIGNED; `status` VARCHAR(3) (`on`, `off`); `revision` INT UNSIGNED. Who changed a snippet and when are read from its history, not kept on the row. Index `status_spot (status, spot, priority, id)` for the printer and the list filters.

Table `{prefix}perfhfc_history` (`ENGINE=InnoDB`): `id` BIGINT UNSIGNED primary key auto-increment; `snippet_id` BIGINT UNSIGNED (0 for settings); `action` VARCHAR(12); `user_id` BIGINT UNSIGNED; `user_login` VARCHAR(60); `source` VARCHAR(6) (`screen`, `cli`); `fields` VARCHAR(255); `before` MEDIUMTEXT null (JSON); `after` MEDIUMTEXT null (JSON); `created_at` DATETIME (UTC). Indexes: `snippet (snippet_id, id)` for the History filter and the list's "last changed"; `created (created_at)` for retention; `user (user_id)` for the privacy exporter and eraser.

- **Form actions**, posted to `admin-post.php`, each with its nonce. Screens are rendered by the server; there is no REST route.

| Action | Who | Does | Refuses with |
| --- | --- | --- | --- |
| `perfhfc_save` (with `revision`) | can edit | F1 add or edit, from the editor | 403; F1's messages; the "Someone else changed" and "was deleted since you opened it" messages |
| `perfhfc_on` | can edit | turn on | 403; "This snippet no longer exists." |
| `perfhfc_off` | can view | turn off | 403; "This snippet no longer exists." |
| `perfhfc_delete` | can edit | delete | 403; "This snippet no longer exists." |
| `perfhfc_open` (history id; a GET) | can edit | F3 "Open in the editor": shows the filled editor, stores nothing | 403; the two "This version can't be opened" messages |
| `perfhfc_alerts` (on, address) | can edit | F5 | 403; "Enter a valid email address." |
| `perfhfc_alerts` with `dismiss` | can edit | "No thanks": sets `offer_dismissed`, no entry | 403 |
| `perfhfc_keep_data` | can edit | the uninstall setting | 403 |

- **Hooks for developers** (public API, STANDARDS N7). Filters: `perfhfc_capability` (the *can view* capability only, F4); `perfhfc_max_snippets` (clamped 1–500); `perfhfc_history_days` (30–3,650); `perfhfc_history_max_rows` (100–10,000); `perfhfc_hook_priority( int $priority, string $spot )`; `perfhfc_print( bool $print, array $snippet )` (may only stop a snippet from printing: a `true` for a snippet that does not apply is ignored). Action: `perfhfc_changed( string $action, int $snippet_id, int $history_id )`, fired after the commit. No filter can change a snippet's code at print time.
- **Admin UI.** One submenu, Settings → Header & Footer Code (STANDARDS N2). No dashboard widget, no admin-bar item, no notice outside our screen. The code editor's assets load only on our screen.
- **Component → flows map.**

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Lifecycle.php` | §14, F6 (table line) | administrator, network administrator |
| `src/Snippets.php`, `src/CodeCheck.php` | F1, F3 | administrator |
| `src/Permissions.php` | F4, and every action | administrator, editor, subscriber (refused), multisite site administrator, super admin |
| `src/ChangeService.php`, `src/History.php` | F1, F3, F5 | administrator, multisite site administrator (turn off) |
| `src/Context.php`, `src/Rules.php`, `src/Printer.php` | F2 | logged-out visitor, administrator (front end) |
| `src/ThemeSupport.php` | F2, F6 (body-open line) | logged-out visitor |
| `src/Jobs/CleanupJob.php` | F3 (retention) | none (cron) |
| `src/Alerts.php` | F5 | administrator |
| `src/Admin/Screen.php`, `src/Admin/Actions.php`, `src/Status.php` | F1, F3, F4, F5, F6 | administrator, multisite site administrator, subscriber (refused) |
| `src/Admin/SettingsActions.php` | F5, F6 (the alert offer, Alerts, Keep data) | administrator, multisite site administrator (refused for the offer and Keep data, as F4), subscriber (refused) |
| `src/Cli.php` | F6 | shell user |
| `src/Privacy.php` | §13 | administrator |

## 10. Performance budget

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page when no snippet is `on` (active vs inactive) | +0 queries, 0 bytes, and no callback of ours runs after `plugins_loaded` (PR gate); time judged nightly | QUALITY.md §5; the perf mu-plugin also records which callbacks run, by file |
| Front-end page when at least one snippet is `on` (the product doing its job, DECISIONS row 109) | +1 query of ours (0 when a persistent object cache holds the printed set); bytes added = exactly the applying snippets' code plus one line break each; no write, except `ThemeSupport`'s single update when the theme's recorded `wp_body_open` support changes | a test on the fixture's pages using the perf mu-plugin's per-caller query count and an HTML diff, on a single site and on multisite |
| Admin screens other than ours | +0 queries, no asset of ours | org pain suite |
| Our screen, 100 snippets and 1,000 history entries | 10 queries of ours or fewer per tab; under 300 ms (nightly) | large product fixture |
| Saving a snippet | 15 queries of ours or fewer, transaction statements included (for a new snippet about 9: the cap count, the ID check, the settings read, `START`, the snippet `INSERT`, the history `INSERT`, `COMMIT`, the `on` recount, the `perfhfc_front` update; an edit adds the `SELECT … FOR UPDATE`); no HTTP request; one `wp_mail()` call when alerts are on | a test on the save request |
| The daily clean-up | 2 `DELETE` queries of ours, each `LIMIT 5000` | job runner test |
| Autoloaded options | `perfhfc_front` and `perfhfc_db_version` together under 300 bytes | autoload test (STANDARDS §4.3) |

## 11. Compatibility

- Versions: the `PRODUCTION_PROFILE.md` floors and matrix.
- Runs alongside the factory conflict set, plus LiteSpeed Cache with page caching and JavaScript deferral on (the printed code is in the cached page; a deferral setting that rewrites `<script>` tags acts on ours as on any), and the WP Consent API plugin active (nothing changes: §13).
- Themes: a block theme (its template calls `wp_body_open`), a classic theme that calls it, and the lab theme that doesn't (F2); Elementor and Oxygen pages print through the same three hooks (checked by hand at release for Oxygen, QUALITY.md §7).
- Multisite: supported, each site with its own snippets, history and settings; only super admins can edit (F4). Tables for a new site are created on `wp_initialize_site` and dropped on `wp_uninitialize_site`; for a site that existed before network activation, `Lifecycle` creates them, and schedules that site's `perfhfc_cleanup`, the first time our screen is opened or a command of ours runs there with no `perfhfc_db_version`. Until then, that site prints nothing (`perfhfc_front` is absent). Network-wide snippets: not in v1.
- Database: the two tables need InnoDB for the transaction (F1, *Commit*); when the database cannot create them as InnoDB, the table line of the status header shows the error and nothing is saved.
- Editors: not applicable; snippets are not placed in content.
- WooCommerce: nothing specific; shop, product, cart and checkout pages are front-end pages, and products are a viewable post type for the `post_types` rule.

## 12. Tests that prove it

**The header-footer lab.** A dev-only mu-plugin that: logs every `pre_http_request` and fails the run on any; captures mail through `pre_wp_mail` (and can make it fail); offers `tamper( $table, $id, $field, $value )` and `insert_raw( $table, $row )` that write either table directly with `$wpdb`, and `fail_next_insert( $table )`; and offers a persistent object cache drop-in for the cache variants. A lab classic theme `tests/fixtures/themes/no-body-open` that does not call `wp_body_open`. The product fixture `tests/fixtures/snippets` creates, through `ChangeService` as an administrator, six snippets: a GA tag (`head`, everywhere, on), a GTM `noscript` (`body_open`, everywhere, on), a verification `<meta>` (`head`, `front_page`, on), a chat widget (`footer`, `except_ids` About, on), a `<style>` block (`head`, `post_types` = `post`, on), and an `off` snippet; a seventh, `logged_out` (`footer`, everywhere, on). The large product fixture has 100 snippets and 1,000 history entries. Nothing in CI calls an outside host (QUALITY.md §4).

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| P1, F1, F3, F5 | PHPUnit `ChangeServiceTest`, `HistoryTest`, `AlertsTest`, `CodeCheckTest`; Playwright `editor.spec` | every change through the screen or WP-CLI is in the history with who and the values before and after, and, with alerts on, emailed; the hosts line names each fixture snippet's hosts; the trust line is above the code box in every editor |
| Security of our screens against stored code | Playwright `stored-code.spec` | with `</textarea><script>window.pwned=1</script>` and `"><img src=x onerror=…>` inserted directly into every field our screens read from the database: each snippet column (`code`, `title`, `rule_values`, unknown `spot`, `rule` and `audience` values), each history column (`user_login`, `fields`, `before`, `after`), `alerts_to`, `perfhfc_state`'s alert error, the recorded theme name, event-log lines, and a user's `user_login` and `display_name` in `wp_users`; opening the list, the editor, the History tab, "Show the code", "Open in the editor", the Alerts section, Copy diagnostics and Site Health → Info runs no script (`window.pwned` stays undefined) and shows the text escaped (STANDARDS §3.2) |
| P2, Must never 6 | Playwright `visibility.spec` | the plugin's row is on the Plugins screen; every fixture snippet is in the list under All |
| P3, Must never 1 | build scan `no-exec` (grep of the built zip for the names in Must never 1, and every `include`/`require` checked for an allowed path); PHPCS security sniffs; PHPUnit `CodeCheckTest`; Playwright `no-php.spec` | no name found; `<?php` and `<?=` refused in any case; the PHP row written by the lab prints its characters and never `PWNED-42`; no file appears under `wp-content/uploads` or the plugin's folder during the plugin's suites (a file-list snapshot before and after) |
| Must never 2, F2 | Playwright `print.spec` (HTML diff against inactive) | every F2 criterion; the only difference is the snippets' code and line breaks |
| Must never 3 | PHPUnit `ContextTest`; Playwright `print.spec` | no snippet's code in any response listed in Must never 3 |
| Must never 4 | the lab's request log; the org `no-outbound.spec` | zero requests made by the plugin in every suite |
| Must never 5, F4 | PHPUnit `PermissionsTest`, `CliTest`; Playwright `permissions.spec` | every F4 criterion, for single site, multisite, the constant and WP-CLI with and without `--user` |
| Must never 7, F3 | PHPUnit `ChangeServiceTest`, `HistoryTest` | every action in F3's table makes exactly one entry, in the same transaction, and the email F5 lists; a no-op save makes none; a failed history insert leaves the snippet unchanged |
| Must never 8 | large fixture, nightly; PHPUnit `LimitsTest` | the caps hold; the filters are clamped to their ranges; the clean-up stays inside §10 |
| F1 | PHPUnit `CodeCheckTest`, `SnippetsTest`; Playwright `editor.spec` | every F1 criterion |
| F5 | PHPUnit `AlertsTest` | every F5 criterion, using the captured mail |
| F6 | Playwright `screen.spec`, `a11y.spec`; PHPUnit `StatusTest`, `CliTest` | the status-header table; the CLI's output and exit codes; diagnostics contain no code, titles, logins or email addresses |
| §13 | PHPUnit `PrivacyTest` | the exporter returns a user's entries and matching addresses; the eraser blanks them and no snippet changes |
| §14 | upgrade and uninstall suites (CORE C12, C14) | the leftover scan is empty after uninstall; with "Keep data", both tables, `perfhfc_settings` and `perfhfc_state` remain, and after reinstalling, the kept `on` snippets print again |

Edge cases to test, each with its expected result: code with multibyte characters and an emoji (stored and printed byte for byte); code of exactly 32,768 bytes (saved); code that is only a `<!-- comment -->` (saved and printed); `</head>` inside a head snippet (printed as typed: the owner's code is not parsed); a title of 100 multibyte characters (saved whole); code with invalid UTF-8 posted to Save (refused with the "doesn't accept" message); `only_ids` pointing at a post later trashed (the snippet stays, prints nowhere for that ID; the list says "Only 0 pages"); a post type later unregistered (ignored at print time); the home page set to "latest posts" with a `front_page` snippet (printed on the home page); a static posts page in `only_ids` (printed on the posts page); a theme switch from one without `wp_body_open` to one with it (the header line clears after one page view); a user deleted after making changes (their entries keep the login recorded at the time); a snippet's code changed directly in the database (printed as changed after the next change clears the cache, with no history entry: the known limit in §13); the clean-up on Action Scheduler and on plain WP-Cron.

## 13. Privacy, security and outside connections

- **Requests made by the plugin:** none, ever (Must never 4). The readme's "External services" section says: "This plugin connects to no outside service. The code you add may load scripts from other companies in your visitors' browsers; the plugin's screen lists the hosts each snippet names."
- **Email:** change alerts, only when the owner switches them on, through the site's own `wp_mail()` to the address the owner sets (F5). The code is never in the email.
- **Consent.** The plugin does not decide consent and does not set cookies. It prints the owner's code on every page the snippet's rules match, whatever a visitor has accepted or refused in a consent banner. The tags owners add (analytics, ad pixels, chat widgets) may set cookies and send visitor data to the companies that made them; whether that needs consent, and how to ask for it, is the owner's decision and their consent tool's job. If a consent tool documents a way to write a tag so that it waits for consent, the owner pastes the tag that way and the plugin prints it exactly as written. v0.1 does not integrate with the WP Consent API: that API is a feature plugin, not part of WordPress (§16); its own page says it does not block services itself and that each plugin must check consent; and checking it on the server would give one cached page the consent of whichever visitor caused it to be cached, while checking it in the browser would put a script of ours on every page (Must never 2). The readme and the suggested privacy-policy text say all of this.
- **Personal data stored:** the history keeps the user ID and login of whoever made each change, and the alert addresses in `alerts_*` entries, for 365 days at most; the alert address is a setting. No visitor data is stored. `Privacy` registers an exporter (by the user's email: their history entries, with time, action and snippet title, and every history entry and the setting that hold that address) and an eraser (in the history, replaces their `user_id` with 0 and `user_login` with "(erased)", and that address with "(erased)" in `alerts_*` entries' `before` and `after`; reports the live alert address, when it matches, as retained with the message "The change-alert address is a site setting: change it on Settings → Header & Footer Code."). User fields are not among a snippet's values, so erasing them changes no snippet. `Privacy` also registers privacy-policy text (CORE C13) saying what the history holds and that snippets may load third-party services the owner should list.
- **Security beyond STANDARDS §3:** code is changed only by users WordPress lets post unfiltered HTML (F4). Every editor asks for code from a trusted source, and the list names the hosts each snippet's code loads from (F1). Every change made through the plugin is in the history, in the same transaction as the change (F1, *Commit*). No code path evaluates, includes or writes saved code to a file. No REST route and no `admin-ajax.php` action exist.
- **The readme's FAQ, "Is the code I add safe?",** says: "Only add code from a source you trust. It runs in every visitor's browser on the pages you choose." It then lists the known limits below.
- **Known limits, said in the readme.**
  - Someone with access to the site's database or files can change, add or turn on snippets without the plugin noticing: no history entry and no alert. They can also change or delete the history, and switch alerts off or point them elsewhere.
  - The history records only changes made through the plugin's screen or WP-CLI.
  - A person with database access can make themselves an administrator and then change snippets through the screen; the history and the alert show that only while they are left in place.
  - A script injected into any admin screen, ours or another plugin's, can save code as the administrator viewing it.
  - A page cache keeps serving a deleted or turned-off snippet until the cache is purged.
  - A person with an account that can edit can change snippets like the owner; the history and the alert make it visible, not impossible.
  - The hosts list may be incomplete: code can build an address while it runs.

## 14. Install, upgrade, deactivate, uninstall

- **Activate:** creates and verifies the two tables (InnoDB), sets `perfhfc_db_version`, adds `perfhfc_settings` with the defaults when it is absent, recounts `perfhfc_front['on']` from the snippets table (0 on a new install), schedules `perfhfc_cleanup`. Makes no request, shows no notice, adds no snippet. On a reinstall after "Keep data", the kept snippets keep their status, and the recount makes the `on` ones print again.
- **Upgrade:** versioned, idempotent migrations keyed on `perfhfc_db_version` (CORE C12); v0.1 is the first version.
- **Deactivate:** removes the cron event (on a network deactivation, on every site, 100 sites at a time) and changes nothing else. Snippets stop printing at once, because the plugin's code no longer runs; the readme says so ("Deactivating removes your tags from every page until you activate it again").
- **Uninstall:** deletes both tables, every option, the cron event and the event log. With "Keep data" ticked, both tables, `perfhfc_settings` and `perfhfc_state` stay; `perfhfc_front`, `perfhfc_db_version`, the cron event and the event log are deleted. The screen's "Keep data" line says what is deleted.
- **Multisite:** as §11; uninstall walks the sites 100 at a time.

## 15. Open questions

1. **Which core entry points fire `wp_head` outside the template loader?** Must never 3 names `wp-signup.php` and `wp-activate.php`; the customizer preview prints (it shows the front end). *The developer checks core's files on the 6.8 floor and the newest release for other callers of `wp_head()`, `wp_body_open()` and `wp_footer()`, adds each to `Context` and to `ContextTest`; milestone 1.*

   *Answer (core 6.8.3, the floor, and 7.2, `wp-includes`, `wp-admin` and the root files; the two lists are identical, so `Context` needed nothing new for the floor): besides `template-loader.php`, `wp-signup.php` and `wp-activate.php` (`get_header()`/`get_footer()`), `wp-includes/theme-compat/{header,footer}.php` and `template-canvas.php` (the normal theme paths), `theme-compat/embed.php` (embeds), `rest-api/endpoints/class-wp-rest-widget-types-controller.php` (REST), and `blocks/legacy-widget.php`, which prints `wp_head()` and `wp_footer()` on `init` for `/?legacy-widget-preview=…` (the widgets editor). `Context` refuses the last one too.*

## 16. Sources

- WPCode: https://wordpress.org/plugins/insert-headers-and-footers/ (name, version 2.4.3, 3,000,000+ installs, ratings by star, requirements, free and paid features as listed; the page's lists name "smart conditional logic" and page-specific snippets under both free and Pro; page copy of 2026-12-18, read 2026-12-19). Last-updated 2026-12-03 from factory `research/performant-header-footer-code.md` (2026-12-17).
- Header Footer Code Manager: https://wordpress.org/plugins/header-footer-code-manager/ (version 1.1.47, 600,000+ installs, ratings by star, requirements, free features, the changelog's `DISALLOW_UNFILTERED_HTML` entry; page copy of 2026-12-03, read 2026-12-19). Last-updated 2026-11-26 and 311 ratings from the factory research (2026-12-17).
- Simple Custom CSS and JS: https://wordpress.org/plugins/custom-css-js/ (version 3.56, 600,000+ installs, ratings by star, requirements, free features, the FAQ on files in `wp-content/uploads/custom-css-js`, the "Web Designer" role; page copy of 2026-12-17, read 2026-12-19). Last-updated 2026-12-05 from the factory research.
- Low-star review themes and the three linked reviews: factory `research/performant-header-footer-code.md` (79 reviews of the top five plugins, read 2026-12-17).
- `unfiltered_html` by role, and "In WordPress Multisite, only Super Admins have the `unfiltered_html` capability": https://wordpress.org/documentation/article/roles-and-capabilities/ (read 2026-12-19).
- `DISALLOW_UNFILTERED_HTML` gives `do_not_allow` to every user, super admins included, and on multisite only super admins pass: the `unfiltered_html` case of `map_meta_cap()`, https://developer.wordpress.org/reference/functions/map_meta_cap/ (read 2026-12-19).
- `wp_body_open`: "Triggered after the opening body tag", since 5.2.0: https://developer.wordpress.org/reference/hooks/wp_body_open/ (read 2026-12-19).
- WP Consent API: version 2.1.0, 300,000+ installs; categories functional, statistics-anonymous, statistics, preferences, marketing; `wp_has_consent()`; it "will not handle consent" itself and plugins must check it: https://wordpress.org/plugins/wp-consent-api/ (page copy of 2026-12-18, read 2026-12-19).
- WP Consent API is a feature plugin, not in WordPress core; a proposal to adopt it, dated 2024-12-04: https://make.wordpress.org/core/2024/12/04/lets-reconsider-adopting-the-wp-consent-api/ (read 2026-12-19).
