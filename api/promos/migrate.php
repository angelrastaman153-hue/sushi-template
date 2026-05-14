<?php
// Создание таблицы акций + тестовые данные
// Запуск: GET /api/promos/migrate.php?key=setup_demo_2026

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';

$key = isset($_GET['key']) ? $_GET['key'] : '';
if ($key !== SETUP_KEY) { http_response_code(403); die('Forbidden'); }

$pdo = db();

$pdo->exec("CREATE TABLE IF NOT EXISTS promos (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  title       VARCHAR(100) NOT NULL,
  tag         VARCHAR(100) DEFAULT '',
  description TEXT,
  promo_code  VARCHAR(50)  DEFAULT '',
  full_text   TEXT,
  image_url   VARCHAR(255) DEFAULT '',
  emoji       VARCHAR(10)  DEFAULT '🎁',
  bg_class    VARCHAR(10)  DEFAULT 'p1',
  is_active   TINYINT(1)   DEFAULT 1,
  sort_order  INT          DEFAULT 0,
  created_at  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$count = $pdo->query('SELECT COUNT(*) FROM promos')->fetchColumn();
if ($count == 0) {
    $ins = $pdo->prepare('INSERT INTO promos (title,tag,description,promo_code,full_text,image_url,emoji,bg_class,sort_order) VALUES (?,?,?,?,?,?,?,?,?)');
    $ins->execute(['САМОВЫВОЗ','САМОВЫВОЗ · ПРОМОКОД','Скидка 10% при самовывозе','САМОВЫВОЗ','Промокод САМОВЫВОЗ. Скидка 10% на весь заказ при выборе самовывоза. Выберите «Самовывоз» при оформлении.','photos/promo/promo-sv10.png','🚶','p3',10]);
    $ins->execute(['ДЕНЬ РОЖДЕНИЯ','ДР · ПРОМОКОД','Скидка 15% в день рождения','BDAY1','Промокод BDAY1 — скидка 15% в день рождения. Введите промокод при оформлении заказа. Действует 1 день.','photos/promo/promo-bday.png','🎂','p2',20]);
    $ins->execute(['ВЛЮБЛЁННЫМ','14 ФЕВРАЛЯ · ПРОМОКОД','Скидка 10% для пар','1LOVE','Промокод 1LOVE — скидка 10% для влюблённых. Подарите себе вечер с суши вместе! Действует в любой день.','photos/promo/promo-1love.png','❤️','p1',30]);
    echo "OK: таблица создана, 3 акции добавлены\n";
} else {
    echo "OK: таблица уже существует, данные не перезаписаны (строк: $count)\n";
}
