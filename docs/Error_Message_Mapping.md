# Error Message Mapping

Every validation rule in Fieldnote, with the exact message the server sends.
Messages appear directly under their own field. The server checks these even when
JavaScript is disabled.

## Personal details

| Field | Rule | Exact message |
|---|---|---|
| First Name | Required | First Name is required. |
| First Name | 2–50 characters | First Name must be at least 2 characters. / First Name must be at most 50 characters. |
| First Name | No digits | Numbers are not allowed in First Name. |
| First Name | Letters and spaces only | Special characters are not allowed in First Name. |
| First Name | No double spaces | Double space is not allowed. |
| First Name | No three identical letters | Three consecutive identical letters are not allowed. |
| First Name | Not all capitals | Do not use all capital letters. |
| First Name | Title Case | First letter of your name must be capital. |
| Last Name | Same rules as First Name | Last Name is required. / Numbers are not allowed in Last Name. / etc. |
| Birthdate | Required | Birthdate is required. |
| Birthdate | Valid date | Please enter a valid birthdate. |
| Birthdate | Not in the future | Birthdate cannot be in the future. |
| Birthdate | At least 18 | You must be at least 18 years old to register. |

## Account fields

| Field | Rule | Exact message |
|---|---|---|
| Email | Required | Email is required. |
| Email | At most 100 characters | Email must be 100 characters or less. |
| Email | Valid format, no spaces | Please enter a valid email address. |
| Email | Unique, stored lowercase | This email is already registered. |
| Username | Required | Username is required. |
| Username | Starts with a letter | Username must start with a letter. |
| Username | Letters and digits only | Username may contain letters and digits only. |
| Username | Minimum 6 | Username must be at least 6 characters. |
| Username | Maximum 20 | Username must be at most 20 characters. |
| Username | Unique | This username is already taken. |
| Password | Required | Password is required. |
| Password | Minimum 8 | Password must be at least 8 characters. |
| Password | Maximum 64 | Password must be at most 64 characters. |
| Password | At least one special character | Password must include at least one special character. |
| Password | Not Weak | Password is too weak. Use a longer password with uppercase, lowercase, numbers and special characters. |
| Re-enter Password | Required | Please re-enter your password. |
| Re-enter Password | Must match | Passwords do not match. |
| Privacy consent | Must be ticked | You must agree to the Privacy Notice to register. |
| CAPTCHA | Image answer must match | The CAPTCHA answer is incorrect. Please try again. |

## Security questions and answers

| Field | Rule | Exact message |
|---|---|---|
| Each question | Must be selected | Please choose a security question. |
| Each question | Must be a real bank question | Please choose a valid security question. |
| Questions | Three different questions | Choose three different security questions. |
| Each answer | Required | Security answer is required. |
| Each answer | 2–50 characters | Security answers must be 2 to 50 characters. |
| Each answer | Letters and spaces only | Security answers may contain letters and spaces only. |
| Each answer | No double spaces | Double space is not allowed in security answers. |
| Forgot Password | Answer and re-enter must match | Answers do not match. |
| Forgot Password | Wrong answer | The answer you entered is incorrect. |
| Forgot Password | Question must be one of the account’s three | Please choose one of your security questions. |

## Sign-in, OTP and recovery

| Situation | Exact message |
|---|---|
| Username field empty | Please enter your username. |
| Password field empty | Please enter your password. |
| Wrong username or wrong password (unknown username) | Invalid username or password. |
| Wrong password, first failure | Invalid username or password. 2 attempts left before a 15-second lockout. |
| Wrong password, second failure | Invalid username or password. 1 attempt left before a 15-second lockout. |
| Account locked | Too many failed attempts. Try again in 15 seconds. |
| IP blocked | Too many failed attempts from this network. Try again in {seconds} seconds. |
| OTP field not six digits | Enter the 6-digit code from the email. |
| Wrong OTP | The code is incorrect. {n} attempts left. |
| Third wrong OTP | Too many wrong codes. Request a new one. |
| Expired OTP | The code has expired. Request a new one. |
| Used/cancelled OTP | That code has already been used. Request a new one. |
| No active OTP | The code is incorrect or expired. Request a new one. |
| Resend too soon | Please wait {seconds} seconds before requesting another code. |
| Resend limit | You have reached the limit of 3 resends in 15 minutes. |
| Change Password missing special character | Password must include at least one special character. |
| Change Password weak | Password is too weak. Use a longer password with uppercase, lowercase, numbers and special characters. |
| Change Password mismatch | Mismatch Password. |
| Change Password reuse | You cannot reuse a recent password. |
| Change Password success | Successfully Change Password. |
| Direct Change Password URL | Access denied — Change Password can only be opened after a correct security answer and reset OTP. |
| CSRF token missing/invalid | The security token for this form is missing or invalid. Refresh the page and try again. |
