<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
Security::startSession();
Auth::requireAdminPage();
header('Cache-Control: no-store, private');
header('Pragma: no-cache');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit('Method not allowed');
}

try {
    $filters = MarketingAssociateAccountService::normalizeFilters($_GET);
    $associates = MarketingAssociateAccountService::fetch(Database::connection(), $filters);
    $path = MarketingAssociateXlsxExport::build($associates);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="ek-aram-marketing-associates.xlsx"');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    if (!unlink($path)) {
        error_log('Unable to remove a completed Marketing Associate export temporary file.');
    }
} catch (Throwable $exception) {
    if (isset($path) && is_file($path) && !unlink($path)) {
        error_log('Unable to remove a failed Marketing Associate export temporary file.');
    }
    error_log('Marketing Associate Excel export failed: ' . $exception->getMessage());
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=UTF-8');
    }
    exit('The Excel export could not be generated. Please try again later.');
}
