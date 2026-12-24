# Claude instructions for `format_mtubebs`

This file is auto-loaded as context whenever Claude works in this plugin's
directory tree. **Fleet-wide standards live in `~/dev/CLAUDE.md`** (coding
style, CI gates, lang-string rules, the `mdl` environment, git rules) — do not
repeat them here. This file keeps only what is true for this plugin, as rules
with a one-line reason each; keep it under ~250 lines, because every session
and every subagent pays for it on every cache write. Measurements, incidents
and the long version of a gotcha go to `docs/` (export-ignored) with a pointer
from the rule.

Plugin context: a Moodle **course format** plugin ("MooTube Basic") that shows a course one
section at a time, with a course info panel (image, intro video, contacts), a side menu (news,
grades, timeline, badges, completion, custom links), course search and optional activity
navigation in the footer. It owns no table: its state is course and section format options
(`course_format_options`), one user preference per course (the section visited last) and the
course image in core's `course/overviewfiles` area. It declares no capability and checks core's.
It depends on `mod_interactivevideo` (declared in `version.php`; the private repository
`uaiblaine/moodle-mod_interactivevideo`). Supports Moodle **5.3.1 and later only**
(`$plugin->requires = 2026100501`, `$plugin->supported = [503, 503]`), as the dependency does.
CI is the moodle-an-hochschulen reusable workflow (through `uaiblaine/moodle-workflows`), one job,
`ci-503`, in `.github/workflows/ci.yml`, with the `IV_READ_TOKEN` secret for the dependency —
**update it when `supported` changes**. Development happens on m503; this repo is mounted into
m503 and m503b at `course/format/mtubebs` (see `~/dev/moodle-dev/plugins.conf`).

This is a **fork** of `sokunthearithmakara/moodle-format_mtubebs` (remote `upstream`, branch
`main`), the free sibling of the vendor's paid `format_mtube` (our checkout
`~/dev/moodle-format_mtube-503`). Here `main` = `MOODLE_503_STABLE`. Sync with
`git merge upstream/main` in a worktree (`~/dev/wt-mtubebs-<topic>`), keeping our `version.php`
range and numbers, our `.github/workflows/ci.yml` and the fork's fixes; delete upstream's
`.github/workflows/gha.yml` again if a merge brings it back. Keep the diff upstream-friendly: fix
defects where they live, leave upstream's structure, names and comments alone unless a comment is
wrong or fails a gate. Releases are named `<upstream release>+uai.<N>`; `$plugin->version` is
date-based and above upstream's. The plugin is not on the CAMP registry (forks never are).

Many of the vendor's files are shared with `format_mtube` under another name (`mtubebs` for
`mtube`). **When a defect is fixed in one of the two, look for it in the other**: the audit of
2026-12-07 mapped every `format_mtube` fix onto this plugin (`docs/AUDIT-2026-12-07.md`).

## Agent orchestration budget (fleet rule, repeated here on purpose)

Section 6 of `~/dev/CLAUDE.md` (`moodle-dev/CLAUDE.fleet.md`) is the authority and says why.
This short copy reaches sessions that do not load that file: cloud sessions and checkouts
outside `~/dev`. Every subagent gets the model and effort of its role from its agent
definition, and none runs on the session model.

| Role | model | effort | agent |
|---|---|---|---|
| Mechanical sweeps, greps, renames, counts, log reading | `haiku` | `medium` | `fleet-sweeper` |
| Checklists against evidence (handoff counts, spec lines against a sweep log, lang lockstep) | `haiku` | `high` | `fleet-checker` |
| Readers, measurers, graders | `sonnet` | `medium` | `fleet-reader` |
| Refuters and verifiers of a blocking finding | `sonnet` | `high` | `fleet-verifier` |
| Well-scoped implementation (established cause, settled design, written recipe) | `sonnet` | `medium` | `fleet-fixer` |
| Non-trivial implementation (open design, several files, long tasks) | `opus` | `medium`, `high` for tier 3 | `fleet-implementer` |
| Consolidators, critics, estimators, ADR and documentation drafters | `opus` | `medium` | `fleet-synthesist` |

- Launch the `Agent` tool with `subagent_type: "fleet-*"`; the definition carries the role's
  model and effort (`mdl claude-setup` installs them). Where they are not installed, pass
  `model` and `effort`. Aliases only; never `fable`; raise an implementer to `high` for a tier-3
  change (SQL, upgrade steps, privacy, web services, authentication, capabilities, file serving),
  to `xhigh` only for a long-horizon task whose prompt says why; never `xhigh`/`max` on Sonnet or
  Haiku.
- No long command inside a subagent: `mdl ci --matrix`, `mdl mutate` and Behat run from the
  main session in a background Bash command; a subagent runs the fast gate its prompt names and
  reports the command with its counts.
- Workflows only on the user's opt-in, every `agent()` with `agentType: 'fleet-*'`, under 10
  agents. Advisor off by default.
- Check once, in proportion: the tests of what you changed once, the tier's gate once on the
  final head, no benchmark or re-run of a passing test unless asked. Checks a rule requires
  (refusal tests, mutation sweep) stay, and a tier-3 change or a bug that is hard to reproduce
  gets as much checking as it needs.
