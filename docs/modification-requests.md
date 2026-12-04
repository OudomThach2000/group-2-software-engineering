# Modification requests

The register of maintenance requests since Version 1 (Demo 1, 8 October 2026). The maintenance lead updates it at each triage and each merge (see `docs/maintenance-plan.md`). Estimates are the triage estimates; the assignee may change them in the impact analysis.

| # | Request | Category | Severity | Received | Decision | Release | Owner | Estimate | Actual | Status |
|---|---|---|---|---|---|---|---|---|---|---|
| 8 | Register page reveals which emails are registered | Preventive | Medium | 17 Oct | Accepted, rerouted to development: changing the message cannot close the leak; the fix needs email activation | v1.2 | Pichponleur (from Sethouday on 2 Dec; Sethouday reviews) | 7 h | one session with AI help, together with #10 (not effort data) | Closed (pull request #27) |
| 9 | Report page shows a developer message when MySQL is down (the dashboard has the same kind of message) | Corrective | Medium | 17 Oct | Accepted | v1.1 | Pichponleur | 1 h | 0.5 h | Closed (pull request #14) |
| 10 | Login has no limit on failed attempts | Preventive | Medium | 23 Oct | Accepted, deferred: needs a new table, and should be tested together with #8 | v1.2 | Pichponleur (from Sethouday on 2 Dec; Sethouday reviews) | 3 h | one session with AI help, together with #8 (not effort data) | Closed (pull request #27) |
| 11 | Forms have no anti forgery token, and logout works with a plain link | Preventive | Medium | 23 Oct | Accepted | v1.1 | Pichponleur, Sethouday | 3 h | 1 h, plus Sethouday's fix a2aec04 | Closed (pull request #15) |
| 12 | Retire `db/migrations/001_add_issue_priority.sql` | Perfective | Low | 23 Oct | Accepted once every member confirms a current database | v1.1 | Pichponleur | 0.5 h | 0.25 h | Closed (pull request #16) |
| 13 | Correct the Owner headers of `notify.php`, `notify_test.php`, `run_tests.php` and `send_notifications.php` | Perfective | Low | 23 Oct | Accepted | v1.1 | Pichponleur | 0.5 h | 0.25 h | Closed (pull request #17) |
| 18 | SCM roles, items, branches, releases and measures in section 6 of the plan | Perfective | Low | 31 Oct | Accepted | v1.2 | Pichponleur | 0.5 h | 0.25 h | Closed (pull request #19) |
| 21 | Process definitions, the change process diagram and the counting rules in `docs/process.md` | Perfective | Low | 3 Nov | Accepted | v1.2 | Pichponleur | 1 h | 0.5 h | Closed (pull request #22) |
| 25 | Quality checks on every pull request (`.github/workflows/quality.yml`) and the quality assurance plan (`docs/quality-plan.md`) | Perfective | Low | 17 Nov | Accepted | v1.2 | Pichponleur | 1 h | 1 h | Closed (pull request #26) |
| 23 | Model inventory (`docs/models.md`), lifecycle and invariant checks (`tests/model_test.php`), and sample data that follows the lifecycle | Perfective | Low | 11 Nov | Accepted | v1.2 | Pichponleur | 1 h | 1 h | Closed (pull request #24) |
| 28 | Reopen step: a supervisor sends a Resolved issue back to its worker when the problem persists (Figure 7.10) | Perfective | Medium | 2 Dec | Accepted: the design and the glossary have the step, the code does not (`docs/models.md`, known gaps) | v1.2 | Pichponleur (Oudom reviews) | 2 h | one session with AI help (not effort data) | Closed (pull request #29) |
| 30 | Demo 2 checks: timing with 500 issues, reliability run of 1,000 operations, phone check and the think aloud kit (proposal 9.2 and 9.3) | Perfective | High | 3 Dec | Accepted | v1.2 | Pichponleur (Oudom reviews) | 4 h | one session with AI help (not effort data) | Closed (pull request #32) |
| 31 | Triage page and worker queue list every open issue: too heavy on 3G with 5,000 issues | Perfective (performance) | Low | 3 Dec | Deferred: it appears only far beyond today's data; with 500 issues every page meets NFR5 | after v1.2 | Oudom | 3 h | | Open |

v1.1 was reviewed and merged on 26 October 2026 (main ebf634f) and is tagged `v1.1`.

v1.2 (Version.2) holds #8, #10, #28 and #30, reviewed and merged on 3 December 2026 (main bb6273e). The tags `v1.2` and `Version.2` go on the release commit after the audit.
