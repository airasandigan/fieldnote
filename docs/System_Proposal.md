# System Proposal

## System name

**Fieldnote — Personal Daily Journal**

## Who uses it

Individuals who want a private place to write about their day, thoughts,
memories, plans or anything they want to remember. The system has no admin
account or admin dashboard; security events are recorded in the append-only
activity log and can be scanned with the command-line monitoring script.

## What it stores

- Personal details: first name, last name, birthdate and computed age.
- Account: email address, username and a hashed password.
- Account recovery: three chosen security questions with hashed answers, hashed
  OTPs and the consent timestamp.
- Journal content: the entries the owner chooses to write. Entry bodies are
  **encrypted at rest** with AES-256-GCM.
- Security records: sign-in events, OTP events, lockouts, IP blocks and alerts.

## Why the account needs protecting

A journal can contain private thoughts, personal memories, plans and information
about other people. Unauthorised access would expose personal information. The
account therefore needs strong authentication, lockout, email alerts and an
audit trail.

## Sensitive field to encrypt (protection 13)

**Journal entry body** — every entry body is encrypted with AES-256-GCM using a
random 12-byte IV and an authentication tag. The key is kept in the private config
outside the web root. The body is decrypted only when its owner opens the journal.

## Registration fields

Registration is split into four steps: **Personal details**, **Account**,
**Security questions**, and **Finish**. CAPTCHA and Privacy Notice consent are
kept on the final step. Each step is validated before the user can continue.

| Field | Kind | Required? | Rule |
|---|---|---|---|
| First Name | text | Required | 2–50 letters/spaces, Title Case, no digits/special characters |
| Last Name | text | Required | 2–50 letters/spaces, Title Case, no digits/special characters |
| Birthdate | date | Required | Valid date, not in the future, at least 18 years old |
| Age | read-only | Automatic | Computed from Birthdate on the server |
| Email | email | Required | Valid format, max 100, lowercase, unique |
| Username | text | Required | 6–20 letters and digits, starts with a letter, unique |
| Password | password | Required | Minimum 8, maximum 64, at least one special character, Weak cannot be submitted |
| Re-enter Password | password | Required | Must match |
| Security question 1 | dropdown | Required | One of Q1–Q8 |
| Security question 2 | dropdown | Required | One of Q1–Q8, different from question 1 |
| Security question 3 | dropdown | Required | One of Q1–Q8, different from questions 1 and 2 |
| Answer 1–3 | text | Required | 2–50 letters and spaces; hashed and lowercased |
| CAPTCHA | image | Required | Case-insensitive, verified on the server |
| Privacy consent | checkbox | Required | RA 10173 consent, timestamp stored |

The system intentionally does not ask for an address or a separate
journal-profile section. This keeps registration focused on the journal account.

## Instructor’s decision

☐ Approved      ☐ Revise and resubmit

Signature and date: ______________________________
