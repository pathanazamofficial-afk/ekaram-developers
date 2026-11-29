<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
Security::startSession();
$admin = Auth::requireAdminPage();
$pdo = Database::connection();
$plotId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($plotId === false) {
    http_response_code(400);
    exit('A plot ID is required.');
}
$statement = $pdo->prepare(
    'SELECT pl.*, p.name AS project_name, p.price_per_sqyd, p.status AS project_status
     FROM plots pl JOIN projects p ON p.id = pl.project_id WHERE pl.id = :id'
);
$statement->execute(['id' => $plotId]);
$plot = $statement->fetch();
if ($plot === false) {
    http_response_code(404);
    exit('Plot not found.');
}
$projects = $pdo->query('SELECT id, name FROM projects ORDER BY name')->fetchAll();
$statement = $pdo->prepare(
    'SELECT h.old_status, h.new_status, h.note, h.created_at, u.full_name AS actor_name
     FROM plot_status_history h LEFT JOIN users u ON u.id = h.changed_by
     WHERE h.plot_id = :plot_id ORDER BY h.id DESC LIMIT 50'
);
$statement->execute(['plot_id' => (int) $plotId]);
$history = $statement->fetchAll();
$backUrl = (string) ($_GET['return'] ?? '/admin/plots.php');
$backScheme = parse_url($backUrl, PHP_URL_SCHEME);
$backHost = parse_url($backUrl, PHP_URL_HOST);
if (!in_array(parse_url($backUrl, PHP_URL_PATH), ['/admin/plots.php', '/admin/plot-availability.php'], true)
    || $backScheme !== null || $backHost !== null
) {
    $backUrl = '/admin/plots.php';
}
?>
<?php adminPageStart($admin, 'Plot Details', 'plot-profile', [['label' => 'Layout Management', 'href' => '/admin/plots.php'], ['label' => 'Plot ' . $plot['plot_number']]], $backUrl); ?>
<section class="admin-section">
  <h2><?= Security::escape($plot['project_name']) ?> · Plot <?= Security::escape($plot['plot_number']) ?></h2>
  <?php if ($plot['status'] === 'available' && $plot['project_status'] === 'published'): ?><p><a class="button button-dark" href="/admin/booking-create.php?project_id=<?= (int) $plot['project_id'] ?>&amp;plot_id=<?= (int) $plot['id'] ?>">Book this plot</a></p><?php endif; ?>
  <form class="admin-form admin-grid" data-admin-form data-current-status="<?= Security::escape($plot['status']) ?>" action="/api/admin/plots.php" method="post">
    <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>">
    <input type="hidden" name="action" value="update">
    <input type="hidden" name="id" value="<?= (int) $plotId ?>">
    <label>Project<select name="project_id" required><?php foreach ($projects as $project): ?><option value="<?= (int) $project['id'] ?>" <?= (int) $plot['project_id'] === (int) $project['id'] ? 'selected' : '' ?>><?= Security::escape($project['name']) ?></option><?php endforeach; ?></select></label>
    <label>Plot number<input name="plot_number" value="<?= Security::escape($plot['plot_number']) ?>" required maxlength="50"></label>
    <label>Dimensions<input name="dimensions" value="<?= Security::escape($plot['dimensions']) ?>" required maxlength="100"></label>
    <label>Area (sq. yd.)<input name="area_sqyd" type="number" min="0" step="0.01" value="<?= Security::escape((string) $plot['area_sqyd']) ?>"></label>
    <label>Facing<select name="facing_direction"><option value="">Not specified</option><?php foreach (PlotFacing::DIRECTIONS as $direction): ?><option value="<?= Security::escape($direction) ?>" <?= $plot['facing_direction'] === $direction ? 'selected' : '' ?>><?= Security::escape($direction) ?></option><?php endforeach; ?></select></label>
    <label>Length (ft)<input name="length_ft" type="number" min="0" step="0.01" value="<?= Security::escape((string) $plot['length_ft']) ?>"></label>
    <label>Width (ft)<input name="width_ft" type="number" min="0" step="0.01" value="<?= Security::escape((string) $plot['width_ft']) ?>"></label>
    <label>Status<select name="status"><?php foreach (PlotStatus::ADMIN_EDITABLE as $status): ?><option value="<?= Security::escape($status) ?>" <?= $plot['status'] === $status ? 'selected' : '' ?>><?= Security::escape(PlotStatus::LABELS[$status]) ?></option><?php endforeach; ?></select></label>
    <label><input type="checkbox" name="cancel_incompatible_bookings" value="1"> Cancel incompatible active bookings if required. Existing payments, agreements and commissions will remain and must be reviewed separately.</label>
    <p class="full">Current price: <?= $plot['total_price'] === null ? 'Not available' : '₹' . Security::escape(Money::format((string) $plot['total_price'])) ?> · Project rate: <?= $plot['price_per_sqyd'] === null ? 'Not set' : '₹' . Security::escape(Money::format((string) $plot['price_per_sqyd'])) . ' per sq. yd.' ?></p>
    <button class="button button-dark full" type="submit">Save plot details</button>
  </form>
</section>
<section class="admin-section">
  <h2>Status history</h2>
  <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Previous</th><th>New status</th><th>Changed by</th><th>Note</th><th>Date (UTC)</th></tr></thead><tbody>
  <?php foreach ($history as $entry): ?>
    <tr><td><?= Security::escape((string) ($entry['old_status'] ?? 'Created')) ?></td><td><?= Security::escape($entry['new_status']) ?></td><td><?= Security::escape((string) ($entry['actor_name'] ?? 'System')) ?></td><td><?= Security::escape((string) ($entry['note'] ?? '')) ?></td><td><?= Security::escape($entry['created_at']) ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$history): ?><tr><td colspan="5">No status changes recorded.</td></tr><?php endif; ?>
  </tbody></table></div>
</section>
<?php adminPageEnd(); ?>
