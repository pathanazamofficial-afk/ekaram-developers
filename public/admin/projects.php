<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
Security::startSession();
$admin = Auth::requireAdminPage();
$projects = Database::connection()->query('SELECT * FROM projects ORDER BY id DESC')->fetchAll();
?>
<?php adminPageStart($admin, 'Projects', 'projects', [['label' => 'Website Content'], ['label' => 'Projects']]); ?>
<section class="admin-section">
  <h2>Add a project</h2>
  <form class="admin-form admin-grid" data-admin-form action="/api/admin/projects.php" method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>"><input type="hidden" name="action" value="create">
    <label>Project name<input name="name" required maxlength="150"></label>
    <label>URL slug<input name="slug" maxlength="180" placeholder="project-name"></label>
    <label>Location<input name="location" required maxlength="255"></label>
    <label>Total land area (acres)<input name="total_land_area" type="number" min="0" step="0.01" value="0" required></label>
    <label>Price per sq. yd.<input name="price_per_sqyd" type="number" min="0.01" step="0.01" value="22000"></label>
    <label>Status<select name="status"><option value="draft">Draft</option><option value="published">Published</option></select></label>
    <label class="full">Google Maps embed URL<input name="map_embed_url" type="url" maxlength="1000"></label>
    <label class="full">Project description<textarea name="description" rows="4" maxlength="10000"></textarea></label>
    <label class="full">Brochure PDF (up to 10 MB)<input name="brochure" type="file" accept="application/pdf"></label>
    <button class="button button-dark full" type="submit">Create project</button>
  </form>
</section>
<section class="admin-section">
  <h2>Manage projects</h2>
  <div class="admin-record-list">
    <?php foreach ($projects as $project): ?><details class="admin-record">
      <summary><?= Security::escape($project['name']) ?><span><?= Security::escape($project['status']) ?></span></summary>
      <form class="admin-form admin-grid" data-admin-form action="/api/admin/projects.php" method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>"><input type="hidden" name="action" value="update"><input type="hidden" name="project_id" value="<?= (int) $project['id'] ?>">
        <label>Project name<input name="name" value="<?= Security::escape($project['name']) ?>" required maxlength="150"></label>
        <label>URL slug<input name="slug" value="<?= Security::escape($project['slug']) ?>" required maxlength="180"></label>
        <label>Location<input name="location" value="<?= Security::escape($project['location']) ?>" required maxlength="255"></label>
        <label>Total land area (acres)<input name="total_land_area" type="number" min="0" step="0.01" value="<?= Security::escape((string) $project['total_land_area']) ?>" required></label>
        <label>Price per sq. yd.<input name="price_per_sqyd" type="number" min="0.01" step="0.01" value="<?= Security::escape((string) $project['price_per_sqyd']) ?>"></label>
        <p class="full empty-state">Saving a new rate recalculates plot prices. Existing booking amounts remain unchanged.</p>
        <label>Status<select name="status"><?php foreach (['draft', 'published', 'archived'] as $status): ?><option value="<?= Security::escape($status) ?>" <?= $project['status'] === $status ? 'selected' : '' ?>><?= Security::escape(ucfirst($status)) ?></option><?php endforeach; ?></select></label>
        <label class="full">Google Maps embed URL<input name="map_embed_url" type="url" maxlength="1000" value="<?= Security::escape((string) $project['map_embed_url']) ?>"></label>
        <label class="full">Project description<textarea name="description" rows="4" maxlength="10000"><?= Security::escape((string) $project['description']) ?></textarea></label>
        <label class="full">Replace brochure PDF (optional)<input name="brochure" type="file" accept="application/pdf"></label>
        <button class="button button-dark full" type="submit">Save project</button>
      </form>
    </details><?php endforeach; ?>
    <?php if (!$projects): ?><p class="empty-state">No projects yet. Add one to publish website content.</p><?php endif; ?>
  </div>
</section>
<?php adminPageEnd(); ?>
