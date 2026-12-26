# Roadmap

**Now, v0.1** (the free scope in SPEC §7, and every **v0.1** row of the parity table in SPEC §4). The planner fills this repo's queue with `ready` issues from SPEC.md; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order:** Milestone 1: `Lifecycle`, the events table, `EnvironmentGuard`, `DrillState`, `Scope`, `DrillRegistry`, the drill lab (§12), `CronDrill` with open question 2 answered: F1 and F8 without the screen, F4. Milestone 2: `HttpDrill`, `MailDrill`, `QueryDrill`: F2, F3, F5. Milestone 3: `Recorder`, `Baseline`, `ReportBuilder`: F6. Milestone 4: `Actions`, `Screen`, the status header: the rest of F1 and F8. Milestone 5: `Cli`, Copy diagnostics, Site Health, the exporter and eraser, the multisite suite: F7. The guard, the end time and the always-open lane come before any drill, because every drill relies on them. Open question 1 is for a later version; 3 touches milestone 3; 4 touches milestone 4.

**Next:** feedback from the first users, then the **later** rows of the parity table, then the Pro candidates in SPEC §7 (in the Pro repo, once v0.1 ships).

**Then, v0.2** (SPEC §7 "v0.2", F9 to F11). v0.2 issues do not wait for a v0.1 release. **Build order:** Milestone 6: open question 5 answered, `CacheDrill` with `NullCache`: F9. Milestone 7: the cache drill in `StartForm`, REST and `Cli`, with the "not covered" wording: F11 for `cache`. Milestone 8: open question 1 answered on the dev image and two more environments, then `MemoryDrill`: F10 and F11 for `memory`. If question 1 shows hosts differ, F10 stays out and the SPEC says why. Both drills reuse the guard, the end time, the scope and the always-open lane from milestone 1; nothing new is stored.
