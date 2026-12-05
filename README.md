# Community Issue Reporting System

**CSCI 841 — Advanced Software Engineering · Group 2**

A web application where residents report local problems (streetlights, roads, water, waste) with a
category, location and optional photo; office staff triage and assign them; field staff resolve them;
and a supervisor monitors everything on a dashboard.

- **Imaginary client (course requirement):** the public-works office of a city / commune — *the Office*.
- **Project home page:** https://oudomthach2000.github.io/group-2-software-engineering/
- **Proposal (living Google Doc):** https://docs.google.com/document/d/1rLSzS4BTaCEJ3jATr-zUR9lfRH-AW2YI12V8GX5O3TU/edit

## Tech stack

- **PHP** — server-side (plain PHP, no framework, for clarity)
- **MySQL** — relational database
- **HTML / CSS / vanilla JavaScript** — front end
- Runs locally with **XAMPP** (Apache + PHP + MySQL), or any PHP + MySQL setup.

> GitHub stores the source code and serves the static home page (GitHub Pages). The working app is
> **dynamic** (PHP + database), so it runs on a local server — it is not "hosted" on GitHub itself.

## Repository structure

```
group-2-software-engineering/
├── index.html                  # Project home page (served by GitHub Pages)
├── README.md
├── .gitignore
├── db/
│   ├── schema.sql              # MySQL schema — 6 tables            (Pichponleur)
│   ├── seed.sql                # Sample categories + issues
│   └── migrations/
│       └── README.md           # How schema changes are added; 001 retired in v1.1 (#12)
├── app/
│   ├── config.example.php      # Copy to app/config.php (gitignored) and set DB credentials
│   ├── includes/
│   │   ├── db.php              # PDO database connection            (Pichponleur)
│   │   ├── auth.php            # Sessions & role checks             (Sethouday)
│   │   ├── header.php          # Shared page header / nav           (Sethouday)
│   │   └── footer.php          # Shared page footer                 (Sethouday)
│   ├── src/
│   │   ├── issues.php          # UC1/UC3/UC4 lifecycle rules        (Oudom)
│   │   ├── notify.php          # UC7 notification service           (Oudom)
│   │   └── dashboard.php       # UC5 dashboard queries              (Pichponleur)
│   └── public/                 # <-- web root: point Apache/PHP here
│       ├── index.php           # App home                           (Pichponleur)
│       ├── submit.php          # UC1 Submit issue                   (Oudom)
│       ├── track.php           # UC2 Track issue                    (Sethouday)
│       ├── login.php           # UC6 Log in                         (Sethouday)
│       ├── register.php        # UC6 Register                       (Sethouday)
│       ├── logout.php          # UC6 Log out                        (Sethouday)
│       ├── staff/
│       │   └── issues.php      # UC4 Update / resolve               (Oudom)
│       ├── supervisor/
│       │   ├── triage.php      # UC3 Triage & assign                (Oudom)
│       │   └── dashboard.php   # UC5 Dashboard                      (Pichponleur)
│       ├── uploads/            # runtime photo uploads (gitignored)
│       └── assets/
│           ├── css/style.css   # Base styles                        (Sethouday)
│           ├── css/dashboard.css # UC5 dashboard styles             (Pichponleur)
│           └── js/app.js       # Front-end behaviour                (Sethouday)
├── scripts/
│   └── send_notifications.php  # UC7 delivers queued notifications  (Oudom)
├── tests/
│   ├── dashboard_test.php      # UC5 query tests (run with php)     (Pichponleur)
│   ├── issues_test.php         # UC1/UC3/UC4 lifecycle test         (Oudom)
│   ├── notify_test.php         # UC7 notification test              (Oudom)
│   ├── notify_integration_test.php # UC7 issue lifecycle notification test (Rolando)
│   ├── auth_test.php           # UC6 login & registration test      (Sethouday)
│   └── run_tests.php           # Runs every *_test.php, one result  (Oudom)
└── docs/
    ├── use-case-diagram.png
    └── system-sequence-uc1.png
```

## Use cases → where the code lives

