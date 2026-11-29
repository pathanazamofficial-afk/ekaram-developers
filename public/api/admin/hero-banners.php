<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../app/bootstrap.php';
Security::startSession();
$admin = Auth::requireAdminApi();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    Response::json(['success' => false, 'message' => 'Method not allowed'], 405);
}
if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    Response::json(['success' => false, 'message' => 'Invalid request token'], 403);
}

$action = (string) ($_POST['action'] ?? '');
$rawId = trim((string) ($_POST['id'] ?? ''));
$id = $rawId === '' ? null : filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($id === false || !in_array($action, ['save', 'delete'], true) || ($action === 'delete' && $id === null)) {
    Response::json(['success' => false, 'message' => 'Invalid banner action'], 422);
}

$pdo = Database::connection();
if ($action === 'delete') {
    try {
        $pdo->beginTransaction();
        $statement = $pdo->prepare('SELECT * FROM hero_banners WHERE id = :id FOR UPDATE');
        $statement->execute(['id' => $id]);
        $before = $statement->fetch();
        if ($before === false) {
            $pdo->rollBack();
            Response::json(['success' => false, 'message' => 'Hero image not found'], 404);
        }
        $pdo->prepare('DELETE FROM hero_banners WHERE id = :id')->execute(['id' => $id]);
        $pdo->prepare(
            "INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id, before_data)
             VALUES (:actor, 'hero_banner_deleted', 'hero_banner', :id, :before_data)"
        )->execute([
            'actor' => (int) $admin['id'],
            'id' => $id,
            'before_data' => json_encode($before, JSON_THROW_ON_ERROR),
        ]);
        $pdo->commit();
        if (!UploadService::deleteStoredFile((string) $before['image_path'])) {
            error_log('Hero image cleanup failed for record ' . $id);
        }
        Response::json(['success' => true, 'message' => 'Hero image deleted.']);
    } catch (PDOException | JsonException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Hero image deletion failed: ' . $exception->getMessage());
        Response::json(['success' => false, 'message' => 'The hero image could not be deleted.'], 500);
    }
}

$altText = trim((string) ($_POST['alt_text'] ?? ''));
$displayOrder = filter_var($_POST['display_order'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 65535]]);
$active = isset($_POST['active']) && $_POST['active'] === '1' ? 1 : 0;
if ($altText === '' || !mb_check_encoding($altText, 'UTF-8') || mb_strlen($altText) > 200 || $displayOrder === false) {
    Response::json(['success' => false, 'message' => 'Enter valid image details and display order.'], 422);
}

$newImagePath = null;
if (isset($_FILES['image']) && (int) ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
    try {
        $newImagePath = UploadService::storeHeroBannerImage($_FILES['image']);
    } catch (InvalidArgumentException $exception) {
        Response::json(['success' => false, 'message' => $exception->getMessage()], 422);
    } catch (RuntimeException $exception) {
        error_log('Hero image upload failed: ' . $exception->getMessage());
        Response::json(['success' => false, 'message' => 'The hero image could not be uploaded.'], 500);
    }
}
if ($id === null && $newImagePath === null) {
    Response::json(['success' => false, 'message' => 'Upload a hero image.'], 422);
}

try {
    $pdo->beginTransaction();
    $before = null;
    if ($id !== null) {
        $statement = $pdo->prepare('SELECT * FROM hero_banners WHERE id = :id FOR UPDATE');
        $statement->execute(['id' => $id]);
        $before = $statement->fetch();
        if ($before === false) {
            $pdo->rollBack();
            if ($newImagePath !== null && !UploadService::deleteStoredFile($newImagePath)) {
                error_log('Failed to clean up image for missing hero record');
            }
            Response::json(['success' => false, 'message' => 'Hero image not found.'], 404);
        }
        $imagePath = $newImagePath ?? $before['image_path'];
        $pdo->prepare(
            'UPDATE hero_banners SET image_path = :image_path, alt_text = :alt_text,
             display_order = :display_order, active = :active WHERE id = :id'
        )->execute([
            'image_path' => $imagePath, 'alt_text' => $altText,
            'display_order' => $displayOrder, 'active' => $active, 'id' => $id,
        ]);
        $entityId = $id;
        $auditAction = 'hero_banner_updated';
    } else {
        $pdo->prepare(
            'INSERT INTO hero_banners (image_path, alt_text, display_order, active)
             VALUES (:image_path, :alt_text, :display_order, :active)'
        )->execute([
            'image_path' => $newImagePath, 'alt_text' => $altText,
            'display_order' => $displayOrder, 'active' => $active,
        ]);
        $entityId = (int) $pdo->lastInsertId();
        $auditAction = 'hero_banner_created';
    }
    $pdo->prepare(
        "INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id, before_data, after_data)
         VALUES (:actor, :action, 'hero_banner', :id, :before_data, :after_data)"
    )->execute([
        'actor' => (int) $admin['id'], 'action' => $auditAction, 'id' => $entityId,
        'before_data' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
        'after_data' => json_encode([
            'image_path' => $newImagePath ?? $before['image_path'],
            'alt_text' => $altText, 'display_order' => $displayOrder, 'active' => $active,
        ], JSON_THROW_ON_ERROR),
    ]);
    $pdo->commit();
    if ($newImagePath !== null && $before !== null && !UploadService::deleteStoredFile((string) $before['image_path'])) {
        error_log('Previous hero image cleanup failed for record ' . $entityId);
    }
    $message = $before === null ? 'Hero image uploaded successfully.'
        : ((int) $before['active'] !== $active
            ? ($active ? 'Hero image activated and changes saved.' : 'Hero image deactivated and changes saved.')
            : 'Hero image updated successfully.');
    Response::json(['success' => true, 'message' => $message]);
} catch (PDOException | JsonException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($newImagePath !== null && !UploadService::deleteStoredFile($newImagePath)) {
        error_log('Failed to clean up image after hero save failure');
    }
    error_log('Hero image save failed: ' . $exception->getMessage());
    Response::json(['success' => false, 'message' => 'The hero image could not be saved.'], 500);
}
