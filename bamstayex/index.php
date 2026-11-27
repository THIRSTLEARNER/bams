<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'use_strict_mode' => true,
    ]);
}

require_once __DIR__ . '/data/site.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/security.php';

$seedRooms = [];
foreach ($rooms as $room) {
    $seedRooms[$room['id']] = $room;
}

$roomRows = bamstay_database()->query(
    "SELECT r.id, r.name, r.description, r.features, r.monthly_rate,
            b.id AS bedspace_id, b.label AS bedspace_label, b.status AS bedspace_status,
            EXISTS (
                SELECT 1 FROM tenants t
                WHERE t.room_id = b.room_id
                  AND t.bedspace_id = b.id
                  AND t.status = 'active'
            ) AS is_occupied
     FROM property_rooms r
     LEFT JOIN property_bedspaces b ON b.room_id = r.id
     WHERE r.status = 'active'
     ORDER BY r.room_number, r.name, b.label"
)->fetchAll();

$rooms = [];
foreach ($roomRows as $roomRow) {
    $roomId = (string) $roomRow['id'];
    if (!isset($rooms[$roomId])) {
        $seedRoom = $seedRooms[$roomId] ?? [];
        $features = json_decode((string) $roomRow['features'], true);
        $rooms[$roomId] = [
            'id' => $roomId,
            'name' => (string) $roomRow['name'],
            'image' => $seedRoom['image'] ?? 'room1.jpg',
            'description' => (string) $roomRow['description'],
            'features' => is_array($features) ? array_values(array_filter($features, 'is_string')) : [],
            'monthly_rate' => (int) round((float) $roomRow['monthly_rate']),
            'bedspaces' => [],
        ];
    }

    if ($roomRow['bedspace_id'] === null) {
        continue;
    }

    $bedspaceId = (string) $roomRow['bedspace_id'];
    $seedBed = null;
    foreach ($seedRooms[$roomId]['bedspaces'] ?? [] as $candidateBed) {
        if ($candidateBed['id'] === $bedspaceId) {
            $seedBed = $candidateBed;
            break;
        }
    }
    $bedspace = [
        'id' => $bedspaceId,
        'label' => (string) $roomRow['bedspace_label'],
        'status' => (bool) $roomRow['is_occupied'] ? 'occupied' : (string) $roomRow['bedspace_status'],
    ];
    if (isset($seedBed['image'])) {
        $bedspace['image'] = $seedBed['image'];
    }
    $rooms[$roomId]['bedspaces'][] = $bedspace;
}
$rooms = array_values($rooms);

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$roomClientData = [];
foreach ($rooms as $room) {
    $clientRoom = [
        'id' => $room['id'],
        'name' => $room['name'],
        'image' => $room['image'],
        'description' => $room['description'],
        'rate' => rate_label($room['monthly_rate']),
        'monthlyRate' => $room['monthly_rate'],
        'beds' => [],
        'counts' => occupancy($room),
    ];
    foreach ($room['bedspaces'] as $bed) {
        $clientRoom['beds'][] = [
            'id' => $bed['id'],
            'label' => $bed['label'],
            'status' => $bed['status'],
            'image' => $bed['image'] ?? null,
        ];
    }
    $roomClientData[] = $clientRoom;
}

require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/navbar.php';
?>
<main id="main-content" tabindex="-1">
    <?php require __DIR__ . '/partials/sections.php'; ?>
</main>
<?php
require __DIR__ . '/partials/footer.php';
require __DIR__ . '/partials/chatbot.php';
require __DIR__ . '/partials/modals.php';
?>
<script type="application/json" id="room-data"><?= json_encode($roomClientData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
<script src="assets/js/jelly-nav.js" defer></script>
<script src="assets/js/drift-wall.js" defer></script>
<script src="assets/js/site.js" defer></script>
<script src="assets/js/hero-slider.js" defer></script>
<script src="assets/js/feature-slider.js" defer></script>
<script src="assets/js/theme-toggle.js" defer></script>
<script src="assets/js/chatbot.js" defer></script>
</body>
</html>
