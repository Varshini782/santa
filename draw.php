<?php
declare(strict_types=1);

require_once __DIR__ . '/database.php';

/**
 * Create one permanent Secret Santa permutation. Call inside a write
 * transaction (BEGIN IMMEDIATE) so two simultaneous registrations cannot
 * create competing draws. Existing complete draws are never changed.
 */
function generateSecretAssignments(PDO $pdo): void
{
    $count = (int)$pdo->query('SELECT COUNT(*) FROM assignments')->fetchColumn();
    if ($count === TOTAL_STUDENTS) {
        return;
    }
    if ($count !== 0) {
        throw new RuntimeException('The Secret Santa draw is incomplete (' . $count . '/76). Ask the administrator to inspect the database; the draw was not regenerated.');
    }

    // Sattolo's algorithm creates a single cycle: every recipient is unique
    // and nobody is assigned their own roll number.
    $numbers = range(1, TOTAL_STUDENTS);
    for ($i = count($numbers) - 1; $i > 0; $i--) {
        $j = random_int(0, $i - 1);
        [$numbers[$i], $numbers[$j]] = [$numbers[$j], $numbers[$i]];
    }

    $insert = $pdo->prepare('INSERT INTO assignments (giver_roll, recipient_roll) VALUES (?, ?)');
    foreach ($numbers as $index => $recipient) {
        $insert->execute([$index + 1, $recipient]);
    }

    $verify = (int)$pdo->query('SELECT COUNT(*) FROM assignments')->fetchColumn();
    if ($verify !== TOTAL_STUDENTS) {
        throw new RuntimeException('Secret Santa draw verification failed.');
    }
}
