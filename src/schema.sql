-- RedLine database schema (SQLite). Applied by Db::migrate() when PRAGMA user_version is 0.

CREATE TABLE users (
  id                INTEGER PRIMARY KEY,
  email             TEXT NOT NULL UNIQUE COLLATE NOCASE,
  first_name        TEXT NOT NULL,
  last_name         TEXT NOT NULL,
  password_hash     TEXT NOT NULL,
  psu_id            TEXT,
  is_admin          INTEGER NOT NULL DEFAULT 0,
  instructor_status TEXT NOT NULL DEFAULT 'none' CHECK (instructor_status IN ('none','pending','approved','denied')),
  email_verified_at TEXT,
  verify_token      TEXT,
  reset_token_hash  TEXT,
  reset_expires_at  TEXT,
  created_at        TEXT NOT NULL
);

CREATE TABLE login_attempts (
  id         INTEGER PRIMARY KEY,
  email      TEXT NOT NULL COLLATE NOCASE,
  ip         TEXT,
  created_at TEXT NOT NULL
);
CREATE INDEX login_attempts_email ON login_attempts (email, created_at);

CREATE TABLE courses (
  id          INTEGER PRIMARY KEY,
  code        TEXT NOT NULL,
  title       TEXT NOT NULL,
  term        TEXT NOT NULL,
  created_by  INTEGER NOT NULL REFERENCES users(id),
  archived_at TEXT,
  purge_after TEXT,
  created_at  TEXT NOT NULL
);

CREATE TABLE sections (
  id        INTEGER PRIMARY KEY,
  course_id INTEGER NOT NULL REFERENCES courses(id) ON DELETE CASCADE,
  label     TEXT NOT NULL,
  UNIQUE (course_id, label)
);

-- One row per person per course. Roster rows exist before the student has an account;
-- user_id is filled in when an account with the same email is confirmed.
CREATE TABLE enrollments (
  id             INTEGER PRIMARY KEY,
  course_id      INTEGER NOT NULL REFERENCES courses(id) ON DELETE CASCADE,
  user_id        INTEGER REFERENCES users(id),
  email          TEXT NOT NULL COLLATE NOCASE,
  full_name      TEXT NOT NULL,
  sortable_name  TEXT,
  canvas_user_id TEXT,
  sis_id         TEXT,
  section_id     INTEGER REFERENCES sections(id),
  role           TEXT NOT NULL CHECK (role IN ('instructor','ta','student')),
  dropped_at     TEXT,
  created_at     TEXT NOT NULL,
  UNIQUE (course_id, email)
);
CREATE INDEX enrollments_user ON enrollments (user_id);

CREATE TABLE teams (
  id          INTEGER PRIMARY KEY,
  course_id   INTEGER NOT NULL REFERENCES courses(id) ON DELETE CASCADE,
  name        TEXT NOT NULL,
  archived_at TEXT,
  created_at  TEXT NOT NULL
);

-- Membership history: left_at IS NULL means a current member.
CREATE TABLE team_memberships (
  id            INTEGER PRIMARY KEY,
  team_id       INTEGER NOT NULL REFERENCES teams(id) ON DELETE CASCADE,
  enrollment_id INTEGER NOT NULL REFERENCES enrollments(id) ON DELETE CASCADE,
  joined_at     TEXT NOT NULL,
  left_at       TEXT
);
CREATE INDEX team_memberships_enrollment ON team_memberships (enrollment_id);

CREATE TABLE projects (
  id            INTEGER PRIMARY KEY,
  course_id     INTEGER NOT NULL REFERENCES courses(id) ON DELETE CASCADE,
  title         TEXT NOT NULL,
  instructions  TEXT,
  due_at        TEXT,
  required_docs TEXT,
  created_at    TEXT NOT NULL
);

