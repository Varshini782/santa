<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/email.php';

// Admin pages contain private student data and Secret Santa assignments.
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

$error = '';
$message = $_SESSION['admin_flash'] ?? '';
unset($_SESSION['admin_flash']);

// Login
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    $password = (string)($_POST['password'] ?? '');

    if (!verifyCSRF()) {
        $error = 'Your session expired. Refresh the page and try again.';
    } elseif (!defined('ADMIN_PASSWORD') || ADMIN_PASSWORD === '') {
        $error = 'Admin password is not configured. Set SANTA_ADMIN_PASSWORD on the server.';
    } elseif (hash_equals((string)ADMIN_PASSWORD, $password)) {
        session_regenerate_id(true);
        $_SESSION['is_admin'] = true;
        header('Location: admin.php');
        exit;
    } else {
        $error = 'Incorrect admin password.';
    }
}

// Do not show any student information until authenticated.
if (empty($_SESSION['is_admin'])):
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login | Secret Santa</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="form-page">
    <main class="form-card">
        <div class="form-icon" aria-hidden="true">🔐</div>
        <h1>Admin Login</h1>
        <p>Secret Santa event management</p>
        <?php if ($error !== ''): ?>
            <div class="error-message" role="alert"><?= cleanInput($error) ?></div>
        <?php endif; ?>
        <form method="post" action="admin.php" autocomplete="on">
            <input type="hidden" name="csrf_token" value="<?= cleanInput($_SESSION['csrf_token']) ?>">
            <label for="admin-password">Admin password</label>
            <input id="admin-password" type="password" name="password" autocomplete="current-password" required>
            <button type="submit" name="login" class="register-btn form-submit">Login</button>
        </form>
    </main>
</body>
</html>
<?php
exit;
endif;

$pdo = getDB();

// Resend an email only from an authenticated, CSRF-protected admin request.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['resend'])) {
    if (!verifyCSRF()) {
        $_SESSION['admin_flash'] = 'Invalid or expired request. Please try again.';
    } else {
        $roll = filter_var($_POST['roll_no'] ?? null, FILTER_VALIDATE_INT);
        if ($roll === false || $roll === null || $roll < 1 || $roll > TOTAL_STUDENTS) {
            $_SESSION['admin_flash'] = 'Invalid roll number.';
        } else {
            $stmt = $pdo->prepare('SELECT name, email, assigned_roll FROM students WHERE roll_no = ?');
            $stmt->execute([$roll]);
            $student = $stmt->fetch();

            if (!$student) {
                $_SESSION['admin_flash'] = 'Student not found.';
            } else {
                $sent = sendSantaEmail(
                    (string)$student['name'],
                    (string)$student['email'],
                    (int)$student['assigned_roll']
                );

                $update = $pdo->prepare('UPDATE students SET email_status = ? WHERE roll_no = ?');
                $update->execute([$sent ? 'sent' : 'failed', $roll]);
                $_SESSION['admin_flash'] = $sent
                    ? 'Email successfully resent to roll number ' . $roll . '.'
                    : 'Email resend failed for roll number ' . $roll . '. Check the server error log.';
            }
        }
    }

    $redirect = 'admin.php';
    $query = [];
    if (!empty($_GET['q'])) $query['q'] = (string)$_GET['q'];
    if (!empty($_GET['status'])) $query['status'] = (string)$_GET['status'];
    if ($query) $redirect .= '?' . http_build_query($query);
    header('Location: ' . $redirect);
    exit;
}

// Search and status filters.
$search = trim((string)($_GET['q'] ?? ''));
$search = substr($search, 0, 100);
$statusFilter = (string)($_GET['status'] ?? 'all');
if (!in_array($statusFilter, ['all', 'sent', 'failed', 'pending'], true)) {
    $statusFilter = 'all';
}

$total = (int)$pdo->query('SELECT COUNT(*) FROM students')->fetchColumn();
$sentCount = (int)$pdo->query("SELECT COUNT(*) FROM students WHERE email_status = 'sent'")->fetchColumn();
$pendingCount = $total - $sentCount;
$remaining = max(0, TOTAL_STUDENTS - $total);

