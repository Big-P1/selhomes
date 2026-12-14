<?php
/*
 * SELHOMES — read-only audit log (admin only).
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with audit log retrieval and restricted access.
 * Human contribution (as reported): Established staff accountability and administrative monitoring requirements.
 */

declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';
allow_methods('GET', 'HEAD');
$user = require_permission('activity');

$page = isset($_GET['page']) && is_string($_GET['page']) && ctype_digit($_GET['page']) ? max(1, (int) $_GET['page']) : 1;
$total = (int) db_value('SELECT COUNT(*) FROM activity_log');
$pages = max(1, (int) ceil($total / 50));
$page = min($page, $pages);
$offset = ($page - 1) * 50;
$rows = db_all(
    "SELECT a.created_at, a.action, a.entity_type, a.entity_id, a.outcome, a.request_id, s.display_name
       FROM activity_log a LEFT JOIN staff s ON s.id = a.staff_id ORDER BY a.id DESC LIMIT 50 OFFSET $offset"
);

render('admin-header', ['title' => 'Activity Log', 'active' => 'activity', 'user' => $user]);
?>
<p class="muted">Security and staff actions. No passwords, tokens or message contents are recorded.</p>
<div class="table-wrap"><table class="admin-table">
  <thead><tr><th scope="col">Time (UTC)</th><th scope="col">Staff</th><th scope="col">Action</th><th scope="col">Record</th><th scope="col">Outcome</th><th scope="col">Request</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
  <tr>
    <td><?= e($r['created_at']) ?></td>
    <td><?= e($r['display_name'] ?? 'Visitor/system') ?></td>
    <td><?= e($r['action']) ?></td>
    <td><?= e(($r['entity_type'] ?? '') . ($r['entity_id'] ? ' #' . $r['entity_id'] : '')) ?: '—' ?></td>
    <td><span class="status-badge status-<?= e($r['outcome']) ?>"><?= e($r['outcome']) ?></span></td>
    <td><code><?= e($r['request_id']) ?></code></td>
  </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php render('pagination', ['path' => 'admin/activity.php', 'params' => [], 'page' => $page, 'pages' => $pages]); ?>
<?php render('admin-footer');
