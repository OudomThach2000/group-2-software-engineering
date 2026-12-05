# Test log

Each entry records when a test was run, who ran it, which commit was tested and the result (SWEBOK Chapter 4, 5.2.6).

| Date | Tester | Commit | What was run | Result |
|---|---|---|---|---|
| 2026-10-17 | Pichponleur Pen | 2f84e0e | php tests/run_tests.php | 5 scripts, 114 checks executed, 114 passed, 0 failed |
| 2026-10-17 | Pichponleur Pen | 2f84e0e | mutation run on app/src/dashboard.php | 11 mutants, 9 killed, M6 and M10 survived |
| 2026-10-17 | Pichponleur Pen | f0ba138 | php tests/run_tests.php after the new checks | 5 scripts, 116 checks, 116 passed, 0 failed |
| 2026-10-17 | Pichponleur Pen | f0ba138 | mutation rerun | 11 mutants, 11 killed |
| 2026-10-17 | Pichponleur Pen | f0ba138 | back to back: dashboard against independent SQL | open, status, category and average all match |
| 2026-10-17 | Pichponleur Pen | f0ba138 | recovery: MySQL stopped and restarted | no data lost; misleading message on submit.php ([#9](https://github.com/OudomThach2000/group-2-software-engineering/issues/9)) |
| 2026-10-23 | Pichponleur Pen | 9f96af6 | php tests/run_tests.php on XAMPP, after the six test commits of 23 October | 7 scripts, 191 checks executed, 191 passed, 0 failed |
| 2026-10-23 | Pichponleur Pen | 9f96af6 | bash tests/mutation/mutate.sh tests/mutation/*.txt on XAMPP | 54 mutants in 5 lists (auth 11, dashboard 11, issues 9, session 10, tracking 13), 54 killed |
| 2026-10-26 | Pichponleur Pen | ebf634f | php tests/run_tests.php on XAMPP, after the four v1.1 merges (pull requests #14 to #17) | 9 scripts, 244 checks executed, 244 passed, 0 failed |
| 2026-10-26 | Pichponleur Pen | ebf634f | bash tests/mutation/mutate.sh tests/mutation/*.txt on XAMPP | 69 mutants in 7 lists (auth 11, csrf 9, dashboard 11, errors 6, issues 9, session 10, tracking 13), 69 killed |
| 2026-11-17 | GitHub Actions | c6bca5d | the quality checks of pull request #26 (#25), [run 1](https://github.com/OudomThach2000/group-2-software-engineering/actions/runs/44036072782): php -l on 30 PHP files, php tests/run_tests.php and bash tests/mutation/mutate.sh tests/mutation/*.txt on a clean Ubuntu machine with PHP 8.2 and MariaDB 10.11 | no syntax errors; 9 scripts, 244 checks executed, 244 passed, 0 failed; 69 mutants in 7 lists, 69 killed; 47 seconds |
| 2026-11-11 | Pichponleur Pen | 7cbc589 | php tests/run_tests.php on XAMPP, on the branch of pull request #24 (#23), after importing db/schema.sql and db/seed.sql again | 10 scripts, 285 checks executed, 285 passed, 0 failed (model_test.php 41) |
| 2026-12-02 | Pichponleur Pen (AI assisted) | 39430ac | before the fix of #8 and #10, with a local PHP server: register with a taken email; 20 wrong passwords for one account and then the right one | "An account with this email already exists" (#8); every attempt was checked, and the right password logged in straight after (#10) |
| 2026-12-02 | GitHub Actions | 420cefa | the quality checks of pull request #27 (#8, #10), [run 5](https://github.com/OudomThach2000/group-2-software-engineering/actions/runs/46859728661): php -l on 34 PHP files, php tests/run_tests.php and bash tests/mutation/mutate.sh tests/mutation/*.txt on a clean Ubuntu machine with PHP 8.2 and MariaDB 10.11 | no syntax errors; 12 scripts, 332 checks executed, 332 passed, 0 failed; 89 mutants in 9 lists, 89 killed; 1 minute 4 seconds |
| 2026-12-02 | Pichponleur Pen (AI assisted) | 420cefa | migrations 002 and 003 on a Version 1 database (built from main 39430ac), then php tests/run_tests.php; then the back out statements of both migrations; PHP 8.3 and MariaDB 10.11 | the migrated users and login_attempts tables are identical to a fresh install; 12 scripts passed; after the back out, users is identical to Version 1 |
| 2026-12-02 | Pichponleur Pen (AI assisted) | 420cefa | the pages with a local PHP server: register with a new and a taken email, the activation link, login before and after activation, 5 wrong passwords and a 6th attempt, another email | the same message for both emails and one link (new email only); login refused before activation and accepted after; the link refused the second time; the lock message at the 6th attempt; the other email not locked |
| 2026-12-02 | GitHub Actions | 585c2fe | the quality checks of pull request #29 (#28), [run 8](https://github.com/OudomThach2000/group-2-software-engineering/actions/runs/46907986346): php -l on every PHP file, php tests/run_tests.php and bash tests/mutation/mutate.sh tests/mutation/*.txt on a clean Ubuntu machine with PHP 8.2 and MariaDB 10.11 | passed: 11 scripts, 319 checks, 0 failed; 78 of 78 mutants killed |
| 2026-12-03 | GitHub Actions | 7c75e71 | the quality checks of pull request #32 (#30), [run 9](https://github.com/OudomThach2000/group-2-software-engineering/actions/runs/47028372331): the same steps | passed: 10 scripts, 285 checks, 0 failed; 69 of 69 mutants killed |
| 2026-12-03 | Pichponleur Pen (AI assisted) | 7c75e71, merged locally with #27 and #29 | the Demo 2 checks (#30) with a local PHP server, PHP 8.3 and MariaDB 10.11: tests/demo2/sample_issues.php (500 issues), timing.php, phone_check.py, reliability_run.php with 1,000 operations, the same run with a planted fault in close_issue(), and the timing with 5,000 issues | 7 of 7 pages meet NFR5 (the slowest, Triage, 2.41 s on the 3G estimate); phone check 0.32 to 2.13 s, no sideways scrolling, lowest contrast 5.2:1, report flow in 3 screens; 0 failures in 1,000 operations (17 s), invariants hold; the planted fault gave 10 failures in 300 operations; with 5,000 issues Triage (about 18 s) and the worker queue (3.1 s) miss NFR5 (#31) |
| 2026-12-03 | GitHub Actions | a35452e, 148bc5c, bb6273e | the quality checks on main after the merges of #32, #29 and #27, [run 10](https://github.com/OudomThach2000/group-2-software-engineering/actions/runs/47136550834), [run 11](https://github.com/OudomThach2000/group-2-software-engineering/actions/runs/47136775149) and [run 12](https://github.com/OudomThach2000/group-2-software-engineering/actions/runs/47137026846) | all three passed |
| 2026-12-04 | Pichponleur Pen (AI assisted) | bb6273e | on a fresh database (db/schema.sql, db/seed.sql): php tests/run_tests.php and bash tests/mutation/mutate.sh tests/mutation/*.txt; PHP 8.3.6 and MariaDB 10.11.14 | 13 scripts, 366 checks executed, 366 passed, 0 failed; 98 mutants in 10 lists, 98 killed; 36 seconds |
| 2026-12-04 | Pichponleur Pen (AI assisted) | bb6273e | the Demo 2 checks on main with a local PHP server: sample_issues.php (500 issues), timing.php, reliability_run.php with 1,000 operations and phone_check.py; PHP 8.3.6 and MariaDB 10.11.14 | 7 of 7 pages meet NFR5 (Triage 2.41 s on the 3G estimate); 0 failures in 1,000 operations (13 s), invariants hold; phone check 0.32 to 2.16 s, no sideways scrolling, lowest contrast 5.2:1, report flow in 3 screens |

| 2026-12-05 | Rolando Labrador (AI assisted) | 6b95c4d + local test changes | Initial notification mutation testing (UC7, FR5) on Windows/XAMPP using tests/mutation/notify.txt | 13 applied mutants, 12 killed, 1 survived (N11: reversed notification delivery order); mutation score 92.31%; one extra unapplied entry |
| 2026-12-05 | Rolando Labrador (AI assisted) | 6b95c4d + local test changes | Added FIFO delivery regression checks to tests/notify_test.php and corrected the mutation list formatting; repeated notification mutation testing | 13 of 13 mutants killed, 0 survived, 0 unapplied; mutation score 100% |
| 2026-12-05 | Rolando Labrador (AI assisted) | 6b95c4d + local test changes | php tests/run_tests.php on Windows/XAMPP with PHP 8.0.30, after notification test improvements | All 15 test scripts passed; no remaining changes to app/src/notify.php |

Defects found and logged in GitHub Issues: #6 sample data (closed), #7 priority column (closed), #8 register page reveals registered emails (closed in v1.2, pull request #27), #9 misleading message when MySQL is down (closed in v1.1), #10 no limit on login attempts (closed in v1.2, pull request #27), #11 no anti forgery token, and logout works with a plain link (closed in v1.1), #31 Triage page and worker queue too heavy on 3G with 5,000 issues (open, deferred to the next release).


## Notification mutation testing improvement (planned v1.3)

Date: 5 December 2026
Contributor: Rolando Labrador (AI assisted)
Use case: UC7 - Notify Resident
Functional requirement: FR5
Branch: rolando-v1.3-findings

Final project-wide mutation testing on Windows/XAMPP resulted in 139 of 139 mutants killed (100%), including all 13 notification mutants. Git verification confirmed that the application source code was restored after mutation testing. These results apply to the development branch for planned v1.3 and not the original v1.2 release tag.

### Finding

The initial notification mutation testing identified a gap in the existing unit tests. Mutation N11 reversed the notification delivery order from oldest-first to newest-first, but the original tests continued to pass. Although the tests verified delivery counts, notification status, and retry behavior, they did not explicitly verify the order of delivery.

### Corrective action

Added a FIFO (First-In, First-Out) regression test to tests/notify_test.php. The test creates three notifications, records their actual delivery order through a simulated provider, and compares the observed order with the expected notification identifiers. An additional assertion verifies that no queued notifications remain after successful delivery.

Created tests/mutation/notify.txt with 13 mutation scenarios covering notification channels, recipient selection, message accuracy, queue status, batch limits, exception handling, delivery timestamps, retry behavior, delivery order, and input validation.

### Verification results

| Metric | Before improvement | After improvement |
|---|---:|---:|
| Applied notification mutants | 13 | 13 |
| Mutants killed | 12 | 13 |
| Mutants survived | 1 | 0 |
| Unapplied entries | 1 | 0 |
| Mutation score | 92.31% | 100% |

All 15 project test scripts passed after the improvement. The production notification service remained unchanged, and Git confirmed that the mutation runner restored app/src/notify.php.

The results demonstrate improved detection of notification delivery-order defects and stronger regression coverage for UC7. The mutation score applies to the 13 selected notification mutations and does not establish the absence of all possible defects.

### Individual submission branch verification

On 5 December 2026, commit 8c4f36c on rolando-notification-tests was tested separately from the Windows compatibility fixes. Twelve of thirteen notification mutations applied successfully, and all twelve were killed. N7 did not apply, possibly because of Windows CRLF line endings. No applied mutants survived. Git confirmed that no application source changes remained. Full mutation verification is pending GitHub Actions on Linux.
