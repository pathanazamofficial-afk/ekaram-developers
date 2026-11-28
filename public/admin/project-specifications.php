<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
Security::startSession();
$admin = Auth::requireAdminPage();
$pdo = Database::connection();
$projects = $pdo->query('SELECT id, name FROM projects ORDER BY name')->fetchAll();
$specifications = $pdo->query(
    'SELECT s.*, p.name AS project_name FROM project_specifications s
     JOIN projects p ON p.id = s.project_id ORDER BY p.name, s.display_order, s.id'
)->fetchAll();
?>
<?php adminPageStart($admin, 'Project Specifications', 'specifications', [['label' => 'Website Content'], ['label' => 'Specifications']]); ?>
<section class="admin-section">
  <h2>Add a specification</h2>
  <?php if ($projects): ?>
  <form class="admin-form admin-grid" data-admin-form action="/api/admin/specifications.php" method="post">
    <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>"><input type="hidden" name="action" value="save">
    <label>Project<select name="project_id" required><?php foreach ($projects as $project): ?><option value="<?= (int) $project['id'] ?>"><?= Security::escape($project['name']) ?></option><?php endforeach; ?></select></label>
    <label>Label<input name="label" required maxlength="120"></label>
    <label class="full">Value<input name="spec_value" required maxlength="500"></label>
    <label>Display order<input name="display_order" type="number" min="0" max="65535" value="0" required></label>
    <label class="admin-check"><input name="published" type="checkbox" value="1" checked> Published</label>
    <button class="button button-dark full" type="submit">Add specification</button>
  </form>
  <?php else: ?><p class="empty-state">Create a project before adding specifications.</p><?php endif; ?>
</section>
<section class="admin-section">
  <h2>Manage specifications</h2>
  <div class="admin-record-list">
    <?php foreach ($specifications as $item): ?><details class="admin-record">
      <summary><?= Security::escape($item['label']) ?> — <?= Security::escape($item['project_name']) ?><span><?= $item['published'] ? 'Published' : 'Hidden' ?></span></summary>
      <form class="admin-form admin-grid" data-admin-form action="/api/admin/specifications.php" method="post">
        <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
        <label>Project<select name="project_id" required><?php foreach ($projects as $project): ?><option value="<?= (int) $project['id'] ?>" <?= (int) $item['project_id'] === (int) $project['id'] ? 'selected' : '' ?>><?= Security::escape($project['name']) ?></option><?php endforeach; ?></select></label>
        <label>Label<input name="label" value="<?= Security::escape($item['label']) ?>" required maxlength="120"></label>
        <label class="full">Value<input name="spec_value" value="<?= Security::escape($item['spec_value']) ?>" required maxlength="500"></label>
        <label>Display order<input name="display_order" type="number" min="0" max="65535" value="<?= (int) $item['display_order'] ?>" required></label>
        <label class="admin-check"><input name="published" type="checkbox" value="1" <?= $item['published'] ? 'checked' : '' ?>> Published</label>
        <button class="button button-dark full" type="submit">Save specification</button>
      </form>
      <form class="admin-delete-form" data-admin-form data-confirm="Delete this specification?" action="/api/admin/specifications.php" method="post"><input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $item['id'] ?>"><button class="button button-danger" type="submit">Delete specification</button></form>
    </details><?php endforeach; ?>
    <?php if (!$specifications): ?><p class="empty-state">No project specifications have been added.</p><?php endif; ?>
  </div>
</section>
<?php adminPageEnd(); ?>
