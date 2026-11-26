# Fieldnote — Personal Daily Journal

**IT 107 · Information Assurance and Security 1 — Final Laboratory Project**

Fieldnote is a secure personal journal. A person registers with their name,
birthdate, email, username and password, chooses three different security
questions, verifies the account by email OTP, signs in with a password + CAPTCHA
+ email OTP, and writes notes
about their day, thoughts, memories or plans. The system includes progressive
lockout, per-IP blocking, security-alert emails, password recovery with a
one-time reset authorization, an append-only activity log and a command-line
monitoring script. There is no admin account or admin dashboard.

The old `lab_test.php` password-guessing tool has been removed. The system is now
the monitored, defended application rather than a tool that attacks itself.

---

## 1. Quick start (XAMPP on Windows)

1. Start **Apache** and **MySQL** from the XAMPP Control Panel.
2. Make sure PHP's GD extension is enabled (CAPTCHA):

   ```ini
   ; C:\xampp\php\php.ini
   extension=gd
   ```

3. Check that the private configuration exists:

   ```text
   C:\xampp\fieldnote-config\config.php
   ```

   It is deliberately **outside** `C:\xampp\htdocs`. If it is missing, copy
   `config.sample.php`, fill in the values, and move it there (or set the
   `FIELDNOTE_CONFIG` environment variable).

4. Create the database, tables, triggers and demo data:

   ```powershell
   C:\xampp\php\php.exe C:\xampp\htdocs\testnote\scripts\install.php
   ```

5. Run the monitoring script once to scan the log and write security flags:

   ```powershell
   C:\xampp\php\php.exe C:\xampp\htdocs\testnote\scripts\monitor.php
   ```

6. Open:

   ```text
   http://localhost/testnote/
   ```

### Demo accounts

| Username | Password | Email inbox |
|---|---|---|
| `jdelacruz` | `Fieldnote#2026` | `juan.delacruz@example.com` |
| `mreyes01` | `Patient#2026` | `maria.reyes@example.com` (currently locked for the demo) |

The demo accounts use these three questions:

| Code | Question | Answer |
|---|---|---|
| Q8 | What dish did you cook for the first time? | `bantay` |
| Q3 | Who was your favorite teacher in high school? | `carlos` |
| Q5 | What street did you live on in Grade 1? | `sampaguita` |

Real registrants choose their own three different questions from the bank. Every
account still needs its email OTP. In the local demo the email driver writes
`.eml` files to `C:\xampp\fieldnote-storage\mail`; it does **not** send to Gmail
or another external inbox while `mail.driver` is `file`.

When the `file` mail driver is active, every OTP screen shows an **Open the local
mailbox** link. That page is localhost-only and protected by the random
`mailbox.token` in the private config. With the `smtp` driver active, Gmail
delivery is used and the local mailbox notice is hidden. The latest local code
is always at `mailbox.php?token=...&view=latest`.

You can also read messages in the terminal:

```powershell
C:\xampp\php\php.exe C:\xampp\htdocs\testnote\scripts\mailbox.php
C:\xampp\php\php.exe C:\xampp\htdocs\testnote\scripts\mailbox.php --show=latest
```

To deliver OTPs to a real email account, change `mail.driver` in the private
config to `smtp` and fill in the SMTP host, port, username, App Password and
secure mode. For Gmail use `smtp.gmail.com`, port `587`, secure `tls`, your Gmail
address as the username, and a Google **App Password** (not your normal Gmail
password). PHPMailer is already vendored in `vendor/phpmailer`. Never commit the
App Password.

---

## 2. Fixed security settings

These exact class-wide values are used everywhere and are configured in
`C:\xampp\fieldnote-config\config.php`:

| Setting | Value |
|---|---|
| Min username length | **6** |
| Max username length | **20** |
| Min password length | **8** |
| Max password length | **64** |
| Max length of each name field | **50** |
| Failed log-ins before “Forgot Password?” appears | **2** |
| Lockout (after 3 failures) | **15 seconds** |
| OTP expiry | **5 minutes** |
| Idle session timeout | **10 seconds** |
| IP block threshold (failures in 10 minutes, any account) | **10** |
| Authentication questions | **the user picks 3 different questions from the bank** |
| CAPTCHA | **kept on Registration, Log-in and Forgot Password** |

The project uses the fixed settings above.

---

## 3. Registration fields

The system is a **Personal Daily Journal**. Registration is deliberately simple:
the user creates an account and can start writing immediately.

Registration is presented as a four-step wizard: **Personal details → Account →
Security questions → Finish**. The last step holds the CAPTCHA and Privacy Notice
consent, so the account is only created after both are completed. Continue/Back
buttons move between steps, and a failed server check re-opens the step that
contains the error.

