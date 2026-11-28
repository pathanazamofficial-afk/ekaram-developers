<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

$expect = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$expect(MarketingAssociateAccountService::validPassword('Sales2026Ab'), 'A compliant password was rejected.');
$expect(!MarketingAssociateAccountService::validPassword('12345678'), 'A numeric-only password was accepted.');
$expect(!MarketingAssociateAccountService::validPassword('abcdefgh'), 'A letter-only password was accepted.');
$expect(!MarketingAssociateAccountService::validPassword('short1A'), 'A short password was accepted.');

$mobileIdentity = [
    'e164' => '+919876543210',
    'national' => '9876543210',
];
foreach (['9876543210', '+919876543210', '+91 98765-43210', '09876543210', '0091 9876543210'] as $mobileInput) {
    $expect(
        MarketingAssociateAccountService::normalizeIndianMobileIdentity($mobileInput) === $mobileIdentity,
        'A supported mobile-number format was not normalized.'
    );
}
$expect(
    MarketingAssociateAccountService::normalizeIndianMobileIdentity('MA000123') === null,
    'A Login ID was incorrectly treated as a mobile number.'
);

$filters = MarketingAssociateAccountService::normalizeFilters([
    'search' => ' MA000123 ',
    'designation' => 'deputy_manager',
    'status' => 'inactive',
]);
$expect($filters === [
    'search' => 'MA000123',
    'designation' => 'deputy_manager',
    'status' => 'inactive',
], 'Associate filters were not normalized.');
$invalidFilters = MarketingAssociateAccountService::normalizeFilters([
    'designation' => 'admin',
    'status' => 'everything',
]);
$expect($invalidFilters['designation'] === '' && $invalidFilters['status'] === '', 'Invalid filters were not discarded.');

$path = MarketingAssociateXlsxExport::build([[
    'full_name' => '=HYPERLINK("https://example.invalid")',
    'employee_id' => 'MA000123',
    'login_id' => 'associate.123',
    'phone' => '+919876543210',
    'email' => 'associate@example.invalid',
    'designation_code' => 'marketing_manager',
    'manager_name' => '',
    'approval_status' => 'approved',
    'account_status' => 'active',
    'joined_at' => '2025-01-02',
    'account_created_at' => '2025-01-02 10:15:00',
    'last_login_at' => '2025-02-03 14:30:00',
    'last_password_reset_at' => null,
]]);

try {
    $zip = new ZipArchive();
    $expect($zip->open($path) === true, 'Generated XLSX is not a readable ZIP archive.');
    foreach (['[Content_Types].xml', 'xl/workbook.xml', 'xl/styles.xml', 'xl/worksheets/sheet1.xml'] as $entry) {
        $expect($zip->locateName($entry) !== false, 'XLSX package is missing ' . $entry . '.');
    }
    $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    $expect(is_string($sheet), 'XLSX worksheet could not be read.');
    $expect(strpos($sheet, 'Serial Number') !== false && strpos($sheet, 'Last Password Reset Date') !== false, 'XLSX headings are missing.');
    $expect(strpos($sheet, 'MA000123') !== false && strpos($sheet, '02 Jan 2025') === false, 'XLSX associate data was not serialized as expected.');
    $expect(strpos($sheet, '&quot;https://example.invalid&quot;') !== false && strpos($sheet, '<f>') === false, 'Spreadsheet text was not safely encoded as a literal string.');
    $expect(strpos($sheet, 'password_hash') === false && strpos($sheet, 'Sales2026Ab') === false, 'XLSX contains password material.');
} finally {
    if (is_file($path) && !unlink($path)) {
        throw new RuntimeException('Unable to remove the XLSX smoke-test file.');
    }
}

echo "Associate account security smoke test passed.\n";
