<?php
declare(strict_types=1);

require __DIR__ . '/includes/init.php';

require_db_ready();
require_login();

csrf_verify();

$pageTitle = 'Dashboard';
$activePage = 'dashboard';

$pdo = db();

$today = date('Y-m-d');
$dueSoon = date('Y-m-d', strtotime('+7 days'));

$totalResidents = (int)$pdo->query("SELECT COUNT(*) AS c FROM residents WHERE status='active'")->fetch()['c'];
$totalRooms = (int)$pdo->query("SELECT COUNT(*) AS c FROM rooms WHERE status='active'")->fetch()['c'];
$totalCapacity = (int)$pdo->query("SELECT COALESCE(SUM(capacity),0) AS c FROM rooms WHERE status='active'")->fetch()['c'];
$occupiedBeds = (int)$pdo->query("SELECT COUNT(*) AS c FROM residents WHERE status='active' AND room_id IS NOT NULL")->fetch()['c'];
$availableBeds = max(0, $totalCapacity - $occupiedBeds);

$pendingPayments = (int)$pdo->query("SELECT COUNT(*) AS c FROM payments WHERE status='pending'")->fetch()['c'];
$dueSoonPaymentsStmt = $pdo->prepare("SELECT COUNT(*) AS c FROM payments WHERE status='pending' AND due_date BETWEEN ? AND ?");
$dueSoonPaymentsStmt->execute([$today, $dueSoon]);
$dueSoonPayments = (int)$dueSoonPaymentsStmt->fetch()['c'];

$openTicketsStmt = $pdo->query("SELECT COUNT(*) AS c FROM tickets WHERE status IN ('Open','In progress')");
$openTickets = (int)$openTicketsStmt->fetch()['c'];
$highTicketsStmt = $pdo->query("SELECT COUNT(*) AS c FROM tickets WHERE priority='High' AND status IN ('Open','In progress')");
$highTickets = (int)$highTicketsStmt->fetch()['c'];

$occupancyPct = $totalCapacity > 0 ? (int)round(($occupiedBeds / $totalCapacity) * 100) : 0;

$activity = $pdo->query("SELECT action, message, created_at FROM audit_logs ORDER BY created_at DESC LIMIT 6")->fetchAll();

$paymentsStmt = $pdo->prepare(
    "SELECT p.id, p.due_date, p.amount, p.status,
            r.first_name, r.last_name, r.resident_code,
            rm.room_code
     FROM payments p
     JOIN residents r ON r.id = p.resident_id
     LEFT JOIN rooms rm ON rm.id = r.room_id
     WHERE p.status='pending'
     ORDER BY p.due_date ASC
     LIMIT 6"
);
$paymentsStmt->execute();
$upcomingPayments = $paymentsStmt->fetchAll();

$tickets = $pdo->query(
    "SELECT t.ticket_no, t.created_at, t.priority, t.status,
            rm.room_code
     FROM tickets t
     LEFT JOIN rooms rm ON rm.id = t.room_id
     ORDER BY t.created_at DESC
     LIMIT 6"
)->fetchAll();

$announcements = $pdo->query("SELECT title, body, created_at FROM announcements ORDER BY created_at DESC LIMIT 3")->fetchAll();

function tag_class(string $value): string
{
    $v = strtolower(trim($value));
    if (in_array($v, ['paid', 'closed', 'resolved', 'completed'], true)) {
        return 'ok';
    }
    if (in_array($v, ['pending', 'scheduled', 'in progress', 'due'], true)) {
        return 'warn';
    }
    if (in_array($v, ['overdue', 'high', 'open'], true)) {
        return 'danger';
    }
    return 'warn';
}

function format_money(float $amount, string $code): string
{
    $formatted = number_format($amount, 2);
    return $code . ' ' . $formatted;
}

include __DIR__ . '/includes/layout_top.php';
?>

<section class="hero" aria-label="Welcome">
  <div>
    <h1 id="greeting">Welcome back</h1>
    <p class="muted">Here’s a quick snapshot of your dormitory operations today.</p>
    <div class="hero-meta" aria-label="Today info">
      <span class="pill" id="todayPill">—</span>
      <span class="pill">Capacity: <strong><?= h((string)$totalCapacity) ?></strong></span>
      <span class="pill">Occupancy: <strong id="occupancyPct"><?= h((string)$occupancyPct) ?>%</strong></span>
    </div>
  </div>

  <div class="hero-actions" aria-label="Quick actions">
    <a class="btn primary" id="addResidentBtn" href="resident_form.php">Add resident</a>
    <a class="btn secondary" id="assignRoomBtn" href="rooms.php">Manage rooms</a>
    <a class="btn" id="recordPaymentBtn" href="payment_form.php">Record payment</a>
  </div>
</section>

<section class="stats" aria-label="Summary stats">
  <article class="stat-card">
    <div class="stat-label">Total residents</div>
    <div class="stat-value" id="statResidents"><?= h((string)$totalResidents) ?></div>
    <div class="stat-foot">Active residents</div>
  </article>

  <article class="stat-card">
    <div class="stat-label">Beds occupied</div>
    <div class="stat-value" id="statOccupiedRooms"><?= h((string)$occupiedBeds) ?></div>
    <div class="stat-foot">Available beds: <span id="statAvailableRooms"><?= h((string)$availableBeds) ?></span></div>
  </article>

  <article class="stat-card">
    <div class="stat-label">Pending payments</div>
    <div class="stat-value" id="statPendingPayments"><?= h((string)$pendingPayments) ?></div>
    <div class="stat-foot">Due within 7 days: <span id="statDueSoon"><?= h((string)$dueSoonPayments) ?></span></div>
  </article>

  <article class="stat-card">
    <div class="stat-label">Open tickets</div>
    <div class="stat-value" id="statOpenTickets"><?= h((string)$openTickets) ?></div>
    <div class="stat-foot">High priority: <span id="statHighPriorityTickets"><?= h((string)$highTickets) ?></span></div>
  </article>
