# RedLine: Specification (v0.2)

*Updated 2026-12-16. All design questions are settled (see §13). Changes from v0.1 are listed at the end of this file.*

---

## 1. Purpose

RedLine is a web app where engineering student teams submit design drawings (PDF) for each course project. The TA and the instructor review those drawings with industry-style **redline** markup and release the review to the team. Students reply to each redline item and resubmit revised drawings until the design is accepted.

**Goals**
- Keep every revision, markup and reply in one place, instead of emailed PDFs and paper markups.
- Teach industry practice: revision letters, the redline/response cycle, closing every comment.
- Keep instructor setup light: upload the Canvas roster, form teams, create projects.

**Out of scope:** grading of any kind (RedLine is **feedback only**), individual (non-team) submissions, CAD file viewing (DWG/STEP), and real-time co-editing of markup.

---

## 2. Scale and hosting

| | Typical | Maximum to design for |
|---|---|---|
| Students per course | 30–40 | 120 |
| Sections per course | 1 | 4 |
| TAs per course | 1 | 3 |
| Courses running at once | 1–2 | several |

- **Production host:** the university server at `https://tools.ece.pdx.edu/`, alongside the other ECE teaching tools (prECEnt!, AGORA, FROGME, SPARK). It would likely be served at `/redline/`.
- **Prototype:** runs on a laptop and can be shown on a local network for demos.
- Storage is small: roughly 120 students ÷ 4 per team × 6 projects × 3 revisions × ~5 MB is about 3 GB per course per term at most.

---

## 3. Roles and permissions

| Capability | Admin | Instructor | TA | Student |
|---|:-:|:-:|:-:|:-:|
| Approve instructor accounts | ✔ | | | |
| Create a course, upload the roster, add TAs | | ✔ | | |
| Create and change teams and projects | | ✔ | ✔ | |
| View all teams' submissions in their course | | ✔ | ✔ | |
| Add redline markup and comments | | ✔ | ✔ | |
| **Release a review to a team** (no approval step) | | ✔ | ✔ | |
| Message a team or every team in the course | | ✔ | ✔ | |
| Upload PDFs to their own team's project folders | | | | ✔ |
| View their own team's reviews and reply to them | | | | ✔ |
| See other teams' work | | | | ✘ |
| View class data for support | ✔ (**every access logged**) | | | |

- Roles apply per course: one person can be a student in one course and a TA in another.
- **Admins** are the app owner plus other faculty members or department staff. An existing admin can grant or remove the admin role, and those changes are logged too.
- An admin is not a member of any course. When an admin opens class data, the app records who opened it, what, when and why, and course instructors can see that log.

---

## 4. Domain model

```
Course  (e.g. "ME 491 Winter 2027")
 ├── Sections (1–4)                    ← one roster upload per section, or a Section column
 ├── Members: instructor(s), TA(s), students
 ├── Teams (team membership has dates and can change during the term; a team may mix sections)
 └── Projects (title, instructions, due date, required drawings)
      └── Team Project Folder (one per team per project)
           └── Submissions: Rev A, Rev B, …  (each holds 1+ PDFs)
                └── Review (one per reviewer per submission)
                     ├── Markups: pen color, tool, page, position, number (#1, #2…)
                     │    └── Comment thread (reviewer ↔ team) + item status
                     └── Summary comment + disposition
```