- Do what was asked; list other work worth doing at the end and leave it alone. The same defect
  at a sibling is part of the fix.
- Think independently: another agent's finding or objection is a claim to check against the
  source, not an order, and only the owner authorises a commit, a push or a merge.

## Commands

```sh
mdl ci moodle-format_mtubebs --branch MOODLE_503_STABLE   # one full leg
mdl ci moodle-format_mtubebs --matrix                     # tier-3 gate
mdl phpunit m503 format_mtubebs                           # targeted tests
mdl grunt m503 course/format/mtubebs                      # rebuild amd/build (commit with src)
mdl purge m503                                            # after PHP changes that affect output
```

In a Claude Code cloud session none of `mdl`, the stacks or `~/dev/CLAUDE.md` exist: use `mpci`
(`moodle-dev/cloud/README.md`). It cannot run Behat, PHP 8.4 or MariaDB, so the owner runs the
gate the change's tier asks before merging.

## Code layout

```
lib.php                     format_mtubebs class, format options, course image helpers
format.php                  course page: renders the format's own UI around core's content
classes/external/           five AJAX services (section/content/cm HTML, grade report, course image)
classes/courseformat/       stateactions (section moves keep the highlighted section)
classes/hook_callbacks.php  before_http_headers (settings page JS, redirect), footer activity nav
classes/local/              grade report, resume (last section), activity links
classes/output/             renderer and courseformat output overrides
amd/src/                    main.js boots the page; ui.js renders sections; features/* lazily
templates/                  Mustache for the page shell, menus, contacts, grade table
libraries/iconpicker/       vendored IconPicker 1.5.0 (thirdpartylibs.xml)
```

## Versions

`$plugin->version` is date-based (`YYYYMMDDXX`), above upstream's, while the fork ships one
branch. On a `version.php` conflict after an upstream merge keep the higher number and our
`requires` and `supported`.

## Releases

No release tag without the owner's word (fleet file, "Plugins directory readiness"); the plugin is
a fork, so neither CAMP nor the Marketplace publishes it under our name.

## Architecture gotchas

- **The format options form decides from the context it checked, never from posted ids.**
  `classes/form/formatoptions_form.php` is reached through core's `core_form_dynamic_form`, which
  hands every posted key to the form: the course comes from the checked course context, and the
  site-wide default (`origin=settingspage`) needs `moodle/site:config`. Upstream wrote to the posted
  `id` and `origin` (audit B1).
- **No triple stash inside an HTML attribute.** `format_string()` and `fullname()` leave `"` and
  `'` alone, so a name in `{{{...}}}` inside an attribute injects markup (audit B3). Pass a
  plain-text field and double-stash it; URLs from options go through `clean_param(PARAM_URL)` after
  the `{{userid}}`/`{{courseid}}` substitution. A scanning test holds the template rule.
- **The course search lists what core's course page lists**: the section's `uservisible` first
  (`cm_info` answers true on the course page for an activity with a shown restriction whatever its
  section says), then `is_visible_on_course_page()`, and links (tags, competencies, outcomes) only
  on rows the viewer can open (audit B2, external audit SEC-04).
- **Tooltips and popovers through Bootstrap's class, never the jQuery plugin**: on 5.3 Bootstrap is
  an ES module and `$.fn.tooltip` is undefined on about half the loads (same fix as
  `format_mtube` `d6558ad`).
- **`format_mtubebs_get_section_html` writes the resume preference**: never declare it
  `readonlysession`, or the session copy goes stale.
- **Learners get only the options their scripts read.** `#formatoptions` and
  `get_config_for_external()` (which core's course service hands to every participant) carry
  `format_mtubebs_viewer_option_keys()` for readers without `moodle/course:update`: a new key a
  learner's script reads goes into that list (external audit SEC-02).
- **Every value from outside is escaped before a toast.** `core/toast` prints HTML and `getString()`
  fills `{$a}` as given: use `amd/src/escape.js`; `tests/output/client_sinks_test.php` scans for it.
- **`format_mtubebs_is_section_listed()` decides which sections the page and its service show**: core's
  `is_section_visible()` passes a subsection shown inside a hidden section.
- **`get_format_options()` returns the two editable labels as stored**, because the settings dialogue saves
  what it shows; whatever prints them goes through `format_mtubebs_format_labels()`.
- **In `ui.js` only the latest `renderSectionContent()` call draws**: anything added after an `await` there
  asks `outdated()` first. After a manual completion the menu comes from `refreshSectionList()` (the section
  service with `listonly`), which logs no view and leaves the focus where it is.
- `format.php` calls `mod_interactivevideo` functions: require its `lib.php`, nothing else loads it
  on a course without an interactive video.

### Known gaps

The audit's open items (`docs/AUDIT-2026-12-07.md`, sections 6 and 7): duplicate ids in the page shell
(accepted in `.mustachelintbaseline`), dark-mode contrast never measured, no Behat smoke test, the
restored contacts keep the source site's user ids, and contacts written through core's course form
or a restore skip the save filter (the display filter still holds). The external audit of the same day
is `docs/EXTERNAL-AUDIT-2026-12-07.md`.

## When in doubt

Follow the patterns in existing files. The codebase is internally
consistent — if a new file feels like it matches no existing shape,
re-examine the approach.
