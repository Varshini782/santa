<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Secret Santa Configuration
|--------------------------------------------------------------------------
| Local credentials are loaded from config.local.php.
| Production credentials should come from server environment variables.
|--------------------------------------------------------------------------
*/

// Load local credentials if the file exists.
$localConfig = __DIR__ . '/config.local.php';

if (is_file($localConfig)) {
    require_once $localConfig;
}

/*
|--------------------------------------------------------------------------
| Application Settings
|--------------------------------------------------------------------------
*/

define('TOTAL_STUDENTS', 76);
define('SITE_NAME', 'Santa in Our Class');

/*
|--------------------------------------------------------------------------
| Email and Admin Credentials
|--------------------------------------------------------------------------
*/

define(
    'GMAIL_ADDRESS',
    (string)(getenv('SANTA_GMAIL') ?: '')
);

define(
    'GMAIL_APP_PASSWORD',
    (string)(getenv('SANTA_GMAIL_APP_PASSWORD') ?: '')
);

define(
    'ADMIN_PASSWORD',
    (string)(getenv('SANTA_ADMIN_PASSWORD') ?: '')
);

/*
|--------------------------------------------------------------------------
| Session Security
|--------------------------------------------------------------------------
*/

if (session_status() === PHP_SESSION_NONE) {

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    $isHttps =
        isset($_SERVER['HTTPS'])
        && $_SERVER['HTTPS'] !== ''
        && strtolower((string)$_SERVER['HTTPS']) !== 'off';

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

/*
|--------------------------------------------------------------------------
| CSRF Protection
|--------------------------------------------------------------------------
*/

if (
    !isset($_SESSION['csrf_token'])
    || !is_string($_SESSION['csrf_token'])
) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function verifyCSRF(): bool
{
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    $postedToken = $_POST['csrf_token'] ?? '';

    return is_string($sessionToken)
        && $sessionToken !== ''
        && is_string($postedToken)
        && $postedToken !== ''
        && hash_equals($sessionToken, $postedToken);
}

/*
|--------------------------------------------------------------------------
| Input Sanitization
|--------------------------------------------------------------------------
*/

function cleanInput($value): string
{
    return htmlspecialchars(
        trim((string)$value),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

/*
|--------------------------------------------------------------------------
| Configuration Validation
|--------------------------------------------------------------------------
*/

function isEmailConfigured(): bool
{
    return GMAIL_ADDRESS !== ''
        && GMAIL_APP_PASSWORD !== '';
}

function isAdminConfigured(): bool
{
    return ADMIN_PASSWORD !== '';
}

