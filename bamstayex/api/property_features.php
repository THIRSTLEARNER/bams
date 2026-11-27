<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/security.php';
require_once dirname(__DIR__) . '/includes/functions.php';

bamstay_start_session();
$user = bamstay_current_user();
if ($user === null) {
    bamstay_json(['error' => 'Sign in to access property features.'], 401);
}
if ($user['role'] === 'tenant') {
    $user = bamstay_require_portal_user(true);
} else {
    $user = bamstay_require_admin(true);
}
$pdo = bamstay_database();
$role = $user['role'];
$tenantId = $role === 'tenant' ? (int) $user['tenant_id'] : null;

function property_feature_text(mixed $value, int $minLength, int $maxLength, string $field): string
{
    if (!is_string($value)) {
        bamstay_json(['error' => "Enter a valid {$field}.", 'field' => $field], 422);
    }
    $value = trim($value);
    $length = mb_strlen($value);
    if ($length < $minLength || $length > $maxLength) {
        bamstay_json(['error' => "{$field} must be between {$minLength} and {$maxLength} characters.", 'field' => $field], 422);
    }
    return $value;
}

function property_feature_date(mixed $value, string $field): string
{
    if (!is_string($value)) {
        bamstay_json(['error' => "Choose a valid {$field}.", 'field' => $field], 422);
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if ($date === false || $date->format('Y-m-d') !== $value) {
        bamstay_json(['error' => "Choose a valid {$field}.", 'field' => $field], 422);
    }
    return $value;
}

function property_feature_read_proof(PDO $pdo, array $user): never
{
    if ($user['role'] !== 'admin') {
        bamstay_json(['error' => 'Administrator access is required.'], 403);
    }
    $id = filter_var($_GET['proof'] ?? null, FILTER_VALIDATE_INT);
    if ($id === false || $id < 1) {
        bamstay_json(['error' => 'Choose a valid cleaning proof record.'], 422);
    }
    $statement = $pdo->prepare(
        'SELECT proof_filename, proof_mime, proof_data FROM room_cleaning_proofs WHERE id = :id LIMIT 1'
    );
    $statement->execute([':id' => $id]);
    $proof = $statement->fetch(PDO::FETCH_ASSOC);
    if ($proof === false || !is_string($proof['proof_filename']) || !preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/D', $proof['proof_filename'])) {
        bamstay_json(['error' => 'The proof image is no longer available.'], 404);
    }
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!is_string($proof['proof_mime']) || !isset($extensions[$proof['proof_mime']]) || pathinfo($proof['proof_filename'], PATHINFO_EXTENSION) !== $extensions[$proof['proof_mime']]) {
        bamstay_json(['error' => 'The cleaning proof record is invalid. Contact the administrator.'], 500);
    }
    $data = $proof['proof_data'];
    if (is_resource($data)) {
        $data = stream_get_contents($data);
    }
    if (!is_string($data) || $data === '') {
        bamstay_json(['error' => 'The cleaning proof image is unavailable.'], 503);
    }
    header('Content-Type: ' . $proof['proof_mime']);
    header('Content-Disposition: inline; filename="room-cleaning-proof.' . $extensions[$proof['proof_mime']] . '"');
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; sandbox");
    header('Content-Length: ' . strlen($data));
    echo $data;
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (isset($_GET['proof'])) {
        property_feature_read_proof($pdo, $user);
    }
    $resource = $_GET['resource'] ?? '';
    if (!is_string($resource) || !in_array($resource, ['overview', 'notifications', 'cleaning', 'my-cleaning', 'maintenance', 'announcements', 'rules', 'feedback', 'maintenance-summary'], true)) {
        bamstay_json(['error' => 'Choose a valid property feature.'], 422);
    }

    try {
        if ($resource === 'overview') {
            if ($role !== 'admin') {
                bamstay_json(['error' => 'Administrator access is required.'], 403);
            }
            $stats = [
                'activeTenants' => (int) $pdo->query("SELECT COUNT(*) FROM tenants WHERE status = 'active'")->fetchColumn(),
                'maintenancePending' => (int) $pdo->query("SELECT COUNT(*) FROM maintenance_requests WHERE status IN ('pending', 'in_progress')")->fetchColumn(),
                'pendingInquiries' => (int) $pdo->query("SELECT COUNT(*) FROM registration_requests WHERE request_type = 'inquiry' AND status = 'pending'")->fetchColumn(),
            ];
            $feedback = $pdo->query('SELECT COUNT(*) AS count, COALESCE(ROUND(AVG(rating), 1), 0) AS average FROM tenant_feedback')->fetch();
            $stats['feedbackCount'] = (int) $feedback['count'];
            $stats['feedbackAverage'] = (float) $feedback['average'];
            $maintenance = $pdo->query(
                "SELECT m.id, m.title, m.status, m.assigned_staff, m.created_at, t.full_name,
                        t.id AS tenant_id, t.profile_photo_path,
                        r.name AS room_name, b.label AS bed_label
                 FROM maintenance_requests m
                 JOIN tenants t ON t.id = m.tenant_id
                 LEFT JOIN property_rooms r ON r.id = t.room_id
                 LEFT JOIN property_bedspaces b ON b.id = t.bedspace_id
                 ORDER BY m.created_at DESC LIMIT 5"
            )->fetchAll();
            $maintenance = array_map(static function (array $row): array {
                $row['profilePhotoUrl'] = bamstay_admin_profile_photo_url($row['profile_photo_path'] ?? null, (int) $row['tenant_id']);
                unset($row['profile_photo_path']);
                return $row;
            }, $maintenance);
            bamstay_json(['stats' => $stats, 'maintenance' => $maintenance]);
        }

        if ($resource === 'notifications') {
            $counts = [];
            if ($role === 'admin') {
                $counts = [
                    ['title' => 'Applications to review', 'count' => (int) $pdo->query("SELECT COUNT(*) FROM registration_requests WHERE request_type = 'registration' AND status = 'pending'")->fetchColumn(), 'page' => 'applications'],
                    ['title' => 'Inquiries to follow up', 'count' => (int) $pdo->query("SELECT COUNT(*) FROM registration_requests WHERE request_type = 'inquiry' AND status = 'pending'")->fetchColumn(), 'page' => 'inquiries'],
                    ['title' => 'Maintenance requests to review', 'count' => (int) $pdo->query("SELECT COUNT(*) FROM maintenance_requests WHERE status IN ('pending', 'in_progress')")->fetchColumn(), 'page' => 'maintenance'],
                    ['title' => 'Payment requests to verify', 'count' => (int) $pdo->query("SELECT COUNT(*) FROM payment_submissions WHERE status = 'pending'")->fetchColumn(), 'page' => 'payments'],
                ];
            } else {
                $maintenanceCount = $pdo->prepare("SELECT COUNT(*) FROM maintenance_requests WHERE tenant_id = :tenant_id AND status IN ('pending', 'in_progress')");
                $maintenanceCount->execute([':tenant_id' => $tenantId]);
                $paymentCount = $pdo->prepare("SELECT COUNT(*) FROM payment_submissions WHERE tenant_id = :tenant_id AND status = 'pending'");
                $paymentCount->execute([':tenant_id' => $tenantId]);
                $counts = [
                    ['title' => 'Open maintenance requests', 'count' => (int) $maintenanceCount->fetchColumn(), 'page' => 'maintenance'],
                    ['title' => 'Payments awaiting review', 'count' => (int) $paymentCount->fetchColumn(), 'page' => 'payments'],
                ];
            }
            $items = array_values(array_filter($counts, static fn (array $item): bool => $item['count'] > 0));
            bamstay_json(['items' => $items, 'total' => array_sum(array_column($items, 'count'))]);
        }

        if ($resource === 'my-cleaning') {
            if ($role !== 'tenant') {
                bamstay_json(['error' => 'This list is available to tenant accounts only.'], 403);
            }
            $roomQuery = $pdo->prepare('SELECT room_id FROM tenants WHERE id = :id LIMIT 1');
            $roomQuery->execute([':id' => $tenantId]);
            $roomId = $roomQuery->fetchColumn();
            if ($roomId === false || $roomId === null) {
                bamstay_json(['tasks' => []]);
            }
            $statement = $pdo->prepare(
                "SELECT t.id, t.room_id, t.title, t.notes, t.due_date, t.status, t.created_at, t.updated_at, t.completed_at,
                        r.name AS room_name, r.room_number
                 FROM room_cleaning_tasks t
                 JOIN property_rooms r ON r.id = t.room_id
                 WHERE t.room_id = :room_id
                 ORDER BY CASE t.status WHEN 'pending' THEN 1 WHEN 'in_progress' THEN 2 WHEN 'completed' THEN 3 ELSE 4 END,
                          t.due_date IS NULL, t.due_date ASC, t.id DESC
                 LIMIT 20"
            );
            $statement->execute([':room_id' => $roomId]);
            bamstay_json(['tasks' => $statement->fetchAll()]);
        }

        if ($resource === 'cleaning') {
            if ($role !== 'admin') {
                bamstay_json(['error' => 'Administrator access is required.'], 403);
            }
            $statement = $pdo->query(
                "SELECT p.id, p.room_id, p.cleaned_at, p.proof_filename, p.notes, p.created_at,
                        r.name AS room_name, r.room_number,
                        COALESCE(u.email, t.email) AS cleaned_by_name
                 FROM room_cleaning_proofs p
                 JOIN property_rooms r ON r.id = p.room_id
                 LEFT JOIN admin_users u ON u.id = p.cleaned_by
                 LEFT JOIN tenants t ON t.id = p.tenant_id
                 ORDER BY p.cleaned_at DESC, p.id DESC
                 LIMIT 300"
            );
            $records = $statement->fetchAll();
            $rooms = $pdo->query(
                "SELECT id, name, room_number FROM property_rooms ORDER BY room_number, name"
            )->fetchAll();
            $tasks = $pdo->query(
                "SELECT t.id, t.room_id, t.title, t.notes, t.due_date, t.status, t.created_at, t.updated_at, t.completed_at, t.proof_id,
                        r.name AS room_name, r.room_number, u.email AS created_by_name, cu.email AS completed_by_name
                 FROM room_cleaning_tasks t
                 JOIN property_rooms r ON r.id = t.room_id
                 LEFT JOIN admin_users u ON u.id = t.created_by
                 LEFT JOIN admin_users cu ON cu.id = t.completed_by
                 ORDER BY CASE t.status WHEN 'pending' THEN 1 WHEN 'in_progress' THEN 2 WHEN 'completed' THEN 3 ELSE 4 END, t.due_date IS NULL, t.due_date ASC, t.id DESC
                 LIMIT 300"
            )->fetchAll();
            bamstay_json(['records' => $records, 'rooms' => $rooms, 'tasks' => $tasks]);
        }

        if ($resource === 'maintenance' || $resource === 'maintenance-summary') {
            if ($resource === 'maintenance-summary') {
                if ($role !== 'admin') {
                    bamstay_json(['error' => 'Administrator access is required.'], 403);
                }
                $from = $_GET['from'] ?? null;
                $to = $_GET['to'] ?? null;
                if (!is_string($from) || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $from)) {
                    bamstay_json(['error' => 'Choose a valid start month.'], 422);
                }
                if (!is_string($to) || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $to)) {
                    bamstay_json(['error' => 'Choose a valid end month.'], 422);
                }
                if ($from > $to) {
                    bamstay_json(['error' => 'The start date must not be after the end date.'], 422);
                }
                $statement = $pdo->prepare(
                    "SELECT DATE_FORMAT(created_at, '%Y-%m') AS month,
                            COUNT(*) AS total,
                            SUM(status = 'pending') AS pending,
                            SUM(status = 'in_progress') AS in_progress,
                            SUM(status = 'resolved') AS resolved
                     FROM maintenance_requests
                     WHERE created_at >= :from_date AND created_at < DATE_ADD(:to_date, INTERVAL 1 MONTH)
                     GROUP BY DATE_FORMAT(created_at, '%Y-%m')
                     ORDER BY month"
                );
                $statement->execute([':from_date' => $from . '-01', ':to_date' => $to . '-01']);
                bamstay_json(['monthly' => $statement->fetchAll()]);
            }
            $query = "SELECT m.id, m.tenant_id, m.title, m.description, m.status, m.assigned_staff,
                             m.resolution, m.created_at, m.resolved_at, t.full_name, t.room_id,
                             t.profile_photo_path,
                             r.name AS room_name, b.label AS bed_label
                      FROM maintenance_requests m
                      JOIN tenants t ON t.id = m.tenant_id
                      LEFT JOIN property_rooms r ON r.id = t.room_id
                      LEFT JOIN property_bedspaces b ON b.id = t.bedspace_id";
            if ($role === 'tenant') {
                $query .= ' WHERE m.tenant_id = :tenant_id';
            }
            $query .= ' ORDER BY m.created_at DESC LIMIT 300';
            $statement = $pdo->prepare($query);
            $statement->execute($role === 'tenant' ? [':tenant_id' => $tenantId] : []);
            $records = array_map(static function (array $row) use ($role): array {
                $row['profilePhotoUrl'] = $role === 'admin'
                    ? bamstay_admin_profile_photo_url($row['profile_photo_path'] ?? null, (int) $row['tenant_id'])
                    : null;
                unset($row['profile_photo_path']);
                return $row;
            }, $statement->fetchAll());
            bamstay_json(['records' => $records]);
        }

        if ($resource === 'announcements') {
            $query = 'SELECT a.id, a.title, a.body, a.type, a.is_active, a.created_at';
            if ($role === 'admin') {
                $query .= ', u.email AS author';
            }
            $query .= ' FROM announcements a';
            if ($role === 'admin') {
                $query .= ' JOIN admin_users u ON u.id = a.created_by';
            }
            if ($role === 'tenant') {
                $query .= ' WHERE a.is_active = 1';
            }
            $query .= ' ORDER BY a.created_at DESC LIMIT 200';
            bamstay_json(['records' => $pdo->query($query)->fetchAll()]);
        }

        if ($resource === 'rules') {
            $query = "SELECT id, title, body, is_active, sort_order FROM house_rules";
            if ($role === 'tenant') {
                $query .= ' WHERE is_active = 1';
            }
            $query .= ' ORDER BY sort_order, id LIMIT 200';
            bamstay_json(['records' => $pdo->query($query)->fetchAll()]);
        }

        $query = "SELECT f.id, f.tenant_id, f.rating, f.comment, f.created_at, t.full_name,
                         t.profile_photo_path
                  FROM tenant_feedback f JOIN tenants t ON t.id = f.tenant_id";
        $params = [];
        if ($role === 'tenant') {
            $query .= ' WHERE f.tenant_id = :tenant_id';
            $params[':tenant_id'] = $tenantId;
        }
        $query .= ' ORDER BY f.created_at DESC LIMIT 300';
        $statement = $pdo->prepare($query);
        $statement->execute($params);
        $records = $statement->fetchAll();
        $records = array_map(static function (array $row) use ($role): array {
            $row['profilePhotoUrl'] = $role === 'admin'
                ? bamstay_admin_profile_photo_url($row['profile_photo_path'] ?? null, (int) $row['tenant_id'])
                : null;
            unset($row['profile_photo_path']);
            return $row;
        }, $records);
        $statsQuery = 'SELECT COUNT(*) AS count, COALESCE(ROUND(AVG(rating), 1), 0) AS average,
                              COALESCE(SUM(rating >= 4), 0) AS positive FROM tenant_feedback';
        $statsParams = [];
        if ($role === 'tenant') {
            $statsQuery .= ' WHERE tenant_id = :tenant_id';
            $statsParams[':tenant_id'] = $tenantId;
        }
        $statsStatement = $pdo->prepare($statsQuery);
        $statsStatement->execute($statsParams);
        $statsRow = $statsStatement->fetch();
        $stats = [
            'count' => (int) $statsRow['count'],
            'average' => (float) $statsRow['average'],
            'positive' => (int) $statsRow['positive'],
        ];
        bamstay_json(['records' => $records, 'stats' => $stats]);
    } catch (PDOException $exception) {
        error_log('BAMStay property feature read failed: ' . $exception->getMessage());
        bamstay_json(['error' => 'Property feature data is unavailable. Apply the property features migration and try again.'], 503);
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: GET, POST');
    bamstay_json(['error' => 'Method not allowed.'], 405);
}

