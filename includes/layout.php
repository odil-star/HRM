<?php
declare(strict_types=1);

function page_start(string $title, string $active = ''): void {
    $pending  = pending_count();
    $csrf     = csrf_token();
    $user     = current_user();
    $hr       = is_hr();
    $manager  = is_manager() || is_admin();

    $role_lbl = 'Сотрудник';
    if (is_admin())   $role_lbl = 'Администратор';
    elseif ($manager) $role_lbl = 'Руководитель';
    elseif ($hr)      $role_lbl = 'HR специалист';
    ?>
<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?> — AttendanceOS</title>
<link rel="icon" type="image/png" href="assets/icons8-attendance-96.png">
<link rel="stylesheet" href="assets/style.css">
<link rel="stylesheet" href="assets/ui-components.css">

</head>
<body>
<div id="toast-wrap"></div>
<div class="sidebar-overlay" id="sidebar-overlay" onclick="closeSidebar()"></div>

<div class="app-layout">
<!-- ── Sidebar ── -->
<aside class="sidebar" id="sidebar">
  <div class="sidebar-brand">
    <div class="sidebar-brand-icon">
      <?= svg('calendar', 18) ?>
    </div>
    <div>
      <div class="sidebar-brand-name">O-AttendanceOS</div>
      <div class="sidebar-brand-ver">v1.3</div>
    </div>
  </div>

  <nav class="sidebar-nav">
    <?php if ($manager): ?>
    <!-- ── Меню руководителя / администратора ── -->
    <div class="nav-section-label">Главное</div>
    <a href="index.php"     class="nav-item <?= $active==='home'      ? 'active':'' ?>">
      <?= svg('home',16) ?> Посещаемость
    </a>
    <a href="employees.php" class="nav-item <?= $active==='employees' ? 'active':'' ?>">
      <?= svg('users',16) ?> Сотрудники
    </a>
    <a href="stats.php"     class="nav-item <?= $active==='stats'     ? 'active':'' ?>">
      <?= svg('trending-up',16) ?> Аналитика
    </a>
    <a href="holidays.php"  class="nav-item <?= $active==='holidays'  ? 'active':'' ?>">
      <?= svg('sun',16) ?> Праздничные дни
    </a>
    <a href="export.php" class="nav-item <?= $active==='export' ? 'active':'' ?>">
      <?= svg('download',16) ?> Экспорт Excel
    </a>

    <div class="nav-section-label" style="margin-top:12px">Управление</div>
    <a href="schedules.php" class="nav-item <?= $active==='schedules' ? 'active':'' ?>">
      <?= svg('sliders',16) ?> График работы
    </a>
    <a href="kpi.php"       class="nav-item <?= $active==='kpi'       ? 'active':'' ?>">
      <?= svg('target',16) ?> KPI
    </a>

    <div class="nav-section-label" style="margin-top:12px">Заявки</div>
    <a href="requests.php"  class="nav-item <?= $active==='requests'  ? 'active':'' ?>">
      <?= svg('file-text',16) ?> Заявки сотрудников
      <?php if ($pending > 0): ?>
        <span class="nav-badge"><?= $pending ?></span>
      <?php endif; ?>
    </a>
    <a href="request.php"   class="nav-item <?= $active==='request'   ? 'active':'' ?>">
      <?= svg('plus',16) ?> Новая заявка
    </a>
    <?php elseif ($hr): ?>
    <!-- ── Меню HR ── -->
    <div class="nav-section-label">HR Панель</div>
    <a href="hr-panel.php" class="nav-item <?= $active==='hr-panel' ? 'active':'' ?>">
      <?= svg('users',16) ?> Аккаунты сотрудников
    </a>
    <?php else: ?>
    <!-- ── Меню сотрудника ── -->
    <div class="nav-section-label">Мой кабинет</div>
    <a href="employee.php"    class="nav-item <?= $active==='profile'     ? 'active':'' ?>">
      <?= svg('user',16) ?> Мой профиль
    </a>
    <a href="kpi_my.php"      class="nav-item <?= $active==='kpi_my'     ? 'active':'' ?>">
      <?= svg('target',16) ?> Мои KPI
    </a>
    <a href="my-requests.php" class="nav-item <?= $active==='my-requests' ? 'active':'' ?>">
      <?= svg('file-text',16) ?> Мои заявки
    </a>
    <a href="request.php"     class="nav-item <?= $active==='request'     ? 'active':'' ?>">
      <?= svg('plus',16) ?> Подать заявку
    </a>
    <?php endif; ?>
  </nav>

  <div class="sidebar-footer">
    <!-- Текущий пользователь -->
    <div style="display:flex;align-items:center;gap:10px;padding:8px 12px;margin-bottom:4px">
      <div style="width:30px;height:30px;border-radius:50%;background:linear-gradient(135deg,var(--accent),var(--accent2));display:flex;align-items:center;justify-content:center;font-size:.7rem;font-weight:700;color:#fff;flex-shrink:0">
        <?= h(mb_strtoupper(mb_substr($user['name'] ?? 'U', 0, 1))) ?>
      </div>
      <div style="min-width:0;overflow:hidden">
        <div style="font-size:.8rem;font-weight:600;color:var(--text);overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= h($user['name'] ?? '') ?></div>
        <div style="font-size:.68rem;color:var(--muted)"><?= $role_lbl ?></div>
      </div>
    </div>
    <a href="logout.php" class="nav-item" style="color:var(--danger)" onclick="return confirm('Выйти из системы?')">
      <?= svg('log-out',16) ?> Выйти
    </a>
  </div>
</aside>

<!-- ── Main wrap ── -->
<div class="main-wrap">
  <header class="topbar">
    <!-- Animated background -->
    <div class="topbar-bg">
      <svg viewBox="0 0 1200 62" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">
        <circle class="tb-shape1" cx="80"  cy="30" r="50"  fill="none" stroke="#6366f1" stroke-width="1" opacity="0.12"/>
        <circle class="tb-shape2" cx="250" cy="15" r="25"  fill="none" stroke="#22d3ee" stroke-width="1" opacity="0.10"/>
        <circle class="tb-shape1" cx="900" cy="40" r="60"  fill="none" stroke="#6366f1" stroke-width="1" opacity="0.08"/>
        <polygon class="tb-shape3" points="1050,5 1080,30 1050,55 1020,30" fill="none" stroke="#8b5cf6" stroke-width="1" opacity="0.10"/>
        <line class="tb-shape2"   x1="450" y1="10" x2="600" y2="55" stroke="#6366f1" stroke-width="1" opacity="0.06"/>
        <circle class="tb-shape3" cx="700" cy="30" r="18"  fill="none" stroke="#22d3ee" stroke-width="1" opacity="0.09"/>
      </svg>
    </div>

    <!-- Mobile menu toggle -->
    <button id="menu-toggle" class="topbar-icon-btn" onclick="toggleSidebar()" aria-label="Меню">
      <?= svg('briefcase',18) ?>
    </button>

    <span class="topbar-title"><?= h($title) ?></span>

    <div id="topbar-clock" class="topbar-clock">00:00:00</div>

    <div class="topbar-actions">
      <?php if ($manager): ?>
      <a href="export.php" class="topbar-icon-btn" data-tip="Экспорт Excel">
        <?= svg('download',18) ?>
      </a>
      <a href="requests.php" class="topbar-icon-btn" data-tip="Заявки сотрудников">
        <?= svg('bell',18) ?>
        <?php if ($pending > 0): ?><span class="badge-dot"></span><?php endif; ?>
      </a>
      <?php elseif ($hr): ?>
      <a href="hr-panel.php" class="topbar-icon-btn" data-tip="HR Панель">
        <?= svg('users',18) ?>
      </a>
      <?php else: ?>
      <a href="my-requests.php" class="topbar-icon-btn" data-tip="Мои заявки">
        <?= svg('bell',18) ?>
      </a>
      <?php endif; ?>
      <a href="logout.php" class="topbar-icon-btn" data-tip="Выйти (<?= h($user['name'] ?? '') ?>)"
         onclick="return confirm('Выйти из системы?')">
        <?= svg('log-out',18) ?>
      </a>
    </div>
  </header>

  <main class="content">
<?php
// ── Birthday notification ─────────────────────────────────────────────────
if ($manager || $hr):
    $birthdays = birthdays_today();
    if (!empty($birthdays)):
?>
<div class="birthday-banner fade-in">
  <div class="birthday-banner-head">
    <?= svg('cake',24) ?>
    <div>
      <div style="font-weight:700;font-size:.9rem">День рождения!</div>
      <div style="font-size:.72rem;color:var(--muted)">Не забудьте поздравить</div>
    </div>
  </div>
  <?php foreach ($birthdays as $b):
    $age = age_turning((string)($b['birth_date'] ?? ''));
  ?>
  <div class="birthday-person">
    <?= render_avatar($b['name'], $b['avatar_color'] ?? '#6366f1', 38) ?>
    <div>
      <div style="font-weight:600;font-size:.85rem"><?= h($b['name']) ?></div>
      <div style="font-size:.72rem;color:var(--muted)"><?= h($b['position'] ?: $b['department']) ?></div>
      <?php if ($age > 0): ?>
      <div style="font-size:.72rem;color:#fbbf24"><?= $age ?> лет</div>
      <?php endif; ?>
    </div>
    <a href="employee.php?id=<?= $b['id'] ?>" class="btn btn-ghost btn-xs" style="margin-left:auto">
      <?= svg('user',12) ?> Профиль
    </a>
  </div>
  <?php endforeach; ?>
</div>
<?php
    endif;
endif;
?>
<?php
}

