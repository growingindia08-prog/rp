<?php
/**
 * Tasks — office wide to-do / follow-up tracker
 * Admin/Manager sab ko assign, member apna dekhe.
 */
if (!defined('CRM_APP')) { exit; }
if (setting('rp_tasks_enabled', '1') !== '1') {
    flash('error', 'Tasks module abhi Settings se band hai.');
    redirect('dashboard');
}
$me = current_user();
$adminPower = rp_role_has_admin_power();
$canTasksManage = can('tasks.manage');   // doosron ke tasks edit/delete (Admin ko hamesha)
$myId = (int)$me['id'];
$scopeIds = function_exists('rp_view_scope_ids') ? rp_view_scope_ids('tasks.view_all') : rp_scope_user_ids();          // v2.4 PDF scope ([] = sab)

/* ---------------- Actions ---------------- */
if (is_post()) {
    $action = post_str('action');

    if ($action === 'save_task') {
        $id     = post_int('id');
        $title  = mb_substr(trim(post_str('title')), 0, 190);
        $detail = mb_substr(post_str('details'), 0, 4000);
        $assign = post_int('assigned_to') ?: $myId;
        $prio   = in_array(post_str('priority'), ['Low', 'Normal', 'High', 'Urgent'], true) ? post_str('priority') : 'Normal';
        $due    = safe_date(post_str('due_date'));
        $dueT   = safe_time(post_str('due_time')) ?: '';
        $clientId = post_int('client_id');

        $errors = [];
        if (mb_strlen($title) < 3) $errors[] = 'Task ka title kam se kam 3 characters ka ho.';
        if (!rp_can_see_user($assign)) $errors[] = 'Aap is user ko task assign nahi kar sakte.';
        if (!find_user($assign)) $errors[] = 'Assign karne wala user valid nahi hai.';
        if ($errors) { flash('error', implode(' ', $errors)); redirect('tasks'); }

        $teamId = 0;
        $au = find_user($assign);
        if ($au && !empty($au['team_id'])) $teamId = (int)$au['team_id'];

        if ($id > 0) {
            $old = null;
            $st = db()->prepare("SELECT * FROM tasks WHERE id = ?"); $st->execute([$id]); $old = $st->fetch() ?: null;
            if ($old && !$canTasksManage && (int)$old['assigned_by'] !== $myId) {
                deny_access('Ye task aapne assign nahi kiya — edit nahi kar sakte.');
            }
            db()->prepare("UPDATE tasks SET title=?, details=?, assigned_to=?, priority=?, due_date=?, due_time=?, client_id=?, team_id=?, updated_at=? WHERE id=?")
                ->execute([$title, $detail, $assign, $prio, $due, $dueT, $clientId, $teamId, now(), $id]);
            audit_log('task_updated', 'id=' . $id);
            flash('success', 'Task update ho gaya.');
        } else {
            db()->prepare("INSERT INTO tasks (title, details, assigned_to, assigned_by, team_id, client_id, priority, status, due_date, due_time, created_at, updated_at)
                VALUES (?,?,?,?,?,?,?,'Open',?,?,?,?)")
                ->execute([$title, $detail, $assign, $myId, $teamId, $clientId, $prio, $due, $dueT, now(), now()]);
            $id = (int)db()->lastInsertId();
            audit_log('task_created', 'id=' . $id . ' to=' . $assign);
            if (function_exists('rp_activity')) rp_activity('task_created', 'task', $id, $title);
            flash('success', 'Task assign ho gaya.');
        }
        redirect('tasks');
    }

    if ($action === 'task_status') {
        $id = post_int('id');
        $st = post_str('status');
        if (!in_array($st, ['Open', 'Doing', 'Done', 'Cancelled'], true)) $st = 'Open';
        $stmt = db()->prepare("SELECT * FROM tasks WHERE id = ?"); $stmt->execute([$id]);
        $t = $stmt->fetch() ?: null;
        if (!$t) { flash('error', 'Task nahi mila.'); redirect('tasks'); }
        if (!$canTasksManage && (int)$t['assigned_to'] !== $myId && (int)$t['assigned_by'] !== $myId) {
            deny_access('Ye task aapka nahi hai.');
        }
        db()->prepare("UPDATE tasks SET status=?, completed_at=?, updated_at=? WHERE id=?")
            ->execute([$st, $st === 'Done' ? now() : null, now(), $id]);
        audit_log('task_status', 'id=' . $id . ' status=' . $st);
        flash('success', 'Task "' . $st . '" ho gaya.');
        redirect('tasks');
    }

    if ($action === 'delete_task') {
        $id = post_int('id');
        $stmt = db()->prepare("SELECT * FROM tasks WHERE id = ?"); $stmt->execute([$id]);
        $t = $stmt->fetch() ?: null;
        if (!$t) { flash('error', 'Task nahi mila.'); redirect('tasks'); }
        if (!$canTasksManage && (int)$t['assigned_by'] !== $myId) deny_access('Ye task aap delete nahi kar sakte.');
        if (function_exists('rb_push')) rb_push('task', $id, (string)$t['title'], ['task' => $t], 'Task · ' . (string)$t['status']);
        db()->prepare("DELETE FROM tasks WHERE id = ?")->execute([$id]);
        audit_log('task_deleted', 'id=' . $id);
        flash('success', 'Task delete ho gaya — Recycle Bin me hai.');
        redirect('tasks');
    }
}

/* ---------------- Filters ---------------- */
$fStatus = q('status', 'active');
$fUser   = (int)q('user', '0');
$where = [];
$args  = [];

if ($scopeIds) {
    $ph = implode(',', array_fill(0, count($scopeIds), '?'));
    $where[] = "(t.assigned_to IN ($ph) OR t.assigned_by IN ($ph))";
    foreach ($scopeIds as $v) $args[] = $v;
    foreach ($scopeIds as $v) $args[] = $v;
}
if ($fUser > 0) { $where[] = "t.assigned_to = ?"; $args[] = $fUser; }
if ($fStatus === 'active')   $where[] = "t.status IN ('Open','Doing')";
elseif ($fStatus === 'open') $where[] = "t.status = 'Open'";
elseif ($fStatus === 'doing')$where[] = "t.status = 'Doing'";
elseif ($fStatus === 'done') $where[] = "t.status = 'Done'";
elseif ($fStatus === 'overdue') {
    $where[] = "t.status IN ('Open','Doing') AND t.due_date IS NOT NULL AND t.due_date <> '' AND t.due_date < ?";
    $args[] = today();
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

try {
    $stmt = db()->prepare("SELECT t.*, a.username AS assignee, b.username AS assigner, c.client_name
        FROM tasks t
        LEFT JOIN users a ON a.id = t.assigned_to
        LEFT JOIN users b ON b.id = t.assigned_by
        LEFT JOIN clients c ON c.id = t.client_id
        {$whereSql}
        ORDER BY CASE t.priority WHEN 'Urgent' THEN 0 WHEN 'High' THEN 1 WHEN 'Normal' THEN 2 ELSE 3 END,
                 CASE t.status WHEN 'Doing' THEN 0 WHEN 'Open' THEN 1 WHEN 'Done' THEN 2 ELSE 3 END,
                 t.due_date ASC, t.id DESC LIMIT 200");
    $stmt->execute($args);
    $tasks = $stmt->fetchAll();
} catch (Throwable $e) { $tasks = []; }

$counts = ['Open' => 0, 'Doing' => 0, 'Done' => 0, 'overdue' => 0, 'mine' => 0];
try {
    foreach (db()->query("SELECT status, COUNT(*) c FROM tasks GROUP BY status")->fetchAll() as $r) {
        $counts[$r['status']] = (int)$r['c'];
    }
    $counts['overdue'] = (int)db()->query("SELECT COUNT(*) FROM tasks WHERE status IN ('Open','Doing') AND due_date IS NOT NULL AND due_date <> '' AND due_date < CURDATE()")->fetchColumn();
    $st = db()->prepare("SELECT COUNT(*) FROM tasks WHERE assigned_to = ? AND status IN ('Open','Doing')");
    $st->execute([$myId]);
    $counts['mine'] = (int)$st->fetchColumn();
} catch (Throwable $e) {}

$allUsers = rp_scope_users();
$clientsPick = [];
try {
    [$csql, $cargs] = function_exists('rp_scope_sql') ? rp_scope_sql('assigned_user_id') : ['1=1', []];
    $st = db()->prepare("SELECT id, client_name FROM clients WHERE {$csql} ORDER BY client_name ASC LIMIT 300");
    $st->execute($cargs);
    $clientsPick = $st->fetchAll();
} catch (Throwable $e) {}

$pageTitle = 'Tasks';
$activePage = 'tasks';
require __DIR__ . '/../partials/header.php';
?>

<div class="page-head">
  <div>
    <p class="eyebrow">Work tracker</p>
    <h1>Tasks</h1>
    <p class="sub"><?= (int)$counts['mine'] ?> aapke pending · <?= (int)$counts['overdue'] ?> overdue poore team me</p>
  </div>
  <div class="page-actions">
    <button class="btn btn-primary" type="button" onclick="rpTaskNew()"><?= icon('plus', 16) ?> New Task</button>
  </div>
</div>

<div class="grid grid-4" style="gap:14px;margin-bottom:16px">
  <a class="stat-card" href="<?= e(url('tasks', ['status' => 'open'])) ?>" style="text-decoration:none">
    <div class="stat-top"><div class="stat-icon blue"><?= icon('list', 18) ?></div><div class="stat-label">Open</div></div>
    <div class="stat-value"><?= (int)$counts['Open'] ?></div>
  </a>
  <a class="stat-card" href="<?= e(url('tasks', ['status' => 'doing'])) ?>" style="text-decoration:none">
    <div class="stat-top"><div class="stat-icon amber"><?= icon('clock', 18) ?></div><div class="stat-label">In progress</div></div>
    <div class="stat-value"><?= (int)$counts['Doing'] ?></div>
  </a>
  <a class="stat-card" href="<?= e(url('tasks', ['status' => 'overdue'])) ?>" style="text-decoration:none">
    <div class="stat-top"><div class="stat-icon red"><?= icon('bell', 18) ?></div><div class="stat-label">Overdue</div></div>
    <div class="stat-value"><?= (int)$counts['overdue'] ?></div>
  </a>
  <a class="stat-card" href="<?= e(url('tasks', ['status' => 'done'])) ?>" style="text-decoration:none">
    <div class="stat-top"><div class="stat-icon green"><?= icon('check', 18) ?></div><div class="stat-label">Done</div></div>
    <div class="stat-value"><?= (int)$counts['Done'] ?></div>
  </a>
</div>

<form class="filter-bar" method="get" action="<?= e(base_url()) ?>/index.php">
  <input type="hidden" name="page" value="tasks">
  <select class="select" name="status" onchange="this.form.submit()">
    <?php foreach (['active'=>'Active (Open + Doing)', 'open'=>'Open', 'doing'=>'In progress', 'overdue'=>'Overdue', 'done'=>'Done', 'all'=>'Sab'] as $k => $lbl): ?>
      <option value="<?= $k ?>" <?= $fStatus === $k ? 'selected' : '' ?>><?= $lbl ?></option>
    <?php endforeach; ?>
  </select>
  <select class="select" name="user" onchange="this.form.submit()">
    <option value="0">Saare users</option>
    <?php foreach ($allUsers as $u): ?>
      <option value="<?= (int)$u['id'] ?>" <?= $fUser === (int)$u['id'] ? 'selected' : '' ?>><?= e($u['username']) ?></option>
    <?php endforeach; ?>
  </select>
  <a class="btn btn-ghost btn-sm" href="<?= e(url('tasks')) ?>"><?= icon('refresh', 14) ?> Reset</a>
</form>

<div class="card">
  <div class="table-wrap">
    <table class="data">
      <thead><tr><th>Task</th><th>Assigned to</th><th>Due</th><th>Priority</th><th>Status</th><th style="width:130px">Action</th></tr></thead>
      <tbody>
      <?php if (!$tasks): ?>
        <tr><td colspan="6" style="text-align:center;padding:34px" class="text-muted">Koi task nahi mila. "New Task" se pehla task banayein.</td></tr>
      <?php endif; ?>
      <?php foreach ($tasks as $t):
        $overdue = $t['status'] !== 'Done' && $t['due_date'] && $t['due_date'] < today();
        $prioTone = ['Urgent'=>'red','High'=>'amber','Normal'=>'blue','Low'=>'slate'][$t['priority']] ?? 'slate';
      ?>
        <tr>
          <td>
            <b><?= e($t['title']) ?></b>
            <?php if ($t['client_name']): ?><div class="text-xs text-muted"><?= icon('clients', 11) ?> <?= e($t['client_name']) ?></div><?php endif; ?>
            <?php if ($t['details']): ?>
              <div class="text-xs text-muted" style="max-width:380px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= e(mb_strimwidth($t['details'], 0, 90, '…')) ?></div>
            <?php endif; ?>
            <div class="text-xs text-muted">by <?= e($t['assigner'] ?: 'Admin') ?></div>
          </td>
          <td><span class="text-sm"><?= e($t['assignee'] ?: '—') ?></span></td>
          <td>
            <?php if ($t['due_date']): ?>
              <span class="badge <?= $overdue ? 'red' : '' ?>"><?= e(fmt_date($t['due_date'])) ?></span>
              <?php if ($t['due_time']): ?><div class="text-xs text-muted"><?= e(fmt_time($t['due_time'])) ?></div><?php endif; ?>
            <?php else: ?><span class="text-muted text-xs">—</span><?php endif; ?>
          </td>
          <td><span class="role-pill <?= e($prioTone) ?>"><?= e($t['priority']) ?></span></td>
          <?php $tCanStatus = $canTasksManage || (int)$t['assigned_to'] === $myId || (int)$t['assigned_by'] === $myId; ?>
          <?php $tCanEdit = $canTasksManage || (int)$t['assigned_by'] === $myId; ?>
          <td>
            <?php if ($tCanStatus): ?>
            <form method="post" style="display:inline">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="task_status">
              <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
              <select class="select" name="status" onchange="this.form.submit()" style="font-size:12px;padding:4px 8px;min-width:100px">
                <?php foreach (['Open','Doing','Done','Cancelled'] as $st): ?>
                  <option value="<?= $st ?>" <?= $t['status'] === $st ? 'selected' : '' ?>><?= $st ?></option>
                <?php endforeach; ?>
              </select>
            </form>
            <?php else: ?><span class="text-xs text-muted"><?= e($t['status']) ?></span><?php endif; ?>
          </td>
          <td>
            <?php if ($tCanEdit): ?>
            <div class="row" style="gap:2px">
              <button class="icon-btn" type="button" title="Edit"
                onclick='rpTaskEdit(<?= json_encode(['id'=>(int)$t['id'],'title'=>$t['title'],'details'=>$t['details'],'assigned_to'=>(int)$t['assigned_to'],'priority'=>$t['priority'],'due_date'=>(string)$t['due_date'],'due_time'=>substr((string)$t['due_time'],0,5),'client_id'=>(int)$t['client_id']], JSON_UNESCAPED_UNICODE) ?>)'><?= icon('edit', 13) ?></button>
              <form method="post" data-confirm="Task delete karein?" data-no-spinner>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete_task">
                <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                <button class="icon-btn" type="submit" style="color:var(--red)"><?= icon('trash', 13) ?></button>
              </form>
            </div>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Task modal -->
<div class="modal-backdrop" id="taskModal">
  <div class="modal">
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_task">
      <input type="hidden" name="id" id="taskId" value="0">
      <div class="modal-head">
        <div class="stat-icon indigo"><?= icon('list', 20) ?></div>
        <div><h3 id="taskModalTitle">New Task</h3><p>Kisko, kab tak, kya karna hai</p></div>
        <button class="icon-btn" type="button" data-modal-close><?= icon('x', 18) ?></button>
      </div>
      <div class="modal-body">
        <div class="form-grid">
          <div class="field full">
            <label class="label">Task <span class="req">*</span></label>
            <input class="input" name="title" id="taskTitle" required maxlength="190" placeholder="e.g. Bluewave ka quotation bhejna">
          </div>
          <div class="field">
            <label class="label">Assign to <span class="req">*</span></label>
            <select class="select" name="assigned_to" id="taskAssign" required>
              <?php foreach ($allUsers as $u): ?>
                <option value="<?= (int)$u['id'] ?>" <?= (int)$u['id'] === $myId ? 'selected' : '' ?>><?= e($u['username']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label class="label">Client (optional)</label>
            <select class="select" name="client_id" id="taskClient">
              <option value="0">— Koi nahi —</option>
              <?php foreach ($clientsPick as $c): ?>
                <option value="<?= (int)$c['id'] ?>"><?= e($c['client_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label class="label">Priority</label>
            <select class="select" name="priority" id="taskPrio">
              <option value="Low">Low</option>
              <option value="Normal" selected>Normal</option>
              <option value="High">High</option>
              <option value="Urgent">Urgent</option>
            </select>
          </div>
          <div class="field">
            <label class="label">Due date</label>
            <input class="input" type="date" name="due_date" id="taskDue" min="<?= e(today()) ?>">
          </div>
          <div class="field">
            <label class="label">Due time</label>
            <input class="input" type="time" name="due_time" id="taskDueT">
          </div>
          <div class="field full">
            <label class="label">Details</label>
            <textarea class="textarea" name="details" id="taskDetails" rows="3" maxlength="4000" placeholder="Poori detail — kya karna hai, kya dhyan rakhna hai"></textarea>
          </div>
        </div>
      </div>
      <div class="modal-foot">
        <button class="btn btn-ghost" type="button" data-modal-close>Cancel</button>
        <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Save Task</button>
      </div>
    </form>
  </div>
</div>

<script>
function rpTaskNew() {
  document.getElementById('taskModalTitle').textContent = 'New Task';
  document.getElementById('taskId').value = 0;
  document.getElementById('taskTitle').value = '';
  document.getElementById('taskDetails').value = '';
  document.getElementById('taskClient').value = 0;
  document.getElementById('taskPrio').value = 'Normal';
  document.getElementById('taskDue').value = '';
  document.getElementById('taskDueT').value = '';
  rpModal.open('taskModal');
}
function rpTaskEdit(d) {
  document.getElementById('taskModalTitle').textContent = 'Edit Task';
  document.getElementById('taskId').value = d.id;
  document.getElementById('taskTitle').value = d.title;
  document.getElementById('taskDetails').value = d.details || '';
  document.getElementById('taskAssign').value = d.assigned_to;
  document.getElementById('taskClient').value = d.client_id || 0;
  document.getElementById('taskPrio').value = d.priority;
  document.getElementById('taskDue').value = d.due_date || '';
  document.getElementById('taskDueT').value = d.due_time || '';
  rpModal.open('taskModal');
}
</script>
<?php require __DIR__ . '/../partials/footer.php'; ?>
