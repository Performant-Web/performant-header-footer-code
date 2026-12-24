# Release read: v0.1 against SPEC

Done on 2026-12-24, at commit `27d904c` plus the one fix listed under "Found". Issue #66.

## What was read

Read in full, against SPEC §6 (Must never), §8 F1, F2 and F4, §13 and §14:

- `src/Printer.php`, `src/Context.php`, `src/Permissions.php`, `uninstall.php`
- `src/Admin/Actions.php`, `src/Admin/SettingsActions.php` (every `admin_post_` handler)
- `src/Cli.php` (registration and command list; the permission check at its entry)

Searched across all of `src/`, the main file and `uninstall.php` (grep, then the lines read):

- every `include`/`require`, and any name from Must never 1 (`eval`, `assert`, `create_function`, `file_put_contents`, `fopen`, `fwrite`, `WP_Filesystem`, `move_uploaded_file`);
- every HTTP function (`wp_remote_*`, `curl`);
- every `$wpdb` call in `History`, `Snippets`, `Lifecycle` and `ChangeService`.

**Not read line by line:** `Alerts`, `Diagnostics`, `Privacy`, `Rules`, `CodeCheck`, `ThemeSupport`, `Status`, `Jobs`, and the view files (`Screen`, `Editor`, `ListView`, `HistoryView`, `SettingsView`). For these, the evidence is the tests named below, not a read.

### Security look

| Entry point | Capability | Nonce | Input | Output | SQL |
| --- | --- | --- | --- | --- | --- |
| `admin_post_perfhfc_save`, `_on`, `_off`, `_delete` | `Permissions::can_edit()`; `off` needs only `can_view()` | `check_admin_referer( 'perfhfc_<action>_<id>' )` first | `absint` id; `CodeCheck::check()` on the fields | redirects only; messages escaped in `Screen` | via `ChangeService`, prepared |
| `admin_post_perfhfc_open` | `can_edit()` | `perfhfc_open_<entry>` | `absint` | redirect | prepared (`History`) |
| `admin_post_perfhfc_alerts`, `_keep_data` | `can_edit()` through `Actions::guard()` | `perfhfc_alerts_0`, `perfhfc_keep_data_0` | `sanitize_email`, `is_email`; boolean | escaped | `ChangeService::commit_setting()` |
| WP-CLI `performant-hfc` | `can_view()` for read commands; `off` needs `--user` | not applicable | ids as integers | not applicable | prepared |
| REST, `admin-ajax.php`, `nopriv` hooks | none exist (grep) | | | | |

Every `$wpdb` call that takes a value goes through `prepare()` or a write method's formats. The table name comes from `$wpdb->prefix`. Multisite: `can_edit()` requires `unfiltered_html`, which only a super admin has there. This is covered by `PermissionsTest::test_multisite_site_admin_can_view_but_not_edit_and_super_admin_can_edit`, which ran in the multisite suite; I did not run multisite by hand.

## Must never

