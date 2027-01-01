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

    // Railway blocks SMTP below the Pro plan, so a Google Apps Script web app sends over HTTPS instead.
    $scriptUrl = trim(getenv('MAIL_SCRIPT_URL') ?: '');
    $scriptToken = trim(getenv('MAIL_SCRIPT_TOKEN') ?: '');

    if ($scriptUrl !== '' || $scriptToken !== '') {
        if ($scriptUrl === '' || $scriptToken === '') {
            error_log('Santa email error: set both MAIL_SCRIPT_URL and MAIL_SCRIPT_TOKEN.');
            return false;
        }
    } elseif (GMAIL_ADDRESS === '' || GMAIL_APP_PASSWORD === '') {
        error_log('Santa email error: set MAIL_SCRIPT_URL and MAIL_SCRIPT_TOKEN (or SANTA_GMAIL and SANTA_GMAIL_APP_PASSWORD for SMTP).');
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

        // With Apps Script, Gmail sends as the script owner, so no From address is needed.
        if ($scriptUrl === '') {
            $mail->setFrom(GMAIL_ADDRESS, SITE_NAME . ' 🎅');
        }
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
        if ($scriptUrl !== '') {
            sendViaAppsScript($scriptUrl, $scriptToken, $studentEmail, $mail->Subject, $mail->Body, $mail->AltBody);
        } else {
            $mail->send();
        }
        error_log('Santa email sent to ' . $studentEmail);
        return true;
    } catch (\Throwable $e) {
        error_log('Santa email error for ' . $studentEmail . ': ' . $e->getMessage());
        return false;
    }
}

/**
 * Send one email through the Apps Script web app in apps-script/Code.gs. Throws if it is not accepted.
 * Error messages must never contain the URL or the token, because they are logged.
 */
function sendViaAppsScript(string $url, string $token, string $toEmail, string $subject, string $html, string $text): void
{
    if (!str_starts_with($url, 'https://') && !str_starts_with($url, 'http://127.0.0.1')) {
        throw new RuntimeException('MAIL_SCRIPT_URL must start with https://');
    }

    $curl = curl_init($url);
    curl_setopt_array($curl, [
        // Google answers a POST with a redirect to the result; cURL follows it with a GET, without the body.
        CURLOPT_POSTFIELDS => json_encode([
            'token' => $token,
            'to' => $toEmail,
            'senderName' => SITE_NAME . ' 🎅',
            'subject' => $subject,
            'html' => $html,
            'text' => $text,
        ], JSON_THROW_ON_ERROR),
        CURLOPT_HTTPHEADER => ['content-type: application/json'],
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
    ]);
    $response = curl_exec($curl);
    $status = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

    if ($response === false) {
        throw new RuntimeException('Apps Script request failed (cURL error ' . curl_errno($curl) . ').');
    }

    // Apps Script returns HTTP 200 even when sending fails, so the JSON body decides.
    $result = json_decode((string)$response, true);
    if ($status !== 200 || !is_array($result)) {
        throw new RuntimeException('Apps Script HTTP ' . $status . ' without a JSON reply. Check the /exec URL and that access is set to "Anyone".');
    }
    if (($result['ok'] ?? false) !== true) {
        $reason = str_replace($token, '[token]', (string)($result['error'] ?? 'unknown error'));
        throw new RuntimeException('Apps Script refused the email: ' . substr($reason, 0, 200));
    }
}
