-- ============================================================
--  db_schema.sql  —  чистая схема БД для sushi-template
--  Импортировать один раз при установке:
--    mysql -u USER -p DB_NAME < db_schema.sql
-- ============================================================

SET NAMES utf8mb4;
SET time_zone = '+05:00';

-- Пользователи
CREATE TABLE IF NOT EXISTS users (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  phone         VARCHAR(20) UNIQUE,
  name          VARCHAR(100),
  birth_date    DATE,
  points        INT DEFAULT 100,
  last_order_at DATETIME,
  created_at    DATETIME DEFAULT NOW()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Сессии (авторизация по телефону)
CREATE TABLE IF NOT EXISTS sessions (
  id         VARCHAR(64) PRIMARY KEY,
  user_id    INT NOT NULL,
  expires_at DATETIME NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Категории меню
CREATE TABLE IF NOT EXISTS menu_categories (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(100) NOT NULL,
  slug        VARCHAR(100) NOT NULL,
  sort_order  INT DEFAULT 0,
  is_active   TINYINT DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Позиции меню
CREATE TABLE IF NOT EXISTS menu_items (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  category_id    INT NOT NULL,
  name           VARCHAR(200) NOT NULL,
  description    TEXT,
  price          DECIMAL(10,2) NOT NULL DEFAULT 0,
  weight_grams   INT,
  pieces         INT DEFAULT NULL,
  image_url      VARCHAR(500),
  emoji          VARCHAR(10) DEFAULT NULL,
  is_active      TINYINT DEFAULT 1,
  is_stop        TINYINT DEFAULT 0 COMMENT '1 = временно нет в наличии',
  sort_order     INT DEFAULT 0,
  updated_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (category_id) REFERENCES menu_categories(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Заказы
CREATE TABLE IF NOT EXISTS orders (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  display_number INT DEFAULT NULL COMMENT 'Порядковый номер заказа для оператора',
  user_id        INT,
  items_total    INT NOT NULL,
  delivery_cost  INT DEFAULT 0,
  promo_code     VARCHAR(20),
  promo_discount INT DEFAULT 0,
  points_spent   INT DEFAULT 0,
  points_earned  INT DEFAULT 0,
  total_paid     INT NOT NULL,
  items_json     TEXT COMMENT 'JSON позиций заказа',
  delivery_type  ENUM('delivery','self') DEFAULT 'delivery',
  address        VARCHAR(300),
  pay_type       ENUM('qr','cash') DEFAULT 'qr',
  comment        TEXT,
  status         ENUM('pending','new','cooking','delivering','done','cancelled') DEFAULT 'pending',
  is_test        TINYINT DEFAULT 0,
  client_phone   VARCHAR(20),
  client_name    VARCHAR(100),
  delivery_date  DATETIME DEFAULT NULL,
  created_at     DATETIME DEFAULT NOW(),
  delivered_at   DATETIME,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Начисление/списание баллов
CREATE TABLE IF NOT EXISTS points_log (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  user_id    INT NOT NULL,
  order_id   INT,
  delta      INT NOT NULL,
  reason     VARCHAR(100),
  created_at DATETIME DEFAULT NOW(),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Конфигурация программы лояльности
CREATE TABLE IF NOT EXISTS loyalty_config (
  key_name VARCHAR(50) PRIMARY KEY,
  value    VARCHAR(200),
  comment  VARCHAR(200)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO loyalty_config VALUES
  ('earn_pct',        '3',   '% начисления от суммы товаров'),
  ('spend_max_pct',   '30',  'Макс % списания от суммы товаров'),
  ('min_order_spend', '0',   'Мин сумма заказа для списания (0 = нет ограничения)'),
  ('welcome_bonus',   '100', 'Баллы за регистрацию'),
  ('expire_days',     '180', 'Дней до сгорания баллов');

-- Отзывы
CREATE TABLE IF NOT EXISTS reviews (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  order_id    INT NOT NULL,
  token       VARCHAR(64) NOT NULL UNIQUE,
  phone       VARCHAR(20) DEFAULT NULL,
  rating      TINYINT DEFAULT NULL,
  comment     TEXT DEFAULT NULL,
  source      VARCHAR(20) DEFAULT 'site',
  consent     TINYINT DEFAULT 0,
  created_at  DATETIME DEFAULT NOW(),
  answered_at DATETIME DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Аналитика сессий (опционально)
CREATE TABLE IF NOT EXISTS analytics_sessions (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  session_id VARCHAR(64) UNIQUE,
  user_agent TEXT,
  ip         VARCHAR(45),
  referer    VARCHAR(500),
  created_at DATETIME DEFAULT NOW()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
