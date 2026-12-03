# Usability test: thinking aloud on a phone (NFR1)

Section 9.2 of the proposal plans this test for Demo 2: "watch three people use the system on a phone while thinking aloud". It checks the usability goal in `docs/quality-plan.md` for residents with a basic smartphone (NFR1): a first time user submits a report in no more than 3 screens and in under 2 minutes, without help. It also shows problems with the Khmer and English wording (NFR2). Owner: Pichponleur Pen, for Version.2 (#30).

`tests/demo2/phone_check.py` checks the parts of NFR1 that a machine can check (no sideways scrolling at 320 px, text contrast of at least 4.5:1, and the 3 screens of the report flow). This test checks what only people can: whether a new user understands what to do.

## 1. Participants and roles

- Three adults who have never used the system and are not in our team, for example a relative, a friend or a student from another course. At least one should prefer Khmer.
- Each one uses their own phone and the browser they usually use.
- A facilitator reads the script, starts and stops the clock, and does not help. A second member takes notes, if one is free.
- We write P1, P2 and P3, never names. We do not record faces or voices. Each person agrees before the session starts and may stop at any time.

## 2. Before the sessions

1. On a laptop on the same Wi-Fi as the phones, import `db/schema.sql` and `db/seed.sql`, then run `php tests/demo2/sample_issues.php`, so the site looks as if it is in use.
2. Serve the site to the network: `php -S 0.0.0.0:8000 -t app/public`. Find the laptop's address (on macOS, `ipconfig getifaddr en0`) and open `http://<address>:8000` on a phone to check that it works.
3. Have this sheet ready, on paper or on a second screen, and a stopwatch.
4. After the last session, import `db/schema.sql` and `db/seed.sql` again, so the participants' reports and accounts are deleted.

## 3. Script (read it as written)

"Thank you for helping us. We are testing the website, not you, so there are no wrong answers. Please say aloud what you see, what you are trying to do and what you expect to happen. I cannot help you during the tasks, but you can stop at any time. It takes about ten minutes."

Start each task on the home page. Read the task, then start the clock.

| Task | What the facilitator says | It ends when |
|---|---|---|
| T1 Report (UC1) | "There is a streetlight that does not work on your street. Use this website to report it, and keep the reference you get." | The confirmation with the tracking reference is on the screen. |
| T2 Track (UC2) | "Two days have passed. Find out what is happening with your report." | The tracking page of their reference is on the screen. |
| T3 Account (UC6, if there is time) | "Create an account, so that you can see all your reports in one place, then log in." | They are logged in. The activation link is written to `app/logs/notifications.log` on the laptop; when they wait for the email, send the link to their phone in a chat message, as if it were the email. |

After each task, ask: "How easy was that, from 1 (very hard) to 7 (very easy)?" At the end, ask: "What was the most confusing moment?"

## 4. What to write down

For each task: whether it was completed without help, with a hint or not at all; the time in seconds; the number of screens (count each new page); where the person hesitated or tapped the wrong place; and what they said, in their own words.

## 5. Pass criteria

- T1: every participant completes it without help, in at most 3 screens and in under 2 minutes (`docs/quality-plan.md`).
- T2: every participant completes it without help.
- A problem that two or more participants meet is opened as a GitHub issue (Problem report template) and fixed or planned. Every session is recorded as a row in `docs/test-log.md`.

## 6. Record sheet

| | P1 | P2 | P3 |
|---|---|---|---|
| Date and facilitator | | | |
| Phone and browser | | | |
| Language used (English or Khmer) | | | |
| T1 completed (without help, with a hint, no) | | | |
| T1 time (seconds) | | | |
| T1 screens | | | |
| T1 ease (1 to 7) | | | |
| T2 completed | | | |
| T2 time (seconds) | | | |
| T2 ease (1 to 7) | | | |
| T3 completed | | | |
| T3 time (seconds) | | | |
| T3 ease (1 to 7) | | | |
| Hesitations and wrong taps | | | |
| What they said | | | |
| Most confusing moment | | | |

## 7. Results

To be filled in after the three sessions: how many participants met each criterion, the median time and ease of each task, the problems found and the issues opened for them.
