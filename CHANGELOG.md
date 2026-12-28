# Changelog

All notable changes to this fork are documented in this file. Upstream's history is in its
commit log (sokunthearithmakara/moodle-format_mtubebs).

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/). Releases are
named `<upstream release>+uai.<N>`.

## Unreleased

### Added

- Moodle 5.3.1 and later only, as `mod_interactivevideo`: `$plugin->supported = [503, 503]`
  and `$plugin->requires = 2026100501`.
- GitHub CI through the moodle-an-hochschulen reusable workflow (`uaiblaine/moodle-workflows`),
  one job for Moodle 5.3, with the private `mod_interactivevideo` dependency.
- `COPYING.txt` (GPL v3) beside `LICENSE`, release hygiene in `.gitattributes`, the plugins
  directory readiness test.

### Changed

- Upstream's 2026120800 merged: the custom links editor decodes the stored name, icon and
  address before filling its fields and defaults a new link's icon to `far fa-circle`; course
  pages carry a `moodle-<branch>` body class; the stylesheet gains Moodle 6.0 rules, a
  transparent Interactive Video badge on card-only activities and the fixed-drawer rule in
  distraction-free mode, each kept under the plugin's own selector. The fork's version stays
  above upstream's (2026120801).

### Removed

- Upstream's `gha.yml` workflow.
- The course contacts' e-mail address: it was shown to every participant whatever the contact's
  e-mail visibility setting.

### Fixed

- **In dark mode, labels with dark text on a light fill could not be read** ("Hidden from students" while
  editing, a value chosen in the participants filter, amber cells): the format lightened all dark text, also
  on the grey and amber fills that stay light, at 1.2:1 to 3:1. Those labels keep their dark text, and the
  grey one is no longer half transparent on a dark course page: at least 6.7:1. Light mode is unchanged.
  Pinned by `tests/dark_label_test.php`.

Found by the audit of December 2026 (version 2026122400).

- Deadlines panel: events were grouped by the UTC date, so west of UTC every heading showed the day before
  and one local day could be split in two. They are grouped by the day in the user's time zone.
- Grade panel: in a course with visible groups, a learner in no group got "not a member of this group"
  instead of their own report. The active group now limits only who views the grades of others, as in core.
- An activity completed automatically was still named "To do". The button names the activity and its state,
  and the icon of a tracked activity is no longer half transparent.
- Opening and saving the format settings replaced the contacts label and the highlighted section's label by
  their formatted text: a multilang label lost its other languages, and `&` was stored as `&amp;` and shown
  escaped twice. Both are now stored as written and formatted where they are printed. A label already stored
  as `&amp;` stays until it is edited.
- A slower answer for a section chosen earlier no longer replaces the section chosen last, and a refresh
  during a change of section does not bring the previous one back.
- The section menu shows a section as completed, or no longer, as soon as an activity is ticked.
- The tooltips of the "Next" and "Previous" buttons name the sections around the one on screen: after a change
  of section they went on naming those around the first one shown.
- The refresh button works after a first load that failed.
- Format settings: removing a course's only custom link did not remove it. The row was emptied, with the old
  icon still in its preview, and the save kept the link (version 2026122402).
- On a narrow screen, the teacher's "Progress" link opens the course's completion report; it ended in an
  error about a missing parameter.
- A subsection shown inside a hidden section is neither listed nor opened by the section service, as on the
  course page.
- Keyboard and screen reader: the course video and the section name of a search result are buttons; the icon
  buttons of the deadlines, search and completion panels and the filters of the search have names; the
  course menu, info and "More" buttons say whether they are open; hidden and restricted sections say so.

Found by the audit of 2026-12-07 (`docs/AUDIT-2026-12-07.md`).

- Format options dialogue: the course and the origin came from the request, so a teacher of one
  course could overwrite the options of another MooTube Basic course, or the site default without
  `moodle/site:config`. Both now come from the checked context, and the course format is checked
  only after the capability, so a refusal tells nothing about another course.
- Course search: stealth activities were listed to learners; tags, outcomes and competencies were
  attached to activities the viewer cannot open, and competencies without
  `moodle/competency:coursecompetencyview`.
- Names, the course title and custom link addresses printed unescaped inside HTML attributes;
  custom links and the announcement link now accept only web addresses, and a malformed links line
  is skipped.
- Course contacts: suspended participants were listed, and so was any participant a raw post of the
  options named; a contact is now an active participant who can manage the course's activities.
- The section view was logged for a section id before it was resolved in the course.
- Privacy: the finders never reached the stored last-visited section, so a per-user deletion left it.
- The grade report service told a learner whether another user id exists or is suspended.
- Fatal errors when `lib.php` or `mod_interactivevideo`'s library had not been loaded yet.
- The section label is read through a fixed list of strings.
- The course page's options JSON broke on an HTML entity in a stored value.
- Tooltips and popovers use Bootstrap's class: on 5.3 the jQuery plugin is missing on part of the
  page loads, which stopped the course page from rendering its sections.
- Each section render released the previous one's components and tooltips; they accumulated.
- The first section request no longer waits for the feature modules, and their strings load in one
  request; the course page outside edit mode no longer exports every section for a template that
  reads none of them.
- The secondary navigation menu builds its links as elements, not markup.

### Security

Found by the external audit of 2026-12-07 (`docs/EXTERNAL-AUDIT-2026-12-07.md`).

- A link to the course page with a crafted `modal` parameter ran script in the session of whoever
  opened it: the parameter reached an error toast unescaped. The parameter is now refused unless it
  names a view, and every value from outside is escaped before a toast shows it.
- The course page and the course web service gave every participant all the format options, the
  raw settings text, unfiltered contacts and an expired announcement's title and link included.
  Learners now receive only what their page reads.
- Course image upload: the size is bounded before the payload is decoded, the image is scanned for
  viruses, the old image is removed only after the new one is stored (other overview files stay),
  the overview files limit holds, and the course update is logged.
- Course search: activities in a section the learner cannot see are no longer listed, outcomes of
  hidden grade items are not named, and rows the learner cannot open carry no address.
- Grade table: the user report's "Show grade", "Show weighting", "Show feedback" and "Show
  percentage" settings are honoured.
- The section menu no longer reveals subsections under hidden sections, nor marks as not empty a
  section whose activities are all hidden from the learner.
- Course contacts: only contacts the editor is offered are saved, descriptions are plain text of
  at most 255 characters, at most 20 are kept, and contacts are declared, exported and deleted
  through the privacy API.
- The course video must be a web address the player supports; link icons accept class names only;
  the student view switches to the first gradebook role; announcement links open with
  `rel="noopener noreferrer"`; ids read from the address are parsed as numbers.
- The course video must start with `http://` or `https://` on the course page too: a value stored
  by core's course edit form or a restore skipped the options form's check, and `ftp://` or a
  scheme-less address reached the player.
- Privacy: a contact whose stored description is not text no longer stops the export, and a negative
  number in the stored contacts list is no user id.