| # | Line | What proves it |
| --- | --- | --- |
| 1 | Run PHP, or anything stored | `NoExecTest::test_the_plugin_has_no_exec_or_write` and `test_the_scanner_catches_what_it_should`; my grep found no forbidden name, and the only `require` lines build their path from `__DIR__` or `ABSPATH`; `PrinterTest::test_code_is_echoed_exactly_as_stored_never_run`; `CodeCheckTest::test_php_is_refused_in_any_case`; `tests/e2e/no-php.spec.ts` (page test). By hand: `<?PHP phpinfo(); ?>` was refused with the PHP message and the code stayed in the field. |
| 2 | Print anything of ours on the front end | `tests/e2e/print.spec.ts` ("exactly the snippets that apply, each followed by a line break", and "five pages are byte-for-byte the inactive pages"); `PrinterTest` print order and line break. By hand: a logged-out fetch of `/` contained no `perfhfc` or `performant` text. |
| 3 | Print in the wrong place | `ContextTest` (front page true; admin, ajax, cron, login/signup/activate, legacy-widget preview, trackback, sitemap false); `print.spec.ts` "never in the wrong place". By hand, logged out: `/feed/`, `/robots.txt`, `/wp-json/`, `/wp-login.php`, `/wp-sitemap.xml` did not contain the snippet. |
| 4 | Contact anything | grep: no HTTP call in the plugin; `tests/e2e/org/no-outbound.spec.ts`; the lab's request log. By hand: the only failed request on our screens was core's Gravatar, not ours; our screens load no asset of ours. |
| 5 | A user without `unfiltered_html` changes code | `PermissionsTest` (editor, subscriber, logged out, `DISALLOW_UNFILTERED_HTML`, multisite); `ChangeServiceTest::test_permissions`; `CliTest::test_no_command_writes_code` and `test_off_on_an_off_snippet_and_permissions`; `tests/e2e/org/security.spec.ts` (anonymous, subscriber, bad nonce). By hand: `wp performant-hfc off 1` without `--user` refused. |
| 6 | Hide | `tests/e2e/visibility.spec.ts` (plugin row; every snippet, the off one too, under All). |
| 7 | Change without one history entry | `ChangeServiceTest::test_added_stores_snippet_entry_count_and_fires_hook`, `test_edit_logs_changed_field_and_unchanged_writes_nothing`, `test_on_off_deleted_and_gone`, `test_failed_history_insert_rolls_everything_back`, `test_each_setting_action_writes_one_entry`; `AlertsTest` (one email per change). By hand: add, turn off and delete made history entries (the History tab showed the add). |
| 8 | Unbounded work | `SnippetsTest::test_max_is_100_by_default_and_the_filter_is_clamped`, `test_code_over_32_kb_is_shown_as_its_size_and_truncated`; `CleanupJobTest` (cap, age, batches of 5000, two deletes, filters clamped); `CodeCheckTest::test_size_limits`. By hand, 33 KB of code was refused ("This code is 33 KB. The limit is 32 KB."). |

## Parity table, v0.1 rows

| Row | What proves it |
| --- | --- |
| Unlimited snippets: up to 100, by filter | `SnippetsTest::test_max_is_100_by_default_and_the_filter_is_clamped`, `test_at_cap_is_true_at_the_limit`; `ScreenTest::test_add_view_at_cap_shows_message_and_no_form` |
| Head and footer placement, plus after `<body>` | `PrinterTest`; `print.spec.ts`. By hand: head and footer and body-open snippets all printed on the home page or the post they matched. |
| Site-wide, or chosen posts and pages | `RulesTest` (everywhere, front page, `only_ids`, `except_ids`, static posts page, trashed id). By hand: an `only_ids` snippet for post 1 printed on `/?p=1` and not on `/`. |
| Custom post types | `RulesTest::test_post_types_matches_a_single_post_and_not_a_page`, `test_post_types_ignores_a_type_that_is_no_longer_registered` |
| Logged-out visitors | `RulesTest::test_logged_out_matches_only_visitors_who_are_not_logged_in`; `print.spec.ts` (logged out and administrator) |
| Label each snippet: a title | `ScreenTest::test_list_columns_in_words`; `editor.spec.ts` |
| Who changed what, and when: history, open any version | `HistoryTabTest`, `OpenInEditorTest`, `tests/e2e/history.spec.ts` |
| Honours `DISALLOW_UNFILTERED_HTML` | `PermissionsTest::test_disallowed_unfiltered_html_blocks_editing_but_not_viewing`; `StatusTest` (constant line) |
| Editor with syntax highlighting: WordPress's code editor | By hand: the editor showed highlighting and the trust line above the code box. `editor.spec.ts` (trust line, JavaScript off). |
| HTML covers `<script>` and `<style>`; no PHP | See Must never 1 |
| Snippet priority: an order number | `PrinterTest::test_prints_in_order_of_priority_then_id_each_followed_by_a_line_break`; `SnippetsTest::test_list_orders_by_spot_then_priority_then_id` |
| *Paid in WPCode:* code revisions, free in ours | See the history row above |
| Plus the scope table: save checks, hosts, email alert, WP-CLI, diagnostics and Site Health, privacy exporter and eraser | `CodeCheckTest`; `AlertsTest`, `AlertsScreenTest`; `CliTest`; `DiagnosticsTest`; `PrivacyTest` |

Rows marked "later" or "not doing" in the parity table are not in v0.1 and have no test; they were not checked.

## SPEC §12 tests that are not in the repo

SPEC §12 names these, and no file with that name exists:

