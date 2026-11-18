<?php declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This script can only be run from the command line.');
}

function usage(): void
{
    echo "Usage: php scripts/create-admin.php [username] [admin|viewer] [--update]\n";
    echo "  username   Login name (prompted if omitted).\n";
    echo "  role       admin (default) or viewer (reserved; cannot access /admin).\n";
    echo "  --update   Reset the password/role if the user already exists.\n";
}

function prompt(string $label): string
{
    fwrite(STDOUT, $label);
    $value = fgets(STDIN);
    return $value === false ? '' : trim($value);
}

function prompt_hidden(string $label): string
{
    fwrite(STDOUT, $label);
    $hide = PHP_OS_FAMILY !== 'Windows'
        && function_exists('shell_exec')
        && function_exists('stream_isatty')
        && stream_isatty(STDIN);

    if ($hide) {
        @shell_exec('stty -echo');
    }

    $value = fgets(STDIN);

    if ($hide) {
        @shell_exec('stty echo');
    }

    fwrite(STDOUT, PHP_EOL);
    return $value === false ? '' : rtrim($value, "\r\n");
}

$args = array_slice($argv, 1);
$update = false;
$positional = [];

foreach ($args as $arg) {
    if ($arg === '--update') {
        $update = true;
    } elseif ($arg === '--help' || $arg === '-h') {
        usage();
        exit(0);
    } elseif (str_starts_with($arg, '-')) {
        fwrite(STDERR, "Unknown option: $arg\n");
        usage();
        exit(1);
    } else {
        $positional[] = $arg;
    }
}

$username = $positional[0] ?? prompt('Username: ');
$role = $positional[1] ?? prompt('Role (admin/viewer) [admin]: ');

if ($role === '') {
    $role = 'admin';
}

if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $username)) {
    fwrite(STDERR, "Username must be 3-50 characters: letters, numbers, dot, dash or underscore.\n");
    exit(1);
}

if (!in_array($role, ['admin', 'viewer'], true)) {
    fwrite(STDERR, "Role must be 'admin' or 'viewer'.\n");
    exit(1);
}

$password = prompt_hidden('Password: ');
$confirm = prompt_hidden('Confirm password: ');

if (strlen($password) < 8) {
    fwrite(STDERR, "Password must be at least 8 characters.\n");
    exit(1);
}

if (strlen($password) > 72) {
    fwrite(STDERR, "Password must be 72 bytes or fewer (bcrypt limit).\n");
    exit(1);
}

if ($password !== $confirm) {
    fwrite(STDERR, "Passwords do not match.\n");
    exit(1);
}

$hash = password_hash($password, PASSWORD_DEFAULT);
if ($hash === false) {
    fwrite(STDERR, "Could not hash the password.\n");
    exit(1);
}

$pdo = new PDO(
    "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
    $DB_USER,
    $DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
$stmt->execute([$username]);
$existingId = $stmt->fetchColumn();

if ($existingId !== false) {
    if (!$update) {
        fwrite(STDERR, "User '$username' already exists. Re-run with --update to reset it.\n");
        exit(1);
    }

    $updateStmt = $pdo->prepare('UPDATE users SET password_hash = ?, role = ? WHERE id = ?');
    $updateStmt->execute([$hash, $role, $existingId]);
    echo "Updated user '$username' (role: $role).\n";
    exit(0);
}

$insert = $pdo->prepare('INSERT INTO users (username, password_hash, role) VALUES (?, ?, ?)');
$insert->execute([$username, $hash, $role]);
echo "Created user '$username' (role: $role).\n";