$assignmentCount = (int)$pdo->query('SELECT COUNT(*) FROM assignments')->fetchColumn();
$uniqueRecipients = (int)$pdo->query('SELECT COUNT(DISTINCT recipient_roll) FROM assignments')->fetchColumn();
$selfAssignments = (int)$pdo->query('SELECT COUNT(*) FROM assignments WHERE giver_roll = recipient_roll')->fetchColumn();
$rangeStmt = $pdo->prepare('SELECT COUNT(*) FROM assignments WHERE giver_roll < 1 OR giver_roll > ? OR recipient_roll < 1 OR recipient_roll > ?');
$rangeStmt->execute([TOTAL_STUDENTS, TOTAL_STUDENTS]);
$outOfRangeAssignments = (int)$rangeStmt->fetchColumn();

$mismatchStmt = $pdo->query(
    'SELECT COUNT(*) FROM students s LEFT JOIN assignments a ON a.giver_roll = s.roll_no '
    . 'WHERE a.giver_roll IS NULL OR s.assigned_roll != a.recipient_roll'
);
$assignmentMismatches = (int)$mismatchStmt->fetchColumn();
$drawLooksValid = $assignmentCount === TOTAL_STUDENTS
    && $uniqueRecipients === TOTAL_STUDENTS
    && $selfAssignments === 0
    && $outOfRangeAssignments === 0
    && $assignmentMismatches === 0;

