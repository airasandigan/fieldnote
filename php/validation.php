<?php
declare(strict_types=1);

// ---------------------------------------------------------------------------
// Account fields
// ---------------------------------------------------------------------------

function validate_email_address(string $value): string
{
    $value = trim($value);

    if ($value === '') {
        return 'Email is required.';
    }

    if (mb_strlen($value) > 100) {
        return 'Email must be 100 characters or less.';
    }

    if (preg_match('/\s/', $value) || filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
        return 'Please enter a valid email address.';
    }

    return '';
}

function username_format_error(string $value): string
{
    $value = trim($value);

    if ($value === '') {
        return 'Username is required.';
    }

    if (!preg_match('/^[A-Za-z]/', $value)) {
        return 'Username must start with a letter.';
    }

    if (!preg_match('/^[A-Za-z][A-Za-z0-9]*$/', $value)) {
        return 'Username may contain letters and digits only.';
    }

    $min = (int) seed_param('min_username');
    $max = (int) seed_param('max_username');
    $length = strlen($value);

    if ($length < $min) {
        return "Username must be at least {$min} characters.";
    }

    if ($length > $max) {
        return "Username must be at most {$max} characters.";
    }

    return '';
}

function validate_security_answer(string $value): string
{
    $value = trim($value);

    if ($value === '') {
        return 'Security answer is required.';
    }

    $length = mb_strlen($value);

    if ($length < 2 || $length > 50) {
        return 'Security answers must be 2 to 50 characters.';
    }

    if (!preg_match('/^[\p{L} ]+$/u', $value)) {
        return 'Security answers may contain letters and spaces only.';
    }

    if (str_contains($value, '  ')) {
        return 'Double space is not allowed in security answers.';
    }

    return '';
}

// ---------------------------------------------------------------------------
// Personal details
// ---------------------------------------------------------------------------

function validate_person_name(string $value, string $label): string
{
    $value = trim($value);

    if ($value === '') {
        return "{$label} is required.";
    }

    $max = (int) seed_param('max_name');
    $length = mb_strlen($value);

    if ($length < 2) {
        return "{$label} must be at least 2 characters.";
    }

    if ($length > $max) {
        return "{$label} must be at most {$max} characters.";
    }

    if (preg_match('/\d/u', $value)) {
        return "Numbers are not allowed in {$label}.";
    }

    if (preg_match('/[^\p{L} ]/u', $value)) {
        return "Special characters are not allowed in {$label}.";
    }

    if (str_contains($value, '  ')) {
        return 'Double space is not allowed.';
    }

    if (preg_match('/(\p{L})\1{2}/iu', $value)) {
        return 'Three consecutive identical letters are not allowed.';
    }

    if (preg_match('/\p{Lu}/u', $value) && mb_strtoupper($value) === $value) {
        return 'Do not use all capital letters.';
    }

    foreach (explode(' ', $value) as $word) {
        $first = mb_substr($word, 0, 1);
        $rest  = mb_substr($word, 1);

        if ($first !== mb_strtoupper($first) || $rest !== mb_strtolower($rest)) {
            return 'First letter of your name must be capital.';
        }
    }

    return '';
}

/**
 * @return array{error:string, age:int, value:string}
 */
function validate_birthdate(string $value): array
{
    $value = trim($value);

    if ($value === '') {
        return ['error' => 'Birthdate is required.', 'age' => 0, 'value' => ''];
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();

    if (
        $date === false ||
        ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) ||
        $date->format('Y-m-d') !== $value
    ) {
        return ['error' => 'Please enter a valid birthdate.', 'age' => 0, 'value' => ''];
    }

    $today = new DateTimeImmutable('today');

    if ($date > $today) {
        return ['error' => 'Birthdate cannot be in the future.', 'age' => 0, 'value' => ''];
    }

    $age = $date->diff($today)->y;

    if ($age < 18) {
        return ['error' => 'You must be at least 18 years old to register.', 'age' => $age, 'value' => $value];
    }

    return ['error' => '', 'age' => $age, 'value' => $value];
}

// ---------------------------------------------------------------------------
// The complete registration validator
// ---------------------------------------------------------------------------

