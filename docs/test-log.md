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

Defects found and logged in GitHub Issues: #6 sample data (closed), #7 priority column (closed), #8 register page reveals registered emails (closed in v1.2, pull request #27), #9 misleading message when MySQL is down (closed in v1.1), #10 no limit on login attempts (closed in v1.2, pull request #27), #11 no anti forgery token, and logout works with a plain link (closed in v1.1).