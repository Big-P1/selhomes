<?php
/*
 * SELHOMES — create the FIRST administrator from the command line.
 * There are no default credentials. Two ways:
 *   php tools/create-admin.php            (asks for email, name and a password; input hidden)
 *   php tools/create-admin.php --invite   (prints a one-time activation link instead)
 * Refuses if an active administrator already exists (use Staff in the portal).
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with secure initial administrator account creation.
 * Human contribution (as reported): Defined administrator account requirements and authorized access responsibilities.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/app/bootstrap.php';

if (db_value("SELECT COUNT(*) FROM staff WHERE role = 'admin' AND status = 'active'") > 0) {
    fwrite(STDERR, "An active administrator already exists. Invite further staff from the portal (Staff page).\n");
    exit(1);
}

function ask(string $question, bool $hidden = false): string
{
    echo $question;
    if ($hidden && DIRECTORY_SEPARATOR === '/' && stream_isatty(STDIN)) {
        shell_exec('stty -echo');
        $answer = fgets(STDIN);
        shell_exec('stty echo');
        echo "\n";
    } else {
        $answer = fgets(STDIN);
    }
    return trim((string) $answer, "\r\n");
}

$errors = [];
$email = normalize_email(ask('Admin email: '));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "That is not a valid email address.\n");
    exit(1);
}
$name = trim(ask('Display name: '));
if ($name === '' || mb_strlen($name) > MAX_NAME) {
    fwrite(STDERR, "Name is required (max 120 characters).\n");
    exit(1);
}

if (in_array('--invite', $argv, true)) {
    $staffId = db_transaction(function (PDO $pdo) use ($email, $name) {
        $pdo->prepare("INSERT INTO staff (email, display_name, role, status) VALUES (?, ?, 'admin', 'invited')")->execute([$email, $name]);
        $id = (int) $pdo->lastInsertId();
        return [$id, issue_staff_token($pdo, $id, 'activate')];
    });
    audit('first_admin_invited', 'staff', $staffId[0], 'success', null);
    echo "Open this single-use link within 24 hours to set the password:\n" . absolute_url('activate.php', ['token' => $staffId[1]]) . "\n";
    exit(0);
}

if (DIRECTORY_SEPARATOR !== '/') {
    echo "Note: on Windows the password will be visible while typing. Use --invite to avoid this.\n";
}
$password = ask('Password (12+ characters): ', true);
$confirm = ask('Repeat password: ', true);
validate_new_password($password, $confirm, $errors);
if ($errors) {
    fwrite(STDERR, implode("\n", $errors) . "\n");
    exit(1);
}
db_run("INSERT INTO staff (email, display_name, password_hash, role, status) VALUES (?, ?, ?, 'admin', 'active')", [$email, $name, hash_password($password)]);
audit('first_admin_created', 'staff', (int) db()->lastInsertId(), 'success', null);
echo "Administrator created. Log in at " . absolute_url('login.php') . "\n";
