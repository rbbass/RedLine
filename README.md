# RedLine

Redline review for engineering design drawings at Portland State University. Student teams upload PDF drawings into project folders; the instructor and TAs mark them up with red, yellow and blue pens; students answer every numbered item and resubmit. See [SPEC.md](SPEC.md) for the full specification.

**Status:** Phase 1 prototype (SPEC §11).

## Run it locally (Windows)

1. Install PHP 8.2 or newer once: `winget install PHP.PHP.8.3`
2. From the repository folder: `pwsh scripts/dev.ps1`
3. Open http://localhost:8000

The first run creates a demo course (ME 491) with sections, teams, sample drawings and one released review. `pwsh scripts/dev.ps1 -Reset` wipes local data and reseeds. Sign in with any demo account (password in `scripts/seed.php`), or use **Demo accounts** in the footer to switch accounts without a password. That page exists only in development mode.

| Account | Role |
|---|---|
| demo-admin@pdx.edu | Administrator |
| demo-instructor@pdx.edu | Instructor of ME 491 |
| demo-ta@pdx.edu | TA of ME 491 |
| demo-student1..7@pdx.edu | Students (Alpha: 1–3; Bravo: 4–6; Charlie: 7; student 4 moved from Alpha to Bravo) |
| demo-newfaculty@pdx.edu | Instructor account waiting for approval |

In development mode, emails are not sent: they appear at **Outbox (dev)** (`/dev/outbox`). A Rev B drawing for trying uploads is created at `storage/demo-rev-B.pdf`.

**Accessibility check:** add `?a11y=1` to any page URL in development mode to run axe-core (WCAG 2.1 AA rules) on it.

## What's in Phase 1

- Sign-up with @pdx.edu email confirmation; admin approval of instructor accounts; password reset; several admins
- Courses with up to four sections; Canvas roster CSV import with a preview (grade and activity columns are ignored and never stored); TAs
- Teams by hand, by CSV, or random (within or across sections), with membership history; students who move keep read-only access to work they submitted
- Projects; project folders per team; multi-file PDF drafts; revisions (Rev A, B…); submit for review; late flag
- Review queue with filters; PDF viewer (PDF.js) with zoom and touch/stylus support; red/yellow/blue pens; freehand, cloud, arrow + note, rectangle and pin tools; numbered items; a keyboard way to add items
- Draft and release reviews (TAs release directly); dispositions; student responses (Will fix / Fixed / Disagree) and threaded replies; reviewers close items
- Messages to a team, a section or every team, with link-only email notifications
- One permission layer checked on every page, file and API call; logged admin access with a required reason, visible to instructors; CSRF tokens; rate-limited sign-in; strict Content-Security-Policy; no third-party resources
- Course archiving (read-only, deletion date set one year out)

**Not yet built (Phase 2):** carrying open items forward to the next revision, side-by-side revision comparison, redlined-PDF and comment-log export, the automatic one-year deletion job and warning email, stamps, real email delivery, and deployment to tools.ece.pdx.edu.

## Layout

```
public/      web root: index.php (front controller), css/, js/ (viewer.js, app.js), images/, vendor/ (PDF.js, axe-core)
src/         PHP: Auth, Perm (permissions), Db, Roster, Store (files), Mail, Audit, Router, schema.sql, routes/
templates/   page templates
scripts/     dev.ps1 (local server), seed.php (demo data)
storage/     database, uploads, mail log (git-ignored, outside the web root)
```

## Deploying (later)

On Apache with PHP 8.2+ (pdo_sqlite, fileinfo, mbstring), point the site, e.g. `/redline`, at `public/`. `public/.htaccess` routes requests to `index.php`. Keep `storage/` outside the web root and writable by the web server. Set `REDLINE_ENV=prod` and `REDLINE_BASE_URL`, or create `config.local.php`.
