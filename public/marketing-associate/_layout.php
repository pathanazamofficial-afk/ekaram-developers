<?php
declare(strict_types=1);

function associatePageStart(array $associate, array $profile, string $title, string $active, array $breadcrumbs = []): void
{
    $navigation = [
        ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => '/marketing-associate/index.php'],
        ['key' => 'profile', 'label' => 'My Profile', 'href' => '/marketing-associate/profile.php'],
        ['key' => 'team', 'label' => 'My Team', 'href' => '/marketing-associate/team.php'],
        ['key' => 'customers', 'label' => 'My Customers', 'href' => '/marketing-associate/customers.php'],
        ['key' => 'plots', 'label' => 'Plot Availability', 'href' => '/marketing-associate/plots.php'],
        ['key' => 'booking-request', 'label' => 'Booking Requests', 'href' => '/marketing-associate/booking-request.php'],
        ['key' => 'site-visit-request', 'label' => 'Request a Site Visit', 'href' => '/marketing-associate/site-visit-request.php'],
        ['key' => 'site-visits', 'label' => 'My Site Visits', 'href' => '/marketing-associate/site-visits.php'],
        ['key' => 'wallet', 'label' => 'My Wallet', 'href' => '/marketing-associate/wallet.php'],
        ['key' => 'performance', 'label' => 'My Performance', 'href' => '/marketing-associate/performance.php'],
    ];
    $photoUrl = '/api/marketing-associate/photo.php?associate_id=' . (int) $associate['id'];
    ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title><?= Security::escape($title) ?> | Marketing Associate | EKARAM Developers</title>
  <link rel="stylesheet" href="/assets/css/style.css">
  <link rel="stylesheet" href="/assets/css/admin.css">
</head>
<body class="admin-page associate-dashboard">
  <header class="admin-header">
    <a class="brand admin-brand" href="/marketing-associate/index.php"><img class="brand-logo" src="/assets/images/ekaram-logo.png" alt="" width="320" height="268"><span><strong>EKARAM</strong><small>DEVELOPERS</small></span></a>
    <div class="admin-user">
      <?php if ($profile['profile_photo_path'] !== null): ?><img class="associate-avatar" src="<?= Security::escape($photoUrl) ?>" alt="Your profile photo" style="object-position: <?= (int) $profile['photo_position_x'] ?>% <?= (int) $profile['photo_position_y'] ?>%"><?php else: ?><span class="associate-avatar associate-avatar-placeholder" aria-hidden="true"><?= Security::escape(strtoupper(substr($associate['full_name'], 0, 1))) ?></span><?php endif; ?>
      <span><?= Security::escape($associate['full_name']) ?> · Associate #<?= sprintf('%03d', (int) $profile['associate_id']) ?></span>
      <a href="/marketing-associate/change-password.php">Account settings</a>
      <form action="/marketing-associate/logout.php" method="post"><input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>"><button type="submit">Sign out</button></form>
    </div>
  </header>
  <main class="admin-content associate-workspace">
    <aside class="associate-sidebar" aria-label="Associate dashboard navigation">
      <?php foreach ($navigation as $item): ?><a class="<?= $active === $item['key'] ? 'is-active' : '' ?>" href="<?= Security::escape($item['href']) ?>" <?= $active === $item['key'] ? 'aria-current="page"' : '' ?>><?= Security::escape($item['label']) ?></a><?php endforeach; ?>
    </aside>
    <div class="associate-main">
      <nav class="admin-breadcrumbs" aria-label="Breadcrumb"><a href="/marketing-associate/index.php">Dashboard</a><?php foreach ($breadcrumbs as $crumb): ?><span aria-hidden="true">/</span><?php if (isset($crumb['href'])): ?><a href="<?= Security::escape($crumb['href']) ?>"><?= Security::escape($crumb['label']) ?></a><?php else: ?><span aria-current="page"><?= Security::escape($crumb['label']) ?></span><?php endif; ?><?php endforeach; ?></nav>
      <div class="admin-title"><div><p class="section-kicker">Marketing Associate Portal</p><h1><?= Security::escape($title) ?></h1></div></div>
      <p class="admin-message" role="status" aria-live="polite"></p>
<?php
}

function associatePageEnd(array $scripts = ['/assets/js/associate-form.js']): void
{
    ?>
    </div>
  </main>
  <?php foreach ($scripts as $script): ?><script src="<?= Security::escape($script) ?>" defer></script><?php endforeach; ?>
</body>
</html>
<?php
}

function associateProfile(PDO $pdo, int $userId): array
{
    $statement = $pdo->prepare(
        'SELECT ma.id AS associate_id, ma.employee_id, ma.login_id, ma.aadhaar_last4, ma.pan_last4,
                ma.account_number_last4, ma.designation_code, ma.approval_status, ma.created_at,
                u.phone, profile.profile_photo_path, profile.photo_position_x, profile.photo_position_y,
                manager.full_name AS manager_name, manager_ma.designation_code AS manager_designation
         FROM marketing_associates ma JOIN users u ON u.id = ma.user_id
         LEFT JOIN marketing_associate_profiles profile ON profile.user_id = ma.user_id
         LEFT JOIN users manager ON manager.id = profile.reporting_manager_id
         LEFT JOIN marketing_associates manager_ma ON manager_ma.user_id = manager.id
         WHERE ma.user_id = :user_id'
    );
    $statement->execute(['user_id' => $userId]);
    $profile = $statement->fetch();
    if ($profile === false) {
        http_response_code(404);
        exit('Marketing Associate profile not found.');
    }
    return $profile;
}

Security::startSession();
$associate = Auth::requireMarketingAssociatePage();
$associatePdo = Database::connection();
$associateUserId = (int) $associate['id'];
$associateProfile = associateProfile($associatePdo, $associateUserId);
