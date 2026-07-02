<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/assets/icons.php';
require_once __DIR__ . '/includes/layout.php';

require_manager();

$db    = get_db();
$error = '';
$ok    = '';

// ── POST handlers ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'add' || $action === 'edit') {
        $name      = trim($_POST['name'] ?? '');
        $is_annual = (int)(($_POST['is_annual'] ?? '0') === '1');
        $month_day = trim($_POST['month_day'] ?? '');
        $date_val  = trim($_POST['date_val'] ?? '');
        $id        = (int)($_POST['id'] ?? 0);

        if ($name === '') {
            $error = 'Введите название праздника.';
        } elseif ($is_annual && !preg_match('/^\d{2}-\d{2}$/', $month_day)) {
            $error = 'Укажите дату в формате ММ-ДД для ежегодного праздника.';
        } elseif (!$is_annual && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_val)) {
            $error = 'Укажите полную дату для разового праздника.';
        } else {
            if ($action === 'add') {
                $db->prepare(
                    "INSERT INTO holidays (name, is_annual, month_day, date) VALUES (?, ?, ?, ?)"
                )->execute([
                    $name, $is_annual,
                    $is_annual ? $month_day : null,
                    $is_annual ? null : $date_val,
                ]);
                $ok = 'Праздник добавлен.';
            } else {
                if ($id > 0) {
                    $db->prepare(
                        "UPDATE holidays SET name=?, is_annual=?, month_day=?, date=? WHERE id=?"
                    )->execute([
                        $name, $is_annual,
                        $is_annual ? $month_day : null,
                        $is_annual ? null : $date_val,
                        $id,
                    ]);
                    $ok = 'Праздник обновлён.';
                }
            }
            header('Location: holidays.php?ok=' . urlencode($ok));
            exit;
        }
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $db->prepare("DELETE FROM holidays WHERE id=?")->execute([$id]);
        }
        header('Location: holidays.php?deleted=1');
        exit;
    }
}

if (isset($_GET['ok']))      $ok    = urldecode($_GET['ok']);
if (isset($_GET['deleted'])) $ok    = 'Праздник удалён.';

$holidays = $db->query("SELECT * FROM holidays ORDER BY is_annual DESC, month_day ASC, date ASC")->fetchAll();

$month_names = ['','Январь','Февраль','Март','Апрель','Май','Июнь',
                'Июль','Август','Сентябрь','Октябрь','Ноябрь','Декабрь'];

function holiday_display_date(array $h): string {
    if ($h['is_annual']) {
        $parts = explode('-', (string)$h['month_day']);
        $m = (int)($parts[0] ?? 0);
        $d = (int)($parts[1] ?? 0);
        $mnames = ['','Янв','Фев','Мар','Апр','Май','Июн','Июл','Авг','Сен','Окт','Ноя','Дек'];
        return ($mnames[$m] ?? '') . ' ' . $d;
    }
    if ($h['date']) {
        $parts = explode('-', (string)$h['date']);
        return ($parts[2] ?? '') . '.' . ($parts[1] ?? '') . '.' . ($parts[0] ?? '');
    }
    return '—';
}

page_start('Праздничные дни', 'holidays');
?>

<?php if ($ok): ?>
<div class="alert alert-success fade-in"><?= svg('check-circle',16) ?> <?= h($ok) ?></div>
<?php endif; ?>
<?php if ($error): ?>
<div class="alert alert-error fade-in"><?= svg('x-circle',16) ?> <?= h($error) ?></div>
<?php endif; ?>

<div class="flex-center gap-12 mb-24 fade-in">
  <div>
    <div style="font-size:.85rem;color:var(--muted)">
      <?= count($holidays) ?> праздников · Ежегодные применяются каждый год, разовые — один раз
    </div>
  </div>
  <button class="btn btn-primary btn-sm" style="margin-left:auto"
          onclick="openHolidayModal()">
    <?= svg('plus',15) ?> Добавить праздник
  </button>
