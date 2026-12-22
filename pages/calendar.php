<?php
if (!defined('CRM_APP')) { exit; }
$me = current_user();

/* ---------- Helpers ---------- */
function cal_event_input(): array
{
    $title = post_str('title');
    $date = safe_date(post_str('event_date'));
    $time = safe_time(post_str('event_time'));
    $note = mb_substr(post_str('note'), 0, 1000);
    $color = post_str('color', '#6366f1');
    if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) $color = '#6366f1';

    $visibility = post_str('visibility', event_visibility_default());
    if (!in_array($visibility, ['all', 'personal', 'selected'], true)) $visibility = 'all';
    if (!event_visibility_enabled()) $visibility = 'all';

    $audience = [];
    if ($visibility === 'selected') {
        foreach ((array)($_POST['audience'] ?? []) as $uid) {
            $uid = (int)$uid;
            if ($uid > 0) $audience[] = $uid;
        }
        $audience = array_values(array_unique($audience));
        if (!$audience) $audience = [(int)current_user()['id']];
    }
    return [
        'title' => $title, 'date' => $date, 'time' => $time, 'note' => $note, 'color' => $color,
        'visibility' => $visibility, 'audience' => implode(',', $audience),
    ];
}

function cal_event_errors(array $in): array
{
    $errors = [];
    if (mb_strlen($in['title']) < 3) $errors[] = 'Event title kam se kam 3 characters ka ho.';
    if (!$in['date']) $errors[] = 'Valid date select karein.';
    return $errors;
}

