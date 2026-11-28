<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
Security::startSession();
$admin = Auth::requireAdminPage();
$pdo = Database::connection();
$projects = $pdo->query('SELECT id, name FROM projects ORDER BY name')->fetchAll();
$amenities = $pdo->query(
    'SELECT a.*, p.name AS project_name FROM amenities a JOIN projects p ON p.id = a.project_id
     ORDER BY p.name, a.display_order, a.id'
)->fetchAll();
?>
<?php adminPageStart($admin, 'Amenities', 'amenities', [['label' => 'Website Content'], ['label' => 'Amenities']]); ?>
<section class="admin-section">
  <h2>Add an amenity</h2>
  <?php if ($projects): ?>
  <form class="admin-form admin-grid" data-admin-form action="/api/admin/amenities.php" method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>"><input type="hidden" name="action" value="save">
    <label>Project<select name="project_id" required><?php foreach ($projects as $project): ?><option value="<?= (int) $project['id'] ?>"><?= Security::escape($project['name']) ?></option><?php endforeach; ?></select></label>
    <label>Amenity name<input name="name" required maxlength="150"></label>
    <label>Display order<input name="display_order" type="number" min="0" max="65535" value="0" required></label>
    <label>Image (JPEG or PNG, up to 5 MB)<input name="image" type="file" accept="image/jpeg,image/png" required></label>
    <label class="full">Description<input name="description" maxlength="500"></label>
    <label class="admin-check"><input name="published" type="checkbox" value="1" checked> Published</label>
    <button class="button button-dark full" type="submit">Add amenity</button>
  </form>
  <?php else: ?><p class="empty-state">Create a project before adding amenities.</p><?php endif; ?>
</section>
<section class="admin-section">
  <h2>Manage amenities</h2>
  <div class="admin-record-list">
    <?php foreach ($amenities as $item): ?><details class="admin-record">
      <summary><?= Security::escape($item['name']) ?> — <?= Security::escape($item['project_name']) ?><span><?= $item['published'] ? 'Published' : 'Hidden' ?></span></summary>
      <form class="admin-form admin-grid" data-admin-form action="/api/admin/amenities.php" method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
        <label>Project<select name="project_id" required><?php foreach ($projects as $project): ?><option value="<?= (int) $project['id'] ?>" <?= (int) $item['project_id'] === (int) $project['id'] ? 'selected' : '' ?>><?= Security::escape($project['name']) ?></option><?php endforeach; ?></select></label>
        <label>Amenity name<input name="name" value="<?= Security::escape($item['name']) ?>" required maxlength="150"></label>
        <label>Display order<input name="display_order" type="number" min="0" max="65535" value="<?= (int) $item['display_order'] ?>" required></label>
        <label>Replace image (optional)<input name="image" type="file" accept="image/jpeg,image/png"></label>
        <label class="full">Description<input name="description" value="<?= Security::escape((string) $item['description']) ?>" maxlength="500"></label>
        <label class="admin-check"><input name="published" type="checkbox" value="1" <?= $item['published'] ? 'checked' : '' ?>> Published</label>
        <button class="button button-dark full" type="submit">Save amenity</button>
      </form>
      <form class="admin-delete-form" data-admin-form data-confirm="Delete this amenity?" action="/api/admin/amenities.php" method="post"><input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $item['id'] ?>"><button class="button button-danger" type="submit">Delete amenity</button></form>
    </details><?php endforeach; ?>
    <?php if (!$amenities): ?><p class="empty-state">No amenities have been added.</p><?php endif; ?>
  </div>
</section>
<?php adminPageEnd(); ?>