</section>

<section class="grid" aria-label="Dashboard panels">
  <section class="card col-5" aria-label="Recent activity">
    <div class="card-head">
      <h2>Recent activity</h2>
      <a class="link" href="residents.php">View</a>
    </div>
    <ul class="activity" id="activityList" aria-label="Activity list">
      <?php if (!$activity) : ?>
      <li><div class="dot"></div><div><div class="title">No activity yet</div><div class="meta">Actions will appear here.</div></div></li>
      <?php else : ?>
      <?php foreach ($activity as $a) : ?>
      <li>
        <div class="dot"></div>
        <div>
          <div class="title"><?= h((string)$a['message']) ?></div>
          <div class="meta"><?= h((string)$a['action']) ?> • <?= h((string)$a['created_at']) ?></div>
        </div>
      </li>
      <?php endforeach; ?>
      <?php endif; ?>
    </ul>
  </section>

  <section class="card col-7" aria-label="Upcoming payments">
    <div class="card-head">
      <h2>Upcoming payments</h2>
      <a class="link" href="payments.php">Payments</a>
    </div>
    <div class="table-wrap" role="region" aria-label="Payments table">
      <table>
        <thead>
          <tr>
            <th>Resident</th>
            <th>Room</th>
            <th>Due date</th>
            <th>Amount</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody id="paymentsBody">
          <?php if (!$upcomingPayments) : ?>
          <tr><td colspan="5">No pending payments.</td></tr>
          <?php else : ?>
          <?php foreach ($upcomingPayments as $p) : ?>
          <tr>
            <td><?= h((string)$p['last_name']) ?>, <?= h((string)$p['first_name']) ?></td>
            <td><?= h((string)($p['room_code'] ?? '-')) ?></td>
            <td><?= h((string)$p['due_date']) ?></td>
            <td><?= h(format_money((float)$p['amount'], (string)($config['app']['currency_code'] ?? 'PHP'))) ?></td>
            <td><span class="tag <?= h(tag_class((string)$p['status'])) ?>"><?= h((string)$p['status']) ?></span></td>
          </tr>
          <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section class="card col-6" aria-label="Room occupancy">
    <div class="card-head">
      <h2>Occupancy</h2>
      <a class="link" href="rooms.php">Rooms</a>
    </div>

    <div class="split" aria-label="Occupancy summary">
      <div class="split-row">
        <div class="label">Occupied</div>
        <div class="value" id="occupiedSummary"><?= h((string)$occupiedBeds) ?> / <?= h((string)$totalCapacity) ?></div>
      </div>
      <div class="progress" aria-label="Occupancy progress">
        <div id="occupancyBar" style="width: <?= h((string)$occupancyPct) ?>%"></div>
      </div>
      <div class="split-row">
        <div class="label">Available</div>
        <div class="value" id="availableSummary"><?= h((string)$availableBeds) ?> beds</div>
      </div>
      <div class="muted" style="font-size: 12px">
        Total rooms: <strong><?= h((string)$totalRooms) ?></strong>
      </div>
    </div>
  </section>

  <section class="card col-6" aria-label="Maintenance requests">
    <div class="card-head">
      <h2>Maintenance requests</h2>
      <a class="link" href="tickets.php">Tickets</a>
    </div>
    <div class="table-wrap" role="region" aria-label="Tickets table">
      <table>
        <thead>
          <tr>
            <th>Ticket</th>
            <th>Location</th>
            <th>Created</th>
            <th>Priority</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody id="ticketsBody">
          <?php if (!$tickets) : ?>
          <tr><td colspan="5">No tickets yet.</td></tr>
          <?php else : ?>
          <?php foreach ($tickets as $t) : ?>
          <tr>
            <td><?= h((string)$t['ticket_no']) ?></td>
            <td><?= h((string)($t['room_code'] ?? '-')) ?></td>
            <td><?= h((string)$t['created_at']) ?></td>
            <td><span class="tag <?= h(tag_class((string)$t['priority'])) ?>"><?= h((string)$t['priority']) ?></span></td>
            <td><span class="tag <?= h(tag_class((string)$t['status'])) ?>"><?= h((string)$t['status']) ?></span></td>
          </tr>
          <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section class="card col-12 announcements" aria-label="Announcements">
    <div class="card-head">
      <h2>Announcements</h2>
      <a class="link" href="announcements.php">Manage</a>
    </div>
    <ul id="announcementsList">
      <?php if (!$announcements) : ?>
      <li><div class="a-title">No announcements</div><div class="a-meta">Add one in Announcements.</div></li>
      <?php else : ?>
      <?php foreach ($announcements as $a) : ?>
      <li>
        <div class="a-title"><?= h((string)$a['title']) ?></div>
        <div class="a-meta"><?= h((string)$a['created_at']) ?> • <?= h((string)$a['body']) ?></div>
      </li>
      <?php endforeach; ?>
      <?php endif; ?>
    </ul>
  </section>
</section>

<?php include __DIR__ . '/includes/layout_bottom.php'; ?>
