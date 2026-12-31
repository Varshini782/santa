<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function sendSantaEmail(string $studentName, string $studentEmail, int $assignedRoll): bool
{
    $autoload = __DIR__ . '/vendor/autoload.php';
    if (!is_file($autoload)) {
        error_log('Santa email error: vendor/autoload.php is missing. Run composer install in the project directory.');
        return false;
    }
    require_once $autoload;

    if (GMAIL_ADDRESS === '' || GMAIL_APP_PASSWORD === '') {
        error_log('Santa email error: SANTA_GMAIL or SANTA_GMAIL_APP_PASSWORD is not configured in config.local.php/environment.');
        return false;
    }

    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = 'smtp.gmail.com';
        $mail->SMTPAuth = true;
        $mail->Username = GMAIL_ADDRESS;
        $mail->Password = str_replace(' ', '', GMAIL_APP_PASSWORD);
        $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = 587;
        $mail->CharSet = 'UTF-8';
        $mail->Timeout = 20;

        $mail->setFrom(GMAIL_ADDRESS, SITE_NAME . ' 🎅');
        $mail->addAddress($studentEmail, $studentName);
        $mail->isHTML(true);
        $mail->Subject = '🎅 Your Secret Santa number is here!';

        $safeName = htmlspecialchars($studentName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $mail->Body = '<!doctype html><html><body style="margin:0;background:#f7eee4;font-family:Arial,sans-serif;color:#173f35;">'
            . '<div style="max-width:560px;margin:24px auto;background:#fffaf0;border-radius:18px;overflow:hidden;">'
            . '<div style="background:#8b1118;color:#fff;text-align:center;padding:28px 20px;">'
            . '<h1 style="margin:0;font-size:30px;">🎅 Secret Santa!</h1><p style="margin:10px 0 0;">A little surprise just for you</p></div>'
            . '<div style="padding:30px 24px;text-align:center;"><h2>Hello ' . $safeName . '!</h2>'
            . '<p>Your Secret Santa assignment is ready. You are giving a gift to the student with roll number:</p>'
            . '<div style="display:inline-block;background:#fff0a8;border-radius:14px;padding:12px 38px;margin:12px 0;">'
            . '<strong style="font-size:54px;color:#8b1118;">' . $assignedRoll . '</strong></div>'
            . '<p style="font-weight:bold;color:#8b1118;">Keep this number secret. Do not share or post it.</p>'
            . '<p>Happy gifting! 🎁<br>Santa in Our Class ❤️</p></div></div></body></html>';
        $mail->AltBody = "Hello {$studentName}! Your Secret Santa assignment is roll number {$assignedRoll}. Keep this number secret.";
        $mail->send();
        return true;
    } catch (\Throwable $e) {
        error_log('Santa email error for ' . $studentEmail . ': ' . $e->getMessage());
        return false;
    }
}