CREATE TABLE submissions (
  id              INTEGER PRIMARY KEY,
  project_id      INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
  team_id         INTEGER NOT NULL REFERENCES teams(id) ON DELETE CASCADE,
  rev             TEXT NOT NULL,
  note            TEXT,
  status          TEXT NOT NULL DEFAULT 'draft' CHECK (status IN ('draft','submitted','in_review','returned','approved')),
  created_by      INTEGER NOT NULL REFERENCES users(id),
  submitted_by    INTEGER REFERENCES users(id),
  submitted_at    TEXT,
  member_snapshot TEXT,  -- JSON array of user ids on the team when submitted
  created_at      TEXT NOT NULL
);
CREATE INDEX submissions_team_project ON submissions (team_id, project_id);

CREATE TABLE documents (
  id            INTEGER PRIMARY KEY,
  submission_id INTEGER NOT NULL REFERENCES submissions(id) ON DELETE CASCADE,
  filename      TEXT NOT NULL,
  storage_key   TEXT NOT NULL,
  size          INTEGER NOT NULL,
  sha256        TEXT NOT NULL,
  uploaded_by   INTEGER NOT NULL REFERENCES users(id),
  created_at    TEXT NOT NULL
);

-- One review per reviewer per submission.
CREATE TABLE reviews (
  id            INTEGER PRIMARY KEY,
  submission_id INTEGER NOT NULL REFERENCES submissions(id) ON DELETE CASCADE,
  reviewer_id   INTEGER NOT NULL REFERENCES users(id),
  disposition   TEXT CHECK (disposition IN ('approved','approved_with_comments','revise_resubmit')),
  summary       TEXT,
  released_at   TEXT,
  created_at    TEXT NOT NULL,
  UNIQUE (submission_id, reviewer_id)
);

CREATE TABLE markups (
  id            INTEGER PRIMARY KEY,
  review_id     INTEGER NOT NULL REFERENCES reviews(id) ON DELETE CASCADE,
  document_id   INTEGER NOT NULL REFERENCES documents(id) ON DELETE CASCADE,
  page          INTEGER NOT NULL,
  pen           TEXT NOT NULL CHECK (pen IN ('red','yellow','blue')),
  tool          TEXT NOT NULL CHECK (tool IN ('pen','cloud','arrow','rect','pin')),
  geometry      TEXT NOT NULL,  -- JSON, page-relative 0..1 coordinates
  text          TEXT NOT NULL DEFAULT '',
  number        INTEGER NOT NULL,
  status        TEXT NOT NULL DEFAULT 'open' CHECK (status IN ('open','closed')),
  team_response TEXT CHECK (team_response IN ('will_fix','fixed','disagree')),
  created_at    TEXT NOT NULL
);
CREATE INDEX markups_review ON markups (review_id);

CREATE TABLE comments (
  id         INTEGER PRIMARY KEY,
  markup_id  INTEGER NOT NULL REFERENCES markups(id) ON DELETE CASCADE,
  author_id  INTEGER NOT NULL REFERENCES users(id),
  body       TEXT NOT NULL,
  response   TEXT CHECK (response IN ('will_fix','fixed','disagree')),
  created_at TEXT NOT NULL
);
CREATE INDEX comments_markup ON comments (markup_id);

-- team_id NULL and section_id NULL: every team in the course.
CREATE TABLE messages (
  id         INTEGER PRIMARY KEY,
  course_id  INTEGER NOT NULL REFERENCES courses(id) ON DELETE CASCADE,
  team_id    INTEGER REFERENCES teams(id) ON DELETE CASCADE,
  section_id INTEGER REFERENCES sections(id) ON DELETE CASCADE,
  author_id  INTEGER NOT NULL REFERENCES users(id),
  body       TEXT NOT NULL,
  created_at TEXT NOT NULL
);

CREATE TABLE audit_log (
  id          INTEGER PRIMARY KEY,
  actor_id    INTEGER REFERENCES users(id),
  action      TEXT NOT NULL,
  target_type TEXT,
  target_id   INTEGER,
  course_id   INTEGER,
  ip          TEXT,
  reason      TEXT,
  created_at  TEXT NOT NULL
);
CREATE INDEX audit_course ON audit_log (course_id, created_at);

PRAGMA user_version = 1;
