<?php
declare(strict_types=1);

function adminPageStart(array $admin, string $title, string $active, array $breadcrumbs = [], ?string $backUrl = null): void
{
    $navigation = [
        ['label' => 'Dashboard', 'href' => '/admin/index.php', 'key' => 'dashboard'],
        ['label' => 'Create Associate', 'href' => '/admin/associate-create.php', 'key' => 'associate-create'],
        ['label' => 'Associate Management', 'href' => '/admin/associate-login-management.php', 'key' => 'associate-management'],
        ['label' => 'Registration Review', 'href' => '/admin/marketing-associates.php', 'key' => 'associate-review'],
        ['label' => 'Associate Wallets', 'href' => '/admin/marketing-associate-wallet.php', 'key' => 'associate-wallets'],
        ['label' => 'All Customers', 'href' => '/admin/customers.php', 'key' => 'customers'],
        ['label' => 'Booked Customers', 'href' => '/admin/booked-customers.php', 'key' => 'booked-customers'],
        ['label' => 'Agreement Management', 'href' => '/admin/agreements.php', 'key' => 'agreements'],
        ['label' => 'Plot List', 'href' => '/admin/plots.php', 'key' => 'plots'],
        ['label' => 'Plot Availability', 'href' => '/admin/plot-availability.php', 'key' => 'plot-availability'],
        ['label' => 'Interactive Map', 'href' => '/admin/interactive-map.php', 'key' => 'interactive-map'],
        ['label' => 'Calibrate Map', 'href' => '/admin/calibrate.php', 'key' => 'calibrate'],
        ['label' => 'Bulk Plot Status', 'href' => '/admin/bulk-plot-status.php', 'key' => 'bulk-plot-status'],
        ['label' => 'Booking List', 'href' => '/admin/bookings.php', 'key' => 'bookings'],
        ['label' => 'Create Booking', 'href' => '/admin/booking-create.php', 'key' => 'booking-create'],
        ['label' => 'All Site Visit Requests', 'href' => '/admin/site-visits.php', 'key' => 'site-visits'],
        ['label' => 'New Site Visit Request', 'href' => '/admin/site-visit-create.php', 'key' => 'site-visit-create'],
        ['label' => 'Site Visit Calendar', 'href' => '/admin/site-visits-calendar.php', 'key' => 'site-visits-calendar'],
        ['label' => 'Leads', 'href' => '/admin/leads.php', 'key' => 'leads'],
        ['label' => 'Commission Rules & Workflow', 'href' => '/admin/commission-rules.php', 'key' => 'commission'],
        ['label' => 'Commission Reports', 'href' => '/admin/commission-report.php', 'key' => 'commission-report'],
        ['label' => 'Withdrawals', 'href' => '/admin/marketing-associate-withdrawals.php', 'key' => 'withdrawals'],
        ['label' => 'Reports', 'href' => '/admin/reports.php', 'key' => 'reports'],
        ['label' => 'Projects', 'href' => '/admin/projects.php', 'key' => 'projects'],
        ['label' => 'Specifications', 'href' => '/admin/project-specifications.php', 'key' => 'specifications'],
        ['label' => 'Amenities', 'href' => '/admin/amenities.php', 'key' => 'amenities'],
        ['label' => 'Photo Gallery', 'href' => '/admin/project-gallery.php', 'key' => 'gallery'],
        ['label' => 'Hero Banner Management', 'href' => '/admin/hero-banners.php', 'key' => 'hero-banners'],
        ['label' => 'Notifications', 'href' => '/admin/notifications.php', 'key' => 'notifications'],
        ['label' => 'Admin Settings', 'href' => '/admin/settings.php', 'key' => 'admin-settings'],
    ];
    $groups = [
        'Marketing Associates' => ['primary' => 'associate-management', 'keys' => ['associate-create', 'associate-management', 'associate-review', 'associate-wallets', 'associate-profile']],
        'Customers' => ['primary' => 'customers', 'keys' => ['customers', 'booked-customers', 'agreements', 'customer-profile']],
        'Layout Management' => ['primary' => 'plots', 'keys' => ['plots', 'plot-availability', 'interactive-map', 'calibrate', 'bulk-plot-status', 'plot-profile']],
        'Plot Bookings' => ['primary' => 'bookings', 'keys' => ['bookings', 'booking-create', 'booking-profile']],
        'Site Visit Requests' => ['primary' => 'site-visits', 'keys' => ['site-visits', 'site-visit-create', 'site-visits-calendar', 'site-visit-profile']],
        'Operations & Finance' => ['primary' => 'leads', 'keys' => ['leads', 'commission', 'commission-report', 'withdrawals', 'reports']],
        'Website Content' => ['primary' => 'projects', 'keys' => ['projects', 'specifications', 'amenities', 'gallery', 'hero-banners']],
        'System' => ['primary' => 'notifications', 'keys' => ['notifications', 'admin-settings']],
    ];
    ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title><?= Security::escape($title) ?> | Admin | EKARAM Developers</title>
  <link rel="stylesheet" href="/assets/css/style.css">
  <link rel="stylesheet" href="/assets/css/admin.css">
</head>
<body class="admin-page">
  <header class="admin-header">
    <a class="brand admin-brand" href="/admin/index.php"><img class="brand-logo" src="/assets/images/ekaram-logo.png" alt="" width="320" height="268"><span><strong>EKARAM</strong><small>DEVELOPERS</small></span></a>
    <div class="admin-user">
      <span><?= Security::escape($admin['full_name']) ?></span>
      <form action="/admin/logout.php" method="post"><input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>"><button type="submit">Sign out</button></form>
    </div>
  </header>
  <main class="admin-content admin-workspace">
    <aside class="admin-sidebar" aria-label="Admin navigation">
      <a class="<?= $active === 'dashboard' ? 'is-active' : '' ?>" href="/admin/index.php" <?= $active === 'dashboard' ? 'aria-current="page"' : '' ?>>Dashboard</a>
      <?php foreach ($groups as $label => $group): ?>
        <?php
        $primaryItem = null;
        foreach ($navigation as $item) {
            if ($item['key'] === $group['primary']) {
                $primaryItem = $item;
                break;
            }
        }
        $relatedItems = array_filter(
            $navigation,
            static fn(array $item): bool => in_array($item['key'], $group['keys'], true) && $item['key'] !== $group['primary']
        );
        ?>
        <?php if ($primaryItem !== null): ?><a class="admin-sidebar-parent <?= $active === $group['primary'] ? 'is-active' : '' ?>" href="<?= Security::escape($primaryItem['href']) ?>" <?= $active === $group['primary'] ? 'aria-current="page"' : '' ?>><?= Security::escape($label) ?></a><?php endif; ?>
        <?php if ($relatedItems || in_array($active, ['associate-profile', 'customer-profile', 'plot-profile', 'booking-profile', 'site-visit-profile'], true)): ?>
        <details <?= in_array($active, $group['keys'], true) ? 'open' : '' ?>>
          <summary>Related pages</summary>
          <?php foreach ($navigation as $item): ?>
            <?php if (in_array($item['key'], $group['keys'], true) && $item['key'] !== $group['primary']): ?>
              <a class="<?= $active === $item['key'] ? 'is-active' : '' ?>" href="<?= Security::escape($item['href']) ?>" <?= $active === $item['key'] ? 'aria-current="page"' : '' ?>><?= Security::escape($item['label']) ?></a>
            <?php endif; ?>
          <?php endforeach; ?>
          <?php if ($active === 'associate-profile'): ?><a class="is-active" href="/admin/marketing-associates.php" aria-current="page">Individual Associate Profile</a><?php endif; ?>
          <?php if ($active === 'customer-profile'): ?><a class="is-active" href="/admin/customers.php" aria-current="page">Individual Customer Details</a><?php endif; ?>
          <?php if ($active === 'plot-profile'): ?><a class="is-active" href="/admin/plots.php" aria-current="page">Individual Plot Details</a><?php endif; ?>
          <?php if ($active === 'booking-profile'): ?><a class="is-active" href="/admin/bookings.php" aria-current="page">Individual Booking Details</a><?php endif; ?>
          <?php if ($active === 'site-visit-profile'): ?><a class="is-active" href="/admin/site-visits.php" aria-current="page">Individual Request Details</a><?php endif; ?>
        </details>
        <?php endif; ?>
      <?php endforeach; ?>
    </aside>
    <div class="admin-main">
      <nav class="admin-breadcrumbs" aria-label="Breadcrumb">
        <a href="/admin/index.php">Dashboard</a>
        <?php foreach ($breadcrumbs as $crumb): ?>
          <span aria-hidden="true">/</span>
          <?php if (isset($crumb['href'])): ?><a href="<?= Security::escape($crumb['href']) ?>"><?= Security::escape($crumb['label']) ?></a><?php else: ?><span aria-current="page"><?= Security::escape($crumb['label']) ?></span><?php endif; ?>
        <?php endforeach; ?>
      </nav>
      <div class="admin-title">
        <div><p class="section-kicker">Administration</p><h1><?= Security::escape($title) ?></h1></div>
        <?php if ($backUrl !== null): ?><a class="button button-outline-dark" href="<?= Security::escape($backUrl) ?>">Back</a><?php endif; ?>
      </div>
      <p class="admin-message" role="status" aria-live="polite"></p>
<?php
}

function adminPageEnd(array $scripts = ['/assets/js/admin.js']): void
{
    ?>
    </div>
  </main>
  <dialog class="admin-dialog" aria-labelledby="admin-dialog-title" aria-describedby="admin-dialog-description">
    <div class="admin-dialog-icon" aria-hidden="true"></div>
    <h2 id="admin-dialog-title"></h2>
    <p id="admin-dialog-description"></p>
    <div class="admin-dialog-actions">
      <button class="button button-outline-dark" type="button" data-dialog-cancel>Cancel</button>
      <button class="button button-dark" type="button" data-dialog-ok>OK</button>
    </div>
  </dialog>
  <script src="/assets/js/admin-dialog.js" defer></script>
  <?php foreach ($scripts as $script): ?><script src="<?= Security::escape($script) ?>" defer></script><?php endforeach; ?>
</body>
</html>
<?php
}
