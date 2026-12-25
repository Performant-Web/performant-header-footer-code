# Roadmap

**Now: v0.1, then v0.2.** v0.1 is the free scope in SPEC §7 and every **v0.1** row of the parity table in SPEC §4. v0.2 is the **later** list of v0.1 written out (SPEC §7 "v0.2 scope", F7 to F11); its issues do not wait for the v0.1 release (Mike, 2026-12-25). The planner fills this repo's queue with `ready` issues from SPEC.md; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order:** Milestone 1: `Lifecycle` and the two tables, `Snippets`, `CodeCheck`, `Permissions`, `ChangeService` with the history writes, the screen's Snippets tab and editor, the printer (`Context`, `Rules`, `Printer`), and the lab (§12): F1, F2, F4. Milestone 2: the History tab, "Open in the editor" and the daily clean-up (F3), `ThemeSupport`, and the status header. Milestone 3: change alerts (F5). Milestone 4: WP-CLI, Copy diagnostics, the privacy exporter and eraser, the multisite suite (F6). Open question 1 touches milestone 1.

**v0.2 build order** (after the v0.1 milestones; each milestone stands alone): Milestone 5: addresses, newest posts, and terms and archives (F9, F8, F7: `Rules`, `CodeCheck` and the editor's Pages field). Milestone 6: the post-editor box (F10: `Admin\PostBox`). Milestone 7: export and import (F11: `Transfer`). v0.2 adds no table, option or migration.

**Next:** feedback from the first users, then the Pro candidates in SPEC §7 (in the Pro repo, once v0.1 ships).
