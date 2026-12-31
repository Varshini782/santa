<?php

declare(strict_types=1);

require_once __DIR__ . '/config.php';


function getDB(): PDO
{
    static $pdo = null;

    // Reuse existing database connection
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    // Check SQLite extension
    if (!extension_loaded('pdo_sqlite')) {
        throw new RuntimeException(
            'PHP extension pdo_sqlite is not enabled.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Database Directory
    |--------------------------------------------------------------------------
    | Railway: /data (persistent volume)
    | Windows: Private folder outside project
    */

    $privateDirectory = getenv('SANTA_DATA_DIR')
        ?: dirname(__DIR__)
        . DIRECTORY_SEPARATOR
        . 'santa-private-data';


    // Create database directory if necessary
    if (
        !is_dir($privateDirectory) &&
        !mkdir($privateDirectory, 0700, true) &&
        !is_dir($privateDirectory)
    ) {
        throw new RuntimeException(
            'Could not create database directory: '
            . $privateDirectory
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Database File
    |--------------------------------------------------------------------------
    */

    $databasePath = $privateDirectory
        . DIRECTORY_SEPARATOR
        . 'santa.sqlite';


    /*
    |--------------------------------------------------------------------------
    | Migrate Existing Database
    |--------------------------------------------------------------------------
    | If an old database exists in the project/data folder,
    | copy it to the new private location.
    */

    $legacyPath = __DIR__
        . DIRECTORY_SEPARATOR
        . 'data'
        . DIRECTORY_SEPARATOR
        . 'santa.sqlite';


    if (
        !is_file($databasePath) &&
        is_file($legacyPath)
    ) {
        if (!copy($legacyPath, $databasePath)) {
            throw new RuntimeException(
                'Could not migrate existing SQLite database.'
            );
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Connect to SQLite
    |--------------------------------------------------------------------------
    */

    $pdo = new PDO(
        'sqlite:' . $databasePath,
        null,
        null,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,

            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,

            PDO::ATTR_TIMEOUT => 10,
        ]
    );


    // Enable database safety settings
    $pdo->exec('PRAGMA foreign_keys = ON');

    $pdo->exec('PRAGMA busy_timeout = 10000');


    /*
    |--------------------------------------------------------------------------
    | Students Table
    |--------------------------------------------------------------------------
    */

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS students (

            id INTEGER PRIMARY KEY AUTOINCREMENT,

            name TEXT NOT NULL,

            student_id TEXT NOT NULL UNIQUE,

            roll_no INTEGER NOT NULL UNIQUE
                CHECK (roll_no BETWEEN 1 AND 76),

            email TEXT NOT NULL UNIQUE,

            assigned_roll INTEGER NOT NULL
                CHECK (assigned_roll BETWEEN 1 AND 76),

            email_status TEXT NOT NULL DEFAULT 'pending'
                CHECK (
                    email_status IN ('pending', 'sent', 'failed')
                ),

            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP

        )
    ");


    /*
    |--------------------------------------------------------------------------
    | Assignments Table
    |--------------------------------------------------------------------------
    */

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS assignments (

            giver_roll INTEGER PRIMARY KEY
                CHECK (giver_roll BETWEEN 1 AND 76),

            recipient_roll INTEGER NOT NULL UNIQUE
                CHECK (recipient_roll BETWEEN 1 AND 76),

            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

            CHECK (giver_roll <> recipient_roll)

        )
    ");


    // Return database connection
    return $pdo;

}