bamstay_check_csrf();
$input = $_POST !== [] ? $_POST : json_decode((string) file_get_contents('php://input'), true);
if (!is_array($input)) {
    bamstay_json(['error' => 'Invalid request data.'], 400);
}
$action = $input['action'] ?? '';
if (!is_string($action)) {
    bamstay_json(['error' => 'Choose a valid action.'], 422);
}

try {
    if ($action === 'add-cleaning-proof') {
        if ($role !== 'admin') {
            bamstay_json(['error' => 'Administrator access is required.'], 403);
        }
        $roomId = trim((string) ($input['roomId'] ?? ''));
        $cleanedAt = property_feature_date($input['cleanedAt'] ?? null, 'cleaned date');
        $notes = trim((string) ($input['notes'] ?? ''));
        if ($roomId === '' || mb_strlen($roomId) > 20) {
            bamstay_json(['error' => 'Select a valid room.', 'field' => 'roomId'], 422);
        }
        if (mb_strlen($notes) > 1000) {
            bamstay_json(['error' => 'Notes must be 1,000 characters or fewer.', 'field' => 'notes'], 422);
        }
        $roomQuery = $pdo->prepare('SELECT id FROM property_rooms WHERE id = :id LIMIT 1');
        $roomQuery->execute([':id' => $roomId]);
        if ($roomQuery->fetchColumn() === false) {
            bamstay_json(['error' => 'That room could not be found.'], 404);
        }
        $upload = $_FILES['photo'] ?? null;
        if (!is_array($upload) || !isset($upload['error'], $upload['tmp_name'], $upload['size'])) {
            bamstay_json(['error' => 'Choose a proof photo.', 'field' => 'photo'], 422);
        }
        if ((int) $upload['error'] !== UPLOAD_ERR_OK || (int) $upload['size'] < 1 || (int) $upload['size'] > 5 * 1024 * 1024 || !is_uploaded_file((string) $upload['tmp_name'])) {
            bamstay_json(['error' => 'Choose a valid image under 5 MB.', 'field' => 'photo'], 422);
        }
        $imageInfo = @getimagesize((string) $upload['tmp_name']);
        $mime = class_exists(finfo::class)
            ? (new finfo(FILEINFO_MIME_TYPE))->file((string) $upload['tmp_name'])
            : ($imageInfo['mime'] ?? null);
        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if ($imageInfo === false || !is_string($mime) || !isset($extensions[$mime]) || ($imageInfo['mime'] ?? null) !== $mime || $imageInfo[0] < 100 || $imageInfo[1] < 100 || $imageInfo[0] > 8000 || $imageInfo[1] > 8000 || $imageInfo[0] * $imageInfo[1] > 25000000) {
            bamstay_json(['error' => 'Use a valid JPG, PNG, or WebP image up to 8,000 × 8,000 pixels.', 'field' => 'photo'], 422);
        }
        try {
            bamstay_strip_image_metadata_file((string) $upload['tmp_name'], $mime);
        } catch (RuntimeException) {
            error_log('BAMStay could not sanitize a room cleaning proof image.');
            bamstay_json(['error' => 'The proof image could not be processed safely. Choose another image.', 'field' => 'photo'], 422);
        }
        $proofData = file_get_contents((string) $upload['tmp_name']);
        if (!is_string($proofData) || $proofData === '') {
            bamstay_json(['error' => 'The proof photo could not be read for database storage.'], 500);
        }
        $maxPacket = (int) $pdo->query('SELECT @@max_allowed_packet')->fetchColumn();
        if (strlen($proofData) + 65536 > $maxPacket) {
            bamstay_json(['error' => 'The database packet limit is too small for this image. Set MariaDB max_allowed_packet to 16M and restart the database.'], 503);
        }
        $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
        $statement = $pdo->prepare(
            'INSERT INTO room_cleaning_proofs (room_id, cleaned_at, proof_filename, proof_mime, proof_data, notes, cleaned_by)
             VALUES (:room_id, :cleaned_at, :filename, :mime, :proof_data, :notes, :cleaned_by)'
        );
        $statement->bindValue(':room_id', $roomId, PDO::PARAM_STR);
        $statement->bindValue(':cleaned_at', $cleanedAt, PDO::PARAM_STR);
        $statement->bindValue(':filename', $filename, PDO::PARAM_STR);
        $statement->bindValue(':mime', $mime, PDO::PARAM_STR);
        $statement->bindValue(':proof_data', $proofData, PDO::PARAM_LOB);
        $notesValue = $notes === '' ? null : $notes;
        $statement->bindValue(':notes', $notesValue, $notesValue === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $statement->bindValue(':cleaned_by', (int) $user['id'], PDO::PARAM_INT);
        $statement->execute();
        bamstay_json(['id' => (int) $pdo->lastInsertId()]);
    }

    if ($action === 'delete-cleaning-proof') {
        if ($role !== 'admin') {
            bamstay_json(['error' => 'Administrator access is required.'], 403);
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            bamstay_json(['error' => 'Choose a valid cleaning proof record.'], 422);
        }
        $statement = $pdo->prepare('DELETE FROM room_cleaning_proofs WHERE id = :id');
        $statement->execute([':id' => $id]);
        if ($statement->rowCount() !== 1) {
            bamstay_json(['error' => 'That cleaning proof record could not be found.'], 404);
        }
        bamstay_json(['deleted' => true]);
    }

    if ($action === 'add-cleaning-task') {
        if ($role !== 'admin') {
            bamstay_json(['error' => 'Administrator access is required.'], 403);
        }
        $roomId = trim((string) ($input['roomId'] ?? ''));
        $title = property_feature_text($input['title'] ?? null, 3, 160, 'task title');
        $notes = trim((string) ($input['notes'] ?? ''));
        $dueDate = trim((string) ($input['dueDate'] ?? ''));
        if ($roomId === '' || mb_strlen($roomId) > 20) {
            bamstay_json(['error' => 'Select a valid room.', 'field' => 'roomId'], 422);
        }
        $roomCheck = $pdo->prepare('SELECT id FROM property_rooms WHERE id = :id LIMIT 1');
        $roomCheck->execute([':id' => $roomId]);
        if ($roomCheck->fetchColumn() === false) {
            bamstay_json(['error' => 'That room could not be found.'], 404);
        }
        if (mb_strlen($notes) > 1000) {
            bamstay_json(['error' => 'Notes must be 1,000 characters or fewer.', 'field' => 'notes'], 422);
        }
        $dueDateValue = null;
        if ($dueDate !== '') {
            $due = DateTimeImmutable::createFromFormat('!Y-m-d', $dueDate);
            if ($due === false || $due->format('Y-m-d') !== $dueDate) {
                bamstay_json(['error' => 'Choose a valid due date.', 'field' => 'dueDate'], 422);
            }
            $dueDateValue = $dueDate;
        }
        $notesValue = $notes === '' ? null : $notes;
        $statement = $pdo->prepare(
            'INSERT INTO room_cleaning_tasks (room_id, title, notes, due_date, status, created_by)
             VALUES (:room_id, :title, :notes, :due_date, :status, :created_by)'
        );
        $statement->execute([
            ':room_id' => $roomId,
            ':title' => $title,
            ':notes' => $notesValue,
            ':due_date' => $dueDateValue,
            ':status' => 'pending',
            ':created_by' => (int) $user['id'],
        ]);
        bamstay_json(['id' => (int) $pdo->lastInsertId()]);
    }

    if ($action === 'submit-cleaning-task') {
        if ($role !== 'tenant') {
            bamstay_json(['error' => 'Tenant access is required.'], 403);
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            bamstay_json(['error' => 'Choose a valid cleaning task.'], 422);
        }
        $note = trim((string) ($input['notes'] ?? ''));
        if (mb_strlen($note) > 500) {
            bamstay_json(['error' => 'Your note must be 500 characters or fewer.', 'field' => 'notes'], 422);
        }
        $lookup = $pdo->prepare(
            'SELECT t.id, t.room_id, t.status, t.notes
             FROM room_cleaning_tasks t
             JOIN tenants tenant ON tenant.room_id = t.room_id AND tenant.id = :tenant_id
             WHERE t.id = :id LIMIT 1'
        );
        $lookup->execute([':tenant_id' => (int) $user['id'], ':id' => $id]);
        $task = $lookup->fetch(PDO::FETCH_ASSOC);
        if ($task === false) {
            bamstay_json(['error' => 'That cleaning task is not assigned to your room.'], 404);
        }
        if (!in_array($task['status'], ['pending', 'in_progress'], true)) {
            bamstay_json(['error' => 'This task has already been completed or cancelled.'], 409);
        }
        $upload = $_FILES['photo'] ?? null;
        if (!is_array($upload) || !isset($upload['error'], $upload['tmp_name'], $upload['size'])) {
            bamstay_json(['error' => 'Choose a proof photo.', 'field' => 'photo'], 422);
        }
        if ((int) $upload['error'] !== UPLOAD_ERR_OK || (int) $upload['size'] < 1 || (int) $upload['size'] > 5 * 1024 * 1024 || !is_uploaded_file((string) $upload['tmp_name'])) {
            bamstay_json(['error' => 'Choose a valid image under 5 MB.', 'field' => 'photo'], 422);
        }
        $imageInfo = @getimagesize((string) $upload['tmp_name']);
        $mime = class_exists(finfo::class)
            ? (new finfo(FILEINFO_MIME_TYPE))->file((string) $upload['tmp_name'])
            : ($imageInfo['mime'] ?? null);
        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if ($imageInfo === false || !is_string($mime) || !isset($extensions[$mime]) || ($imageInfo['mime'] ?? null) !== $mime || $imageInfo[0] < 100 || $imageInfo[1] < 100 || $imageInfo[0] > 8000 || $imageInfo[1] > 8000 || $imageInfo[0] * $imageInfo[1] > 25000000) {
            bamstay_json(['error' => 'Use a valid JPG, PNG, or WebP image up to 8,000 × 8,000 pixels.', 'field' => 'photo'], 422);
        }
        try {
            bamstay_strip_image_metadata_file((string) $upload['tmp_name'], $mime);
        } catch (RuntimeException) {
            bamstay_json(['error' => 'The proof image could not be processed safely. Choose another image.', 'field' => 'photo'], 422);
        }
        $proofData = file_get_contents((string) $upload['tmp_name']);
        if (!is_string($proofData) || $proofData === '') {
            bamstay_json(['error' => 'The proof photo could not be read for database storage.'], 500);
        }
        $maxPacket = (int) $pdo->query('SELECT @@max_allowed_packet')->fetchColumn();
        if (strlen($proofData) + 65536 > $maxPacket) {
            bamstay_json(['error' => 'The database packet limit is too small for this image. Contact the administrator.'], 503);
        }

        $existingNotes = trim((string) ($task['notes'] ?? ''));
        $submission = $note !== '' ? 'Submitted by resident: ' . $note : 'Submitted by resident';
        $combined = $existingNotes === '' ? $submission : $existingNotes . "\n" . $submission;
        if (mb_strlen($combined) > 1000) {
            bamstay_json(['error' => 'The note is too long to save with the existing task notes.', 'field' => 'notes'], 422);
        }

        $pdo->beginTransaction();
        try {
            $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
            $proof = $pdo->prepare(
                'INSERT INTO room_cleaning_proofs (room_id, cleaned_at, proof_filename, proof_mime, proof_data, notes, cleaned_by, tenant_id)
                 VALUES (:room_id, :cleaned_at, :filename, :mime, :proof_data, :notes, NULL, :tenant_id)'
            );
            $proof->bindValue(':room_id', (string) $task['room_id'], PDO::PARAM_STR);
            $proof->bindValue(':cleaned_at', (new DateTimeImmutable('now'))->format('Y-m-d H:i:s'), PDO::PARAM_STR);
            $proof->bindValue(':filename', $filename, PDO::PARAM_STR);
            $proof->bindValue(':mime', $mime, PDO::PARAM_STR);
            $proof->bindValue(':proof_data', $proofData, PDO::PARAM_LOB);
            $proofNote = $note !== '' ? $note : null;
            $proof->bindValue(':notes', $proofNote, $proofNote === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $proof->bindValue(':tenant_id', (int) $user['id'], PDO::PARAM_INT);
            $proof->execute();
            $proofId = (int) $pdo->lastInsertId();

            $statement = $pdo->prepare(
                "UPDATE room_cleaning_tasks SET status = 'in_progress', notes = :notes, proof_id = :proof_id, updated_at = UTC_TIMESTAMP() WHERE id = :id"
            );
            $statement->bindValue(':notes', $combined, PDO::PARAM_STR);
            $statement->bindValue(':proof_id', $proofId, PDO::PARAM_INT);
            $statement->bindValue(':id', $id, PDO::PARAM_INT);
            $statement->execute();
            $pdo->commit();
        } catch (Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }
        bamstay_json(['success' => true, 'status' => 'in_progress', 'proofId' => $proofId]);
    }

    if ($action === 'update-cleaning-task') {
        if ($role !== 'admin') {
            bamstay_json(['error' => 'Administrator access is required.'], 403);
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        $status = $input['status'] ?? '';
        if ($id === false || $id < 1 || !in_array($status, ['pending', 'in_progress', 'completed', 'cancelled'], true)) {
            bamstay_json(['error' => 'Choose a valid cleaning task and status.'], 422);
        }
        $title = property_feature_text($input['title'] ?? null, 3, 160, 'task title');
        $notes = trim((string) ($input['notes'] ?? ''));
        $dueDate = trim((string) ($input['dueDate'] ?? ''));
        if (mb_strlen($notes) > 1000) {
            bamstay_json(['error' => 'Notes must be 1,000 characters or fewer.', 'field' => 'notes'], 422);
        }
        $dueDateValue = null;
        if ($dueDate !== '') {
            $due = DateTimeImmutable::createFromFormat('!Y-m-d', $dueDate);
            if ($due === false || $due->format('Y-m-d') !== $dueDate) {
                bamstay_json(['error' => 'Choose a valid due date.', 'field' => 'dueDate'], 422);
            }
            $dueDateValue = $dueDate;
        }
        $notesValue = $notes === '' ? null : $notes;
        $completedAt = null;
        $completedBy = null;
        $proofId = null;
        if ($status === 'completed') {
            $completedAt = (new DateTimeImmutable('now'))->format('Y-m-d H:i:s');
            $completedBy = (int) $user['id'];
            $proofIdRaw = $input['proofId'] ?? null;
            if ($proofIdRaw !== null && $proofIdRaw !== '') {
                $proofId = filter_var($proofIdRaw, FILTER_VALIDATE_INT);
                if ($proofId === false || $proofId < 1) {
                    bamstay_json(['error' => 'Choose a valid proof record.', 'field' => 'proofId'], 422);
                }
            }
        }
        $statement = $pdo->prepare(
            'UPDATE room_cleaning_tasks
             SET title = :title, notes = :notes, due_date = :due_date, status = :status,
                 completed_at = :completed_at, completed_by = :completed_by, proof_id = :proof_id
             WHERE id = :id'
        );
        $statement->bindValue(':title', $title);
        $statement->bindValue(':notes', $notesValue, $notesValue === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $statement->bindValue(':due_date', $dueDateValue, $dueDateValue === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $statement->bindValue(':status', $status);
        $statement->bindValue(':completed_at', $completedAt, $completedAt === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $statement->bindValue(':completed_by', $completedBy, $completedBy === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $statement->bindValue(':proof_id', $proofId, $proofId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $statement->bindValue(':id', $id, PDO::PARAM_INT);
        $statement->execute();
        if ($statement->rowCount() < 1) {
            $exists = $pdo->prepare('SELECT id FROM room_cleaning_tasks WHERE id = :id LIMIT 1');
            $exists->execute([':id' => $id]);
            if ($exists->fetchColumn() === false) {
                bamstay_json(['error' => 'That cleaning task could not be found.'], 404);
            }
        }
        bamstay_json(['updated' => true]);
    }

    if ($action === 'delete-cleaning-task') {
        if ($role !== 'admin') {
            bamstay_json(['error' => 'Administrator access is required.'], 403);
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            bamstay_json(['error' => 'Choose a valid cleaning task.'], 422);
        }
        $statement = $pdo->prepare('DELETE FROM room_cleaning_tasks WHERE id = :id');
        $statement->execute([':id' => $id]);
        if ($statement->rowCount() !== 1) {
            bamstay_json(['error' => 'That cleaning task could not be found.'], 404);
        }
        bamstay_json(['deleted' => true]);
    }

    if ($action === 'create-maintenance') {
        if ($role !== 'tenant') {
            bamstay_json(['error' => 'Only tenants can submit maintenance requests.'], 403);
        }
        $title = property_feature_text($input['title'] ?? null, 3, 120, 'title');
        $description = property_feature_text($input['description'] ?? null, 10, 2000, 'description');
        $statement = $pdo->prepare('INSERT INTO maintenance_requests (tenant_id, title, description) VALUES (:tenant_id, :title, :description)');
        $statement->execute([':tenant_id' => $tenantId, ':title' => $title, ':description' => $description]);
        bamstay_json(['id' => (int) $pdo->lastInsertId()]);
    }

    if ($action === 'update-maintenance') {
        if ($role !== 'admin') {
            bamstay_json(['error' => 'Administrator access is required.'], 403);
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        $status = $input['status'] ?? '';
        if ($id === false || $id < 1 || !in_array($status, ['pending', 'in_progress', 'resolved'], true)) {
            bamstay_json(['error' => 'Choose a valid maintenance request and status.'], 422);
        }
        $assigned = $input['assignedStaff'] ?? '';
        $resolution = $input['resolution'] ?? '';
        if (!is_string($assigned) || !is_string($resolution)) {
            bamstay_json(['error' => 'Enter valid assignment and resolution details.'], 422);
        }
        $assigned = trim($assigned);
        $resolution = trim($resolution);
        if (mb_strlen($assigned) > 120 || mb_strlen($resolution) > 1000 || ($status === 'resolved' && mb_strlen($resolution) < 5)) {
            bamstay_json(['error' => 'Add a resolution of at least 5 characters before marking the issue resolved.'], 422);
        }
        $statement = $pdo->prepare(
            'UPDATE maintenance_requests SET status = :status, assigned_staff = :assigned_staff, resolution = :resolution,
             resolved_at = CASE WHEN :resolved = 1 THEN COALESCE(resolved_at, UTC_TIMESTAMP()) ELSE NULL END WHERE id = :id'
        );
        $statement->execute([
            ':status' => $status,
            ':assigned_staff' => $assigned !== '' ? $assigned : null,
            ':resolution' => $resolution !== '' ? $resolution : null,
            ':resolved' => $status === 'resolved' ? 1 : 0,
            ':id' => $id,
        ]);
        if ($statement->rowCount() === 0) {
            $exists = $pdo->prepare('SELECT 1 FROM maintenance_requests WHERE id = :id');
            $exists->execute([':id' => $id]);
            if ($exists->fetchColumn() === false) {
                bamstay_json(['error' => 'That maintenance request no longer exists. Refresh and try again.'], 404);
            }
        }
        bamstay_json(['updated' => true]);
    }

    if ($action === 'save-announcement') {
        if ($role !== 'admin') {
            bamstay_json(['error' => 'Administrator access is required.'], 403);
        }
        $id = isset($input['id']) && $input['id'] !== '' ? filter_var($input['id'], FILTER_VALIDATE_INT) : null;
        $title = property_feature_text($input['title'] ?? null, 3, 160, 'title');
        $body = property_feature_text($input['body'] ?? null, 5, 3000, 'content');
        $type = $input['type'] ?? 'info';
        $active = filter_var($input['active'] ?? true, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if (($id !== null && ($id === false || $id < 1)) || !in_array($type, ['info', 'warning', 'success'], true) || $active === null) {
            bamstay_json(['error' => 'Choose valid announcement settings.'], 422);
        }
        if ($id === null) {
            $statement = $pdo->prepare('INSERT INTO announcements (title, body, type, is_active, created_by) VALUES (:title, :body, :type, :active, :admin_id)');
            $statement->execute([':title' => $title, ':body' => $body, ':type' => $type, ':active' => (int) $active, ':admin_id' => $user['id']]);
        } else {
            $statement = $pdo->prepare('UPDATE announcements SET title = :title, body = :body, type = :type, is_active = :active WHERE id = :id');
            $statement->execute([':title' => $title, ':body' => $body, ':type' => $type, ':active' => (int) $active, ':id' => $id]);
            if ($statement->rowCount() === 0) {
                $exists = $pdo->prepare('SELECT 1 FROM announcements WHERE id = :id');
                $exists->execute([':id' => $id]);
                if ($exists->fetchColumn() === false) {
                    bamstay_json(['error' => 'That announcement no longer exists. Refresh and try again.'], 404);
                }
            }
        }
        bamstay_json(['saved' => true]);
    }

    if ($action === 'toggle-announcement' || $action === 'delete-announcement') {
        if ($role !== 'admin') {
            bamstay_json(['error' => 'Administrator access is required.'], 403);
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            bamstay_json(['error' => 'Choose a valid announcement.'], 422);
        }
        if ($action === 'delete-announcement') {
            $statement = $pdo->prepare('DELETE FROM announcements WHERE id = :id');
            $statement->execute([':id' => $id]);
        } else {
            $statement = $pdo->prepare('UPDATE announcements SET is_active = 1 - is_active WHERE id = :id');
            $statement->execute([':id' => $id]);
        }
        if ($statement->rowCount() !== 1) {
            bamstay_json(['error' => 'That announcement no longer exists. Refresh and try again.'], 404);
        }
        bamstay_json(['updated' => true]);
    }

    if ($action === 'save-rule') {
        if ($role !== 'admin') {
            bamstay_json(['error' => 'Administrator access is required.'], 403);
        }
        $id = isset($input['id']) && $input['id'] !== '' ? filter_var($input['id'], FILTER_VALIDATE_INT) : null;
        $title = property_feature_text($input['title'] ?? null, 3, 160, 'title');
        $body = property_feature_text($input['body'] ?? null, 5, 2000, 'description');
        $active = filter_var($input['active'] ?? true, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if (($id !== null && ($id === false || $id < 1)) || $active === null) {
            bamstay_json(['error' => 'Choose valid house rule settings.'], 422);
        }
        if ($id === null) {
            $nextOrder = (int) $pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM house_rules')->fetchColumn();
            $statement = $pdo->prepare('INSERT INTO house_rules (title, body, is_active, sort_order, created_by) VALUES (:title, :body, :active, :sort_order, :admin_id)');
            $statement->execute([':title' => $title, ':body' => $body, ':active' => (int) $active, ':sort_order' => $nextOrder, ':admin_id' => $user['id']]);
        } else {
            $statement = $pdo->prepare('UPDATE house_rules SET title = :title, body = :body, is_active = :active WHERE id = :id');
            $statement->execute([':title' => $title, ':body' => $body, ':active' => (int) $active, ':id' => $id]);
            if ($statement->rowCount() === 0) {
                $exists = $pdo->prepare('SELECT 1 FROM house_rules WHERE id = :id');
                $exists->execute([':id' => $id]);
                if ($exists->fetchColumn() === false) {
                    bamstay_json(['error' => 'That house rule no longer exists. Refresh and try again.'], 404);
                }
            }
        }
        bamstay_json(['saved' => true]);
    }

    if ($action === 'toggle-rule' || $action === 'delete-rule') {
        if ($role !== 'admin') {
            bamstay_json(['error' => 'Administrator access is required.'], 403);
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            bamstay_json(['error' => 'Choose a valid house rule.'], 422);
        }
        if ($action === 'delete-rule') {
            $statement = $pdo->prepare('DELETE FROM house_rules WHERE id = :id');
        } else {
            $statement = $pdo->prepare('UPDATE house_rules SET is_active = 1 - is_active WHERE id = :id');
        }
        $statement->execute([':id' => $id]);
        if ($statement->rowCount() !== 1) {
            bamstay_json(['error' => 'That house rule no longer exists. Refresh and try again.'], 404);
        }
        bamstay_json(['updated' => true]);
    }

    if ($action === 'submit-feedback') {
        if ($role !== 'tenant') {
            bamstay_json(['error' => 'Only tenants can submit feedback.'], 403);
        }
        $rating = filter_var($input['rating'] ?? null, FILTER_VALIDATE_INT);
        $comment = property_feature_text($input['comment'] ?? null, 5, 1000, 'comment');
        if ($rating === false || $rating < 1 || $rating > 5) {
            bamstay_json(['error' => 'Choose a rating from 1 to 5.', 'field' => 'rating'], 422);
        }
        $statement = $pdo->prepare(
            'INSERT INTO tenant_feedback (tenant_id, rating, comment, created_at)
             VALUES (:tenant_id, :rating, :comment, UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE rating = VALUES(rating), comment = VALUES(comment), created_at = UTC_TIMESTAMP()'
        );
        $statement->execute([':tenant_id' => $tenantId, ':rating' => $rating, ':comment' => $comment]);
        $lookup = $pdo->prepare('SELECT id FROM tenant_feedback WHERE tenant_id = :tenant_id LIMIT 1');
        $lookup->execute([':tenant_id' => $tenantId]);
        bamstay_json(['id' => (int) $lookup->fetchColumn(), 'updated' => true]);
    }

    bamstay_json(['error' => 'That property feature action is not supported.'], 422);
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('BAMStay property feature update failed: ' . $exception->getMessage());
    bamstay_json(['error' => 'The property feature could not be updated. Try again.'], 500);
}