- `tests/e2e/stored-code.spec.ts`
- `tests/e2e/permissions.spec.ts`
- `tests/e2e/screen.spec.ts`
- `tests/e2e/a11y.spec.ts`
- `tests/phpunit/LimitsTest.php`
- `tests/phpunit/HistoryTest.php` covers only two methods of the history behaviour SPEC §12 assigns to it.

The behaviour they cover is partly proved by other tests (above): the caps by `SnippetsTest` and `CleanupJobTest`, escaping by `ScreenTest::test_stored_values_are_escaped`, permissions by `PermissionsTest` and `security.spec.ts`. The browser test that puts a `</textarea><script>` string into every stored field, and the accessibility check, have no test at all. Not opened as an issue: I did not check the roadmap for whether they are planned.

## Used by hand

Chrome on the dev site (WordPress 7.2, PHP 8.3, theme "Ipsum"), logged in as `admin`. Screenshots were taken at each step and looked at.

| Flow | 1280 px | 390 px |
| --- | --- | --- |
| Activate | Active from the start of the run. | not repeated |
| Add a snippet (a GA tag, head, everywhere) | Form fits; trust line above the code box; code highlighted; "Snippet saved." with "Hosts named in the code (may be incomplete): www.googletagmanager.com". The Page IDs box and the Post types boxes show at all times, whichever Pages option is picked. | Editor fits (page width 390 px). Screenshot taken, not viewed closely. |
| Snippets list | Fits. The first-time alert offer and the Alerts section below the table show the same checkbox and address twice on one screen. | **Does not fit:** the page is 717 px wide in a 390 px window, and "<head>" breaks across two lines. Issue #67. |
| Refusals: PHP, 33 KB | Messages as SPEC; the code stayed in the field. | not repeated |
| Unclosed `<script>` | Saved with "opens 2 `<script>` tags and closes 1" on the list. | not repeated |
| `only_ids` `1, 99999, abc` | Saved; showed "Ignored: 99999,abc" (SPEC says "99999, abc"). Fixed in this PR. List says "Only 1 pages". | not repeated |
| Front end | `/` printed the head and footer snippets; `/?p=1` also printed the body-open one; nothing on the feed, robots, REST, login or sitemap. | not repeated |
| Turn off | One click; list said "off". | not repeated |
| Delete | Confirmation line as SPEC. | Confirmation fits; Delete and Cancel visible. |
| History tab | One "Added" line with who, fields and the Show the code / Open in the editor links. | **Does not fit:** 664 px wide. Issue #67. |
| WP-CLI | `wp performant-hfc list` ran (empty after the uninstall below); `off 1` without `--user` refused with the warning and exit 1. | not applicable |
| Deactivate | The snippet stopped printing at once. | not repeated |
| Uninstall (`wp plugin uninstall --skip-delete`) | No `perfhfc` tables, no `perfhfc*` options left. | not applicable |

Nothing was slow, and nothing moved while the screens loaded. I did not time anything with a tool.

## Found

- **Fixed here:** the "Ignored" message printed `99999,abc`; SPEC F1 says `99999, abc`. Failing test first: `ScreenTest::test_ignored_ids_are_listed_with_a_space_after_each_comma`.
- **Issue #67:** the Snippets and History tables are wider than a 390 px screen.
- **Not changed, for the team to judge:** "Only 1 pages" (SPEC wording has "Only 0 pages", so the plural form for one is a copy decision); the alert offer shown twice at the top of the list and in the Alerts section; the Page IDs and Post types fields visible whichever Pages option is picked.
- Open before this read: #58 (nightly `bin/check --full` failing on `main` in `editor.spec.ts` and three other specs). I did not look into it.

## Not checked

- Multisite by hand (only the multisite PHPUnit suite).
- The 100-snippet, 1,000-entry large fixture and its timings.
- The change-alert email, by hand (tests capture mail; I did not switch alerts on).
- Open in the editor, the conflict message with two users, Copy diagnostics' button and Site Health → Info, the privacy exporter and eraser, by hand.
- A page cache, LiteSpeed, WP Consent API, Elementor, Oxygen, and WooCommerce (SPEC §11).
- Screens at 390 px other than the list, History, add and delete.
- Users other than `admin` (an editor, a subscriber) in the browser.
