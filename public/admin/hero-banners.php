<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
Security::startSession();
$admin = Auth::requireAdminPage();
$banners = Database::connection()->query('SELECT * FROM hero_banners ORDER BY display_order, id')->fetchAll();
?>
<?php adminPageStart($admin, 'Hero Banner Management', 'hero-banners', [['label' => 'Website Content'], ['label' => 'Hero Banner Management']]); ?>
<section class="admin-section">
  <h2>Add a hero image</h2>
  <p>Use a landscape image, ideally 16:9. JPEG, PNG or WebP up to 5 MB; large images are resized proportionally.</p>
  <form class="admin-form admin-grid" data-admin-form action="/api/admin/hero-banners.php" method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>"><input type="hidden" name="action" value="save">
    <label>Image description<input name="alt_text" required maxlength="200"></label>
    <label>Display order<input name="display_order" type="number" min="0" max="65535" value="0" required></label>
    <label>Image<input name="image" type="file" accept="image/jpeg,image/png,image/webp" required></label>
    <label class="admin-check"><input name="active" type="checkbox" value="1" checked> Active</label>
    <button class="button button-dark full" type="submit">Upload hero image</button>
  </form>
</section>
<section class="admin-section">
  <h2>Manage hero images</h2>
  <div class="admin-record-list">
    <?php foreach ($banners as $banner): ?><details class="admin-record">
      <summary><?= Security::escape($banner['alt_text']) ?><span><?= $banner['active'] ? 'Active' : 'Inactive' ?> · Order <?= (int) $banner['display_order'] ?></span></summary>
      <img class="admin-hero-preview" src="/media.php?file=<?= rawurlencode($banner['image_path']) ?>" alt="<?= Security::escape($banner['alt_text']) ?>" loading="lazy">
      <form class="admin-form admin-grid" data-admin-form data-current-active="<?= (int) $banner['active'] ?>" action="/api/admin/hero-banners.php" method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) $banner['id'] ?>">
        <label>Image description<input name="alt_text" value="<?= Security::escape($banner['alt_text']) ?>" required maxlength="200"></label>
        <label>Display order<input name="display_order" type="number" min="0" max="65535" value="<?= (int) $banner['display_order'] ?>" required></label>
        <label>Replace image (optional)<input name="image" type="file" accept="image/jpeg,image/png,image/webp"></label>
        <label class="admin-check"><input name="active" type="checkbox" value="1" <?= $banner['active'] ? 'checked' : '' ?>> Active</label>
        <button class="button button-dark full" type="submit">Save hero image</button>
      </form>
      <form class="admin-delete-form" data-admin-form data-confirm="Delete this hero image? This cannot be undone." action="/api/admin/hero-banners.php" method="post">
        <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $banner['id'] ?>">
        <button class="button button-danger" type="submit">Delete image</button>
      </form>
    </details><?php endforeach; ?>
    <?php if (!$banners): ?><p class="empty-state">No hero images have been added. The existing homepage image will be used.</p><?php endif; ?>
  </div>
</section>
<?php adminPageEnd(); ?>
