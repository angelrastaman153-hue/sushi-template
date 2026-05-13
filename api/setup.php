<?php
// ОДНОРАЗОВЫЙ СКРИПТ — запустить один раз, потом удалить с сервера!
// Открыть в браузере: https://ВАШ-ДОМЕН/api/setup.php?key=ЗАМЕНИ_НА_СВОЙ_СЕКРЕТ
// Ключ задаётся в api/config.php: define('SETUP_KEY', '...');

error_reporting(E_ALL);
ini_set('display_errors', 1);

require __DIR__ . '/config.php';
if (!defined('SETUP_KEY')) { http_response_code(403); die('Задайте SETUP_KEY в api/config.php'); }
if ((isset($_GET['key']) ? $_GET['key'] : '') !== SETUP_KEY) {
    http_response_code(403); die('Forbidden');
}

require __DIR__ . '/db.php';
$pdo = db();

// Запускаем схему из db_schema.sql
$schemaFile = dirname(__DIR__) . '/db_schema.sql';
if (!file_exists($schemaFile)) { die('Файл db_schema.sql не найден'); }

$sql = file_get_contents($schemaFile);
foreach (array_filter(array_map('trim', explode(';', $sql))) as $q) {
    if (!$q || strpos(ltrim($q), '--') === 0) continue;
    try {
        $pdo->exec($q);
        echo "OK: " . htmlspecialchars(substr(preg_replace('/\s+/', ' ', $q), 0, 80)) . "...<br>";
    } catch (PDOException $e) {
        echo "ERR: " . htmlspecialchars($e->getMessage()) . "<br>";
    }
}

echo "<br><b>Готово. Удали этот файл с сервера!</b>";
