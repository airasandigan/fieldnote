# Self-Test Checklist

Run every test before the demo. The last column records the result in this build.

| Done | Test | Expected | Result |
|---|---|---|---|
| ☐ | Open the database. Can you read any password, answer, OTP or journal entry? | No | Password/answer/OTP are hashes; journal entry bodies are `v1:` AES-GCM ciphertext. |
| ☐ | Turn JavaScript off and register with bad input. Does the server catch it? | Yes | Every expected server message matched its field in a direct POST. |
| ☐ | Enter `juan` as First Name or a birthdate under 18. Accepted? | No | Name and birthdate errors appear under their own fields. |
| ☐ | Register with `Password123` (no special character). Accepted? | No | “Password must include at least one special character.” |
| ☐ | Fail log-in 3 times, reload, clear cookies and re-enable the button. Can you get in? | No | Lockout is stored in `users.locked_until`; server checks it before the password. |
| ☐ | Did the alert email arrive, with time, IP and browser? | Yes | Lockout alert delivered to the local mailbox with PHT time, IP and user agent. |
| ☐ | At the OTP step, type your user page’s URL. Does it open? | No | No session is created before OTP; protected pages redirect to login. |
| ☐ | Type the Change Password URL directly. Does it open? | No | Returns 403 without the verified reset session. |
| ☐ | Enter a wrong OTP 3 times, then the right one. Does the right one work? | No | OTP row is consumed after three wrong attempts; correct code is rejected. |
| ☐ | Wait past your OTP expiry. Does the old code work? | No | Expired OTP is rejected and marked consumed. |
| ☐ | Type `' OR '1'='1` as the username. Any SQL error, or a log-in? | No | Generic invalid message, no SQL error, no log-in. |
| ☐ | Type `<script>alert(1)</script>` as a username at log-in, then inspect the activity log. Does an alert pop up? | No | The value is stored as data and never executed in the interface. |
| ☐ | Delete the CSRF token or the CAPTCHA with the browser tools and submit. Accepted? | No | Missing token returns 403 and logs `CSRF_REJECTED`. |
| ☐ | Wrong username vs. wrong password: are the messages identical? | Yes | Both show “Invalid username or password.” |
| ☐ | Change your password to the current one. Accepted? | No | “You cannot reuse a recent password.” |
| ☐ | Leave a page idle past your timeout. Still logged in? | No | Server-side 10-second timeout; forced old session redirected to `login.php?timeout=1`. |
| ☐ | Open `admin.php` or `admin_data.php` in the browser. Does an admin page exist? | No | 404; the system has no admin account or admin dashboard. |
| ☐ | Open `scripts/monitor.php` in the browser. Does it run? | No | 404; the file is also CLI-only. |
| ☐ | Is there any button or code path that edits or deletes a log row? | No | No app path; MySQL triggers reject UPDATE/DELETE. |
| ☐ | Search your Git history for your passwords and keys. Found? | No | Real config is outside the web root; `.gitignore` excludes it. |
| ☐ | Does the countdown match the fixed seconds exactly? | Yes | Lockout shows 15 seconds exactly; the configuration is one 3-attempt lockout. |

## Extra checks

- [x] Registration validation works with JavaScript disabled.
- [x] Registration wizard shows Personal → Account → Questions → Finish; CAPTCHA and Privacy Notice are on the last step.
- [x] Continue blocks an invalid step; a server error re-opens the step that contains it.
- [x] CAPTCHA is verified on the server; a wrong CAPTCHA does not increment the password failure counter.
- [x] Lockout triggers at 3 consecutive failures for 15 seconds; the counter resets after the lockout expires.
- [x] The inline error adds “2 attempts left…” after the first failure and “1 attempt left…” after the second.
- [x] IP threshold blocks after 10 failures in 10 minutes.
- [x] Webcam/microphone permissions denied by `Permissions-Policy`.
- [x] `X-Frame-Options: DENY` and `X-Content-Type-Options: nosniff` on every page.
- [x] Directory listing disabled; internal `php/`, `scripts/`, `vendor/` return 404.
- [x] No admin account or admin dashboard exists.
- [x] Monitoring script detects IP over threshold, account targeted, OTP guessing and off-hours log-in.
- [x] Duplicate flags are not written for the same pattern + target + day.