/* ---------- Actions ---------- */
if (is_post() && post_str('action') === 'create_event') {
    if (setting('rp_cal_any_user_add', '1') !== '1' && !can_edit_records()) {
        deny_access('Event add karne ki permission aapke paas nahi hai (Settings → Calendar).');
    }
    $in = cal_event_input();
    $errors = cal_event_errors($in);
    if ($errors) {
        flash('error', implode(' ', $errors));
        redirect_to(url('calendar', ['date' => $in['date'] ?: today()]));
    }
    $stmt = db()->prepare("INSERT INTO events (title, event_date, event_time, note, color, created_by, created_at, visibility, audience)
        VALUES (?,?,?,?,?,?,?,?,?)");
    $stmt->execute([$in['title'], $in['date'], $in['time'], $in['note'], $in['color'], (int)$me['id'], now(),
        $in['visibility'], $in['audience']]);
    audit_log('event_created', 'date=' . $in['date'] . ' visibility=' . $in['visibility']);
    $msg = $in['visibility'] === 'all'
        ? 'Event add ho gaya — poore staff ko dikhega.'
        : ($in['visibility'] === 'personal' ? 'Personal event add ho gaya — sirf aapko dikhega.' : 'Event add ho gaya — sirf chune hue users ko dikhega.');
    flash('success', $msg);
    redirect_to(url('calendar', ['date' => $in['date']]));
}

if (is_post() && post_str('action') === 'update_event') {
    $id = post_int('id');
    $stmt = db()->prepare("SELECT * FROM events WHERE id = ? LIMIT 1");
    $stmt->execute([$id]);
    $ev = $stmt->fetch();
    if (!$ev) {
        flash('error', 'Event nahi mila.');
        redirect('calendar');
    }
    $isOwner = (int)$ev['created_by'] === (int)$me['id'];
    $adminAll = is_admin() && setting('rp_cal_admin_all', '1') === '1';
    $ownerOnly = setting('rp_cal_owner_edit_only', '1') === '1';
    $allowed = $isOwner || $adminAll || (!$ownerOnly && can_edit_records());
    if (!$allowed) {
        flash('error', 'Aap sirf apna event edit kar sakte hain — doosre user ke event nahi.');
        redirect_to(url('calendar', ['date' => $ev['event_date']]));
    }
    $in = cal_event_input();
    $errors = cal_event_errors($in);
    if ($errors) {
        flash('error', implode(' ', $errors));
        redirect_to(url('calendar', ['date' => $ev['event_date']]));
    }
    db()->prepare("UPDATE events SET title = ?, event_date = ?, event_time = ?, note = ?, color = ?, visibility = ?, audience = ?, updated_at = ?
        WHERE id = ?")
        ->execute([$in['title'], $in['date'], $in['time'], $in['note'], $in['color'], $in['visibility'], $in['audience'], now(), $id]);
    audit_log('event_updated', 'id=' . $id . ' visibility=' . $in['visibility']);
    flash('success', 'Event update ho gaya.');
    redirect_to(url('calendar', ['date' => $in['date']]));
}

if (is_post() && post_str('action') === 'delete_event') {
    $id = post_int('id');
    $stmt = db()->prepare("SELECT * FROM events WHERE id = ? LIMIT 1");
    $stmt->execute([$id]);
    $ev = $stmt->fetch();
    $isOwnerD = $ev && (int)$ev['created_by'] === (int)$me['id'];
    $adminAllD = is_admin() && setting('rp_cal_admin_all', '1') === '1';
    $ownerOnlyD = setting('rp_cal_owner_edit_only', '1') === '1';
    $allowedD = $ev && ($isOwnerD || $adminAllD || (!$ownerOnlyD && can_edit_records()));
    if ($allowedD) {
        rb_push('event', $id, (string)$ev['title'], ['event' => $ev], $ev['event_date'] . ' · ' . event_visibility_label($ev));
        db()->prepare("DELETE FROM events WHERE id = ?")->execute([$id]);
        audit_log('event_deleted', 'id=' . $id);
        flash('success', 'Event delete ho gaya — Recycle Bin me hai.');
    } else {
        flash('error', 'Aap sirf apna event delete kar sakte hain — doosre user ke event nahi.');
    }
    redirect_to(url('calendar', ['date' => $ev['event_date'] ?? today()]));
}

/* ---------- Month / date state ---------- */
$today = today();
$selectedDate = safe_date(q('date')) ?: $today;
if ($selectedDate > date('Y-m-d', strtotime('+2 years'))) $selectedDate = $today;

$monthParam = q('month');
if (preg_match('/^\d{4}-\d{2}$/', $monthParam)) {
    $monthStart = $monthParam . '-01';
} else {
    $monthStart = date('Y-m-01', strtotime($selectedDate));
}
$monthTs = strtotime($monthStart);
$monthEnd = date('Y-m-t', $monthTs);
$prevMonth = date('Y-m', strtotime('-1 month', $monthTs));
$nextMonth = date('Y-m', strtotime('+1 month', $monthTs));

$gridStart = date('Y-m-d', strtotime('-' . date('w', $monthTs) . ' days', $monthTs));
$gridEnd = date('Y-m-d', strtotime($gridStart . ' +41 days'));

[$scopeSql, $scopeParams] = event_scope_sql((int)$me['id'], 'e');
$stmt = db()->prepare("SELECT e.*, u.username AS by_name FROM events e LEFT JOIN users u ON u.id = e.created_by
    WHERE e.event_date BETWEEN ? AND ? AND {$scopeSql} ORDER BY e.event_time ASC, e.id ASC");
$stmt->execute(array_merge([$gridStart, $gridEnd], $scopeParams));
$eventsRaw = event_filter_rows($stmt->fetchAll(), (int)$me['id']);
$eventsByDate = [];
foreach ($eventsRaw as $ev) $eventsByDate[$ev['event_date']][] = $ev;

$stmt = db()->prepare("SELECT e.*, u.username AS by_name FROM events e LEFT JOIN users u ON u.id = e.created_by
    WHERE e.event_date = ? AND {$scopeSql} ORDER BY e.event_time ASC");
$stmt->execute(array_merge([$selectedDate], $scopeParams));
$selectedEvents = event_filter_rows($stmt->fetchAll(), (int)$me['id']);

$stmt = db()->prepare("SELECT e.*, u.username AS by_name FROM events e LEFT JOIN users u ON u.id = e.created_by
    WHERE e.event_date > ? AND {$scopeSql} ORDER BY e.event_date ASC, e.event_time ASC LIMIT 20");
$stmt->execute(array_merge([$today], $scopeParams));
$upcoming = array_slice(event_filter_rows($stmt->fetchAll(), (int)$me['id']), 0, 6);

$monthEventCount = 0;
foreach ($eventsByDate as $d => $evs) {
    if ($d >= $monthStart && $d <= $monthEnd) $monthEventCount += count($evs);
}
$allUsers = [];
try {
    $allUsers = db()->query("SELECT id, username, role FROM users ORDER BY status = 'Active' DESC, username ASC")->fetchAll();
} catch (Throwable $e) {}

$colors = ['#6366f1' => 'Indigo', '#0ea5e9' => 'Blue', '#10b981' => 'Green', '#f59e0b' => 'Amber', '#ef4444' => 'Red', '#8b5cf6' => 'Violet', '#f97316' => 'Orange', '#14b8a6' => 'Teal'];

$pageTitle = 'Calendar';
$activePage = 'calendar';
require __DIR__ . '/../partials/header.php';
?>

<div class="page-head">
  <div>
    <p class="eyebrow">Schedule</p>
    <h1>Calendar</h1>
    <p class="sub"><?= e(date('F Y', $monthTs)) ?> · <?= $monthEventCount ?> events this month</p>
  </div>
  <div class="page-actions">
    <div class="segmented">
      <a href="<?= e(url('calendar', ['month' => $prevMonth, 'date' => date('Y-m-d', strtotime($monthStart . ' -1 month'))])) ?>"><?= icon('chevron-left', 13) ?></a>
      <a href="<?= e(url('calendar', ['date' => $today])) ?>" class="<?= date('Y-m', $monthTs) === date('Y-m') ? 'active' : '' ?>">Today</a>
      <a href="<?= e(url('calendar', ['month' => $nextMonth, 'date' => date('Y-m-d', strtotime($monthStart . ' +1 month'))])) ?>"><?= icon('chevron-right', 13) ?></a>
    </div>
    <?php if (setting('rp_cal_any_user_add', '1') === '1' || can_edit_records()): ?>
    <button class="btn btn-primary" type="button" data-modal-open="eventModal"><?= icon('plus', 16) ?> Add Event</button>
    <?php endif; ?>
  </div>
</div>

<div class="cal-layout">
  <!-- Calendar -->
  <div class="calendar">
    <div class="calendar-head">
      <h3><?= e(date('F Y', $monthTs)) ?></h3>
      <span class="badge indigo"><?= $monthEventCount ?> events</span>
      <div style="margin-left:auto" class="row">
        <a class="icon-btn" href="<?= e(url('calendar', ['month' => $prevMonth, 'date' => date('Y-m-d', strtotime($monthStart . ' -1 month'))])) ?>" style="width:32px;height:32px"><?= icon('chevron-left', 16) ?></a>
        <a class="icon-btn" href="<?= e(url('calendar', ['month' => $nextMonth, 'date' => date('Y-m-d', strtotime($monthStart . ' +1 month'))])) ?>" style="width:32px;height:32px"><?= icon('chevron-right', 16) ?></a>
      </div>
    </div>
    <div class="calendar-body-scroll">
      <div class="calendar-grid">
        <?php foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $dow): ?>
          <div class="cal-dow"><?= $dow ?></div>
        <?php endforeach; ?>

        <?php for ($i = 0; $i < 42; $i++):
          $d = date('Y-m-d', strtotime($gridStart . " +{$i} days"));
          $isDim = $d < $monthStart || $d > $monthEnd;
          $isToday = $d === $today;
          $isSelected = $d === $selectedDate;
          $dayEvents = $eventsByDate[$d] ?? [];
        ?>
          <div class="cal-cell <?= $isDim ? 'dim' : '' ?> <?= $isToday ? 'today' : '' ?> <?= $isSelected ? 'selected' : '' ?>"
               onclick="location.href='<?= e(url('calendar', ['date' => $d, 'month' => date('Y-m', strtotime($d))])) ?>'">
            <span class="cal-num"><?= (int)date('j', strtotime($d)) ?></span>
            <div class="cal-events">
              <?php foreach (array_slice($dayEvents, 0, 2) as $ev): ?>
                <span class="cal-event" style="--c: <?= e($ev['color']) ?>" title="<?= e($ev['title']) ?>">
                  <?= e(mb_strimwidth($ev['title'], 0, 16, '…')) ?>
                </span>
              <?php endforeach; ?>
              <?php if (count($dayEvents) > 2): ?>
                <span class="cal-more">+<?= count($dayEvents) - 2 ?> more</span>
              <?php endif; ?>
            </div>
          </div>
        <?php endfor; ?>
      </div>
    </div>
  </div>

  <!-- Side panel -->
  <div class="stack">
    <div class="card">
      <div class="card-head">
        <div class="day-detail-head" style="margin:0">
          <div class="day-badge">
            <div><small><?= e(date('M', strtotime($selectedDate))) ?></small><b><?= e(date('d', strtotime($selectedDate))) ?></b></div>
          </div>
          <div>
            <div class="card-title" style="font-size:14px"><?= e(date('l', strtotime($selectedDate))) ?></div>
            <div class="card-sub"><?= count($selectedEvents) ?> events · <?= e(fmt_date($selectedDate)) ?></div>
          </div>
        </div>
        <div class="card-actions">
          <button class="btn btn-soft btn-sm" type="button" data-modal-open="eventModal"><?= icon('plus', 13) ?> Add</button>
        </div>
      </div>
      <div class="card-body" style="max-height:420px;overflow-y:auto">
        <div class="stack" style="gap:10px">
          <?php foreach ($selectedEvents as $ev): ?>
            <div class="event-item-card" style="--c: <?= e($ev['color']) ?>">
              <div class="eic-body">
                <div class="eic-title"><?= e($ev['title']) ?></div>
                <?php if ($ev['note']): ?><div class="eic-note"><?= nl2br(e($ev['note'])) ?></div><?php endif; ?>
                <div class="eic-meta">
                  <span><?= icon('clock', 11) ?> <?= e(fmt_time($ev['event_time'], 'All day')) ?></span>
                  <?php if (event_visibility_enabled()): ?>
                    <span class="badge" style="font-size:9px;padding:1px 6px" title="Kisko dikhega"><?= icon(event_visibility_of($ev) === 'all' ? 'users' : (event_visibility_of($ev) === 'personal' ? 'lock' : 'user'), 10) ?> <?= e(event_visibility_label($ev)) ?></span>
                  <?php endif; ?>
                  <?php if (can_edit_records()): ?><span><?= icon('user', 11) ?> <?= e($ev['by_name'] ?: 'System') ?></span><?php endif; ?>
                </div>
              </div>
              <?php
$evOwner = (int)$ev['created_by'] === (int)$me['id'];
$evAdminAll = is_admin() && setting('rp_cal_admin_all', '1') === '1';
$evOwnerOnly = setting('rp_cal_owner_edit_only', '1') === '1';
$evCanEdit = $evOwner || $evAdminAll || (!$evOwnerOnly && can_edit_records());
?>
              <?php if ($evCanEdit): ?>
                <div class="row" style="gap:2px">
                  <button class="icon-btn" type="button" style="width:26px;height:26px;color:var(--muted-2)" title="Edit event"
                    data-edit-event='<?= e(json_encode([
                        'id' => (int)$ev['id'],
                        'title' => $ev['title'],
                        'date' => $ev['event_date'],
                        'time' => substr((string)$ev['event_time'], 0, 5),
                        'note' => $ev['note'],
                        'color' => $ev['color'],
                        'visibility' => event_visibility_of($ev),
                        'audience' => event_audience_ids($ev),
                    ], JSON_UNESCAPED_UNICODE)) ?>'><?= icon('edit', 13) ?></button>
                  <form method="post" data-confirm="Event delete karein?" data-no-spinner>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_event">
                    <input type="hidden" name="id" value="<?= (int)$ev['id'] ?>">
                    <button class="icon-btn" type="submit" style="width:26px;height:26px;color:var(--muted-2)" title="Delete"><?= icon('x', 13) ?></button>
                  </form>
                </div>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
          <?php if (!$selectedEvents): ?>
            <div class="empty-state" style="padding:22px 8px">
              <div class="es-icon"><?= icon('calendar', 22) ?></div>
              <h4>Is din koi event nahi</h4>
              <p>Note ya meeting add karein.</p>
              <button class="btn btn-soft btn-sm" type="button" data-modal-open="eventModal">Add event</button>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <div class="card">
      <div class="card-head">
        <div class="card-title"><?= icon('clock', 17) ?> Upcoming Events</div>
        <div class="card-actions"><span class="badge">Next 6</span></div>
      </div>
      <div class="card-body tight">
        <?php foreach ($upcoming as $ev): ?>
          <a class="event-row" href="<?= e(url('calendar', ['date' => $ev['event_date']])) ?>" style="color:inherit;text-decoration:none">
            <div class="event-time-box">
              <div class="et-time"><?= e(date('d', strtotime($ev['event_date']))) ?></div>
              <div class="et-day"><?= e(date('M', strtotime($ev['event_date']))) ?></div>
            </div>
            <div class="event-info">
              <div class="event-title"><?= e($ev['title']) ?></div>
              <div class="event-meta"><?= e(fmt_time($ev['event_time'], 'All day')) ?><?php if (is_admin()): ?> · <?= e($ev['by_name'] ?: 'Team') ?><?php endif; ?></div>
            </div>
          </a>
        <?php endforeach; ?>
        <?php if (!$upcoming): ?><p class="text-sm text-muted" style="padding:10px 4px">Koi upcoming event nahi.</p><?php endif; ?>
      </div>
    </div>

    <div class="card" style="border-style:dashed;background:var(--surface-2)">
      <div class="card-body" style="padding:14px 18px">
        <p class="text-xs text-muted"><?= icon('sparkle', 12) ?> Calendar me add kiya gaya har event <b>Dashboard</b> par "Today's Schedule" me automatically dikhta hai.</p>
      </div>
    </div>
  </div>
</div>

<!-- Add event modal -->
<div class="modal-backdrop" id="eventModal">
  <div class="modal">
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create_event">
      <div class="modal-head">
        <div class="stat-icon"><?= icon('calendar', 20) ?></div>
        <div><h3>Add Event / Note</h3><p>Selected date: <b><?= e(fmt_date($selectedDate)) ?></b></p></div>
        <button class="icon-btn" type="button" data-modal-close><?= icon('x', 18) ?></button>
      </div>
      <div class="modal-body">
        <div class="form-grid" style="gap:13px">
          <div class="field full">
            <label class="label">Event Title <span class="req">*</span></label>
            <input class="input" name="title" required maxlength="160" placeholder="e.g. Client demo — Shah Textiles">
          </div>
          <div class="field">
            <label class="label">Date <span class="req">*</span></label>
            <input class="input" type="date" name="event_date" value="<?= e($selectedDate) ?>" required>
          </div>
          <div class="field">
            <label class="label">Time</label>
            <input class="input" type="time" name="event_time" value="10:00">
          </div>
          <div class="field full">
            <label class="label">Details / Note</label>
            <textarea class="textarea" name="note" rows="3" placeholder="Meeting agenda, reminders…"></textarea>
          </div>
          <?php if (event_visibility_enabled()): ?>
          <div class="field full">
            <label class="label">Kisko dikhe? (Visibility)</label>
            <select class="select" name="visibility" data-vis-select>
              <option value="all" <?= event_visibility_default() === 'all' ? 'selected' : '' ?>>All staff — poore team ko</option>
              <option value="personal" <?= event_visibility_default() === 'personal' ? 'selected' : '' ?>>Personal — sirf mujhe</option>
              <option value="selected" <?= event_visibility_default() === 'selected' ? 'selected' : '' ?>>Selected staff — sirf chune hue log</option>
            </select>
          </div>
          <div class="field full" data-vis-audience hidden>
            <label class="label">Kis-kis ko dikhe</label>
            <div class="audience-grid">
              <?php foreach ($allUsers as $u): if ((int)$u['id'] === (int)$me['id']) continue; ?>
                <label class="check-row" style="padding:6px 8px;border:1px solid var(--border);border-radius:9px">
                  <input type="checkbox" name="audience[]" value="<?= (int)$u['id'] ?>">
                  <span class="check-copy"><strong style="font-weight:600"><?= e($u['username']) ?></strong></span>
                </label>
              <?php endforeach; ?>
            </div>
          </div>
          <?php endif; ?>
          <div class="field full">
            <label class="label">Color</label>
            <div class="cal-color-row">
              <?php $first = true; foreach ($colors as $hex => $name): ?>
                <label class="color-opt" title="<?= e($name) ?>">
                  <input type="radio" name="color" value="<?= e($hex) ?>" <?= $first ? 'checked' : '' ?>>
                  <span style="background: <?= e($hex) ?>"></span>
                </label>
              <?php $first = false; endforeach; ?>
            </div>
          </div>
        </div>
      </div>
      <div class="modal-foot">
        <button class="btn btn-ghost" type="button" data-modal-close>Cancel</button>
        <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Add Event</button>
      </div>
    </form>
  </div>
</div>

<!-- Edit event modal -->
<div class="modal-backdrop" id="editEventModal">
  <div class="modal">
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update_event">
      <input type="hidden" name="id" id="eeId" value="0">
      <div class="modal-head">
        <div class="stat-icon amber"><?= icon('edit', 20) ?></div>
        <div><h3>Edit Event</h3><p>Title, date, time, note aur visibility badlein</p></div>
        <button class="icon-btn" type="button" data-modal-close><?= icon('x', 18) ?></button>
      </div>
      <div class="modal-body">
        <div class="form-grid" style="gap:13px">
          <div class="field full">
            <label class="label">Event Title <span class="req">*</span></label>
            <input class="input" name="title" id="eeTitle" required maxlength="160">
          </div>
          <div class="field">
            <label class="label">Date <span class="req">*</span></label>
            <input class="input" type="date" name="event_date" id="eeDate" required>
          </div>
          <div class="field">
            <label class="label">Time</label>
            <input class="input" type="time" name="event_time" id="eeTime">
          </div>
          <div class="field full">
            <label class="label">Details / Note</label>
            <textarea class="textarea" name="note" id="eeNote" rows="3"></textarea>
          </div>
          <?php if (event_visibility_enabled()): ?>
          <div class="field full">
            <label class="label">Kisko dikhe? (Visibility)</label>
            <select class="select" name="visibility" id="eeVis">
              <option value="all">All staff</option>
              <option value="personal">Personal — sirf mujhe</option>
              <option value="selected">Selected staff</option>
            </select>
          </div>
          <div class="field full" id="eeAudienceWrap" hidden>
            <label class="label">Kis-kis ko dikhe</label>
            <div class="audience-grid">
              <?php foreach ($allUsers as $u): ?>
                <label class="check-row" style="padding:6px 8px;border:1px solid var(--border);border-radius:9px">
                  <input type="checkbox" name="audience[]" value="<?= (int)$u['id'] ?>" data-ee-audience>
                  <span class="check-copy"><strong style="font-weight:600"><?= e($u['username']) ?></strong></span>
                </label>
              <?php endforeach; ?>
            </div>
          </div>
          <?php endif; ?>
          <div class="field full">
            <label class="label">Color</label>
            <div class="cal-color-row">
              <?php foreach ($colors as $hex => $name): ?>
                <label class="color-opt" title="<?= e($name) ?>">
                  <input type="radio" name="color" value="<?= e($hex) ?>">
                  <span style="background: <?= e($hex) ?>"></span>
                </label>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
      </div>
      <div class="modal-foot">
        <button class="btn btn-ghost" type="button" data-modal-close>Cancel</button>
        <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Save changes</button>
      </div>
    </form>
  </div>
</div>

<?php
$inlineScript = "
(function(){
  function toggleAudience(sel, wrap){
    if (!sel || !wrap) return;
    wrap.hidden = sel.value !== 'selected';
  }
  document.querySelectorAll('[data-vis-select]').forEach(function(sel){
    var wrap = sel.closest('form').querySelector('[data-vis-audience]');
    toggleAudience(sel, wrap);
    sel.addEventListener('change', function(){ toggleAudience(sel, wrap); });
  });

  document.addEventListener('click', function(e){
    var btn = e.target.closest('[data-edit-event]');
    if (!btn) return;
    var d = {};
    try { d = JSON.parse(btn.getAttribute('data-edit-event')); } catch(err) { return; }
    document.getElementById('eeId').value = d.id;
    document.getElementById('eeTitle').value = d.title || '';
    document.getElementById('eeDate').value = d.date || '';
    document.getElementById('eeTime').value = d.time || '';
    document.getElementById('eeNote').value = d.note || '';
    var vis = document.getElementById('eeVis');
    var wrap = document.getElementById('eeAudienceWrap');
    if (vis) { vis.value = d.visibility || 'all'; wrap.hidden = vis.value !== 'selected'; }
    document.querySelectorAll('[data-ee-audience]').forEach(function(cb){
      cb.checked = (d.audience || []).indexOf(parseInt(cb.value,10)) > -1;
    });
    document.querySelectorAll('#editEventModal input[name=color]').forEach(function(r){
      r.checked = r.value.toLowerCase() === String(d.color || '').toLowerCase();
    });
    document.getElementById('editEventModal').classList.add('open');
  });
  var vis = document.getElementById('eeVis');
  if (vis) vis.addEventListener('change', function(){ document.getElementById('eeAudienceWrap').hidden = vis.value !== 'selected'; });
})();
";
require __DIR__ . '/../partials/footer.php'; ?>