/**
 * @return array{errors:array<string,string>, data:array<string,mixed>}
 */
function validate_registration(array $input): array
{
    $errors = [];
    $data = [];

    // --- Personal details --------------------------------------------------
    $firstName = trim((string) ($input['first_name'] ?? ''));
    $lastName = trim((string) ($input['last_name'] ?? ''));

    $errors['first_name'] = validate_person_name($firstName, 'First Name');
    $errors['last_name'] = validate_person_name($lastName, 'Last Name');

    $birth = validate_birthdate((string) ($input['birthdate'] ?? ''));
    $errors['birthdate'] = $birth['error'];

    // --- Account -----------------------------------------------------------
    $email = strtolower(trim((string) ($input['email'] ?? '')));
    $errors['email'] = validate_email_address($email);
    if ($errors['email'] === '' && find_user_by_email($email) !== null) {
        $errors['email'] = 'This email is already registered.';
    }

    $username = trim((string) ($input['username'] ?? ''));
    $errors['username'] = username_format_error($username);
    if ($errors['username'] === '' && find_user_by_username($username) !== null) {
        $errors['username'] = 'This username is already taken.';
    }

    $password = (string) ($input['password'] ?? '');
    $confirm = (string) ($input['confirm_password'] ?? '');
    $minPassword = (int) seed_param('min_password');

    if ($password === '') {
        $errors['password'] = 'Password is required.';
    } elseif (mb_strlen($password) < $minPassword) {
        $errors['password'] = "Password must be at least {$minPassword} characters.";
    } elseif (mb_strlen($password) > 64) {
        $errors['password'] = 'Password must be at most 64 characters.';
    } elseif (!preg_match('/[^A-Za-z0-9]/', $password)) {
        $errors['password'] = 'Password must include at least one special character.';
    } elseif (password_strength($password)['level'] === 'weak') {
        $errors['password'] = 'Password is too weak. Use a longer password with uppercase, lowercase, numbers and special characters.';
    } else {
        $errors['password'] = '';
    }

    if ($confirm === '') {
        $errors['confirm_password'] = 'Please re-enter your password.';
    } elseif ($password !== $confirm) {
        $errors['confirm_password'] = 'Passwords do not match.';
    } else {
        $errors['confirm_password'] = '';
    }

    // --- Security questions (the user chooses three different ones) --------
    $bank = question_bank();
    $selectedQuestions = [];
    $seenCodes = [];
    $answers = [];

    foreach (['A', 'B', 'C'] as $slot) {
        $code = trim((string) ($input['question_' . $slot] ?? ''));
        $errors['question_' . $slot] = '';

        if ($code === '') {
            $errors['question_' . $slot] = 'Please choose a security question.';
        } elseif (!isset($bank[$code])) {
            $errors['question_' . $slot] = 'Please choose a valid security question.';
        } elseif (isset($seenCodes[$code])) {
            $errors['question_' . $slot] = 'Choose three different security questions.';
        } else {
            $selectedQuestions[$slot] = ['code' => $code, 'text' => $bank[$code]];
            $seenCodes[$code] = true;
        }

        $answer = trim((string) ($input['answer_' . $slot] ?? ''));
        $errors['answer_' . $slot] = validate_security_answer($answer);
        $answers[$slot] = strtolower($answer);
    }

    // --- Privacy consent ---------------------------------------------------
    $consent = !empty($input['privacy_consent']);
    $errors['privacy_consent'] = $consent ? '' : 'You must agree to the Privacy Notice to register.';

    $data = [
        'first_name'      => $firstName,
        'last_name'       => $lastName,
        'birthdate'       => $birth['value'],
        'age'             => (int) $birth['age'],
        'email'           => $email,
        'username'        => $username,
        'password'        => $password,
        'questions'       => $selectedQuestions,
        'answers'         => $answers,
        'privacy_consent' => $consent,
    ];

    return ['errors' => $errors, 'data' => $data];
}

function errors_exist(array $errors): bool
{
    foreach ($errors as $error) {
        if ($error !== '') {
            return true;
        }
    }
    return false;
}