**Tables (first cut)**
- `users`: id, first and last name, email (must be @pdx.edu), email_verified_at, password_hash, psu_id, is_admin, instructor_status (none / pending / approved)
- `courses`: id, code, title, term, archived_at, purge_after (archived_at + 1 year)
- `sections`: id, course, label (e.g. "001")
- `enrollments`: user, course, section, role (instructor / ta / student), canvas_user_id, sis_id, dropped_at
- `teams`: id, course, name, archived_at
- `team_memberships`: team, user, joined_at, left_at (**history is kept** so team changes don't lose track of who did what)
- `projects`: id, course, title, instructions, due_at, required_documents (JSON list)
- `submissions`: id, project, team, revision label, submitted_by, submitted_at, status, member snapshot (who was on the team when it was submitted)
- `documents`: id, submission, original file name, storage key, page count, sha256
- `reviews`: id, submission, reviewer, disposition, summary, released_at
- `markups`: id, review, document, page, pen (red / yellow / blue), tool, geometry (JSON, page-relative 0–1 coordinates), number, status (open / addressed / closed)
- `comments`: id, markup / review / message, author, body, response type, created_at
- `messages`: id, course, team (null means every team), author, body
- `audit_log`: id, actor, action, target, course, ip, created_at, reason (required when an admin opens class data)

---

## 5. Workflows

### 5.1 Accounts
1. A person signs up with a first name, last name, **@pdx.edu email**, password (at least 10 characters), PSU ID (optional), and role (student or instructor).
2. The app emails a confirmation link. The account can't do anything until the email address is confirmed.
3. An **instructor** account stays pending until an **admin approves it**. Until then it has student-level access only.
4. A student's account is linked to courses when their email matches a roster entry. If a student signs up before the roster is uploaded, they're linked automatically when it is.
5. Password reset is done by an emailed link.

*Long term:* RedLine **will join the shared "one sign-in for all of them" account system** that the other ECE tools use, and through it, university SSO (§9). The prototype's own accounts follow the same rules as that system (@pdx.edu, admin-approved instructors), which keeps the switch simple.

### 5.2 Course setup (instructor)
1. Create a course and term, and add its sections (1–4).
2. **Upload the roster**: the Canvas CSV export (see the format below). The app shows a preview before importing and flags rows without a @pdx.edu email, duplicates and students missing from a re-upload.
3. A re-upload updates the roster: it adds new students and marks students who dropped, **without deleting any work**.
4. Add TAs by @pdx.edu email.
5. **Form teams**: drag and drop in the browser (on touch screens too), upload a CSV with a Team column, or generate balanced random teams of N, either within each section or across the whole course, and then adjust by hand. **Teams may mix students from different sections.** The team list shows each member's section, and the review queue can filter teams by any section they include.
6. **Change teams during the term**: move a student, merge teams or split a team at any time. Past submissions stay with the team that made them, and the member snapshot shows who was on it. A student who moves keeps **read-only** access to the submissions they helped make, including their reviews and comment threads, but can't upload to or reply on the old team's folders.
7. **Create projects**: title, instructions, due date, the list of required drawings, and an optional drafting checklist (title block, dimensions and tolerances, GD&T, scale, units, BOM).

**Canvas roster format** (taken from `students-blank.csv`):

| Canvas column | Used for |
|---|---|
| `Full name` | display name |
| `Sortable name` | sorting ("Last, First") |
| `Canvas user id` | stable key across re-uploads |
| `Email` | account matching (must be @pdx.edu) |
| `SIS Id` | PSU ID |
| `Overall course grade`, `Assignment on time percent`, `Last page view time`, `Last participation time`, `Last logged out`, `Page Views`, `Participations` | **ignored and never stored**: RedLine doesn't need grades or activity data |

This export has no section column. Instructors pick the section when uploading each file, or add a `Section` column themselves.

### 5.3 Student submission
1. Log in and see **My Team**, with one folder per project.
2. Upload one or more PDFs (drag and drop, or the file picker / camera roll on a phone). PDF only, up to 50 MB per file. The app checks that each file really is a PDF, not just that its name ends in .pdf.
3. Each upload gets a revision label (Rev A, B, C…, suggested automatically) and an optional note to the reviewer.
4. Uploads stay a **draft** until a student clicks **Submit for Review**, so the team can assemble a full drawing package first.
5. Teammates and the course's reviewers get notified.

**Submission status:** `Draft → Submitted → In Review → Returned → Resubmitted → … → Approved`. A submission made after the due date is flagged late but still accepted.

### 5.4 Redline review (TA or instructor)
1. The **review queue** lists submissions for every course the reviewer is on, filtered by course, section, project, team and status, and sorted oldest first.
2. The **viewer** shows the PDF (with zoom, pan and a page navigator) with the markup tools on top.
3. **Three pens**. Every tool uses the pen color currently selected, and a legend is always visible in the viewer:

   | Pen | Meaning | Color (PSU palette) |
   |---|---|---|
   | 🔴 **Red** | Additions, new dimensions or items to be inserted | PSU Red `#e64927` |
   | 🟡 **Yellow** | Deletions, items to be removed or areas to be cleared | PSU Yellow `#ffc20e`, drawn as a semi-transparent highlighter |
   | 🔵 **Blue** | General comments, questions or instructions for the drafter that shouldn't be printed on the final drawing | PSU Blue `#008ac1` |

4. **Tools:** freehand pen, revision cloud, arrow / leader with a text callout, rectangle, ellipse, text box, and stamps ("APPROVED", "REVISE & RESUBMIT").
5. Each markup is numbered automatically and becomes a **review item** with a comment thread. Every item is labeled with its type (**Add**, **Delete** or **Comment**) as well as its color, so the meaning never depends on color alone (accessibility rule WCAG 1.4.1).
6. The reviewer adds a summary and sets a disposition: *Approved*, *Approved with comments* or *Revise & Resubmit*.
7. The review can be saved as a draft, which the team can't see. **Release to team** publishes it right away, with no instructor approval step.
8. When several reviewers mark up the same submission, each reviewer's markups are tagged with their initials.

### 5.5 Student response
1. The team is notified when a review is released.
2. The team sees the PDF with the redlines on top and a **numbered item list** beside it (or underneath, on a phone).
3. For each item, a student sets a response (**Will fix**, **Fixed in next revision** or **Disagree**, which needs a reason) and can add comments.
4. The team uploads the next revision. Items still open carry forward, and the reviewer closes each one once it's resolved.

### 5.6 Team feedback and messages
- Reviewers can send a message to one team, to a section or to every team in the course.
- A message also goes out as an email that links back to RedLine. The email contains a link only, never the feedback text, to keep education records out of inboxes.
- Each team page has an activity feed: uploads, reviews released, replies and messages.

### 5.7 Records and export
- **Download a redlined PDF** with the markups flattened into it. One option leaves out **blue** markups, because blue isn't meant to print on the final drawing.
- Export a comment log per submission (CSV or PDF): item #, pen and type, page, comment, team response and status.
- At the end of the term, the instructor can export the whole course as a ZIP and archive the course.

### 5.8 Retention
- An archived course is read-only. Instructors, TAs and the course's students can still view it.
- **One year after a course is archived, its files, reviews, comments and messages are deleted automatically.** The audit log entries for that course are kept, with the content removed.
- The instructor gets an email **30 days before** the deletion, with a link to download the course ZIP.
- An admin can extend the deadline for one course, for example during a grade appeal or a records request. The extension is logged.

---

## 6. Screens

1. **Landing / sign-in**: in the style of the tools site (§10).
2. **Sign up**, **confirm your email**, **reset password**.
3. **Dashboard** (depends on role): students see their teams, projects and open items; reviewers see the review queue and teams waiting for feedback; admins see pending instructor approvals.
4. **Course admin**: sections, roster import, TAs, teams (drag and drop, with team history), projects.
5. **Team page**: members, project folders, messages, activity.
6. **Project folder**: revisions with their status, the upload area and the Submit button.
7. **Review viewer**: PDF, pen and tool bar, item list, revision picker. This is the core screen.
8. **Admin**: instructor approvals and the access log.

---

## 7. Works on phones, tablets and laptops

- A **responsive web app**: nothing to install. One layout adapts to phones (about 360 px wide), tablets and laptops.
- **Touch first:** the viewer uses pointer events, so a finger, an Apple Pencil or other stylus, and a mouse all work. Pinch to zoom, two-finger pan, and a stylus draws while a finger pans (palm rejection).
- Buttons and other touch targets are at least 44 × 44 px.
- **Phones:** viewing, replying, uploading and messaging all work. Markup works too, but the full markup experience is designed for tablets and laptops.
- Supported browsers: current Safari (iOS and iPadOS), Chrome (Android), Chrome, Edge and Firefox (desktop).
- *Later:* add a web app manifest so students can put RedLine on their home screen.

---

## 8. Privacy, security and accessibility

**PSU accounts only**
- Every account needs a **confirmed @pdx.edu email address**. Every other domain, including @psuf.org, is rejected at sign-up and at roster import.
- **Instructor accounts are approved by an admin.**

**FERPA-minded**
- **Every page and every API request checks** whether the signed-in user may see that course, team, submission, file or comment. Students see only their own team's data. This is enforced on the server in one shared permission layer, never only by hiding buttons.
- PDFs are stored **outside the web root** and served only through a checked download route, so no file has a public URL.
- **Admin access to class data is logged** (who, what, when, why), and instructors can see that log.
- Only the data RedLine needs is kept: Canvas grade and activity columns are dropped on import, emails carry links rather than content, and course content is deleted one year after archiving (§5.8).
- HTTPS only. Session cookies are Secure, HttpOnly and SameSite=Lax. Forms have CSRF tokens, sign-in is rate-limited, and passwords are hashed with bcrypt or argon2.
- Every page sends a strict Content-Security-Policy (`default-src 'self'`), which also enforces the no-third-party rule below.

**No third-party loading**
- Pages load nothing from outside the app: no CDN, web fonts, analytics or external scripts.
- Libraries are **downloaded once and committed to the repo** (for example `public/vendor/pdfjs/` and `public/vendor/pdf-lib/`), with their licenses and version numbers recorded.
- The app uses the system font stack, like the tools site.

**Accessible: WCAG 2.1 AA**
- Everything can be done with the keyboard, focus is always visible, and pages have skip links and proper headings and landmarks.
- Every control has a screen-reader label, and status changes are announced (aria-live).
- Text contrast is at least 4.5:1 (3:1 for large text and interface parts). Brand colors are darkened for text where needed, the way the tools site darkens PSU Green.
- Color is never the only cue: pens carry Add / Delete / Comment labels, and statuses have text.
- **The item list makes every markup available as text**, so a screen-reader user can read and answer a whole review without seeing the drawing.
- Pages honor reduced-motion settings and reflow at 320 px wide and at 200% zoom.
- **Testing:** automated checks (axe-core, stored locally) run on every page, plus manual passes with the keyboard, NVDA (Windows) and VoiceOver (iOS and macOS) before each release.

---

## 9. Technical approach

**Decision: PHP 8 on the server, SQLite for data, and plain JavaScript in the browser.**

*Why:* `tools.ece.pdx.edu` is an Apache server, and its shared account pages are PHP. Building RedLine in PHP means it can go up next to the other tools with no extra server software to install, run or keep alive. Node or Python would each need a separate long-running process that the server's admins would have to look after. Up to 120 users fits easily in SQLite, which is a single file that's simple to back up. The PDF work happens in the browser, where the best tools are JavaScript libraries either way.

| Layer | Choice |
|---|---|
| Server | PHP 8.2+ with PDO, plain PHP files and a small router, no framework (matches the other tools) |
| Database | SQLite (WAL mode) through one data-access layer, so a move to MySQL stays possible |
| Pages | server-rendered HTML, one shared CSS file, small JavaScript modules, **no build step** |
| PDF viewing | **PDF.js**, stored in the repo |
| Markup layer | an SVG overlay per page; geometry stored as JSON in page-relative coordinates |
| Redlined PDF export | **pdf-lib**, stored in the repo, run in the browser and saved back to the server |
| Files | a `storage/` folder outside the web root |
| Email | logged to a file in the prototype; the university mail relay in production |
| Login | local accounts behind one `Auth` interface, so a later switch to the shared ECE account system or SSO changes one module |

**Running it locally (prototype):** PHP isn't installed on this computer yet. Installing it is one command (`winget install PHP.PHP.8.3`). Then `php -S localhost:8000 -t public` serves the app, and a seed script creates a demo course with sections, teams, sample PDFs and one account for each role.

**Proposed repo layout**
```
public/            web root: index.php, css/, js/, vendor/ (pdfjs, pdf-lib), images/
src/               PHP: Auth, Db, Permissions, Roster, Teams, Submissions, Reviews, Mail, Audit
templates/         page templates
storage/           uploads + SQLite database (git-ignored)
scripts/           seed.php, migrate.php
tests/             PHP unit tests + accessibility checks
SPEC.md
```

---

## 10. Visual design

**Match the look of the ECE teaching tools landing page** (`tools.ece.pdx.edu`):

- **Header:** white with a 1 px bottom border, the PSU logo on the left (60 px tall, linking to pdx.edu), and "Maseeh College of Engineering & Computer Science" on the right.
- **Page:** a centered column up to 1040 px wide with 24 px side padding, on an off-white background `#f6f7f5`.
- **Type:** system fonts (`-apple-system, "Segoe UI", Helvetica, Arial, sans-serif`), 16 px with 1.55 line height. Page headings use small uppercase "eyebrow" labels and a large heading (32–46 px).
- **Cards:** white, with a 1 px `#e4e6ea` border, 14 px rounded corners and a 4 px accent stripe along the top or left.
- **Buttons:** 8 px rounded corners, bold 15 px text, filled in the accent color. Secondary ("ghost") buttons are white with accent-colored text.
- **Footer:** white, small muted text: "© Portland State University · For PSU use only" and a "Report a problem" link.
- **Text colors:** ink `#1c2230`, muted `#5d6573`.

**Colors (from the PSU palette)**

| Use | Color |
|---|---|
| University identity (eyebrow labels, shared links) | PSU Green darkened for text, `#5e7010`, as on the tools site |
| **RedLine accent** (top stripes, primary buttons, logo) | PSU Red `#e64927` for large shapes, darkened to `#c0391b` for text and buttons (about 5.5:1 on white) |
| Red pen | PSU Red `#e64927` |
| Yellow pen | PSU Yellow `#ffc20e` (highlighter) |
| Blue pen | PSU Blue `#008ac1` |
| Status colors | PSU Green (approved), PSU Orange `#f68b1f` with a dark text label (revise), Stone `#8a8a67` (draft) |

PSU's guidance is that PSU Green stays present and secondary colors are used sparingly. RedLine follows it by keeping green in the shared page frame and using red as the app's single accent. A RedLine logo (a red revision cloud) in the same badge style as the other tools' icons is still to be designed.

---

## 11. Phased plan

**Phase 1: Prototype (MVP)**
- Sign-up with @pdx.edu email confirmation (emails written to a log file), admin approval of instructors
- Courses, sections, Canvas roster import, teams (manual and CSV) with membership history, projects
- PDF upload into project folders, revisions, Submit for Review
- Viewer with the three pens and the core tools (pen, cloud, arrow + text, rectangle); numbered items; comment threads; draft and release; student responses
- Team messages; permission checks and the audit log from day one
- Responsive layout and touch markup; automated accessibility checks

**Phase 2: Classroom-ready**
- Open items carried forward, side-by-side revision comparison
- Redlined PDF export (with the option to leave out blue), comment log, course archive ZIP
- Automatic deletion one year after archiving, with the 30-day warning email
- Stamps, ellipse, text box, project checklists; random team generator
- Real email through the university relay; deployment to `tools.ece.pdx.edu/redline/`
- Manual accessibility testing with NVDA and VoiceOver

**Phase 3: Integration**
- Join the shared ECE teaching-tools sign-in (agreed; coordinate the hand-off details with the `tools.ece.pdx.edu` maintainer), then university SSO through it
- Home-screen install (web app manifest); analytics such as review turnaround time and most common drafting errors

---

## 12. Prototype acceptance checks

The prototype is done when the following demo works on a laptop and on an iPad:
1. An admin approves an instructor.
2. The instructor creates a course with two sections, imports the Canvas CSV, forms teams and creates a project.
3. A student uploads Rev A and submits it.
4. A TA marks it up with all three pens, adds comments and releases the review.
5. The student replies to each item and uploads Rev B.
6. A student on a different team gets "not allowed" for that team's file, page or comment, even when typing its URL directly.
7. The axe-core check reports no serious problems on any page.

---

## 13. Decisions log

| # | Question | Decision |
|---|---|---|
| 1 | Login | Local accounts for the prototype; university SSO is the end goal |
| 2 | Review release | TAs release reviews directly, with no instructor approval |
| 3 | Teams | Teams can change during the term |
| 4 | Scale | Up to 120 students, 1–4 sections and 1–3 TAs per course; several courses at once |
| 5 | Grading | Feedback only |
| 6 | Individual work | No; submissions come from teams only |
| 7 | Roster | Canvas CSV export |
| 8 | Hosting | `tools.ece.pdx.edu`; libraries stored locally; nothing loaded from third parties |
| 9 | Language | PHP + SQLite + plain JavaScript (Claude's choice, see §9) |
| 10 | Email domains | @pdx.edu only (not @psuf.org) |
| 11 | Shared sign-in | Yes: RedLine will join the shared ECE tools account system |
| 12 | Students who move teams | Keep read-only access to their old team's submissions |
| 13 | Teams across sections | Allowed |
| 14 | Admins | The app owner plus other faculty members or department staff |
| 15 | Retention | Course content is deleted 1 year after the course is archived |

No questions are open. Any new ones go here as they come up.

---

## Changes from v0.1
- Settled: local accounts for now with SSO as the goal; TAs release reviews directly; teams can change during the term; feedback only; teams only; Canvas roster; hosting on `tools.ece.pdx.edu`.
- Added: scale targets and sections; the admin role and logged admin access; @pdx.edu email confirmation and instructor approval; Canvas column mapping (grade and activity columns dropped); team membership history; red, yellow and blue pens and what each means; leave-out-blue export option; responsive touch design; WCAG 2.1 AA test plan; no third-party loading enforced by CSP; visual design based on the tools site and the PSU palette.
- Changed: the stack moved from TypeScript/Node to **PHP + SQLite + plain JavaScript**, to match the Apache/PHP host.
- Settled in review: @pdx.edu only; RedLine will join the shared ECE sign-in; students who move teams keep read-only access; teams can mix sections; there can be several admins (faculty and staff); content is deleted one year after archiving (new §5.8).
