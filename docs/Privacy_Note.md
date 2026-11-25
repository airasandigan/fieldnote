# Privacy Note (RA 10173)

Fieldnote collects only the information needed to run a private journal account.

## What is collected

| Field | Why it is needed |
|---|---|
| First name and last name | Identify the account owner. |
| Birthdate and computed age | Give the owner’s age context and enforce the minimum age of 18. |
| Email address | Delivers registration, sign-in and password-reset OTPs and security alerts. |
| Username | Account sign-in identifier. |
| Password | Verified through a one-way hash; the real password is never stored. |
| Three security questions and answers | Account recovery. Answers are hashed and lowercased. |
| Consent timestamp | Evidence that the owner agreed to this notice. |
| Journal entry titles and bodies | The content the owner chooses to write. Bodies are encrypted at rest. |
| Security records (IP, browser/device, event time) | Detect brute force, OTP guessing and unauthorised access. |

## Sensitive personal information

Journal entries may contain private thoughts, memories, plans or information about
other people. Entry bodies are encrypted with AES-256-GCM using a random IV and
authentication tag. They are decrypted only for their owner. There is no admin
dashboard or admin view of journal content, passwords, answers or OTPs.

## Data minimisation

The system does not ask for an address or extra journal-profile fields. It
collects the owner’s name and birthdate, account credentials, three recovery
questions and the journal content. Passwords, answers and OTPs are hashed;
journal entry bodies are encrypted.

## Protection

- Passwords, security answers and OTPs are stored as one-way hashes.
- Journal entry bodies are encrypted at rest with AES-256-GCM.
- The encryption key is in the private config outside the web root.
- Every database query uses a prepared statement.
- All displayed values are escaped.
- Forms carry CSRF tokens.
- Sessions are HttpOnly, SameSite=Lax, regenerated after login and expire after
  the 10-second idle timeout.
- The activity log is append-only.

## Retention

Account and journal records are kept while the account is active. OTPs expire
after five minutes and are never reused. Security logs are retained for monitoring
and accountability. For this laboratory project, the demo data is retained only
for the demonstration and can be removed by re-running the installer or by the
site owner.

## Rights and contact

The account owner may request access, correction or erasure of personal data, and
may withdraw consent. Contact the site owner at
`privacy@fieldnote.local` (replace with the real contact before deployment). The
owner also has the right to complain to the National Privacy Commission.

## Consent

Registration is refused unless the box is ticked. The checkbox is unchecked by
default. The server records `consent_at` with the date and time of consent. The
text is:

> I have read the Privacy Notice and agree to the collection and processing of my
> personal data in accordance with the Data Privacy Act of 2012 (RA 10173).
