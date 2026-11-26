# Demo Script (20 minutes)

## Before the demo

1. Start Apache and MySQL.
2. Run `scripts/install.php` and `scripts/monitor.php`.
3. Keep two windows open: a terminal for `scripts/mailbox.php` and a browser.
4. Have the privacy notice ready in another tab, but no AI tools, notes or
   unrelated tabs.
5. Confirm the fixed security settings in the private config and that GD is enabled.

## Part 1 — Live demo (6 minutes)

1. **Bad registration.** Open `register.php` and work through the four steps:
   Personal details, Account, Security questions, Finish. Enter `juan` as First
   Name, `JUAN` as Last Name, a birthdate under 18, `juan@` as email, `1abc` as
   username, `password123` as password (no special character), choose the same
   question twice, and leave the consent box unticked. Use **Continue** and point
   out that validation blocks each step until it is fixed. The CAPTCHA and
   privacy notice are on the last step.
2. **Good registration.** Fix the fields, choose three different security
   questions, solve the CAPTCHA, tick the privacy box and submit. Read the
   registration OTP from the local mailbox (or real inbox) and verify.
3. **Sign-in.** Enter username + password + CAPTCHA. Read the sign-in OTP and
   verify. Show that the dashboard opens only after the OTP.
4. **Lockout.** Log out, fail the password once. Point out the inline message:
   **2 attempts left** before a 15-second lockout. Fail again and show **1
   attempt left**. Fail the third time; show the 15-second countdown, the
   disabled button and the “Please register here” link. Show the alert email with
   time, IP and browser. Reload; the server still blocks.
5. **Forgot/Change Password.** Point out the permanent **I forgot my password**
   link (after two failures it becomes “Forgot Password? Reset Here”). Identify
   the account, answer one of the three chosen questions, enter the reset OTP,
   show a mismatch message, then change successfully. Show the password-changed
   alert email.
6. **Monitoring.** Run `php scripts/monitor.php` and show the four-pattern report.
   Show the new rows in `security_flags` with a MySQL query. Point out that the
   `<script>` username from the XSS test is stored as data in `activity_log`.

## Part 2 — Explanation (6 minutes)

Be ready to explain four code sections in your own words:

- `php/validation.php` — how the account fields, chosen questions and answers are validated.
- `php/activity.php` — failure counting, tiers, IP threshold and alert emails.
- `php/otp.php` — hashing, expiry, three attempts, single use and resend rules.
- `php/security.php` — CSRF, session hardening, AES-GCM and the CAPTCHA.

## Part 3 — Additional requirement (8 minutes)

Build the new requirement while the instructor watches. Use the same patterns:
validate on the server, escape output, prepare queries, add CSRF where needed,
log the security-relevant event, and update the documentation.

## Closing checklist

- No secret is visible in the browser, JavaScript or Git.
- The monitoring script is run by hand.
- All test accounts and inboxes are available.
- The database dump and documentation are in the submission package.
