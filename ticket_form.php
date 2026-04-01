<?php
declare(strict_types=1);

require __DIR__ . '/includes/init.php';

require_db_ready();
require_login();

$pageTitle = 'Ticket';
$activePage = 'tickets';

$pdo = db();

$id = (int)($_GET['id'] ?? 0);
$editing = $id > 0;

$ticket = [
    'ticket_no' => '',
    'resident_id' => '',
    'room_id' => '',
    'title' => '',
    'description' => '',
    'priority' => 'Medium',
    'status' => 'Open',
];

if ($editing) {
    $stmt = $pdo->prepare('SELECT * FROM tickets WHERE id=? LIMIT 1');
    $stmt->execute([$id]);
    $dbTicket = $stmt->fetch();
    if (!$dbTicket) {
        flash_set('danger', 'Ticket not found.');
        redirect('tickets.php');
    }
    $ticket = array_merge($ticket, $dbTicket);
    $pageTitle = 'Edit ticket';
} else {
    $pageTitle = 'Add ticket';
}

$rooms = $pdo->query("SELECT id, room_code FROM rooms WHERE status='active' ORDER BY room_code")->fetchAll();
$residents = $pdo->query(
    "SELECT id, resident_code, first_name, last_name
     FROM residents
     WHERE status='active'
     ORDER BY last_name, first_name"
)->fetchAll();

function generate_ticket_no(PDO $pdo): string
{
    for ($i = 0; $i < 10; $i++) {
        $candidate = 'MT-' . date('ymd') . '-' . str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        $stmt = $pdo->prepare('SELECT id FROM tickets WHERE ticket_no=? LIMIT 1');
        $stmt->execute([$candidate]);
        if (!$stmt->fetch()) {
            return $candidate;
        }
    }
    return 'MT-' . date('ymd') . '-' . bin2hex(random_bytes(2));
}

$errors = [];

if (is_post()) {
    csrf_verify();

    $ticket['resident_id'] = (int)($_POST['resident_id'] ?? 0);
    $ticket['room_id'] = (int)($_POST['room_id'] ?? 0);
    $ticket['title'] = trim((string)($_POST['title'] ?? ''));
    $ticket['description'] = trim((string)($_POST['description'] ?? ''));
    $ticket['priority'] = (string)($_POST['priority'] ?? 'Medium');
    $ticket['status'] = (string)($_POST['status'] ?? 'Open');

    if ($ticket['title'] === '') {
        $errors[] = 'Title is required.';
    }
    if (!in_array($ticket['priority'], ['Low', 'Medium', 'High'], true)) {
        $errors[] = 'Invalid priority.';
    }
    if (!in_array($ticket['status'], ['Open', 'In progress', 'Resolved', 'Closed'], true)) {
        $errors[] = 'Invalid status.';
    }

    $roomIds = array_map(fn ($r) => (int)$r['id'], $rooms);
    if ($ticket['room_id'] !== 0 && !in_array($ticket['room_id'], $roomIds, true)) {
        $errors[] = 'Invalid room selection.';
    }

    $residentIds = array_map(fn ($r) => (int)$r['id'], $residents);
    if ($ticket['resident_id'] !== 0 && !in_array($ticket['resident_id'], $residentIds, true)) {
        $errors[] = 'Invalid resident selection.';
    }

    if (!$errors) {
        try {
            if ($editing) {
                $stmt = $pdo->prepare(
                    "UPDATE tickets
                     SET resident_id=?, room_id=?, title=?, description=?, priority=?, status=?
                     WHERE id=?"
                );
                $stmt->execute([
                    $ticket['resident_id'] ?: null,
                    $ticket['room_id'] ?: null,
                    $ticket['title'],
                    $ticket['description'] ?: null,
                    $ticket['priority'],
                    $ticket['status'],
                    $id,
                ]);
                audit_log('ticket.update', "Updated ticket {$ticket['ticket_no']}");
                flash_set('success', 'Ticket updated.');
            } else {
                $ticketNo = generate_ticket_no($pdo);
                $stmt = $pdo->prepare(
                    "INSERT INTO tickets (ticket_no, resident_id, room_id, title, description, priority, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?)"
                );
                $stmt->execute([
                    $ticketNo,
                    $ticket['resident_id'] ?: null,
                    $ticket['room_id'] ?: null,
                    $ticket['title'],
                    $ticket['description'] ?: null,
                    $ticket['priority'],
                    $ticket['status'],
                ]);
                audit_log('ticket.create', "Created ticket {$ticketNo}: {$ticket['title']}");
                flash_set('success', 'Ticket created.');
            }

            redirect('tickets.php');
        } catch (Throwable $e) {
            $errors[] = 'Save failed: ' . $e->getMessage();
        }
    }
}