| Use case | File | Owner |
|---|---|---|
| UC1 Submit issue        | `app/public/submit.php` → `submit_issue()` in `app/src/issues.php`        | Oudom |
| UC2 Track issue         | `app/public/track.php`                | Sethouday |
| UC3 Triage & assign     | `app/public/supervisor/triage.php` → `assign_issue()`                     | Oudom |
| UC4 Update / resolve    | `app/public/staff/issues.php` → `update_issue_status()`                   | Oudom |
| Close a resolved issue  | `app/public/supervisor/triage.php` → `close_issue()`                      | Oudom |
| Reopen a resolved issue | `app/public/supervisor/triage.php` → `reopen_issue()`                     | Pichponleur (Version.2) |
| UC5 Dashboard           | `app/public/supervisor/dashboard.php` | Pichponleur |
| UC6 Register / log in   | `app/public/login.php`, `register.php`| Sethouday |
| UC7 Notify resident     | `app/src/notify.php`, `scripts/send_notifications.php` | Oudom; integration test Rolando |

## Local setup (XAMPP)

1. Install **XAMPP** (bundles Apache + PHP + MySQL) and start **Apache** and **MySQL**.
2. Clone this repo, then point the site at the **`app/public`** folder (either copy the project into
   `htdocs`, or set an Apache virtual host with document root `.../app/public`).
3. Create the database and load the schema (phpMyAdmin, or the MySQL client):
   ```sql
   CREATE DATABASE community_issues CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   USE community_issues;
   SOURCE db/schema.sql;
   SOURCE db/seed.sql;   -- optional sample data
   ```
4. Copy `app/config.example.php` to `app/config.php` and set your DB user/password.
5. Open the site (e.g. `http://localhost/`). Report and track pages work without an account; staff and
   supervisor pages require logging in. To make a supervisor: register an account, open its activation link
   (Version.2 writes it to `app/logs/notifications.log`), then
   `UPDATE users SET role='supervisor' WHERE email='you@example.com';`.
6. A database created before Version.2 needs `db/migrations/002_login_attempts.sql` and
   `003_email_activation.sql` once (see `db/migrations/README.md`), or a fresh import of `db/schema.sql`.

## Tests

Plain PHP scripts, no framework. Run them from the project root against a freshly imported
`db/schema.sql` + `db/seed.sql` (they expect exactly the sample data):

```
php tests/activation_test.php     # #8: new accounts are activated by a one time link; register reveals no account
php tests/auth_test.php           # UC6: registration rules, password hashing, login, role landing pages
php tests/csrf_test.php           # #11: anti forgery token on every POST form; log out needs a POST
php tests/dashboard_test.php      # UC5: status counts, category counts, average resolution time
php tests/error_messages_test.php # #9: no developer message on any page; short message when MySQL is down
php tests/issues_test.php         # UC1/UC3/UC4: submit, triage, start, resolve, close, audit trail
php tests/login_limit_test.php    # #10: 5 failed logins for one email lock it for 15 minutes
php tests/model_test.php          # the lifecycle model against the code, and the data invariants (docs/models.md)
php tests/notify_integration_test.php # UC7: each status change of a real issue queues the right notification
php tests/notify_test.php # UC7: recipient, channel, wording, FIFO delivery order, failures, retry
php tests/photos_test.php         # UC1, NFR3: GPS and other hidden photo details removed before saving
php tests/reopen_test.php         # #28: only a Resolved issue reopens, with a reason, to the same worker
php tests/session_test.php        # UC6: session cookie, timeout, log out
php tests/tracking_test.php       # UC2: tracking reference, history in date order, no private data shown
php tests/worklist_test.php       # FR14: the worker's list filtered by status, priority, category, and sorted
php tests/run_tests.php           # all of the above, each in its own process, one overall result
```

Each check prints `PASS` or `FAIL`; the script exits with code 1 if any check fails.
The scripts that write to the database run inside a transaction that is rolled back, so they leave the data unchanged.
Mutation testing (`bash tests/mutation/mutate.sh tests/mutation/*.txt`) plants one fault at a time from the lists in
`tests/mutation` and checks that the tests catch every one.

Notification mutation testing (UC7, FR5) covers 13 fault scenarios in the notification service, including recipient selection, channel selection, message accuracy, queue status, FIFO delivery order, batch limits, delivery failures, timestamps, retry behavior, and input validation.

Run the notification mutation tests separately:

```bash
bash tests/mutation/mutate.sh tests/mutation/notify.txt
```

On Windows with XAMPP, run the following command from PowerShell:

```powershell
& "C:\Program Files\Git\bin\bash.exe" -c "PHP=/c/xampp/php/php.exe bash tests/mutation/mutate.sh tests/mutation/notify.txt"
```

