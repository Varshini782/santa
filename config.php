
<?php

if (is_file(__DIR__ . '/config.local.php')) {
    require_once __DIR__ . '/config.local.php';
}

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Class configuration
define('TOTAL_STUDENTS', 76);

// Gmail configuration
define(
    'GMAIL_ADDRESS',
    getenv('SANTA_GMAIL') ?: ''
);

define(
    'GMAIL_APP_PASSWORD',
    getenv('SANTA_GMAIL_APP_PASSWORD') ?: ''
);

// Admin password
define(
    'ADMIN_PASSWORD',
    getenv('SANTA_ADMIN_PASSWORD') ?: ''
);

// Website name
define('SITE_NAME', 'Santa in Our Class');

// Helper function
function cleanInput($value)
{
    return htmlspecialchars(
        trim($value),
        ENT_QUOTES,
        'UTF-8'
    );
}

// CSRF token
if (empty($_SESSION['csrf_token'])) {

    $_SESSION['csrf_token'] = bin2hex(
        random_bytes(32)
    );

}

function verifyCSRF()
{
    return isset($_POST['csrf_token'])
        && hash_equals(
            $_SESSION['csrf_token'],
            $_POST['csrf_token']
        );
}

