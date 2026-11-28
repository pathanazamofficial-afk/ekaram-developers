<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
Security::startSession();
Auth::requireAdminPage();
header('Location: /admin/interactive-map.php', true, 302);
exit;
