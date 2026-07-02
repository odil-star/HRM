<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';

auth_init();

function role_redirect(string $role): string {
    return match($role) {
        'manager', 'admin' => 'index.php',
        'hr'               => 'hr-panel.php',
        default            => 'my-requests.php',
    };
}

// Уже вошёл — редирект по роли
if (is_logged_in()) {
    header('Location: ' . role_redirect(current_user()['role'] ?? ''));
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals((string)($_SESSION['csrf'] ?? ''), $token)) {
        $error = 'Недействительный токен. Обновите страницу.';
    } else {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($username === '' || $password === '') {
            $error = 'Введите логин и пароль.';
        } else {
            $db   = get_db();
            $stmt = $db->prepare("SELECT * FROM users WHERE username = ? LIMIT 1");
            $stmt->execute([$username]);
            $user = $stmt->fetch();

            if ($user && ($user['is_active'] ?? 1) && password_verify($password, $user['password_hash'])) {
                login_user($user);
                header('Location: ' . role_redirect($user['role']));
                exit;
            } elseif ($user && !($user['is_active'] ?? 1)) {
                $error = 'Аккаунт деактивирован. Обратитесь к HR специалисту.';
            } else {
                $error = 'Неверный логин или пароль.';
            }
        }
    }
}

$csrf = csrf_token();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Вход — AttendanceOS</title>
<link rel="stylesheet" href="assets/style.css">
<style>
body {
  display: flex;
  align-items: center;
  justify-content: center;
  min-height: 100vh;
  background: var(--bg);
}

.login-wrap {
  width: 100%;
  max-width: 420px;
  padding: 16px;
}

.login-brand {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 12px;
  margin-bottom: 32px;
}
.login-brand-icon {
  width: 44px; height: 44px;
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  border-radius: 12px;
  display: flex; align-items: center; justify-content: center;
  color: #fff;
}
.login-brand-name { font-size: 1.4rem; font-weight: 700; }
.login-brand-ver  { font-size: .7rem; color: var(--muted); letter-spacing: 1px; }

.login-card {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 16px;
  padding: 32px;
  box-shadow: 0 8px 32px rgba(0,0,0,.4);
}
.login-card h2 {
  font-size: 1.15rem;
  font-weight: 700;
  margin-bottom: 6px;
}
.login-card p {
  color: var(--muted);
  font-size: .85rem;
  margin-bottom: 24px;
}

.login-footer {
  margin-top: 24px;
  padding: 16px;
  background: var(--surface2);
  border-radius: 10px;
  font-size: .78rem;
}
.login-footer-title {
  font-weight: 600;
  color: var(--muted);
  text-transform: uppercase;
  letter-spacing: .5px;
  font-size: .68rem;
  margin-bottom: 10px;
}
.login-hint-row {
  display: flex;
  justify-content: space-between;
  padding: 4px 0;
  border-bottom: 1px solid var(--border);
}
.login-hint-row:last-child { border-bottom: none; }
.role-tag {
  display: inline-block;
  padding: 2px 8px;
  border-radius: 999px;
  font-size: .68rem;
  font-weight: 600;
}
.role-manager  { background: rgba(99,102,241,.2);  color: #a5b4fc; }
.role-employee { background: rgba(16,185,129,.2);  color: #6ee7b7; }
.role-hr       { background: rgba(139,92,246,.2);  color: #c4b5fd; }
</style>
</head>
<body>

<div class="login-wrap">
  <div class="login-brand">
    <div class="login-brand-icon">
      <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24"
           fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
        <rect x="3" y="4" width="18" height="18" rx="2"/>
        <line x1="16" y1="2" x2="16" y2="6"/>
        <line x1="8"  y1="2" x2="8"  y2="6"/>
        <line x1="3"  y1="10" x2="21" y2="10"/>
      </svg>
    </div>
    <div>
      <div class="login-brand-name">O-AttendanceOS</div>
      <div class="login-brand-ver">v2.0</div>
    </div>
  </div>

  <div class="login-card">
    <h2>Добро пожаловать</h2>
    <p>Войдите в систему учёта посещаемости</p>

    <?php if ($error): ?>
    <div class="alert alert-error" style="margin-bottom:20px">
      <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24"
           fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
        <circle cx="12" cy="12" r="10"/>
        <line x1="15" y1="9" x2="9" y2="15"/>
        <line x1="9"  y1="9" x2="15" y2="15"/>
      </svg>
      <?= htmlspecialchars($error) ?>
    </div>
    <?php endif; ?>

    <form method="POST" action="login.php">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">

      <div class="form-group">
        <label class="form-label" for="username">Логин</label>
        <input type="text" name="username" id="username" class="form-control"
               placeholder="Введите логин"
               value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
               required autofocus autocomplete="username">
      </div>

      <div class="form-group">
        <label class="form-label" for="password">Пароль</label>
        <input type="password" name="password" id="password" class="form-control"
               placeholder="Введите пароль"
               required autocomplete="current-password">
      </div>

      <button type="submit" class="btn btn-primary w-full" style="margin-top:8px">
        Войти в систему
      </button>
    </form>
  </div>

  <!-- Подсказки по аккаунтам -->
  <!-- <div class="login-footer">
    <div class="login-footer-title">Тестовые аккаунты</div>
    <div class="login-hint-row">
      <span><code>admin</code> / <code>admin123</code></span>
      <span class="role-tag role-manager">Руководитель</span>
    </div>
    <div class="login-hint-row">
      <span><code>hr</code> / <code>hr123</code></span>
      <span class="role-tag role-hr">HR специалист</span>
    </div>
    <div class="login-hint-row">
      <span><code>mikhail</code> / <code>emp123</code></span>
      <span class="role-tag role-employee">Сотрудник</span>
    </div>
    <div class="login-hint-row">
      <span><code>anna</code> / <code>emp123</code></span>
      <span class="role-tag role-employee">Сотрудник</span>
    </div>
  </div>
</div> -->

</body>
</html>
