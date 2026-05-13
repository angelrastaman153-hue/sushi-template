<?php
// Шаблон конфига — скопируй в api/config.php и заполни реальными значениями
// api/config.php НЕ коммитится (см. .gitignore)

// ── База данных ───────────────────────────────────────────
define('DB_HOST', 'localhost');
define('DB_USER', 'your_db_user');
define('DB_PASS', 'your_db_password');
define('DB_NAME', 'your_db_name');

// ── Сессии ────────────────────────────────────────────────
define('SESSION_DAYS', 30);

// ── Telegram бот (уведомления о заказах, опционально) ─────
define('BOT_TOKEN', 'your_telegram_bot_token_here');
define('BOT_NAME',  'your_bot_username');

// ── Домен сайта ───────────────────────────────────────────
define('SITE_URL', 'https://example.ru');

// ── Пароль для панели администратора (/api/admin/) ────────
define('ADMIN_PASS', 'придумай_сложный_пароль');

// ── Ключ для скрипта первичной установки БД ───────────────
// После запуска /api/setup.php — удали файл с сервера!
define('SETUP_KEY', 'придумай_секретный_ключ_для_setup');
