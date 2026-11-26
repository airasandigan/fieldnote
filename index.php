<?php
declare(strict_types=1);

require_once __DIR__ . '/php/bootstrap.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

render_page_start('Home', 'home');
?>

<section class="hero">
    <div class="panel hero-main">
        <p class="eyebrow">Personal daily journal</p>
        <h1>Keep a private record of what your day was <em>like</em>.</h1>
        <p class="lede">
            Fieldnote is a secure journal for anything you want to remember.
            Register with your name, birthdate, email and username, verify your
            email with a one-time code, and write about your day, a thought, a
            memory or a plan.
        </p>
        <p class="lede">
            Your journal entries are encrypted at rest. Passwords, security
            answers and one-time codes are stored as one-way hashes. Every
            sign-in is protected by a password, a CAPTCHA and an email OTP.
        </p>
        <div class="button-row">
            <a class="button" href="<?php echo e(APP_BASE_URL . '/register.php'); ?>">Create an account</a>
            <a class="button button-secondary" href="<?php echo e(APP_BASE_URL . '/login.php'); ?>">Sign in</a>
            <a class="text-link" href="<?php echo e(APP_BASE_URL . '/privacy.php'); ?>">Read the Privacy Notice</a>
        </div>
    </div>

    <aside class="panel hero-aside">
        <p class="eyebrow">What this system protects</p>
        <h2>Your journal deserves a locked door.</h2>
        <p>
            Fieldnote stores personal information and private journal entries.
            Accounts are protected by registration validation, email
            verification, a 3-attempt lockout, IP blocking, security alerts and
            an append-only activity log.
        </p>
        <div class="hero-stats">
            <div class="hero-stat">
                <strong>3 steps</strong>
                <span>Password · CAPTCHA · email OTP</span>
            </div>
            <div class="hero-stat">
                <strong>AES-256</strong>
                <span>Journal entries encrypted at rest</span>
            </div>
            <div class="hero-stat">
                <strong>24/7 log</strong>
                <span>Security events recorded append-only</span>
            </div>
        </div>
    </aside>
</section>

<section class="feature-grid" aria-label="Security features">
    <article class="feature-card">
        <span class="feature-number">01</span>
        <h3>Verified identity</h3>
        <p>
            Registration sends a six-digit code to the account owner. Until the
            code is accepted, the account cannot sign in.
        </p>
    </article>
    <article class="feature-card">
        <span class="feature-number">02</span>
        <h3>Progressive defence</h3>
        <p>
            Repeated failures lock the account in three progressive tiers and
            block an IP that attacks many accounts. The owner is emailed each
            time a tier is reached.
        </p>
    </article>
    <article class="feature-card">
        <span class="feature-number">03</span>
        <h3>Accountability</h3>
        <p>
            Every sign-in, OTP, lockout, password reset and admin view is written
            to an append-only activity log that the monitoring dashboard reads.
        </p>
    </article>
</section>

<?php render_page_end(); ?>
