<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
Security::startSession();
$admin = Auth::requireAdminPage();
$pdo = Database::connection();
$localTimezone = new DateTimeZone($app['timezone']);
$monthInput = trim((string) ($_GET['month'] ?? ''));
if (preg_match('/^\d{4}-\d{2}$/', $monthInput) === 1) {
    $month = DateTimeImmutable::createFromFormat('!Y-m-d', $monthInput . '-01', $localTimezone);
    $errors = DateTimeImmutable::getLastErrors();
    if ($month === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
        $month = new DateTimeImmutable('first day of this month', $localTimezone);
    }
} else {
    $month = new DateTimeImmutable('first day of this month', $localTimezone);
}
$month = $month->setTime(0, 0);
$monthStart = $month->modify('first day of this month');
$gridStart = $monthStart->modify('-' . ((int) $monthStart->format('N') - 1) . ' days');
$gridEnd = $gridStart->modify('+42 days');
$statement = $pdo->prepare(
    'SELECT v.id, v.preferred_start, v.status, c.full_name, p.name AS project_name
     FROM site_visits v JOIN customers c ON c.id = v.customer_id
     JOIN projects p ON p.id = v.project_id
     WHERE v.preferred_start >= :start AND v.preferred_start < :end
     ORDER BY v.preferred_start'
);
$statement->execute([
    'start' => $gridStart->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
    'end' => $gridEnd->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
]);
$eventsByDate = [];
foreach ($statement->fetchAll() as $visit) {
    $localStart = (new DateTimeImmutable($visit['preferred_start'], new DateTimeZone('UTC')))->setTimezone($localTimezone);
    $key = $localStart->format('Y-m-d');
    $eventsByDate[$key][] = [
        'id' => (int) $visit['id'],
        'time' => $localStart->format('H:i'),
        'customer' => $visit['full_name'],
        'project' => $visit['project_name'],
        'status' => $visit['status'],
    ];
}
$previousMonth = $month->modify('-1 month')->format('Y-m');
$nextMonth = $month->modify('+1 month')->format('Y-m');
?>
<?php adminPageStart($admin, 'Site Visit Calendar', 'site-visits-calendar', [['label' => 'Site Visit Requests', 'href' => '/admin/site-visits.php'], ['label' => 'Calendar View']], '/admin/site-visits.php'); ?>
<section class="admin-section">
  <div class="admin-calendar-heading">
    <a class="button button-outline-dark" href="/admin/site-visits-calendar.php?month=<?= Security::escape($previousMonth) ?>">Previous</a>
    <h2><?= Security::escape($month->format('F Y')) ?></h2>
    <a class="button button-outline-dark" href="/admin/site-visits-calendar.php?month=<?= Security::escape($nextMonth) ?>">Next</a>
  </div>
  <div class="admin-calendar" role="grid" aria-label="Site visit calendar for <?= Security::escape($month->format('F Y')) ?>">
    <?php foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $weekday): ?><div class="admin-calendar-weekday" role="columnheader"><?= Security::escape($weekday) ?></div><?php endforeach; ?>
    <?php for ($day = 0; $day < 42; $day++): $date = $gridStart->modify('+' . $day . ' days'); $key = $date->format('Y-m-d'); ?>
      <div class="admin-calendar-day <?= $date->format('m') !== $month->format('m') ? 'is-outside-month' : '' ?>" role="gridcell">
        <strong><?= $date->format('j') ?></strong>
        <?php foreach ($eventsByDate[$key] ?? [] as $event): ?>
          <a class="admin-calendar-event status-<?= Security::escape($event['status']) ?>" href="/admin/site-visit.php?id=<?= $event['id'] ?>&amp;return=<?= rawurlencode('/admin/site-visits-calendar.php?month=' . $month->format('Y-m')) ?>" title="<?= Security::escape($event['customer'] . ' · ' . $event['project']) ?>">
            <?= Security::escape($event['time'] . ' · ' . $event['customer']) ?>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endfor; ?>
  </div>
  <p>Times are shown in <?= Security::escape($app['timezone']) ?>. Select a request to view or update its details.</p>
</section>
<?php adminPageEnd(); ?>