</div>

<!-- Holiday list -->
<div class="card fade-in" style="animation-delay:60ms">
  <div class="card-header">
    <span class="card-title"><?= svg('sun',18) ?> Праздничные дни</span>
  </div>

  <?php if (empty($holidays)): ?>
  <div style="text-align:center;padding:32px;color:var(--muted)">
    <?= svg('sun',36) ?>
    <p style="margin-top:12px">Праздники не добавлены</p>
  </div>
  <?php else: ?>
  <?php foreach ($holidays as $h): ?>
  <div class="holiday-card">
    <div class="holiday-date-badge">
      <?= h(holiday_display_date($h)) ?>
    </div>
    <div style="flex:1;min-width:0">
      <div style="font-weight:600;font-size:.88rem"><?= h($h['name']) ?></div>
      <div style="font-size:.72rem;color:var(--muted);margin-top:2px">
        <?= $h['is_annual'] ? '↻ Ежегодный' : '◆ Разовый · ' . h((string)($h['date'] ?? '')) ?>
      </div>
    </div>
    <div style="display:flex;gap:8px">
      <button class="btn btn-ghost btn-xs"
              onclick="openHolidayModal(<?= h(json_encode($h)) ?>)">
        <?= svg('edit-2',12) ?> Изменить
      </button>
      <form method="POST" onsubmit="return confirm('Удалить праздник «<?= h(addslashes($h['name'])) ?>»?')">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="id" value="<?= $h['id'] ?>">
        <button type="submit" class="btn btn-ghost btn-xs" style="color:var(--danger)">
          <?= svg('trash',12) ?>
        </button>
      </form>
    </div>
  </div>
  <?php endforeach; ?>
  <?php endif; ?>
</div>

<!-- Calendar preview: current year holidays -->
<div class="card fade-in" style="animation-delay:120ms;margin-top:20px">
  <div class="card-header">
    <span class="card-title"><?= svg('calendar',18) ?> Праздники <?= date('Y') ?></span>
  </div>
  <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:8px;padding:4px 0">
    <?php
    $year_hols = get_all_holidays_for_year((int)date('Y'), $db);
    ksort($year_hols);
    foreach ($year_hols as $dateStr => $hname):
        $dt  = new DateTimeImmutable($dateStr);
        $dow = (int)$dt->format('N');
        $wknd = $dow >= 6;
    ?>
    <div style="display:flex;align-items:center;gap:10px;padding:10px 12px;background:var(--surface2);border-radius:8px;border:1px solid var(--border)">
      <div style="text-align:center;min-width:40px">
        <div style="font-family:'JetBrains Mono',monospace;font-size:1.1rem;font-weight:700;color:var(--accent)"><?= $dt->format('d') ?></div>
        <div style="font-size:.65rem;color:var(--muted)"><?= ['','Пн','Вт','Ср','Чт','Пт','Сб','Вс'][$dow] ?></div>
      </div>
      <div>
        <div style="font-size:.8rem;font-weight:600"><?= h($hname) ?></div>
        <div style="font-size:.68rem;color:var(--muted)"><?= $dt->format('d.m.Y') ?></div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
</div>

