<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

if (!isset($_SESSION['registration_result']) || !is_array($_SESSION['registration_result'])) {
    header('Location: register.php');
    exit;
}
$result = $_SESSION['registration_result'];
unset($_SESSION['registration_result']);
$name = (string)($result['name'] ?? 'student');
$assignedRoll = (int)($result['assigned_roll'] ?? 0);
$emailStatus = (string)($result['email_status'] ?? 'failed');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registration Successful!</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="form-page">
    <div class="form-card success-card">
        <div class="success-icon">🎁</div>
        <h1>You're Registered!</h1>
        <h2>Hello <?= cleanInput($name) ?>!</h2>
        <p>Your Secret Santa assignment is:</p>
        <div class="success-message" style="text-align:center;">
            <span style="display:block;font-size:14px;">Your assigned recipient's roll number</span>
            <strong style="display:block;font-size:64px;line-height:1.25;"><?= $assignedRoll ?></strong>
            <span style="display:block;font-size:14px;">Keep this number secret! 🎅</span>
        </div>
        <?php if ($emailStatus === 'sent'): ?>
            <p>We also sent your number to your email address. Check your inbox and spam folder.</p>
            <div class="success-message">📧 Email sent successfully!</div>
        <?php else: ?>
            <p>Your registration and number are saved, but the email could not be sent yet.</p>
            <div class="error-message">Please keep this number safe and contact the event administrator about the email.</div>
        <?php endif; ?>
        <p class="form-description">Do not share your assigned number with classmates.</p>
        <a href="index.php" class="register-btn">Back to Home 🎄</a>
    </div>
</body>
</html>