$sql = 'SELECT id, name, student_id, roll_no, email, assigned_roll, email_status, created_at FROM students';
$where = [];
$params = [];
if ($search !== '') {
    $where[] = '(name LIKE ? OR student_id LIKE ? OR CAST(roll_no AS TEXT) LIKE ? OR email LIKE ?)';
    $needle = '%' . $search . '%';
    array_push($params, $needle, $needle, $needle, $needle);
}
if ($statusFilter !== 'all') {
    $where[] = 'email_status = ?';
    $params[] = $statusFilter;
}
if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
$sql .= ' ORDER BY roll_no ASC';
$listStmt = $pdo->prepare($sql);
$listStmt->execute($params);
$students = $listStmt->fetchAll();

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Santa Admin Dashboard</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .admin-extra{max-width:1200px;margin:0 auto;padding:0 18px 30px}
        .admin-header{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap}
        .admin-header a{color:inherit}
        .admin-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:14px;margin:20px 0}
        .admin-card{padding:18px;border-radius:14px;background:#fff;box-shadow:0 2px 12px #0000000d}
        .admin-card strong{display:block;font-size:28px;margin-bottom:5px}
        .admin-card span{color:#555}
        .admin-alert{padding:13px 16px;border-radius:10px;margin:15px 0;background:#e7f6ec;color:#155b32}
        .admin-alert.warn{background:#fff1d8;color:#784900}
        .admin-tools{display:flex;gap:10px;flex-wrap:wrap;margin:18px 0}
        .admin-tools input,.admin-tools select{padding:10px;border:1px solid #ccc;border-radius:8px;min-width:180px}
        .admin-table-wrap{overflow-x:auto}
        .admin-table-wrap table{min-width:900px;width:100%;border-collapse:collapse}
        .admin-table-wrap th,.admin-table-wrap td{padding:11px;text-align:left;border-bottom:1px solid #e7e7e7}
        .admin-table-wrap th{white-space:nowrap}
        .admin-status{font-weight:600}
        .admin-status.sent{color:#16733a}.admin-status.failed,.admin-status.pending{color:#a33}
        .admin-small-btn{padding:7px 10px;border:0;border-radius:7px;cursor:pointer}
        .admin-progress{width:100%;height:14px}
        .muted{color:#666;font-size:.92rem}
    </style>
</head>
<body class="dashboard-page">
<main class="admin-extra">
    <header class="admin-header">
        <h1>🎅 Santa Admin Dashboard</h1>
        <a href="logout.php">Logout</a>
    </header>

    <?php if ($message !== ''): ?>
        <div class="admin-alert" role="status"><?= cleanInput($message) ?></div>
    <?php endif; ?>

    <h2>Event overview 🎄</h2>
    <section class="admin-grid" aria-label="Event statistics">
        <div class="admin-card"><strong><?= $total ?></strong><span>Registered students</span></div>
        <div class="admin-card"><strong><?= $remaining ?></strong><span>Registrations remaining (of <?= TOTAL_STUDENTS ?>)</span></div>
        <div class="admin-card"><strong><?= $sentCount ?></strong><span>Emails sent</span></div>
        <div class="admin-card"><strong><?= $pendingCount ?></strong><span>Emails pending / failed</span></div>
    </section>

    <div class="admin-card">
        <p><strong>Registration progress: <?= $total ?> / <?= TOTAL_STUDENTS ?></strong></p>
        <progress class="admin-progress" value="<?= min($total, TOTAL_STUDENTS) ?>" max="<?= TOTAL_STUDENTS ?>"></progress>
        <p class="muted">Email counts are based on the email_status field in the students table.</p>
    </div>

    <div class="admin-alert <?= $drawLooksValid ? '' : 'warn' ?>" role="status">
        <strong>Assignment integrity: <?= $drawLooksValid ? 'Basic checks passed' : 'Needs review' ?></strong><br>
        Draw rows: <?= $assignmentCount ?> / <?= TOTAL_STUDENTS ?> · Unique recipients: <?= $uniqueRecipients ?> · Self-assignments: <?= $selfAssignments ?> · Out-of-range assignments: <?= $outOfRangeAssignments ?> · Registered-student mismatches: <?= $assignmentMismatches ?>.
        <p class="muted">These checks validate the stored draw structure; they do not independently prove every email was delivered or read.</p>
    </div>

    <h2>Student registration details</h2>
    <form class="admin-tools" method="get" action="admin.php">
        <input type="search" name="q" value="<?= cleanInput($search) ?>" placeholder="Search name, ID, roll or email" aria-label="Search students">
        <select name="status" aria-label="Filter by email status">
            <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>All email statuses</option>
            <option value="sent" <?= $statusFilter === 'sent' ? 'selected' : '' ?>>Sent</option>
            <option value="failed" <?= $statusFilter === 'failed' ? 'selected' : '' ?>>Failed</option>
            <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>Pending</option>
        </select>
        <button type="submit" class="small-btn">Search</button>
        <a href="admin.php">Clear filters</a>
    </form>

    <p class="muted">Showing <?= count($students) ?> student record(s). Assigned numbers are confidential; keep this page restricted to the event administrator.</p>
    <div class="admin-table-wrap admin-card">
        <table>
            <thead><tr>
                <th>Name</th><th>Student ID</th><th>Roll no.</th><th>Email</th>
                <th>Assigned number</th><th>Email status</th><th>Action</th>
            </tr></thead>
            <tbody>
            <?php if (!$students): ?>
                <tr><td colspan="7">No students match this search/filter.</td></tr>
            <?php else: foreach ($students as $student): ?>
                <?php $emailStatus = (string)($student['email_status'] ?? 'pending'); ?>
                <tr>
                    <td><?= cleanInput((string)$student['name']) ?></td>
                    <td><?= cleanInput((string)$student['student_id']) ?></td>
                    <td><?= (int)$student['roll_no'] ?></td>
                    <td><?= cleanInput((string)$student['email']) ?></td>
                    <td><?= (int)$student['assigned_roll'] ?></td>
                    <td><span class="admin-status <?= cleanInput($emailStatus) ?>"><?= cleanInput(ucfirst($emailStatus)) ?></span></td>
                    <td>
                        <?php if ($emailStatus !== 'sent'): ?>
                            <form method="post" action="admin.php<?= $search !== '' || $statusFilter !== 'all' ? '?' . htmlspecialchars(http_build_query(['q' => $search, 'status' => $statusFilter]), ENT_QUOTES, 'UTF-8') : '' ?>">
                                <input type="hidden" name="csrf_token" value="<?= cleanInput($_SESSION['csrf_token']) ?>">
                                <input type="hidden" name="roll_no" value="<?= (int)$student['roll_no'] ?>">
                                <button type="submit" name="resend" class="admin-small-btn">Resend email</button>
                            </form>
                        <?php else: ?>
                            <span class="muted">Sent</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</main>
</body>
</html>