<!-- ── Holiday modal ──────────────────────────────────────────────────────── -->
<div class="modal-backdrop" id="holiday-modal-backdrop">
  <div class="modal" style="max-width:480px">
    <h3 id="holiday-modal-title">Добавить праздник</h3>
    <p id="holiday-modal-desc" style="margin-bottom:20px;display:none"></p>

    <form method="POST" action="holidays.php" id="holiday-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" id="hol-action" value="add">
      <input type="hidden" name="id" id="hol-id" value="">

      <div class="form-group">
        <label class="form-label">Название праздника *</label>
        <input type="text" name="name" id="hol-name" class="form-control"
               placeholder="Новый год" required>
      </div>

      <div class="form-group">
        <label class="form-label">Тип</label>
        <div style="display:flex;gap:16px;margin-top:4px">
          <label style="display:flex;align-items:center;gap:8px;cursor:pointer">
            <input type="radio" name="is_annual" value="1" id="hol-annual" checked
                   onchange="toggleHolType(1)">
            <span>↻ Ежегодный</span>
          </label>
          <label style="display:flex;align-items:center;gap:8px;cursor:pointer">
            <input type="radio" name="is_annual" value="0" id="hol-once"
                   onchange="toggleHolType(0)">
            <span>◆ Разовый</span>
          </label>
        </div>
      </div>

      <div id="hol-annual-block" class="form-group">
        <label class="form-label">День и месяц (ММ-ДД)</label>
        <input type="text" name="month_day" id="hol-month-day" class="form-control"
               placeholder="01-01" pattern="\d{2}-\d{2}"
               title="Формат: ММ-ДД">
        <div style="font-size:.72rem;color:var(--muted);margin-top:4px">
          Например: 01-01 — Новый год, 03-08 — 8 Марта
        </div>
      </div>

      <div id="hol-once-block" class="form-group" style="display:none">
        <label class="form-label">Дата (ГГГГ-ММ-ДД)</label>
        <input type="date" name="date_val" id="hol-date" class="form-control">
      </div>

      <div class="modal-actions">
        <button type="button" class="btn btn-ghost"
                onclick="document.getElementById('holiday-modal-backdrop').classList.remove('open')">Отмена</button>
        <button type="submit" class="btn btn-primary" id="hol-submit">Добавить</button>
      </div>
    </form>
  </div>
</div>

<script>
function toggleHolType(annual) {
  document.getElementById('hol-annual-block').style.display = annual ? '' : 'none';
  document.getElementById('hol-once-block').style.display   = annual ? 'none' : '';
  document.getElementById('hol-month-day').required = !!annual;
  document.getElementById('hol-date').required = !annual;
}
toggleHolType(1);

function openHolidayModal(data) {
  const bdr = document.getElementById('holiday-modal-backdrop');
  if (data) {
    document.getElementById('holiday-modal-title').textContent = 'Изменить праздник';
    document.getElementById('hol-action').value  = 'edit';
    document.getElementById('hol-id').value      = data.id;
    document.getElementById('hol-name').value    = data.name;
    document.getElementById('hol-submit').textContent = 'Сохранить';
    const annual = parseInt(data.is_annual) === 1;
    document.getElementById(annual ? 'hol-annual' : 'hol-once').checked = true;
    toggleHolType(annual ? 1 : 0);
    if (annual) document.getElementById('hol-month-day').value = data.month_day ?? '';
    else        document.getElementById('hol-date').value      = data.date ?? '';
  } else {
    document.getElementById('holiday-modal-title').textContent = 'Добавить праздник';
    document.getElementById('hol-action').value  = 'add';
    document.getElementById('hol-id').value      = '';
    document.getElementById('hol-name').value    = '';
    document.getElementById('hol-submit').textContent = 'Добавить';
    document.getElementById('hol-annual').checked = true;
    toggleHolType(1);
    document.getElementById('hol-month-day').value = '';
    document.getElementById('hol-date').value = '';
  }
  bdr.classList.add('open');
  document.getElementById('hol-name').focus();
}

document.getElementById('holiday-modal-backdrop').addEventListener('click', e => {
  if (e.target === e.currentTarget) e.currentTarget.classList.remove('open');
});
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') document.getElementById('holiday-modal-backdrop').classList.remove('open');
});

<?php if ($error): ?>
openHolidayModal(<?= json_encode([
    'id'        => $_POST['id'] ?? '',
    'name'      => $_POST['name'] ?? '',
    'is_annual' => $_POST['is_annual'] ?? '1',
    'month_day' => $_POST['month_day'] ?? '',
    'date'      => $_POST['date_val'] ?? '',
]) ?>);
<?php endif; ?>
</script>

<?php page_end(); ?>
