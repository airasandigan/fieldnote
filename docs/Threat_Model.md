# Threat Model

Each row links an attack to the weakness it exploits, the defence built into
Fieldnote, the part of the CIA triad it mainly protects, and how the defence was
tested.

| # | Threat | Vulnerability | Countermeasure | CIA | How I tested it |
|---|---|---|---|---|---|
| 1 | Attacker injects SQL | User input joined into SQL | PDO prepared statements for every query | C, I | Username `' OR '1'='1` returned “Invalid username or password.”, no SQL error, no log-in. |
| 2 | Attacker injects script | Log/username data printed raw | `htmlspecialchars` in PHP; `textContent` in JavaScript | C, I | Username `<script>alert(1)</script>` is stored as data and never executed in the interface. |
| 3 | Forged form submission | Browser sends a POST without a valid token | Per-session CSRF token checked on every POST | I | Removed the token; server returned 403 and logged `CSRF_REJECTED`. |
| 4 | Username enumeration | Different messages for unknown user and wrong password | Identical “Invalid username or password.” message; forgot flow shows a plausible question set for unknown usernames | C | Compared wrong username and wrong password side by side. |
| 5 | Brute force from one network | Unlimited attempts from one IP | 10 failures in 10 minutes blocks the IP for 10 minutes | C, A | Submitted 10 failures; the next request was blocked for 600 seconds and logged `IP_BLOCKED`. |
| 6 | Session theft / fixation | Long-lived or predictable session | Regenerate ID after login; HttpOnly; SameSite=Lax; 10-second idle timeout; logout destroys session | C, I | Forced an old `last_activity`; the dashboard redirected to `login.php?timeout=1`. |
| 7 | Password reuse | User returns to an old password | Last three password hashes refused | I | Changed password, ran recovery again, attempted the current password; “You cannot reuse a recent password.” |
| 8 | Automated registration | Bots fill every visible field | Hidden `company_website` honeypot; filled value is refused silently | I | Filled the hidden field; no account created, neutral success shown. |
| 9 | No accountability | Attacks leave no evidence | Append-only activity log with event, username, user ID, IP, user agent, details, time | C, I, A | Checked required events directly in MySQL. |
| 10 | Information leak through errors | PHP/SQL errors displayed | `display_errors=0`; errors logged outside the web root; generic error page | C | Sent broken input; no PHP or SQL path/error appeared. |
| 11 | Secret leak through Git | Credentials committed | Config outside web root; `config.sample.php` has fakes; `.gitignore` lists private files | C | Checked that the real config is at `C:\xampp\fieldnote-config\config.php`, not in htdocs. |
| 12 | Clickjacking / MIME sniffing | Missing browser headers | `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, CSP, Referrer-Policy | I | Inspected response headers in the browser network tab. |
| 13 | Database theft | Journal entry bodies stored as plain text | AES-256-GCM with random IV and authentication tag; key outside web root | C | Read the `notes` table; the entry bodies are unreadable `v1:` ciphertext. |

## Additional threats covered by the design

| Threat | Countermeasure | CIA |
|---|---|---|
| Stolen password used alone | Email OTP is required before any session is created | C, I |
| OTP brute force | Six digits from `random_int`; hashed; three wrong attempts cancel; 5-minute expiry; single use | C, I |
| Resend abuse | 60-second cooldown and three resends per 15 minutes | A |
| Password reset URL guessed | Change Password requires a verified session and a one-time token; direct visit is 403 | C, I |
| Log tampering | Application never updates/deletes; MySQL triggers reject UPDATE and DELETE | I |
