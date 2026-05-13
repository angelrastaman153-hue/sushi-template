# MEMORY.md — sushi-template

## Что это за проект
Шаблон сайта доставки суши для продажи другим ресторанам (white-label).
Основан на `sushiwithlove-ru` — реальном сайте Михаила в Кургане.

**GitHub:** https://github.com/angelrastaman153-hue/sushi-template

## Цель
Михаил продаёт сайт другим ресторанам (цель: 10–30 клиентов в год).
На каждого клиента уходит ~2 часа настройки.

## Как подключить нового клиента
1. Клонировать это репо → заполнить `client.config.js` → `api/config.php` → загрузить на хостинг клиента → открыть `/api/setup.php` → добавить меню через `/api/admin/menu.php`
2. Подробно — см. `SETUP.md`

## Стек
- Чистый HTML/CSS/JS (один файл `index.html`)
- PHP + MySQL (Beget или любой shared-хостинг)
- Без фреймворков, без npm

## Что убрано из оригинала
- VK интеграция — нет
- FrontPad интеграция — нет
- Telegram бот — нет
- Telegram Mini App — нет

## Что оставлено
- Сайт + корзина + оформление заказа
- Авторизация по телефону
- Панель оператора (`/api/operator/`)
- Управление меню (`/api/admin/menu.php`)
- Программа лояльности (баллы)
- Отзывы

## Ключевые файлы
- `client.config.js` — ВСЯ настройка под клиента (единственный файл который меняется)
- `index.html` — сайт, читает CLIENT_CONFIG автоматически
- `api/config.php` — секреты (не в git)
- `api/config.example.php` — шаблон конфига
- `db_schema.sql` — импортировать один раз на новом хостинге
- `api/admin/menu.php` — CRUD меню (Basic Auth: admin / ADMIN_PASS)
- `SETUP.md` — инструкция 11 шагов

## Принцип работы client.config.js
- JS подключается в `index.html` через `<script src="client.config.js">`
- Переменная `window.CLIENT_CONFIG` читается функцией `cfg(key, fallback)`
- При DOMContentLoaded: обновляются логотип, телефоны, часы, адрес в DOM
- Цвета применяются через CSS custom properties
- FREE_DELIVERY_THRESHOLD и DELIVERY_COST берутся из конфига
- Промокоды строятся из `CLIENT_CONFIG.promoCodes` (тип: `pickup_percent`)
- Overpass bbox для автодополнения адреса берётся из `CLIENT_CONFIG.cityBbox`

## Хостинг клиентов
Зависит от клиента — может быть их собственный хостинг или Beget.

## TODO (открытые задачи)
- Добавить зоны доставки на карте под каждого клиента (сейчас пустой массив, нужны GPS-координаты)
- Промо-карточки настраивать вручную под каждого клиента (сейчас пример-заглушка)
- Мета-теги обновлять вручную в `index.html` при деплое
