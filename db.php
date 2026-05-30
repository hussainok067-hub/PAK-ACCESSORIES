<?php
// db.php — Database Connection
// Edit these values with your InfinityFree MySQL credentials

define('DB_HOST', 'sql104.infinityfree.com');
define('DB_NAME', 'if0_42052332_Pa');
define('DB_USER', 'if0_42052332');
define('DB_PASS', 'hAddXTSnCvdul2');
try {
    $pdo = new PDO(
        "mysql:host=".DB_HOST.";dbname=".DB_NAME.";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch(PDOException $e) {
    die('<div style="font-family:sans-serif;padding:40px;text-align:center;background:#fce4ec;color:#c62828;border-radius:12px;margin:40px auto;max-width:500px">
        <h2>Database Connection Failed</h2>
        <p style="margin-top:12px">Please check your db.php credentials.<br><code style="font-size:13px">'.$e->getMessage().'</code></p>
    </div>');
}