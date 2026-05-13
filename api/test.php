<?php
echo "PHP works! Version: " . phpversion() . "<br>";
echo "Dir: " . __DIR__ . "<br>";

$dbFile = __DIR__ . '/db.php';
echo "db.php exists: " . (file_exists($dbFile) ? 'YES' : 'NO') . "<br>";

// Попробуем подключиться к MySQL
try {
    $pdo = new PDO(
        'mysql:host=localhost;dbname=angelros_swl;charset=utf8mb4',
        'angelros_swl', 'ArastamaN45',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    echo "MySQL: OK<br>";
} catch (PDOException $e) {
    echo "MySQL ERROR: " . $e->getMessage() . "<br>";
}
