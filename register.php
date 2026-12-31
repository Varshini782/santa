<?php
declare(strict_types=1);

// Do not display internal errors or filesystem/database details to visitors.
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/database.php'; // Loads config.php, starts the session and defines helpers.
require_once __DIR__ . '/draw.php';
require_once __DIR__ . '/email.php';

$error = '';

/** Roll back a manually started SQLite transaction without hiding the original error. */
function santaRollback(PDO $pdo, bool &$transactionOpen): void
{
    if ($transactionOpen) {
        try {
            $pdo->exec('ROLLBACK');
        } catch (Throwable $rollbackError) {
            error_log('Santa rollback error: ' . $rollbackError->getMessage());
        }
        $transactionOpen = false;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nameRaw = $_POST['name'] ?? '';
    $studentIdRaw = $_POST['student_id'] ?? '';
    $emailRaw = $_POST['email'] ?? '';
    $rollRaw = $_POST['roll_no'] ?? '';

    $name = is_string($nameRaw) ? trim($nameRaw) : '';
    $studentId = is_string($studentIdRaw) ? trim($studentIdRaw) : '';
    $email = is_string($emailRaw) ? trim($emailRaw) : '';
    $rollNo = is_scalar($rollRaw)
        ? filter_var((string)$rollRaw, FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => TOTAL_STUDENTS]])
        : false;

    if (!verifyCSRF()) {
        $error = 'Your form session expired. Refresh the page and try again.';
    } elseif ($name === '' || $studentId === '' || $email === '' || $rollNo === false) {
        $error = 'Please complete every field with valid information.';
    } elseif (strlen($studentId) > 50) {
        $error = 'Student ID must be 50 characters or fewer.';
    } elseif (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (preg_match("/^[\p{L}\p{M}\s.'-]{2,100}$/u", $name) !== 1) {
        $error = 'Please enter a valid name (2–100 characters).';
    } else {
        $pdo = null;
        $transactionOpen = false;

        try {
            $pdo = getDB();
            // Acquire the SQLite write lock before checking the draw or inserting a student.
          
            $transactionOpen = true;
            $pdo->exec('BEGIN IMMEDIATE TRANSACTION');
            generateSecretAssignments($pdo);

            // Never proceed with a partial or malformed draw. Do not regenerate an existing draw.
            $assignmentCount = (int)$pdo->query('SELECT COUNT(*) FROM assignments')->fetchColumn();
            $distinctGivers = (int)$pdo->query('SELECT COUNT(DISTINCT giver_roll) FROM assignments')->fetchColumn();
            $distinctRecipients = (int)$pdo->query('SELECT COUNT(DISTINCT recipient_roll) FROM assignments')->fetchColumn();
            $invalidAssignments = (int)$pdo->query(
                'SELECT COUNT(*) FROM assignments
                 WHERE giver_roll < 1 OR giver_roll > ' . TOTAL_STUDENTS . '
                    OR recipient_roll < 1 OR recipient_roll > ' . TOTAL_STUDENTS . '
                    OR giver_roll = recipient_roll'
            )->fetchColumn();

            if (
                $assignmentCount !== TOTAL_STUDENTS ||
                $distinctGivers !== TOTAL_STUDENTS ||
                $distinctRecipients !== TOTAL_STUDENTS ||
                $invalidAssignments !== 0
            ) {
                throw new RuntimeException(
                    'The Secret Santa draw is incomplete or invalid. Ask the administrator to check it.'
                );
            }

            $lookup = $pdo->prepare(
                'SELECT recipient_roll FROM assignments WHERE giver_roll = ?'
            );
            $lookup->execute([$rollNo]);
            $assignedRoll = $lookup->fetchColumn();

            if ($assignedRoll === false) {
                throw new RuntimeException('No assignment was found for this roll number.');
            }

            $assignedRoll = (int)$assignedRoll;
            if ($assignedRoll < 1 || $assignedRoll > TOTAL_STUDENTS || $assignedRoll === (int)$rollNo) {
                throw new RuntimeException('The assignment for this roll number is invalid.');
            }

            $insert = $pdo->prepare(
                'INSERT INTO students
                    (name, student_id, roll_no, email, assigned_roll, email_status)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $insert->execute([$name, $studentId, (int)$rollNo, $email, $assignedRoll, 'pending']);

            $pdo->exec('COMMIT');
            $transactionOpen = false;

            // Send mail only after the registration is committed. A mail outage must not undo registration.
            $sent = false;
            try {
                $sent = sendSantaEmail($name, $email, $assignedRoll);
            } catch (Throwable $mailError) {
                error_log('Santa email exception: ' . $mailError->getMessage());
            }

            $status = $sent ? 'sent' : 'failed';
            try {
                $update = $pdo->prepare(
                    'UPDATE students SET email_status = ? WHERE roll_no = ?'
                );
                $update->execute([$status, (int)$rollNo]);
            } catch (Throwable $statusError) {
                // Keep the successful registration even if the status update fails.
                error_log('Santa email-status update error: ' . $statusError->getMessage());
                $status = 'pending';
            }

            // success.php can display the exact assignment without querying or regenerating the draw.
            $_SESSION['registration_result'] = [
                'name' => $name,
                'assigned_roll' => $assignedRoll,
                'email_status' => $status,
            ];

            // Rotate the CSRF token after a successful POST.
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            header('Location: success.php', true, 303);
            exit;
        } catch (PDOException $e) {
            if ($pdo instanceof PDO) {
                santaRollback($pdo, $transactionOpen);
            }
            error_log('Santa registration database error: ' . $e->getMessage());

            $sqliteCode = $e->errorInfo[1] ?? null;
            $message = strtolower($e->getMessage());
            if ($e->getCode() === '23000' || $sqliteCode === 19 || str_contains($message, 'unique constraint')) {
                $error = 'This student ID, roll number or email address has already been registered.';
            } else {
                $error = 'Registration could not be saved. Please ask the administrator to check the server log.';
            }
        } catch (Throwable $e) {
            if ($pdo instanceof PDO) {
                santaRollback($pdo, $transactionOpen);
            }
            error_log('Santa registration error: ' . $e->getMessage());
            $error = 'Registration could not be completed. Please try again or contact the event administrator.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Secret Santa Registration</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="form-page">
    <div class="form-card">
        <div class="form-icon">🎅</div>
        <h1>Join Secret Santa!</h1>
        <p class="form-description">Enter your details and get ready for your surprise!</p>

        <?php if ($error !== ''): ?>
            <div class="error-message" role="alert"><?= cleanInput($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="register.php" id="santaForm">
            <input type="hidden" name="csrf_token" value="<?= cleanInput($_SESSION['csrf_token']) ?>">

            <label for="name">Full Name</label>
            <input id="name" type="text" name="name" placeholder="Enter your full name"
                   maxlength="100" autocomplete="name" required>

            <label for="student_id">Student ID</label>
            <input id="student_id" type="text" name="student_id" placeholder="Enter your student ID"
                   maxlength="50" autocomplete="off" required>

            <label for="roll_no">Roll Number</label>
            <input id="roll_no" type="number" name="roll_no" placeholder="Enter roll number (1–76)"
                   min="1" max="76" step="1" required>

            <label for="email">Email Address</label>
            <input id="email" type="email" name="email" placeholder="Enter your email address"
                   maxlength="254" autocomplete="email" required>

            <button type="submit" class="register-btn form-submit">Register for Secret Santa 🎁</button>
        </form>

        <a href="index.php" class="back-link">← Back to Home</a>
    </div>
    <script src="assets/js/script.js"></script>
</body>
</html>
