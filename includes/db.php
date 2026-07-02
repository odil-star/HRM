<?php
declare(strict_types=1);

function get_db(): PDO {
    static $pdo = null;
    if ($pdo !== null) return $pdo;

    require_once dirname(__DIR__) . '/config.php';

    try {
        $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET);
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $e) {
        http_response_code(503);
        $msg = htmlspecialchars($e->getMessage());
        echo <<<HTML
        <!DOCTYPE html><html lang="ru"><head><meta charset="UTF-8"><title>Ошибка БД</title>
        <style>body{background:#0f1117;color:#e2e8f0;font-family:system-ui;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0}
        .box{background:#1a1d27;border:1px solid #ef4444;border-radius:12px;padding:32px;max-width:500px;text-align:center}
        h2{color:#ef4444;margin-bottom:12px}pre{background:#0f1117;padding:12px;border-radius:8px;font-size:.8rem;text-align:left;overflow:auto;color:#f87171}</style>
        </head><body><div class="box"><h2>Ошибка подключения к MySQL</h2>
        <p>Проверьте настройки в <code>config.php</code></p><pre>$msg</pre></div></body></html>
        HTML;
        exit;
    }

    initDB($pdo);
    return $pdo;
}

function initDB(PDO $pdo): void {
    // ── Существующие таблицы (без изменений) ─────────────────────────────
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS employees (
            id           INT AUTO_INCREMENT PRIMARY KEY,
            name         VARCHAR(100) NOT NULL,
            department   VARCHAR(100) DEFAULT 'Общий отдел',
            position     VARCHAR(100) DEFAULT '',
            avatar_color VARCHAR(7)   DEFAULT '#4f46e5',
            is_active    TINYINT(1)   DEFAULT 1,
            created_at   DATETIME     DEFAULT NOW()
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS attendance (
            id          INT AUTO_INCREMENT PRIMARY KEY,
            employee_id INT NOT NULL,
            date        DATE NOT NULL,
            status      ENUM('present','absent','sick','vacation','late','remote') NOT NULL,
            note        VARCHAR(255) DEFAULT '',
            marked_at   DATETIME DEFAULT NOW(),
            UNIQUE KEY  uniq_emp_date (employee_id, date),
            FOREIGN KEY (employee_id) REFERENCES employees(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS requests (
            id          INT AUTO_INCREMENT PRIMARY KEY,
            employee_id INT NOT NULL,
            type        ENUM('sick','vacation','remote','other','day_off','absence') NOT NULL,
            date_from   DATE NOT NULL,
            date_to     DATE NOT NULL,
            reason      TEXT DEFAULT '',
            status      ENUM('pending','approved','rejected') DEFAULT 'pending',
            reviewed_at DATETIME NULL,
            created_at  DATETIME DEFAULT NOW(),
            FOREIGN KEY (employee_id) REFERENCES employees(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    // ── Новая таблица пользователей ───────────────────────────────────────
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id            INT AUTO_INCREMENT PRIMARY KEY,
            username      VARCHAR(50)  NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            role          ENUM('employee','manager') NOT NULL DEFAULT 'employee',
            employee_id   INT NULL,
            name          VARCHAR(100) NOT NULL,
            created_at    DATETIME DEFAULT NOW(),
            FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    // ── Безопасные миграции существующей таблицы requests ────────────────

    // Расширяем ENUM type если не хватает новых значений
    $typeCol = $pdo->query("
        SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME   = 'requests'
          AND COLUMN_NAME  = 'type'
    ")->fetchColumn();

    if ($typeCol && strpos((string)$typeCol, 'day_off') === false) {
        $pdo->exec("
            ALTER TABLE requests
            MODIFY COLUMN type ENUM('sick','vacation','remote','other','day_off','absence') NOT NULL
        ");
    }

    // Добавляем колонку manager_comment если её нет
    $hasMgrComment = (int)$pdo->query("
        SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME   = 'requests'
          AND COLUMN_NAME  = 'manager_comment'
    ")->fetchColumn();

    if (!$hasMgrComment) {
        $pdo->exec("ALTER TABLE requests ADD COLUMN manager_comment TEXT NULL AFTER reviewed_at");
    }

    // ── Миграции таблицы users ────────────────────────────────────────────

    // Расширяем ENUM role до hr и admin
    $usrRoleType = $pdo->query("
        SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'role'
    ")->fetchColumn();
    if ($usrRoleType && strpos((string)$usrRoleType, "'hr'") === false) {
        $pdo->exec("
            ALTER TABLE users
            MODIFY COLUMN role ENUM('employee','manager','hr','admin') NOT NULL DEFAULT 'employee'
        ");
    }

    // Добавляем is_active в users
    $hasUsrActive = (int)$pdo->query("
        SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'is_active'
    ")->fetchColumn();
    if (!$hasUsrActive) {
        $pdo->exec("ALTER TABLE users ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER name");
    }

    // Добавляем manager_id в employees
    $hasMgrId = (int)$pdo->query("
        SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND COLUMN_NAME = 'manager_id'
    ")->fetchColumn();
    if (!$hasMgrId) {
        $pdo->exec("ALTER TABLE employees ADD COLUMN manager_id INT NULL AFTER position");
    }

    // Расширяем ENUM status в attendance (добавляем business_trip и day_off)
    $attStatusType = $pdo->query("
        SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance' AND COLUMN_NAME = 'status'
    ")->fetchColumn();
    if ($attStatusType && strpos((string)$attStatusType, "'business_trip'") === false) {
        $pdo->exec("
            ALTER TABLE attendance
            MODIFY COLUMN status ENUM('present','absent','sick','vacation','late','remote','business_trip','day_off') NOT NULL
        ");
    }

    // ── Новые колонки employees ───────────────────────────────────────────
    $empCols = $pdo->query("
        SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees'
    ")->fetchAll(PDO::FETCH_COLUMN);
    $empCols = array_flip($empCols);

    if (!isset($empCols['birth_date'])) {
        $pdo->exec("ALTER TABLE employees ADD COLUMN birth_date DATE NULL AFTER name");
    }
    if (!isset($empCols['phone'])) {
        $pdo->exec("ALTER TABLE employees ADD COLUMN phone VARCHAR(20) NOT NULL DEFAULT '' AFTER avatar_color");
    }
    if (!isset($empCols['email'])) {
        $pdo->exec("ALTER TABLE employees ADD COLUMN email VARCHAR(100) NOT NULL DEFAULT '' AFTER phone");
    }
    if (!isset($empCols['hired_at'])) {
        $pdo->exec("ALTER TABLE employees ADD COLUMN hired_at DATE NULL AFTER email");
    }
    if (!isset($empCols['employee_number'])) {
        $pdo->exec("ALTER TABLE employees ADD COLUMN employee_number VARCHAR(20) NOT NULL DEFAULT '' AFTER hired_at");
    }
    if (!isset($empCols['work_start_time'])) {
        $pdo->exec("ALTER TABLE employees ADD COLUMN work_start_time TIME NOT NULL DEFAULT '09:00:00' AFTER is_active");
    }
    if (!isset($empCols['work_norm_hours'])) {
        $pdo->exec("ALTER TABLE employees ADD COLUMN work_norm_hours DECIMAL(4,2) NOT NULL DEFAULT 8.00 AFTER work_start_time");
    }
    if (!isset($empCols['vacation_days_total'])) {
        $pdo->exec("ALTER TABLE employees ADD COLUMN vacation_days_total INT NOT NULL DEFAULT 28 AFTER work_norm_hours");
    }

    // ── Новые колонки attendance ──────────────────────────────────────────
    $attCols = $pdo->query("
        SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance'
    ")->fetchAll(PDO::FETCH_COLUMN);
    $attCols = array_flip($attCols);

    if (!isset($attCols['arrival_time'])) {
        $pdo->exec("ALTER TABLE attendance ADD COLUMN arrival_time TIME NULL AFTER note");
    }
    if (!isset($attCols['departure_time'])) {
        $pdo->exec("ALTER TABLE attendance ADD COLUMN departure_time TIME NULL AFTER arrival_time");
    }

    // ── Таблица праздничных дней ─────────────────────────────────────────
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS holidays (
            id         INT AUTO_INCREMENT PRIMARY KEY,
            name       VARCHAR(100) NOT NULL,
            is_annual  TINYINT(1)   NOT NULL DEFAULT 0,
            month_day  CHAR(5)      NULL COMMENT 'MM-DD для ежегодных',
            date       DATE         NULL COMMENT 'конкретная дата',
            created_at DATETIME     DEFAULT NOW()
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    // Сид праздников (только если таблица пустая)
    if ((int)$pdo->query("SELECT COUNT(*) FROM holidays")->fetchColumn() === 0) {
        $ins_h = $pdo->prepare(
            "INSERT INTO holidays (name, is_annual, month_day) VALUES (?, 1, ?)"
        );
        $ins_h->execute(['Новый год',                    '01-01']);
        $ins_h->execute(['Международный женский день',   '03-08']);
        $ins_h->execute(['Навруз',                       '03-21']);
        $ins_h->execute(['День памяти и почестей',       '05-09']);
        $ins_h->execute(['День независимости',           '09-01']);
        $ins_h->execute(['День учителя',                 '10-01']);
        $ins_h->execute(['День Конституции',             '12-08']);
    }

    // ── Сид данных ────────────────────────────────────────────────────────
    if ((int)$pdo->query("SELECT COUNT(*) FROM employees")->fetchColumn() === 0) {
        seedData($pdo);
    }

    if ((int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn() === 0) {
        seedUsers($pdo);
    }

    // Добавляем HR аккаунт если отсутствует
    $hrExists = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE username = 'hr'")->fetchColumn();
    if (!$hrExists) {
        $pdo->prepare(
            "INSERT INTO users (username, password_hash, role, employee_id, name) VALUES (?,?,?,NULL,?)"
        )->execute(['hr', password_hash('hr123', PASSWORD_DEFAULT), 'hr', 'HR Менеджер']);
    }

    // ── Таблица графиков работы ───────────────────────────────────────────
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS work_schedules (
            id             INT AUTO_INCREMENT PRIMARY KEY,
            employee_id    INT NOT NULL,
            schedule_type  ENUM('5/2','6/1','2/2','shift','individual') NOT NULL DEFAULT '5/2',
            workdays       TINYINT UNSIGNED NOT NULL DEFAULT 31
                           COMMENT 'bitmask: bit0=Пн,bit1=Вт,bit2=Ср,bit3=Чт,bit4=Пт,bit5=Сб,bit6=Вс',
            start_time     TIME NOT NULL DEFAULT '09:00:00',
            end_time       TIME NOT NULL DEFAULT '18:00:00',
            lunch_minutes  SMALLINT NOT NULL DEFAULT 60,
            norm_hours     DECIMAL(4,2) NOT NULL DEFAULT 8.00,
            effective_from DATE NOT NULL,
            effective_to   DATE NULL,
            created_by     INT NULL,
            created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_emp_date (employee_id, effective_from)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    // ── Журнал изменений графиков ─────────────────────────────────────────
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS work_schedule_logs (
            id          INT AUTO_INCREMENT PRIMARY KEY,
            schedule_id INT NOT NULL,
            employee_id INT NOT NULL,
            action      VARCHAR(20) NOT NULL,
            changed_by  INT NULL,
            changed_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            details     TEXT NULL,
            INDEX idx_emp (employee_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    // ── KPI сотрудников ───────────────────────────────────────────────────
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS kpis (
            id           INT AUTO_INCREMENT PRIMARY KEY,
            employee_id  INT NOT NULL,
            name         VARCHAR(150) NOT NULL,
            description  TEXT NULL,
            target_value DECIMAL(12,2) NOT NULL DEFAULT 0,
            actual_value DECIMAL(12,2) NOT NULL DEFAULT 0,
            unit         VARCHAR(50) NOT NULL DEFAULT 'шт.',
            weight       DECIMAL(5,2) NOT NULL DEFAULT 0,
            period       ENUM('week','month','quarter','year') NOT NULL DEFAULT 'month',
            period_start DATE NOT NULL,
            created_by   INT NULL,
            updated_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_emp (employee_id),
            INDEX idx_period (employee_id, period_start)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    // ── История изменений KPI ─────────────────────────────────────────────
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS kpi_history (
            id         INT AUTO_INCREMENT PRIMARY KEY,
            kpi_id     INT NOT NULL,
            field_name VARCHAR(50) NOT NULL,
            old_value  TEXT NULL,
            new_value  TEXT NULL,
            changed_by INT NULL,
            changed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_kpi (kpi_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
}

function seedData(PDO $pdo): void {
    $employees = [
        ['Михаил Андреев',  'Разработка',  'Senior Developer',   '#6366f1'],
        ['Анна Белова',     'Дизайн',      'UX Designer',        '#10b981'],
        ['Дмитрий Волков',  'Разработка',  'Backend Developer',  '#f59e0b'],
        ['Елена Громова',   'Маркетинг',   'Marketing Manager',  '#ef4444'],
        ['Сергей Денисов',  'Аналитика',   'Data Analyst',       '#22d3ee'],
        ['Ольга Егорова',   'HR',          'HR Manager',         '#8b5cf6'],
        ['Павел Жуков',     'Разработка',  'DevOps Engineer',    '#ec4899'],
        ['Наталья Зайцева', 'Маркетинг',   'Content Manager',    '#06b6d4'],
    ];

    $stmt = $pdo->prepare(
        "INSERT INTO employees (name, department, position, avatar_color) VALUES (?, ?, ?, ?)"
    );
    foreach ($employees as $e) {
        $stmt->execute($e);
    }

    $ins = $pdo->prepare(
        "INSERT IGNORE INTO attendance (employee_id, date, status) VALUES (?, ?, ?)"
    );

    $today = new DateTimeImmutable();
    foreach ([0, -1] as $monthOffset) {
        $ref  = $today->modify("first day of {$monthOffset} month");
        $last = (int)$ref->format('t');
        $y    = (int)$ref->format('Y');
        $m    = (int)$ref->format('m');

        for ($empId = 1; $empId <= 8; $empId++) {
            for ($d = 1; $d <= $last; $d++) {
                $date = sprintf('%04d-%02d-%02d', $y, $m, $d);
                if ($date > $today->format('Y-m-d')) continue;
                $dow = (int)(new DateTimeImmutable($date))->format('N');
                if ($dow >= 6) continue;
                $ins->execute([$empId, $date, randomStatus()]);
            }
        }
    }

    $pdo->exec("
        INSERT INTO requests (employee_id, type, date_from, date_to, reason, status) VALUES
        (2, 'vacation', DATE_ADD(NOW(), INTERVAL  5 DAY), DATE_ADD(NOW(), INTERVAL 12 DAY), 'Ежегодный отпуск', 'pending'),
        (1, 'sick',     DATE_SUB(NOW(), INTERVAL  3 DAY), NOW(), 'ОРВИ', 'pending'),
        (3, 'remote',   NOW(), DATE_ADD(NOW(), INTERVAL  2 DAY), 'Работа из дома', 'approved'),
        (5, 'vacation', DATE_ADD(NOW(), INTERVAL 20 DAY), DATE_ADD(NOW(), INTERVAL 30 DAY), 'Летний отпуск', 'pending')
    ");
}

function seedUsers(PDO $pdo): void {
    $ins = $pdo->prepare(
        "INSERT INTO users (username, password_hash, role, employee_id, name) VALUES (?,?,?,?,?)"
    );

    // Аккаунт руководителя
    $ins->execute(['admin', password_hash('admin123', PASSWORD_DEFAULT), 'manager', null, 'Администратор']);

    // Аккаунты сотрудников — привязаны к записям в employees
    $find = $pdo->prepare("SELECT id FROM employees WHERE name = ? LIMIT 1");

    $accounts = [
        ['mikhail', 'Михаил Андреев'],
        ['anna',    'Анна Белова'],
        ['dmitry',  'Дмитрий Волков'],
        ['elena',   'Елена Громова'],
        ['sergey',  'Сергей Денисов'],
        ['olga',    'Ольга Егорова'],
        ['pavel',   'Павел Жуков'],
        ['natasha', 'Наталья Зайцева'],
    ];

    foreach ($accounts as [$username, $empName]) {
        $find->execute([$empName]);
        $emp = $find->fetch();
        if ($emp) {
            $ins->execute([$username, password_hash('emp123', PASSWORD_DEFAULT), 'employee', $emp['id'], $empName]);
        }
    }
}

function randomStatus(): string {
    $r = random_int(1, 100);
    return match (true) {
        $r <= 58  => 'present',
        $r <= 72  => 'late',
        $r <= 82  => 'absent',
        $r <= 90  => 'sick',
        $r <= 96  => 'vacation',
        default   => 'remote',
    };
}
