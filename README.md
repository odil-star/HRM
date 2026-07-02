# AttendanceOS v2.0

Профессиональная система учёта посещаемости сотрудников на чистом PHP + MySQL.

## Требования

- PHP 8.1+
- MySQL 5.7+ / MariaDB 10.3+
- Расширения PHP: `pdo_mysql`
- XAMPP / любой веб-сервер

## Быстрый старт

### 1. XAMPP

Убедитесь что Apache и MySQL запущены в XAMPP Control Panel.

Откройте в браузере:
```
http://localhost/attendance/
```

### 2. Встроенный сервер PHP

```bash
php -S localhost:8000 -t attendance/
```

Откройте: http://localhost:8000

## Настройка БД

Файл `config.php` — настройки подключения:

```php
define('DB_HOST',    'localhost');
define('DB_NAME',    'first');     // имя БД
define('DB_USER',    'root');
define('DB_PASS',    '');          // пароль
define('DB_CHARSET', 'utf8mb4');
```

> Таблицы создаются **автоматически** при первом запуске. Тестовые данные (8 сотрудников + 2 месяца посещаемости) также заполняются автоматически.

## Структура проекта

```
attendance/
├── index.php           # Главная — таблица посещаемости
├── mark.php            # AJAX-эндпоинт смены статуса
├── request.php         # Форма подачи заявки
├── requests.php        # Список заявок + одобрение/отклонение
├── stats.php           # Аналитика: тепловая карта, топ-5, отделы
├── employees.php       # Управление сотрудниками
├── export.php          # Экспорт в CSV
├── config.php          # Настройки БД
└── includes/
│   ├── db.php          # PDO MySQL, схема таблиц, seed-данные
│   ├── auth.php        # CSRF-токены
│   ├── functions.php   # Хелперы: статусы, даты, аватары, sparklines
│   └── layout.php      # Header / sidebar / footer
└── assets/
    ├── style.css       # Полная тёмная тема (CSS custom properties)
    └── icons.php       # SVG-иконки + аватары + arc + sparkline
```

## Схема БД

```sql
employees  (id, name, department, position, avatar_color, is_active, created_at)
attendance (id, employee_id, date, status, note, marked_at)
           UNIQUE(employee_id, date)
           status: present | absent | sick | vacation | late | remote
requests   (id, employee_id, type, date_from, date_to, reason, status, reviewed_at, created_at)
           type:   sick | vacation | remote | other
           status: pending | approved | rejected
```

## Функциональность

| Страница | Возможности |
|----------|-------------|
| `index.php` | KPI-карточки, таблица с AJAX-кликами, навигация по месяцам без reload, поиск |
| `mark.php` | AJAX POST → JSON, INSERT ON DUPLICATE KEY UPDATE |
| `requests.php` | Фильтр-табы, карточки, confirm-диалог, автозаполнение attendance |
| `request.php` | Форма с live-preview, date validation |
| `stats.php` | SVG heatmap 3 мес., top-5 сотрудников, % по отделам |
| `employees.php` | Карточки с arc-прогрессом, добавление, архивация, live-preview аватара |
| `export.php` | CSV с BOM (для Excel), все статусы на русском |

## Статусы посещаемости

| Код | Цвет | Значение |
|-----|------|----------|
| `present` | Зелёный | Пришёл |
| `late` | Оранжевый | Опоздал |
| `absent` | Красный | Прогул |
| `sick` | Синий | Больничный |
| `vacation` | Cyan | Отпуск |
| `remote` | Фиолетовый | Удалённая работа |

## Безопасность

- Prepared statements (PDO) — везде без исключений
- CSRF-токены на всех POST-формах и AJAX-запросах
- Валидация типов и диапазонов на сервере
- `htmlspecialchars` на всём выводе
