<?php
// ==========================================================
// Database Connection (PDO Prepared Statements — NFR-02)
// ==========================================================

$host = 'your_db_host';
$dbname = 'your_db_name';
$username = 'your_db_username';
$password = 'your_db_password'; // Can't show you :)))

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );
} catch (PDOException $e) {
    die("Database connection failed: " . htmlspecialchars($e->getMessage()));
}
?>