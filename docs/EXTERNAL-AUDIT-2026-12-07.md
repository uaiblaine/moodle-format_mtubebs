# External audit of format_mtubebs, 2026-12-07

An external security audit of the fork at `d29190c` (version 2026120701, after the onboarding audit
of the same day, `docs/AUDIT-2026-12-07.md`), findings `SEC-01` to `SEC-10`. Every claim was
checked against the tree and against core 5.3.2 by five verifiers before anything was fixed; the
fixes were written refusal test first, each refusal beside its control in the same test method,
with a learner or a non-editing teacher as the actor, never the administrator.

## 1. Verdicts

| Id | Claim | Verdict | Fix |
|---|---|---|---|
| SEC-01 | `?modal=` reaches a toast as HTML | Confirmed, high. `modal_launcher.js` filled `modallaunchunknown`'s `{$a}` with the raw address parameter; `getString()` interpolates as given and `core/toast` prints its message with a triple stash. `error_toast.js` also showed server and transport messages as given | `parseLaunchParams()` reads `modal` only when it matches `/^[a-z0-9_-]{1,32}$/i`; the shared `amd/src/escape.js` escapes the placeholder and every error message |
| SEC-02 | Raw format options exposed | Confirmed, low. `#formatoptions` carried every option to every reader (`formatoptionstext`, contacts before filtering, links, an expired announcement's title and link), and `get_config_for_external()` returned them raw through `core_course_get_courses_by_field` to every participant | Readers without `moodle/course:update` and the published callback get `format_mtubebs_viewer_option_keys()` only; an expired announcement loses its description, title and link |
| SEC-03 | `set_course_image` | Partly confirmed, medium. Guards were sound; the payload was decoded before its size was checked, never scanned, the whole overview area was deleted before the new file was written, no event was raised, the URL was HTML-escaped in JSON | Encoded-length bound, decoded bound, `courseoverviewfileslimit`, `scan_file()` on a temporary copy, write before delete (old images only), `course_updated`, `out(false)`, refusal of another format |
| SEC-04 | Course search lists what it should not | Partly confirmed, low to medium. An activity with its own shown restriction inside a section restricted for the learner was listed (`cm_info` answers true on the course page whatever the section says); outcomes of hidden grade items were named; rows the learner cannot open carried their address | Section `uservisible` asked first; outcomes follow `gi.hidden` unless `moodle/grade:viewhidden`; no address on a row the learner cannot open |
| SEC-05 | Course video URL | Refuted as XSS (the players build their iframes from extracted ids); kept as hardening | The form accepts only an http(s) address the player recognises; `format.php` cleans it before the lookup |
| SEC-06 | Printing through `document.write` | Refuted: the printed content is the plugin's own rendered markup | None |
| SEC-07 | Grade table ignores the report's settings | Confirmed, low. "Show grade", "Show weighting", "Show feedback" and "Show percentage" of the user report were not read | Read as the user report reads them; each column, its header and what is computed from a hidden grade are dropped |
| SEC-08 | Metadata leaks | Two of three confirmed, low. `#subsections` listed subsections of hidden parents and those being deleted; a section's "empty" flag counted activities hidden from the learner. The stealth-activity probe through `get_section_html` was refuted (both answers read alike) | Subsections filtered like the section list; the flag counts `is_visible_on_course_page()` only |
| SEC-09 | Front-end hardening | Partly: ids from the address and the DOM went into CSS selectors unparsed; the announcement link opened a new tab without `rel`. The IconPicker claim was refuted | `parseInt(..., 10)` with a NaN guard at every selector site; `rel="noopener noreferrer"` |
| SEC-10 | Hygiene | Confirmed in four parts: the student-view role read the first character of the gradebook roles setting; contacts were stored with the ids and descriptions the client posted, with no cap; a link icon was printed as given; contacts were not declared to the privacy API. The role-switch and services-metadata parts were refuted | First gradebook role as an integer; contacts kept only when the editor offers them, descriptions plain text up to 255 characters, at most 20; icon classes `/^[a-z0-9 _-]+$/i`; contacts declared, exported and deleted through the privacy provider |

## 2. Tests and gates

Every guard has a mutation gate in `mutations/gates.conf` (J1-J4, SEC02a-SEC10f, G3, G4, L2, L3,
I1-I9, C2, T2-T8, and the privacy gates). Results of the sweeps and of the matrix are in the pull
request body.

## 3. Security diff read of the fixes

A `security-diff-read` of the fixes found nothing blocking and five smaller items:

- N1, fixed: the privacy provider read the stored contacts through the display normaliser (capped
  at 20, cleaned), so a contact written past the cap by core's course form or a restore was never
  found or erased, and an erasure rewrote the rest. It now reads the stored list as it is and
  matches by user id only.
- N3, fixed: with "Show grade" off and "Show percentage" on, the course total's percentage, which is
  the hidden total, was still shown.
- N5, fixed: the contacts editor offered editors with a suspended enrolment (the page already
  hid them).
- N2, kept: two uploads of the course image at the same moment can both land; core's own course
  form has the same race.
- N4, kept: `mod_interactivevideo`'s URL recognition is unanchored, so a foreign address carrying a
  provider's name is accepted as that provider; the players build their frames from extracted ids,
  so nothing reaches the page as given.

The mutation sweep found one gate held by no test (SEC08a): a subsection module shown again inside
a hidden section has a delegated section that passes `is_section_visible()`, so only the parent
check refuses it; a test now drives that state.

## 4. Open after this round

- Contacts written through core's course edit form, `core_course_update_courses` or a restore skip
  the save filter; the display filter (an active participant who can manage activities) and the
  read-time cap and cleaning hold on those routes.
- With "Show grade" off, a pass or fail state that comes from the activity's completion stays: core's
  course page shows the same completion state to the learner.
- The paid sibling `format_mtube` shares most of this code: each finding is to be checked there.

## 5. Residual points of the follow-up check

A follow-up check of the fixes raised three points:

- **Activity in a subsection of a hidden or restricted section (SEC-04): refuted on 5.3.2.**
  - In every state, the learner's delegated section has `uservisible` false: the parent hidden or restricted, the subsection module hidden or being deleted, and a subsection module shown again inside a hidden section, with and without `allowstealth`.
  - Only the format's `is_section_visible()` answers true there, and that is the fact `#subsections` reads.
  - The search already skips on the activity's own section. No parent guard was added, because its gate would redden nothing.
  - Three tests pin core's answer. Two of them redden with gate G3.
- **Course video scheme: confirmed.** A value written by core's course edit form or by a restore skipped the options form's `^https?://` rule. `format.php` now requires it too (gate R2a).
- **Malformed stored contacts in the privacy provider: confirmed, low.**
  - A non-scalar description raised a warning in the export (R3a).
  - A negative stored id was reported as a user (R3b).
