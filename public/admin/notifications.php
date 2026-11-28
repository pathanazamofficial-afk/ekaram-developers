<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
Security::startSession();
$admin = Auth::requireAdminPage();
$statement = Database::connection()->prepare(
    'SELECT id, title, message, read_at, created_at FROM notifications
     WHERE user_id = :user_id ORDER BY id DESC LIMIT 100'
);
$statement->execute(['user_id' => (int) $admin['id']]);
$notifications = $statement->fetchAll();
?>
<?php adminPageStart($admin, 'Notifications', 'notifications', [['label' => 'System'], ['label' => 'Notifications']]); ?>
<section class="admin-section">
  <div class="admin-record-list">
    <?php foreach ($notifications as $notification): ?><article class="admin-record notification-row">
      <strong><?= Security::escape($notification['title']) ?></strong>
      <p><?= Security::escape($notification['message']) ?></p>
      <small><?= Security::escape($notification['created_at']) ?> UTC · <?= $notification['read_at'] === null ? 'Unread' : 'Read' ?></small>
      <?php if ($notification['read_at'] === null): ?><form data-admin-form action="/api/notifications.php" method="post"><input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>"><input type="hidden" name="id" value="<?= (int) $notification['id'] ?>"><button type="submit">Mark as read</button></form><?php endif; ?>
    </article><?php endforeach; ?>
    <?php if (!$notifications): ?><p class="empty-state">No notifications.</p><?php endif; ?>
  </div>
</section>
<?php adminPageEnd(); ?>
