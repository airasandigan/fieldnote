<?php
declare(strict_types=1);

require_once __DIR__ . '/php/bootstrap.php';

render_page_start('Privacy Notice', 'privacy');
?>

<article class="panel prose-panel">
    <p class="eyebrow">Republic Act No. 10173</p>
    <h1>Privacy Notice</h1>
    <p class="lede">
        This notice explains what Fieldnote collects, why it is needed, how it is
        protected, how long it is kept, and who to contact. It follows the Data
        Privacy Act of 2012 (RA 10173).
    </p>

    <h2>What we collect</h2>
    <ul>
        <li><strong>Personal details:</strong> first name, last name, birthdate and computed age.</li>
        <li><strong>Account:</strong> email address, username and a hashed password.</li>
        <li><strong>Account recovery:</strong> three chosen security questions with hashed answers, hashed OTPs and the consent timestamp.</li>
        <li><strong>Journal content:</strong> the entries and titles you choose to write. Entry bodies are encrypted at rest.</li>
        <li><strong>Security records:</strong> sign-in events, IP address, browser/device string, OTP events and lockout events.</li>
    </ul>

    <h2>Why each item is needed</h2>
    <ul>
        <li><strong>First name, last name, birthdate and age</strong> identify the account owner and enforce the minimum age of 18.</li>
        <li><strong>Email</strong> delivers registration, sign-in and password-reset one-time codes and security alerts.</li>
        <li><strong>Username</strong> is the account sign-in identifier.</li>
        <li><strong>Password hash</strong> verifies sign-in without storing the real password.</li>
        <li><strong>Security questions and answers</strong> recover the account if the password is forgotten. Answers are hashed, never stored as readable text.</li>
        <li><strong>Journal entries</strong> are the content you choose to write. Titles and bodies are visible only to you; the admin dashboard does not show them.</li>
        <li><strong>Security logs</strong> detect brute-force attacks, OTP guessing and unauthorised admin access.</li>
    </ul>

    <h2>How it is protected</h2>
    <p>
        Passwords, security answers and one-time codes are stored as one-way
        hashes, never as readable text. Journal entry bodies are encrypted at rest
        with AES-256-GCM and are decrypted only for their owner. All database
        queries use prepared statements. Forms carry a CSRF token, sensitive
        screens require an authenticated session, and the activity log is
        append-only.
    </p>

    <h2>How long it is kept</h2>
    <p>
        Account and journal records are kept while the account is active. Activity
        logs are kept for security monitoring. One-time codes expire after five
        minutes and can never be reused. For this laboratory project, records are
        kept only for the duration of the demonstration and can be removed by the
        site owner.
    </p>

    <h2>Your rights</h2>
    <p>
        You may ask to access, correct, or erase your personal information, and
        you may withdraw consent. Contact the site owner using the address below.
        You also have the right to complain to the National Privacy Commission.
    </p>

    <h2>Contact</h2>
    <p>
        Privacy contact:
        <a href="mailto:<?php echo e((string) config('app.contact_email', 'privacy@example.com')); ?>">
            <?php echo e((string) config('app.contact_email', 'privacy@example.com')); ?>
        </a>
    </p>

    <p class="small muted">
        By ticking the consent box on the registration form, you confirm that you
        have read this notice and agree to the collection and processing of your
        personal data in accordance with RA 10173.
    </p>

    <p><a class="button button-secondary" href="<?php echo e(APP_BASE_URL . '/register.php'); ?>">Back to registration</a></p>
</article>

<?php render_page_end(); ?>
