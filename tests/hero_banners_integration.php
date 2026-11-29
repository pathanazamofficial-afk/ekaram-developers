<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

$testDir = getenv('HERO_TEST_SESSIONS') ?: '';
$url = getenv('HERO_TEST_URL') ?: '';
if (getenv('DB_DATABASE') !== 'ekaram_isolated_admin_20261129'
    || $url !== 'http://127.0.0.1:8098'
    || !is_dir($testDir)
) {
    throw new RuntimeException('Run only with the dedicated isolated test database, server and session directory.');
}
$pdo = Database::connection();
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== 'ekaram_isolated_admin_20261129'
    || (int) $pdo->query('SELECT COUNT(*) FROM hero_banners')->fetchColumn() !== 0
) {
    throw new RuntimeException('The isolated banner table must be empty before this test.');
}
$admin = $pdo->query(
    "SELECT u.id, u.session_version FROM users u JOIN roles r ON r.id = u.role_id
     WHERE r.code = 'admin' AND u.account_status = 'active' LIMIT 1"
)->fetch();
if (!$admin) {
    throw new RuntimeException('An active admin is required in the isolated database.');
}
$snapshot = static function () use ($pdo): string {
    $data = [];
    foreach (['plots', 'customers', 'bookings'] as $table) {
        $data[$table] = $pdo->query("SELECT * FROM $table ORDER BY id")->fetchAll();
    }
    return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
};
$before = $snapshot();

session_save_path($testDir);
Security::startSession();
$_SESSION['user_id'] = (int) $admin['id'];
$_SESSION['session_version'] = (int) $admin['session_version'];
$csrf = Security::csrfToken();
$sessionId = session_id();
session_write_close();
$cookie = session_name() . '=' . $sessionId;

