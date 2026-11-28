<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
Security::startSession();
$admin = Auth::requireAdminPage();
$pdo = Database::connection();
$projects = $pdo->query('SELECT id, name FROM projects ORDER BY name')->fetchAll();
$gallery = $pdo->query(
    'SELECT g.*, p.name AS project_name FROM project_gallery g JOIN projects p ON p.id = g.project_id
     ORDER BY p.name, g.display_order, g.id'
)->fetchAll();
?>
<?php adminPageStart($admin, 'Project Gallery', 'gallery', [['label' => 'Website Content'], ['label' => 'Photo Gallery']]); ?>
<section class="admin-section">
  <h2>Add a gallery image</h2>
  <?php if ($projects): ?>
  <form class="admin-form admin-grid" data-admin-form action="/api/admin/gallery.php" method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>"><input type="hidden" name="action" value="save">
    <label>Project<select name="project_id" required><?php foreach ($projects as $project): ?><option value="<?= (int) $project['id'] ?>"><?= Security::escape($project['name']) ?></option><?php endforeach; ?></select></label>
    <label>Alt text<input name="alt_text" required maxlength="200"></label>
    <label>Display order<input name="display_order" type="number" min="0" max="65535" value="0" required></label>
    <label>Image (JPEG or PNG, up to 5 MB)<input name="image" type="file" accept="image/jpeg,image/png" required></label>
    <label class="admin-check"><input name="published" type="checkbox" value="1" checked> Published</label>
    <button class="button button-dark full" type="submit">Add gallery image</button>
  </form>
  <?php else: ?><p class="empty-state">Create a project before adding gallery images.</p><?php endif; ?>
</section>
<section class="admin-section">
  <h2>Manage gallery images</h2>
  <div class="admin-record-list">
    <?php foreach ($gallery as $image): ?><details class="admin-record">
      <summary><?= Security::escape($image['alt_text']) ?> — <?= Security::escape($image['project_name']) ?><span><?= $image['published'] ? 'Published' : 'Hidden' ?></span></summary>
      <form class="admin-form admin-grid" data-admin-form action="/api/admin/gallery.php" method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) $image['id'] ?>">
        <label>Project<select name="project_id" required><?php foreach ($projects as $project): ?><option value="<?= (int) $project['id'] ?>" <?= (int) $image['project_id'] === (int) $project['id'] ? 'selected' : '' ?>><?= Security::escape($project['name']) ?></option><?php endforeach; ?></select></label>
        <label>Alt text<input name="alt_text" value="<?= Security::escape($image['alt_text']) ?>" required maxlength="200"></label>
        <label>Display order<input name="display_order" type="number" min="0" max="65535" value="<?= (int) $image['display_order'] ?>" required></label>
        <label>Replace image (optional)<input name="image" type="file" accept="image/jpeg,image/png"></label>
        <label class="admin-check"><input name="published" type="checkbox" value="1" <?= $image['published'] ? 'checked' : '' ?>> Published</label>
        <button class="button button-dark full" type="submit">Save gallery image</button>
      </form>
      <form class="admin-delete-form" data-admin-form data-confirm="Delete this gallery image?" action="/api/admin/gallery.php" method="post"><input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $image['id'] ?>"><button class="button button-danger" type="submit">Delete image</button></form>
    </details><?php endforeach; ?>
    <?php if (!$gallery): ?><p class="empty-state">No gallery images have been added.</p><?php endif; ?>
  </div>
</section>
<?php adminPageEnd(); ?>