The notification mutation testing improvement for planned v1.3 achieved 13 of 13 mutants killed (100%), with no surviving or unapplied mutants. The FIFO regression test and mutation list detailed findings are recorded in `docs/test-log.md`.

On GitHub, every pull request to `main` and every push to `main` runs the same checks on a clean machine with
PHP 8.2 and MariaDB 10.11 (`.github/workflows/quality.yml`): `php -l` on every PHP file, every test script on a
fresh `db/schema.sql` + `db/seed.sql`, and every mutation list in `tests/mutation`. The result shows on the pull
request. Our quality goals, reviews, audits and measures are in `docs/quality-plan.md`.

## Try the issue flow and notifications (UC1, UC3, UC4, UC7)

The web root must be `app/public`, because every link in the pages starts with `/` (for example `/submit.php`).
The quickest way to serve it, from the project root:

```
php -S localhost:8000 -t app/public
```

PHP needs the `pdo_mysql`, `mbstring` and `fileinfo` extensions. To accept photos up to the 5 MB the form
promises, set `upload_max_filesize = 5M` in `php.ini`.

0. **Register and log in (UC6, #8, #10):** open `http://localhost:8000/register.php`. Whatever the email, the page
   says that an activation link was sent, so it does not reveal who has an account. The link is written to
   `app/logs/notifications.log`; open it to activate the account, then log in. After 5 wrong passwords for one
   email, the login page refuses that email for 15 minutes.
1. **Submit (UC1):** open `http://localhost:8000/submit.php`, fill in the form and put an email address or phone
   number in *Contact for updates*, otherwise no notification can be queued. Keep the tracking reference shown
   (for example `CIR-2026-0005`).
2. **Triage (UC3):** log in as `supervisor@example.com` (demo account from `db/seed.sql`), open *Triage*, choose a
   category and a priority (Low, Medium, High, Urgent), assign the issue to *Demo Field Staff*.
3. **Start and resolve (UC4):** log in as `staff@example.com`, open *My issues*, press *Start work*, then
   *Mark as resolved* with a note (a note is required to resolve).
4. **Close:** log in as the supervisor again and close the issue under *Resolved, waiting to be closed*.
   If the problem persists, give a reason and press *Reopen issue* instead: the issue goes back to the same worker
   as Assigned, the worker sees the reason as the instructions, and the resident sees it on the tracking page.
5. **Notifications (UC7):** each status change after submission (Assigned, In-progress, Resolved, Closed) queues one
   row in the `notifications` table for a report that has a contact. Deliver them with:

   ```
   php scripts/send_notifications.php                  # Version 1 writes each message to app/logs/notifications.log
   php scripts/send_notifications.php --retry-failed   # put failed messages back in the queue first
   ```

Clicking through the flow adds issues, so `dashboard_test.php` (which expects exactly the sample data) will fail
until `db/schema.sql` and `db/seed.sql` are imported again.

## Issue lifecycle (UC1, UC3, UC4, close)

`app/src/issues.php` is the single place the lifecycle rules live: one function per transition
(`submit_issue()`, `assign_issue()`, `update_issue_status()`, `close_issue()`, `reopen_issue()`), each a conditional
`UPDATE ... WHERE status = <expected>`. A transition only succeeds while the issue is still in the status the
caller expects — optimistic concurrency, Section 7.2 — so when two staff act on the same issue at once, only
the first write succeeds and the second gets `false` back instead of silently overwriting it. Every successful
transition also appends one row to `status_history` in the same database transaction, which is the audit trail
(FR9). `tests/issues_test.php` checks both the happy path and every refused move (a second assignment, the
wrong worker, skipping a step, resolving without a note, closing twice); `tests/reopen_test.php` checks the
reopen step (only a Resolved issue, a reason required, back to the same worker).

### Process flow

Who does what, and what happens when a move is refused:

```mermaid
flowchart TD
    A["Resident fills in category, description,\nlocation, optional photo"] --> B{"validate_submission()"}
    B -- invalid --> A2["Form redisplayed with\na message per field"]
    A2 --> A
    B -- valid --> C["submit_issue()\nstatus = New, tracking ref returned"]

    C --> D["Supervisor opens Triage"]
    D --> E{"assign_issue()\nWHERE status = 'New'"}
    E -- already handled --> D
    E -- ok --> F["status = Assigned\npriority + worker set (UC3)"]

    F --> G["Worker opens My issues"]
    G --> H{"update_issue_status() -> In-progress\nmust be the assigned worker"}
    H -- not this worker --> G
    H -- ok --> I["status = In-progress"]

    I --> J{"update_issue_status() -> Resolved\nnote required"}
    J -- no note --> I
    J -- ok --> K["status = Resolved"]

    K --> L["Supervisor opens Triage"]
    L --> M{"close_issue()\nWHERE status = 'Resolved'"}
    M -- already closed --> L
    M -- ok --> N["status = Closed"]

    L -- problem persists --> R{"reopen_issue()\nWHERE status = 'Resolved'\nreason required"}
    R -- no reason or already handled --> L
    R -- ok --> S["status = Assigned again\nsame worker, reason as instructions"]
    S --> G
```

### Lifecycle states

```mermaid
stateDiagram-v2
    [*] --> New : submit_issue() — resident, no login required (UC1)
    New --> Assigned : assign_issue() — supervisor sets category + priority (UC3, FR8)
    Assigned --> InProgress : update_issue_status() — assigned worker only (UC4)
    InProgress --> Resolved : update_issue_status() — assigned worker, note required
    Resolved --> Closed : close_issue() — supervisor confirms the work (FR12)
    Resolved --> Assigned : reopen_issue(), supervisor, reason required (problem persists)
    InProgress : In-progress
```

### Sequence — UC1 Submit Issue

What actually happens inside one request, from the form post to the tracking reference:

```mermaid
sequenceDiagram
    actor Resident
    participant Page as submit.php
    participant Logic as issues.php
    participant DB as Database

    Resident->>Page: POST category, description, location, photo?
    Page->>Logic: validate_submission(input)
    Logic-->>Page: [] (no field errors)
    opt photo attached
        Page->>Page: save_photo() — real MIME type via finfo, 5MB limit, random filename
    end
    Page->>Logic: submit_issue(input, photoPath, userId)
    Logic->>DB: BEGIN
    Logic->>DB: next_tracking_ref()
    Logic->>DB: INSERT INTO issues (status = New)
    Logic->>DB: INSERT INTO status_history (NULL -> New)
    Logic->>DB: COMMIT
    Logic-->>Page: tracking reference, e.g. CIR-2026-0005
    Page-->>Resident: show tracking reference + copy/track buttons
```

## Demo 2 checks (proposal 9.2 and 9.3)

The checks in `tests/demo2` use a running copy of the site over HTTP, as a browser does, and check the results in
the database. Run them on a copy of the data and import `db/schema.sql` and `db/seed.sql` again afterwards. They
never use the demo accounts: they make their own supervisor and field workers (`@demo2.example`) and give them a
new random password at each run.

```
php tests/demo2/sample_issues.php                            # 500 sample issues that follow the lifecycle
php -S localhost:8000 -t app/public                           # in a second terminal, or use XAMPP
php tests/demo2/timing.php http://localhost:8000              # NFR5: the main pages, 20 requests each, and a 3G estimate
php tests/demo2/reliability_run.php http://localhost:8000     # NFR4: 1,000 operations of the operational profile
python3 tests/demo2/phone_check.py http://localhost:8000      # NFR1, NFR5: 320 px, contrast and 3G load in Chromium
```

`phone_check.py` needs Playwright (`pip install playwright`, then `python3 -m playwright install chromium`). The
think aloud test with three people on a phone (NFR1) is described, with its record sheet, in `docs/usability-test.md`.

## How we work together (contributions)

The professor tracks each member's contribution from **GitHub history**, so:

- **Each member implements their own files** (see the ownership column) and **commits under their own
  GitHub identity** — please don't have one person commit everyone's work.
- Set your identity once: `git config user.name "Your Name"` and `git config user.email "the-email-on-your-github"`.
- Make **small, frequent commits** with clear messages, e.g. `UC1: add submit form validation and insert`.
- Pull before you start, push when a piece works.

## Course versions

Proposal v1 (SWEBOK Ch.1 Requirements) and v2 (Ch.7 Software Engineering Management) are in the living
Google Doc. First demo with **Version 1 code** is around **Oct 11** — target a working slice:
submit → triage → assign → resolve.

## Status

Initial project skeleton. Every use case has a stub file with a `TODO` describing exactly what to build.
