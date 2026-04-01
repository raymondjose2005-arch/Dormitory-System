<?php
declare(strict_types=1);

require __DIR__ . '/includes/init.php';

require_db_ready();
require_login();

$pageTitle = 'Rooms';
$activePage = 'rooms';

$pdo = db();

$rooms = $pdo->query(
    "SELECT rm.id, rm.room_code, rm.building, rm.floor, rm.capacity, rm.monthly_rate, rm.status,
            COUNT(r.id) AS occupants
     FROM rooms rm
     LEFT JOIN residents r ON r.room_id = rm.id AND r.status='active'
     GROUP BY rm.id, rm.room_code, rm.building, rm.floor, rm.capacity, rm.monthly_rate, rm.status
     ORDER BY rm.room_code"
)->fetchAll();

include __DIR__ . '/includes/layout_top.php';
?>

<div class="page-head">
  <div>
    <h1>Rooms</h1>
    <div class="muted" style="font-size: 13px; margin-top: 4px">
      Manage rooms, capacity, and occupancy.
    </div>
  </div>
  <div class="toolbar">
    <a class="btn primary" href="room_form.php">Add room</a>
  </div>
</div>

<div class="card">
  <div class="card-head">
    <h2>List</h2>
  </div>

  <div class="table-wrap" role="region" aria-label="Rooms table">
    <table>
      <thead>
        <tr>
          <th>Room</th>
          <th>Building</th>
          <th>Floor</th>
          <th>Capacity</th>
          <th>Occupants</th>
          <th>Available</th>
          <th>Rate</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$rooms) : ?>
        <tr><td colspan="9">No rooms found.</td></tr>
        <?php else : ?>
        <?php foreach ($rooms as $rm) : ?>
        <?php
          $cap = (int)$rm['capacity'];
          $occ = (int)$rm['occupants'];
          $avail = max(0, $cap - $occ);
        ?>
        <tr>
          <td><?= h((string)$rm['room_code']) ?></td>
          <td><?= h((string)($rm['building'] ?? '')) ?></td>
          <td><?= h((string)($rm['floor'] ?? '')) ?></td>
          <td><?= h((string)$cap) ?></td>
          <td><?= h((string)$occ) ?></td>
          <td><?= h((string)$avail) ?></td>
          <td><?= h((string)($config['app']['currency_code'] ?? 'PHP')) ?> <?= h(number_format((float)$rm['monthly_rate'], 2)) ?></td>
          <td>
            <span class="tag <?= h((string)$rm['status'] === 'active' ? 'ok' : 'warn') ?>">
              <?= h((string)$rm['status']) ?>
            </span>
          </td>
          <td>
            <a class="btn" href="room_form.php?id=<?= (int)$rm['id'] ?>">Edit</a>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/includes/layout_bottom.php'; ?>

