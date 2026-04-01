<?php
declare(strict_types=1);

require __DIR__ . '/includes/init.php';

require_db_ready();
require_login();

$pageTitle = 'Maintenance';
$activePage = 'tickets';

$pdo = db();

if (is_post()) {
    csrf_verify();

    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);

    if ($id > 0 && $action === 'close') {
        $stmt = $pdo->prepare("UPDATE tickets SET status='Closed' WHERE id=?");
        $stmt->execute([$id]);
        audit_log('ticket.close', "Ticket #{$id} closed");
        flash_set('success', 'Ticket closed.');
        redirect('tickets.php');
    }

    if ($id > 0 && $action === 'reopen') {
        $stmt = $pdo->prepare("UPDATE tickets SET status='Open' WHERE id=?");
        $stmt->execute([$id]);
        audit_log('ticket.reopen', "Ticket #{$id} reopened");
        flash_set('success', 'Ticket reopened.');
        redirect('tickets.php');
    }

    if ($id > 0 && $action === 'delete') {
        $stmt = $pdo->prepare("DELETE FROM tickets WHERE id=?");
        $stmt->execute([$id]);
        audit_log('ticket.delete', "Ticket #{$id} deleted");
        flash_set('success', 'Ticket deleted.');
        redirect('tickets.php');
    }
}

$q = trim((string)($_GET['q'] ?? ''));
$status = (string)($_GET['status'] ?? '');
$priority = (string)($_GET['priority'] ?? '');

$where = [];
$params = [];

if ($q !== '') {
    $where[] = "(t.ticket_no LIKE ? OR t.title LIKE ? OR rm.room_code LIKE ? OR r.resident_code LIKE ? OR r.first_name LIKE ? OR r.last_name LIKE ?)";
    $like = '%' . $q . '%';
    $params = array_merge($params, [$like, $like, $like, $like, $like, $like]);
}
if (in_array($status, ['Open', 'In progress', 'Resolved', 'Closed'], true)) {
    $where[] = "t.status = ?";
    $params[] = $status;
}
if (in_array($priority, ['Low', 'Medium', 'High'], true)) {
    $where[] = "t.priority = ?";
    $params[] = $priority;
}

$sql = "SELECT t.id, t.ticket_no, t.title, t.priority, t.status, t.created_at,
               rm.room_code,
               r.first_name, r.last_name
        FROM tickets t
        LEFT JOIN rooms rm ON rm.id = t.room_id
        LEFT JOIN residents r ON r.id = t.resident_id
        " . ($where ? 'WHERE ' . implode(' AND ', $where) : '') . "
        ORDER BY t.created_at DESC
        LIMIT 250";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$tickets = $stmt->fetchAll();

include __DIR__ . '/includes/layout_top.php';
?>

<div class="page-head">
  <div>
    <h1>Maintenance tickets</h1>
    <div class="muted" style="font-size: 13px; margin-top: 4px">
      Create and track maintenance requests.
    </div>
  </div>
  <div class="toolbar">
    <a class="btn primary" href="ticket_form.php">Add ticket</a>
  </div>
</div>

<div class="card">
  <div class="card-head">
    <h2>List</h2>
    <form method="get" class="toolbar" style="justify-content: flex-end">
      <input
        style="height: 42px; border-radius: 14px; border: 1px solid var(--border); background: var(--surface-2); padding: 0 12px"
        type="search"
        name="q"
        placeholder="Search..."
        value="<?= h($q) ?>"
      />
      <select
        name="priority"
        style="height: 42px; border-radius: 14px; border: 1px solid var(--border); background: var(--surface-2); padding: 0 10px"
      >
        <option value="">Priority</option>
        <?php foreach (['Low', 'Medium', 'High'] as $p) : ?>
        <option value="<?= h($p) ?>" <?= $priority === $p ? 'selected' : '' ?>><?= h($p) ?></option>
        <?php endforeach; ?>
      </select>
      <select
        name="status"
        style="height: 42px; border-radius: 14px; border: 1px solid var(--border); background: var(--surface-2); padding: 0 10px"
      >
        <option value="">Status</option>
        <?php foreach (['Open', 'In progress', 'Resolved', 'Closed'] as $s) : ?>
        <option value="<?= h($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= h($s) ?></option>
        <?php endforeach; ?>
      </select>
      <button class="btn" type="submit">Filter</button>
    </form>
  </div>

  <div class="table-wrap" role="region" aria-label="Tickets table">
    <table>
      <thead>
        <tr>
          <th>Ticket</th>
          <th>Title</th>
          <th>Room</th>
          <th>Resident</th>
          <th>Priority</th>
          <th>Status</th>
          <th>Created</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$tickets) : ?>
        <tr><td colspan="8">No tickets found.</td></tr>
        <?php else : ?>
        <?php foreach ($tickets as $t) : ?>
        <?php
          $priorityTag = strtolower((string)$t['priority']) === 'high' ? 'danger' : (strtolower((string)$t['priority']) === 'low' ? 'ok' : 'warn');
          $statusTag = strtolower((string)$t['status']) === 'closed' ? 'ok' : (strtolower((string)$t['status']) === 'resolved' ? 'ok' : (strtolower((string)$t['status']) === 'open' ? 'danger' : 'warn'));
        ?>
        <tr>
          <td><?= h((string)$t['ticket_no']) ?></td>
          <td><?= h((string)$t['title']) ?></td>
          <td><?= h((string)($t['room_code'] ?? '-')) ?></td>
          <td><?= h(trim((string)($t['last_name'] ?? '') . ', ' . (string)($t['first_name'] ?? ''))) ?></td>
          <td><span class="tag <?= h($priorityTag) ?>"><?= h((string)$t['priority']) ?></span></td>
          <td><span class="tag <?= h($statusTag) ?>"><?= h((string)$t['status']) ?></span></td>
          <td><?= h((string)$t['created_at']) ?></td>
          <td>
            <div class="toolbar">
              <a class="btn" href="ticket_form.php?id=<?= (int)$t['id'] ?>">Edit</a>
              <form method="post" style="display: inline">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int)$t['id'] ?>" />
                <?php if ((string)$t['status'] === 'Closed') : ?>
                <input type="hidden" name="action" value="reopen" />
                <button class="btn" type="submit">Reopen</button>
                <?php else : ?>
                <input type="hidden" name="action" value="close" />
                <button class="btn" type="submit">Close</button>
                <?php endif; ?>
              </form>
              <form method="post" style="display: inline" onsubmit="return confirm('Delete this ticket?')">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int)$t['id'] ?>" />
                <input type="hidden" name="action" value="delete" />
                <button class="btn danger" type="submit">Delete</button>
              </form>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/includes/layout_bottom.php'; ?>