| Section | Field | Required | Rule |
|---|---|---|---|
| Personal | First Name | Yes | 2–50 letters/spaces, Title Case, no digits or special characters |
| Personal | Last Name | Yes | 2–50 letters/spaces, Title Case, no digits or special characters |
| Personal | Birthdate | Yes | Valid date, not in the future, at least 18 years old |
| Personal | Age | Read-only | Calculated automatically from Birthdate |
| Account | Email | Yes | Valid, max 100, lowercase, unique |
| Account | Username | Yes | 6–20 letters/digits, starts with a letter, unique |
| Account | Password | Yes | Minimum 8, maximum 64, at least one special character, Weak cannot be submitted |
| Account | Re-enter Password | Yes | Must match |
| Security | Three questions | Yes | Three **different** questions from Q1–Q8 |
| Security | Three answers | Yes | 2–50 letters/spaces; hashed and lowercased |
| Bot check | CAPTCHA | Yes | Server-verified image CAPTCHA |
| Privacy | Consent checkbox | Yes | RA 10173 consent, timestamp stored |

There is no address or separate journal-profile section. The journal entries
themselves are the content of the system.

### Encryption at rest

Journal entry **bodies** are encrypted with AES-256-GCM using a random 12-byte IV
and an authentication tag. Journal entries are visible only to their owner.
The body is decrypted only when its owner opens the journal.

The complete proposal is in `docs/System_Proposal.md`.

---

## 4. What is implemented

### Registration
- Four-step wizard: Personal details, Account, Security questions, Finish.
  CAPTCHA and Privacy Notice consent stay on the last step.
- First Name and Last Name follow the name rules and are stored in Title Case.
- Birthdate is validated; Age is recalculated on the server and is read-only.
- Email is lowercase, max 100, unique and validated.
- Username is letters/digits, starts with a letter, 6–20 characters, unique, and
  checked live while typing.
- Password and re-enter password; server-side Weak/Medium/Strong rule; min 8.
- The registrant chooses **three different questions** from the Q1–Q8 bank.
  Answers are 2–50 letters/spaces, lowercased and hashed.
- Privacy Notice, required consent checkbox, consent timestamp.
- Honeypot registration field; a filled honeypot is refused silently.
- CAPTCHA on registration, login and forgot password, verified on the server.
- Registration OTP with 5-minute expiry, hashed code, attempt counter,
  60-second resend cooldown and three-resend limit per 15 minutes.

### Sign-in and lockout
- Two steps: password + CAPTCHA, then email OTP. No session is created before
  the OTP is accepted.
- Wrong credentials return **“Invalid username or password.”** Unknown usernames
  get only that message. For an existing account it adds the remaining count:
  **“2 attempts left before a 15-second lockout.”** after the first failure and
  **“1 attempt left…”** after the second.
- Lockout after **3 consecutive failures** for **15 seconds**. When the lockout
  expires, the counter resets and the user gets three fresh attempts.
- The remaining count appears inline with the error after each failure:
  **“2 attempts left”**, then **“1 attempt left”**; the third failure locks the
  account.
- Both the Log-in button and the “Please register here” link are disabled while
  locked.
- The sign-in page always shows **“I forgot my password”**. After **2** failures
  the label changes to the handout’s **“Forgot Password? Reset Here”** prompt.
- Successful password + OTP resets the failure counter and alert tier.
- Per-IP threshold: **10 failures in 10 minutes** across any account blocks the
  IP for 10 minutes.

### Email OTPs
- Six digits from `random_int`, stored hashed (`password_hash`).
- Purpose (`register`, `login`, `reset`), expiry and attempt counter.
- **5-minute** expiry; the email states the expiry time.
- Three wrong entries cancel the code; the correct code then also fails.
- Single use; a new code cancels the previous one.
- The OTP step cannot be skipped by typing a URL.

### Alerts and recovery
- Alert email when the account is locked after 3 failed attempts.
- Alert email after a successful password change.
- Alert content: attempts, PHT date/time, IP, browser/device, reset link. Never
  the attempted or real password.
- Forgot Password: identify + CAPTCHA, see only the account’s three chosen
  questions, answer + re-enter, reset OTP, then Change Password.
- Change Password requires the verified session + one-time token; a direct visit
  is refused.
- The last three password hashes are checked and reuse is refused.
- Success message: “Successfully Change Password.” Mismatch: “Mismatch Password.”

### Monitoring
- There is **no admin account and no admin dashboard**.
- `scripts/monitor.php` detects all four patterns and writes deduplicated flags
  to `security_flags`: IP over threshold, account targeted, OTP guessing and
  off-hours log-in. It also prints a summary report to the terminal.
- Activity log is append-only at application and database level (triggers reject
  UPDATE and DELETE). Security events can be inspected directly in MySQL if
  needed.

### UI motion

- First visit in a browser tab opens with a **3D book**: the front cover swings
  open, three paper pages flip in sequence, and the open book fades to reveal the
  page.
- The page, forms, cards and dashboard panels then fade/slide into place with
  staggered timing.
- The intro runs once per tab so failed logins and normal navigation do not
  replay it.
- `prefers-reduced-motion` disables the book and entrance motion.

### The 13 required protections

