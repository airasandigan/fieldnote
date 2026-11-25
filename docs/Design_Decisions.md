# Design Decisions

Every “Your call” in the student handout is answered here with reasoning.

## 1. Hashing algorithm for passwords

I use PHP’s `password_hash($password, PASSWORD_DEFAULT)` and verify with
`password_verify()`. On the current PHP version `PASSWORD_DEFAULT` selects
bcrypt with a per-password random salt. I chose it because it is built into PHP,
is deliberately slow and salted, produces a compact 60-character value that fits
in `VARCHAR(255)`, and is the algorithm the PHP manual recommends for password
storage. I did not invent my own salt or use MD5/SHA-1, because fast general
purpose hashes make offline guessing cheap. The same function is used for
security answers and OTPs; because those values are only ever compared and never
need to be shown again, a one-way hash is the correct tool. The database contains
no readable password, answer or OTP.

## 2. What makes a password weak, medium or strong?

The rules are implemented in both `php/security.php` and
`js/strength.js` so the browser and server agree:

- **Weak:** below the fixed minimum of 8 characters, missing a special character,
  or only one/two character categories. Weak cannot be submitted.
- **Medium:** at least one special character and either 8+ characters with three
  of the four categories (lowercase, uppercase, digit, symbol), or 16+ characters
  with two categories.
- **Strong:** at least one special character and 14+ characters with all four
  categories.

I used both length and variety because length resists brute force while character
variety resists dictionary and pattern guessing. A special character is mandatory:
a password made only of letters and digits is rejected even if it is long. The
8-character minimum is always enforced even if the browser is bypassed. The meter
shows the reason, not just a colour, so the user knows what to change.

## 3. Why hash security answers?

A security answer is a credential: anyone who knows it can begin a password
reset. If answers were stored as plain text, a database leak would immediately
give an attacker the answers for every account. Security answers also tend to be
personal facts that a person may reuse elsewhere. I lowercase the answer before
hashing so “Bantay” and “bantay” match, then store only the bcrypt hash. The
server compares with `password_verify()` and never displays the original answer.

## 4. Does a failed CAPTCHA count as a failed log-in?

**No.** A failed CAPTCHA does not increment the account’s consecutive-failure
count and does not trigger an alert email. The failure is logged as
`CAPTCHA_FAILED`. The reason is availability: if CAPTCHA failures counted, an
attacker who knows a username could lock that person out without ever knowing
the password, simply by submitting wrong CAPTCHA answers three times. The CAPTCHA
still protects the form from bots, and a failed CAPTCHA consumes the image so a
new one is required. The password/OTP failure path remains fully counted.

## 5. How does a verified user reach Change Password?

The reset flow stores a server-side authorization only after the security answer
and reset OTP are both accepted. It creates:

- `_reset_authorized_user_id`,
- `_reset_authorized_at` (10-minute expiry),
- `_reset_token` (a 32-byte random token, also placed in a hidden form field).

`change_password.php` refuses to render unless the session authorization and token
match. The token is checked again on POST. On success, both the authorization and
token are deleted, so reloading or going back cannot replay the reset. The
instructor can type `change_password.php` directly: without the verified session,
the page returns 403 “Access denied.” The reset authorization is separate from a
normal login session until the password is actually changed.

## 6. Is disabling the back button enough?

No. The back button is only a browser control; a user can disable JavaScript,
open the history menu, use a second tab, or request the URL again. Hiding a page
does not protect it. Fieldnote protects every protected page on the server:
`require_login()` checks `$_SESSION['user_id']`, checks the fixed 10-second idle
timeout, and loads the user fresh from the database. Logout destroys the session and the
cookie. Responses also carry `Cache-Control: no-store`, so the browser cannot
serve a cached dashboard after logout. The back button may still show a cached
“document not available” shell, but the server will not return private content.

## 7. Should the database account be allowed to delete log rows?

**No.** The application account should have `SELECT` and `INSERT` on
`activity_log`, but no `UPDATE` or `DELETE`. In this local demo the application
uses a PDO user with ordinary rights, so I added two MySQL triggers,
`activity_log_no_update` and `activity_log_no_delete`, that raise an error for any
UPDATE or DELETE. The application code contains no update/delete path for the log
table, and there is no admin dashboard or log-editing interface. A production
deployment should use a dedicated database account with only the required
privileges, keep an external backup/archive, and rotate the log through an
append-only archive process rather than deleting rows.

## 8. How would the monitoring script run automatically?

On Windows I would open **Task Scheduler**, create a task with a 15-minute
trigger, and run:

```text
Program: C:\xampp\php\php.exe
Arguments: C:\xampp\htdocs\testnote\scripts\monitor.php
Start in: C:\xampp\htdocs\testnote
```

On Linux the equivalent cron line is:

```cron
*/15 * * * * /usr/bin/php /var/www/testnote/scripts/monitor.php >> /var/log/fieldnote-monitor.log 2>&1
```

The script is CLI-only (`PHP_SAPI !== 'cli'` returns 404), and `.htaccess` also
blocks the `scripts/` directory from the browser. Running it by hand is enough for
the live demo; scheduling keeps the security flags current without a person watching.

## 9. Can a JavaScript file really be hidden?

No. A `<script src="js/register.js">` request is the same HTTP request as a person
typing `js/register.js` into the address bar; the server cannot reliably tell the
two apart. If the file were truly hidden, the page would break. Fieldnote serves
the JavaScript it needs, blocks internal PHP/scripts/vendor paths with `.htaccess`
(returns 404), and explains the limitation rather than pretending otherwise. The
real protection is that the JavaScript contains no secrets: validation is
duplicated on the server, the CSRF token is in the session, the encryption key and
SMTP password are in the private config, and the database credentials are outside
the web root. A person who reads the JavaScript learns the user interface rules,
not a way to bypass the server.

## 10. SMTP and local mail

The handout allows Mailpit/MailHog when the lab network blocks email. The private
config has a `mail.driver` setting:

- `file` — writes a complete `.eml` file to the private storage directory and a
  one-line entry to `mail.log`; `scripts/mailbox.php` reads it in the terminal.
- `smtp` — uses the vendored PHPMailer with the SMTP host, port, username, App
  Password and `tls`/`ssl` setting from the private config.
- `mail` — uses PHP’s configured mail transport.

If SMTP delivery fails, the code falls back to the private `.eml` mailbox so the
demo is not blocked. The SMTP password is never in the repository, never in
JavaScript, and never in a page.
