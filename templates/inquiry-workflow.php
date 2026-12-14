<?php
/*
 * SELHOMES — shared workflow panel (status buttons, assignment, notes) for
 * seller requests and buyer inquiries. Variables: $type, $record, $page, $notes.
 * AI contribution declaration (supplied estimate; not independently verified): AI 35%, Human 65%.
 * AI-assisted sections, reasons and implications: Assisted with reusable status, assignment and notes controls.
 * Human contribution (as reported): Established enquiry management procedures and business workflow requirements.
 */
$transitions = ($type === 'seller' ? SELLER_TRANSITIONS : BUYER_TRANSITIONS)[$record['status']] ?? [];
$staffList = db_all("SELECT id, display_name FROM staff WHERE status = 'active' ORDER BY display_name");
?>
<section class="admin-panel">
  <h2>Workflow</h2>
  <p>Current status: <span class="status-badge status-<?= e($record['status']) ?>"><?= e(ucfirst($record['status'])) ?></span></p>
  <?php if ($transitions): ?>
  <div class="button-row">
    <?php foreach ($transitions as $next): ?>
    <form method="post" class="inline-form"<?= in_array($next, ['rejected', 'closed'], true) ? ' data-confirm="Mark as ' . e($next) . '?"' : '' ?>>
      <?= csrf_field() ?><input type="hidden" name="action" value="status"><input type="hidden" name="status" value="<?= e($next) ?>">
      <button class="btn btn-outline-navy btn-sm" type="submit">Mark <?= e($next) ?></button>
    </form>
    <?php endforeach; ?>
  </div>
  <?php else: ?><p class="muted">This record is closed.</p><?php endif; ?>

  <form method="post" class="admin-inline-form">
    <?= csrf_field() ?><input type="hidden" name="action" value="assign">
    <label class="form-label" for="assignee">Assigned to</label>
    <select class="form-control form-select" name="assignee" id="assignee">
      <option value="">Unassigned</option>
      <?php foreach ($staffList as $s): ?><option value="<?= (int) $s['id'] ?>"<?= (int) $record['assigned_staff_id'] === (int) $s['id'] ? ' selected' : '' ?>><?= e($s['display_name']) ?></option><?php endforeach; ?>
    </select>
    <button class="btn btn-primary btn-sm" type="submit">Save</button>
  </form>
</section>

<section class="admin-panel">
  <h2>Private notes</h2>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="note">
    <label class="form-label" for="note">Add a note (staff only)</label>
    <textarea class="form-control" name="note" id="note" rows="3" maxlength="4000" required></textarea>
    <button class="btn btn-primary btn-sm notes-submit" type="submit">Add note</button>
  </form>
  <?php if (!$notes): ?><p class="muted">No notes yet.</p><?php endif; ?>
  <ul class="notes-list">
    <?php foreach ($notes as $n): ?>
    <li><div class="note-meta"><?= e($n['display_name']) ?> · <?= e(substr($n['created_at'], 0, 16)) ?> UTC</div><div class="note-body"><?= e($n['note']) ?></div></li>
    <?php endforeach; ?>
  </ul>
</section>