include __DIR__ . '/includes/layout_top.php';
?>

<div class="page-head">
  <div>
    <h1><?= h($editing ? 'Edit ticket' : 'Add ticket') ?></h1>
    <div class="muted" style="font-size: 13px; margin-top: 4px">
      Log a maintenance issue and track its status.
    </div>
  </div>
  <div class="toolbar">
    <a class="btn" href="tickets.php">Back</a>
  </div>
</div>

<?php if ($errors) : ?>
<div class="alert alert-danger">
  <strong>Please fix the following:</strong>
  <ul style="margin: 8px 0 0; padding-left: 18px">
    <?php foreach ($errors as $err) : ?>
    <li><?= h($err) ?></li>
    <?php endforeach; ?>
  </ul>
</div>
<?php endif; ?>

<div class="card">
  <div class="card-head">
    <h2>Ticket information</h2>
  </div>

  <form method="post" class="form">
    <?= csrf_field() ?>

    <div class="field">
      <label for="room_id">Room (optional)</label>
      <select id="room_id" name="room_id">
        <option value="0">—</option>
        <?php foreach ($rooms as $rm) : ?>
        <option value="<?= (int)$rm['id'] ?>" <?= (int)$ticket['room_id'] === (int)$rm['id'] ? 'selected' : '' ?>>
          <?= h((string)$rm['room_code']) ?>
        </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="field">
      <label for="resident_id">Resident (optional)</label>
      <select id="resident_id" name="resident_id">
        <option value="0">—</option>
        <?php foreach ($residents as $r) : ?>
        <option value="<?= (int)$r['id'] ?>" <?= (int)$ticket['resident_id'] === (int)$r['id'] ? 'selected' : '' ?>>
          <?= h((string)$r['resident_code']) ?> • <?= h((string)$r['last_name']) ?>, <?= h((string)$r['first_name']) ?>
        </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="field">
      <label for="title">Title</label>
      <input id="title" name="title" type="text" required value="<?= h((string)$ticket['title']) ?>" />
    </div>

    <div class="field">
      <label for="description">Description</label>
      <textarea id="description" name="description"><?= h((string)$ticket['description']) ?></textarea>
    </div>

    <div class="field">
      <label for="priority">Priority</label>
      <select id="priority" name="priority">
        <?php foreach (['Low', 'Medium', 'High'] as $p) : ?>
        <option value="<?= h($p) ?>" <?= (string)$ticket['priority'] === $p ? 'selected' : '' ?>>
          <?= h($p) ?>
        </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="field">
      <label for="status">Status</label>
      <select id="status" name="status">
        <?php foreach (['Open', 'In progress', 'Resolved', 'Closed'] as $s) : ?>
        <option value="<?= h($s) ?>" <?= (string)$ticket['status'] === $s ? 'selected' : '' ?>>
          <?= h($s) ?>
        </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="actions">
      <button class="btn primary" type="submit"><?= h($editing ? 'Save changes' : 'Create ticket') ?></button>
      <a class="btn" href="tickets.php">Cancel</a>
    </div>
  </form>
</div>

<?php include __DIR__ . '/includes/layout_bottom.php'; ?>

