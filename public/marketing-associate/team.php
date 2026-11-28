<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
$userId = $associateUserId;
$visibleIds = Auth::visibleUserIds($userId);
$teamMemberIds = array_values(array_filter($visibleIds, static fn(int $id): bool => $id !== $userId));
$teamMembers = [];
if ($teamMemberIds) {
    $placeholders = implode(',', array_fill(0, count($teamMemberIds), '?'));
    $statement = $associatePdo->prepare(
        "SELECT ma.id AS associate_id, u.id AS user_id, u.full_name, ma.designation_code,
                manager.full_name AS manager_name,
                (SELECT COUNT(*) FROM leads l WHERE l.assigned_to = u.id) AS leads_count,
                (SELECT COUNT(*) FROM site_visits v WHERE v.assigned_to = u.id) AS visits_count,
                (SELECT COUNT(*) FROM bookings b WHERE b.agent_id = u.id) AS bookings_count,
                (SELECT COALESCE(SUM(c.amount), 0) FROM commissions c
                 WHERE c.user_id = u.id AND c.status IN ('approved','paid')) AS commission_total
         FROM users u JOIN marketing_associates ma ON ma.user_id = u.id
         LEFT JOIN marketing_associate_profiles profile ON profile.user_id = u.id
         LEFT JOIN users manager ON manager.id = profile.reporting_manager_id
         WHERE u.id IN ($placeholders) AND u.account_status = 'active'
           AND ma.approval_status = 'approved'
         ORDER BY FIELD(ma.designation_code, 'deputy_director', 'deputy_general_manager',
                        'assistant_general_manager', 'deputy_manager', 'marketing_manager'), u.full_name"
    );
    $statement->execute($teamMemberIds);
    $teamMembers = $statement->fetchAll();
}
$targetDesignation = MarketingAssociateHierarchy::targetDesignation($associateProfile['designation_code']);
associatePageStart($associate, $associateProfile, 'My Team', 'team', [['label' => 'My Team']]);
?>
<section class="admin-section">
  <h2>Team members</h2>
  <?php if ($targetDesignation !== null): ?><p>You may invite candidates for the next designation, <?= Security::escape(MarketingAssociateHierarchy::DESIGNATIONS[$targetDesignation]) ?>. Admin assigns the final designation and approves or rejects registrations.</p><?php else: ?><p>You may invite Marketing Associate candidates. Admin assigns a designation and approves or rejects each registration.</p><?php endif; ?>
  <form class="admin-form" data-admin-form action="/api/agent/recruitments.php" method="post"><input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>"><button class="button button-dark" type="submit">Create a Marketing Associate invitation</button></form>
  <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Associate ID</th><th>Team member</th><th>Designation</th><th>Reporting manager</th><th>Leads</th><th>Site visits</th><th>Bookings</th><th>Commission earned</th></tr></thead><tbody>
  <?php foreach ($teamMembers as $member): ?><tr><td>#<?= sprintf('%03d', (int) $member['associate_id']) ?></td><td><?= Security::escape($member['full_name']) ?></td><td><?= Security::escape(MarketingAssociateHierarchy::DESIGNATIONS[$member['designation_code']]) ?></td><td><?= Security::escape((string) ($member['manager_name'] ?? 'Not assigned')) ?></td><td><?= (int) $member['leads_count'] ?></td><td><?= (int) $member['visits_count'] ?></td><td><?= (int) $member['bookings_count'] ?></td><td>₹<?= Security::escape(Money::format((string) $member['commission_total'])) ?></td></tr><?php endforeach; ?>
  <?php if (!$teamMembers): ?><tr><td colspan="8">No approved team members are currently assigned below you.</td></tr><?php endif; ?>
  </tbody></table></div>
</section>
<?php associatePageEnd(); ?>