| # | Protection | Where |
|---|---|---|
| 1 | SQL injection | Every query is a PDO prepared statement. |
| 2 | XSS | `e()` / `htmlspecialchars` for HTML, `textContent` in JavaScript. |
| 3 | CSRF | Session token on every POST form and JSON endpoint. |
| 4 | Username enumeration | Identical login messages; forgot flow does not reveal existence. |
| 5 | IP blocking | `ip_blocks`, 10 failures in 10 minutes, 10-minute block. |
| 6 | Session hardening | Regeneration, HttpOnly/SameSite, 10-second idle timeout, logout destroys. |
| 7 | Password history | Last three hashes refused on change. |
| 8 | Honeypot | Hidden `company_website` field, silent refusal. |
| 9 | Activity log | Every required event with time, IP, user agent and details. |
| 10 | Error handling | `display_errors=0`, log outside web root, generic error page. |
| 11 | Secrets | Config outside web root; sample committed; `.gitignore`. |
| 12 | Security headers | `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, CSP, etc. |
| 13 | Encryption at rest | AES-256-GCM for journal entry bodies, random 12-byte IV + tag. |

### Project structure

```text
testnote/
├── change_password.php       One-time reset completion
├── check_username.php        Live username availability
├── captcha.php               PHP GD image CAPTCHA
├── dashboard.php             Protected journal + notes API
├── forgot_password.php       Forgot Password flow
├── index.php                 Public home
├── login.php                 Password + CAPTCHA, then OTP
├── logout.php                Destroys the session
├── mailbox.php               Localhost-only, token-protected local inbox
├── privacy.php               RA 10173 Privacy Notice
├── register.php              Registration + server validation
├── session_ping.php          Idle keep-alive
├── verify.php                Registration OTP
├── css/style.css             All styles (no inline styles)
├── js/                       notebook-intro.js, common.js, strength.js,
│                             register.js, login.js, forgot.js, otp.js,
│                             change.js, dashboard.js
├── php/                      bootstrap, db, security, validation, activity,
│                             otp, mailer, layout
├── scripts/
│   ├── install.php           Schema + demo data installer (CLI only)
│   ├── migrate_profile_fields.php  Add name/birthdate/age to an existing DB
│   ├── monitor.php           Four-pattern monitoring script (CLI only)
│   ├── test_mail.php         Real SMTP delivery test (CLI only)
│   └── mailbox.php           Local .eml reader (CLI only)
├── sql/                      SQL dump and schema-only dump
├── docs/                     Proposal, threat model, design decisions,
│                             privacy note, error mapping, journal, demo guide
├── vendor/phpmailer/         Vendored PHPMailer 6.9.3
├── config.sample.php         Fake values only, safe to commit
└── .htaccess                 No listing, security headers, internal paths 404
```

`config.php`, `vendor/`, logs, local mail and the error log are listed in
`.gitignore`. The real config lives in `C:\xampp\fieldnote-config\config.php`.

---

## 5. Useful commands

```powershell
# Rebuild the database and demo data (DESTRUCTIVE; local demo only)
C:\xampp\php\php.exe C:\xampp\htdocs\testnote\scripts\install.php

# Run the monitoring script
C:\xampp\php\php.exe C:\xampp\htdocs\testnote\scripts\monitor.php

# Read the local mailbox
C:\xampp\php\php.exe C:\xampp\htdocs\testnote\scripts\mailbox.php
C:\xampp\php\php.exe C:\xampp\htdocs\testnote\scripts\mailbox.php --show=latest

# Test real SMTP delivery (after setting mail.driver to smtp)
C:\xampp\php\php.exe C:\xampp\htdocs\testnote\scripts\test_mail.php sandiganaira@gmail.com

# Check syntax of every project PHP file
Get-ChildItem C:\xampp\htdocs\testnote -Recurse -Filter *.php |
  Where-Object { $_.FullName -notmatch '\\vendor\\' } |
  ForEach-Object { C:\xampp\php\php.exe -l $_.FullName }
```

### Schedule the monitoring script every 15 minutes

Open **Task Scheduler → Create Basic Task**, set a 15-minute trigger, and use:

```text
Program/script: C:\xampp\php\php.exe
Add arguments:  C:\xampp\htdocs\testnote\scripts\monitor.php
Start in:       C:\xampp\htdocs\testnote
```

The script is CLI-only and is also blocked from the browser by `.htaccess`.

---

## 6. Demo-day walkthrough

1. Register with one bad input (e.g. `juan@` as email or a short password) and
   show the exact field error under that field.
2. Pick three different security questions and complete registration. Enter the
   registration OTP from the local mailbox (or real inbox).
3. Sign in with password + CAPTCHA, then the email OTP.
4. Fail the password once; show the inline message with **2 attempts left**.
   Fail again; show **1 attempt left**. Fail the third time; show the
   **15-second** countdown and the alert email. Reload to show the lockout is
   still enforced.
5. Show the Forgot Password link after **2** failures.
6. Recover the account with one of the three chosen questions and the reset OTP;
   open Change Password, show `Mismatch Password.`, then change successfully.
7. Run `php scripts/monitor.php` in a terminal and show the four-pattern report
   and the flags stored in `security_flags`.

Additional documentation is in `docs/`.