function page_end(): void {
?>
  </main>
</div><!-- /.main-wrap -->
</div><!-- /.app-layout -->

<script>
// ── Clock ──────────────────────────────────────────────────────────────────
function updateClock() {
  const now = new Date();
  const pad = n => String(n).padStart(2,'0');
  document.getElementById('topbar-clock').textContent =
    `${pad(now.getHours())}:${pad(now.getMinutes())}:${pad(now.getSeconds())}`;
}
updateClock();
setInterval(updateClock, 1000);

// ── Toast ──────────────────────────────────────────────────────────────────
function showToast(msg, type = 'ok') {
  const wrap = document.getElementById('toast-wrap');
  const el   = document.createElement('div');
  el.className = `toast toast-${type}`;
  el.textContent = msg;
  wrap.appendChild(el);
  requestAnimationFrame(() => { requestAnimationFrame(() => el.classList.add('show')); });
  setTimeout(() => {
    el.classList.add('hiding');
    el.addEventListener('transitionend', () => el.remove(), {once:true});
  }, 3200);
}

// ── Sidebar toggle (mobile) ────────────────────────────────────────────────
function toggleSidebar() {
  document.getElementById('sidebar').classList.toggle('open');
  document.getElementById('sidebar-overlay').style.display =
    document.getElementById('sidebar').classList.contains('open') ? 'block' : 'none';
}
function closeSidebar() {
  document.getElementById('sidebar').classList.remove('open');
  document.getElementById('sidebar-overlay').style.display = 'none';
}
</script>
<script src="assets/ui-components.js"></script>
<?php
}