$request = static function (string $path, ?array $fields = null, ?string $cookieValue = null) use ($url): array {
    $curl = curl_init($url . $path);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => false, CURLOPT_TIMEOUT => 15]);
    if ($fields !== null) {
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_POSTFIELDS, $fields);
    }
    if ($cookieValue !== null) {
        curl_setopt($curl, CURLOPT_COOKIE, $cookieValue);
    }
    $body = curl_exec($curl);
    if ($body === false) {
        throw new RuntimeException('Test server request failed: ' . curl_error($curl));
    }
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);
    return [$status, $body];
};
$check = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$api = '/api/admin/hero-banners.php';
$post = static function (array $fields) use ($request, $api, $cookie, $csrf): array {
    return $request($api, ['csrf_token' => $csrf] + $fields, $cookie);
};
$ids = [];
$files = [];
try {
    [$status] = $request($api, ['action' => 'save']);
    $check($status === 401, 'Unauthenticated request was not rejected.');
    [$status] = $request($api, ['action' => 'save', 'csrf_token' => 'invalid'], $cookie);
    $check($status === 403, 'Invalid CSRF token was not rejected.');
    [$status] = $post(['action' => 'save', 'alt_text' => '', 'display_order' => '0']);
    $check($status === 422, 'Invalid details were not rejected.');
    [$status, $homepage] = $request('/');
    $check($status === 200 && strpos($homepage, 'data-hero-slider') === false, 'Empty banner fallback failed.');

    $image = imagecreatetruecolor(3000, 1600);
    imagefill($image, 0, 0, imagecolorallocate($image, 90, 150, 100));
    foreach (['jpg', 'png', 'webp'] as $format) {
        $file = $testDir . DIRECTORY_SEPARATOR . 'fixture.' . $format;
        $written = $format === 'jpg' ? imagejpeg($image, $file, 86)
            : ($format === 'png' ? imagepng($image, $file) : imagewebp($image, $file, 85));
        $check($written, 'Unable to create image fixture.');
        $files[] = $file;
    }
    imagedestroy($image);
    $invalidFile = $testDir . DIRECTORY_SEPARATOR . 'invalid.txt';
    file_put_contents($invalidFile, 'not an image');
    $files[] = $invalidFile;
    [$status] = $post(['action' => 'save', 'alt_text' => 'Invalid', 'display_order' => '0', 'image' => new CURLFile($invalidFile)]);
    $check($status === 422, 'Invalid image was not rejected.');

    foreach (['jpg', 'png', 'webp'] as $index => $format) {
        [$status, $body] = $post([
            'action' => 'save', 'alt_text' => 'Hero fixture ' . $format, 'display_order' => (string) (3 - $index),
            'active' => '1', 'image' => new CURLFile($testDir . DIRECTORY_SEPARATOR . 'fixture.' . $format),
        ]);
        $result = json_decode($body, true);
        $check($status === 200 && ($result['success'] ?? false), 'Upload failed for ' . $format . '.');
        $id = (int) $pdo->query('SELECT MAX(id) FROM hero_banners')->fetchColumn();
        $ids[] = $id;
        $row = $pdo->query('SELECT image_path FROM hero_banners WHERE id = ' . $id)->fetch();
        $stored = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR
            . str_replace('/', DIRECTORY_SEPARATOR, $row['image_path']);
        $size = getimagesize($stored);
        $check($size !== false && $size[0] === 2560 && $size[1] === 1365, 'Image was not resized proportionally.');
        [$mediaStatus] = $request('/media.php?file=' . rawurlencode($row['image_path']));
        $check($mediaStatus === 200, 'Stored image could not be served.');
        if ($index === 0) {
            [, $singleHomepage] = $request('/');
            $check(strpos($singleHomepage, 'Hero fixture jpg') !== false
                && strpos($singleHomepage, 'data-hero-slider') === false
                && strpos($singleHomepage, 'data-hero-next') === false, 'Single-image behavior failed.');
        }
    }
    [$status, $homepage] = $request('/');
    $check($status === 200 && strpos($homepage, 'data-hero-slider') !== false, 'Multiple-image slider missing.');
    $check(strpos($homepage, 'Hero fixture webp') < strpos($homepage, 'Hero fixture png')
        && strpos($homepage, 'Hero fixture png') < strpos($homepage, 'Hero fixture jpg'), 'Display order is incorrect.');

    [$status, $body] = $post([
        'action' => 'save', 'id' => (string) $ids[1], 'alt_text' => 'Hero fixture png',
        'display_order' => '2',
    ]);
    $check($status === 200 && (json_decode($body, true)['success'] ?? false), 'Deactivation failed.');
    [, $homepage] = $request('/');
    $check(strpos($homepage, 'Hero fixture png') === false, 'Inactive image appeared on the homepage.');
    [$status] = $post([
        'action' => 'save', 'id' => (string) $ids[1], 'alt_text' => 'Hero fixture png',
        'display_order' => '2', 'active' => '1',
    ]);
    $check($status === 200, 'Activation failed.');
    [, $homepage] = $request('/');
    $check(strpos($homepage, 'Hero fixture png') !== false, 'Activated image did not return to the homepage.');

    $oldPath = $pdo->query('SELECT image_path FROM hero_banners WHERE id = ' . $ids[0])->fetchColumn();
    [$status, $body] = $post([
        'action' => 'save', 'id' => (string) $ids[0], 'alt_text' => 'Hero replacement',
        'display_order' => '0', 'active' => '1', 'image' => new CURLFile($testDir . DIRECTORY_SEPARATOR . 'fixture.png'),
    ]);
    $check($status === 200 && (json_decode($body, true)['success'] ?? false), 'Replacement failed.');
    [$status] = $request('/media.php?file=' . rawurlencode($oldPath));
    $check($status === 404, 'Replaced image was not removed.');
    [$status, $adminPage] = $request('/admin/hero-banners.php', null, $cookie);
    $check($status === 200 && strpos($adminPage, 'Hero replacement') !== false, 'Admin management page did not show the banner.');

    foreach ($ids as $id) {
        [$status, $body] = $post(['action' => 'delete', 'id' => (string) $id]);
        $check($status === 200 && (json_decode($body, true)['success'] ?? false), 'Deletion failed.');
    }
    $ids = [];
    [, $homepage] = $request('/');
    $check(strpos($homepage, 'data-hero-slider') === false, 'Fallback was not restored.');
    $check($snapshot() === $before, 'Existing plot, customer or booking data changed.');
    echo "Hero upload, management, fallback, ordering, security and data-preservation checks passed.\n";
} finally {
    foreach ($ids as $id) {
        [$status] = $post(['action' => 'delete', 'id' => (string) $id]);
        if ($status !== 200 && $status !== 404) {
            error_log('Test banner cleanup failed for record ' . $id);
        }
    }
    foreach ($files as $file) {
        if (is_file($file) && !unlink($file)) {
            error_log('Test image fixture cleanup failed.');
        }
    }
}
