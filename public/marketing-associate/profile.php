<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
$pdo = $associatePdo;
$userId = $associateUserId;
$profile = $associateProfile;
$statement = $pdo->prepare(
    'SELECT ifsc_encrypted, branch_location_encrypted FROM marketing_associates WHERE user_id = :user_id'
);
$statement->execute(['user_id' => $userId]);
$bank = $statement->fetch();
$ifsc = is_string($bank['ifsc_encrypted'] ?? null)
    ? MarketingAssociateDataProtection::decrypt('ifsc_code', $bank['ifsc_encrypted'])
    : null;
$branch = is_string($bank['branch_location_encrypted'] ?? null)
    ? MarketingAssociateDataProtection::decrypt('branch_location', $bank['branch_location_encrypted'])
    : null;
$photoUrl = '/api/marketing-associate/photo.php?associate_id=' . $userId;
associatePageStart($associate, $profile, 'My Profile', 'profile', [['label' => 'My Profile']]);
?>
<section class="admin-section">
  <h2>Personal and employment details</h2>
  <form class="admin-form admin-grid associate-profile-form" data-admin-form action="/api/marketing-associate/profile.php" method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>">
    <label>Full name<input name="full_name" value="<?= Security::escape($associate['full_name']) ?>" maxlength="150" required></label>
    <label>Update profile photo (JPG, PNG or WebP; up to 5 MB)<input name="profile_photo" type="file" accept="image/jpeg,image/png,image/webp" data-photo-input>
      <?php if ($profile['profile_photo_path'] !== null): ?><img class="associate-photo-preview" data-photo-preview data-photo-position src="<?= Security::escape($photoUrl) ?>" alt="Current profile photo" style="object-position: <?= (int) $profile['photo_position_x'] ?>% <?= (int) $profile['photo_position_y'] ?>%"><?php else: ?><img class="associate-photo-preview" data-photo-preview data-photo-position alt="Selected profile photo preview" hidden><?php endif; ?>
    </label>
    <label>Photo horizontal position: <span data-position-value="x"><?= (int) $profile['photo_position_x'] ?>%</span><input type="range" name="photo_position_x" min="0" max="100" value="<?= (int) $profile['photo_position_x'] ?>" data-position-control="x"></label>
    <label>Photo vertical position: <span data-position-value="y"><?= (int) $profile['photo_position_y'] ?>%</span><input type="range" name="photo_position_y" min="0" max="100" value="<?= (int) $profile['photo_position_y'] ?>" data-position-control="y"></label>
    <label>Contact number<input value="<?= Security::escape($profile['phone']) ?>" readonly></label>
    <label>Login ID<input value="<?= Security::escape((string) $profile['login_id']) ?>" readonly></label>
    <label>Designation<input value="<?= Security::escape(MarketingAssociateHierarchy::DESIGNATIONS[$profile['designation_code']]) ?>" readonly></label>
    <label>Associate ID<input value="#<?= sprintf('%03d', (int) $profile['associate_id']) ?>" readonly></label>
    <label>Employee ID<input value="<?= Security::escape((string) $profile['employee_id']) ?>" readonly></label>
    <label>Aadhaar number<input value="<?= $profile['aadhaar_last4'] === null ? 'Not provided' : 'XXXX XXXX ' . Security::escape($profile['aadhaar_last4']) ?>" readonly></label>
    <label>PAN<input value="<?= $profile['pan_last4'] === null ? 'Not provided' : '******' . Security::escape($profile['pan_last4']) ?>" readonly></label>
    <label>Bank account<input value="<?= $profile['account_number_last4'] === null ? 'Not provided' : '•••• ' . Security::escape($profile['account_number_last4']) ?>" readonly></label>
    <label>IFSC code<input value="<?= Security::escape($ifsc ?? 'Not provided') ?>" readonly></label>
    <label>Branch location<input value="<?= Security::escape($branch ?? 'Not provided') ?>" readonly></label>
    <label>Reporting manager<input value="<?= Security::escape((string) ($profile['manager_name'] ?? 'Not assigned')) ?><?= $profile['manager_designation'] ? ' · ' . Security::escape(MarketingAssociateHierarchy::DESIGNATIONS[$profile['manager_designation']]) : '' ?>" readonly></label>
    <label>Approval status<input value="<?= Security::escape(ucfirst($profile['approval_status'])) ?>" readonly></label>
    <p class="full">Only your name and profile photo can be changed here. Identity and bank detail corrections require administrator verification.</p>
    <button class="button button-dark full" type="submit">Save profile</button>
  </form>
</section>
<?php associatePageEnd(['/assets/js/marketing-associate-profile.js', '/assets/js/associate-form.js']); ?>
