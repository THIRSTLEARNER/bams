<?php

declare(strict_types=1);

/* Room + bed catalog for the BAMStay registration flow.
   Extracted from register.php; behavior unchanged. */

function bamstay_build_seed_catalog(array $seedRoomsCatalog): array
{
    $fallbackRooms = [];
    foreach ($seedRoomsCatalog as $seedRoom) {
        if (!is_array($seedRoom) || !isset($seedRoom['id'], $seedRoom['name'])) {
            continue;
        }
        $roomId = (string) $seedRoom['id'];
        $beds = [];
        foreach (($seedRoom['bedspaces'] ?? []) as $seedBed) {
            if (!is_array($seedBed) || !isset($seedBed['id'], $seedBed['label'])) {
                continue;
            }
            $bed = [
                'id' => (string) $seedBed['id'],
                'label' => (string) $seedBed['label'],
                'status' => (string) ($seedBed['status'] ?? 'available'),
            ];
            $bed['image'] = function_exists('bed_image')
                ? bed_image($seedRoom, array_merge($seedBed, $bed))
                : ('assets/images/' . rawurlencode((string) ($seedBed['image'] ?? ($seedRoom['image'] ?? 'room1.webp'))));
            $beds[] = $bed;
        }
        $fallbackRooms[] = [
            'id' => $roomId,
            'name' => (string) $seedRoom['name'],
            'description' => (string) ($seedRoom['description'] ?? ''),
            'monthly_rate' => (int) round((float) ($seedRoom['monthly_rate'] ?? 0)),
            'image' => function_exists('room_image_url')
                ? room_image_url($seedRoom)
                : ('assets/images/' . rawurlencode((string) ($seedRoom['image'] ?? 'room1.webp'))),
            'beds' => $beds,
        ];
    }
    return $fallbackRooms;
}

function bamstay_seed_rooms_by_id(array $seedRoomsCatalog): array
{
    $seedRooms = [];
    foreach ($seedRoomsCatalog as $seedRoom) {
        if (isset($seedRoom['id'])) {
            $seedRooms[(string) $seedRoom['id']] = $seedRoom;
        }
    }
    return $seedRooms;
}

function bamstay_build_registration_rooms_from_rows(array $roomRows, array $seedRooms, bool $includeDepositHolds): array
{
    $roomsById = [];
    foreach ($roomRows as $row) {
        $roomId = (string) ($row['room_id'] ?? '');
        if ($roomId === '') {
            continue;
        }
        if (!isset($roomsById[$roomId])) {
            $seed = $seedRooms[$roomId] ?? ['id' => $roomId, 'image' => 'room1.webp', 'bedspaces' => []];
            $roomsById[$roomId] = [
                'id' => $roomId,
                'name' => (string) ($row['name'] ?? $roomId),
                'description' => (string) ($row['description'] ?? ''),
                'monthly_rate' => (int) round((float) ($row['monthly_rate'] ?? 0)),
                'image' => room_image_url(['id' => $roomId, 'image' => $seed['image'] ?? 'room1.webp']),
                'beds' => [],
            ];
        }
        if (($row['bed_id'] ?? null) === null) {
            continue;
        }
        $seedBed = null;
        foreach (($seedRooms[$roomId]['bedspaces'] ?? []) as $candidateBed) {
            if (($candidateBed['id'] ?? null) === $row['bed_id']) {
                $seedBed = $candidateBed;
                break;
            }
        }
        $bed = [
            'id' => (string) $row['bed_id'],
            'label' => (string) ($row['bed_label'] ?? ''),
            'status' => ($row['active_tenant_id'] ?? null) !== null
                ? 'occupied'
                : (($includeDepositHolds && !empty($row['active_deposit_hold'])) ? 'reserved' : (string) ($row['bed_status'] ?? 'available')),
        ];
        $bed['image'] = bed_image($seedRooms[$roomId] ?? ['id' => $roomId, 'image' => 'room1.webp'], array_merge($seedBed ?? [], $bed));
        $roomsById[$roomId]['beds'][] = $bed;
    }
    return array_values($roomsById);
}

/**
 * Load the registration catalog, falling back to the seed data when the
 * live availability query fails or returns nothing.
 *
 * @return array{rooms: array, catalogError: string, catalogIsLive: bool}
 */
function bamstay_registration_rooms(array $seedRoomsCatalog): array
{
    $seedRooms = bamstay_seed_rooms_by_id($seedRoomsCatalog);
    $catalogError = '';
    $registrationRooms = [];
    $catalogIsLive = false;

    try {
        $pdo = bamstay_database();
        try {
            $roomRows = $pdo->query(
                "SELECT r.id AS room_id, r.name, r.description, r.monthly_rate,
                        b.id AS bed_id, b.label AS bed_label, b.status AS bed_status,
                        active.id AS active_tenant_id,
                        EXISTS (
                            SELECT 1 FROM registration_requests hold
                            WHERE hold.preferred_bedspace = b.id
                              AND hold.status IN ('awaiting_deposit', 'pending')
                              AND hold.deposit_hold_expires_at > UTC_TIMESTAMP()
                        ) AS active_deposit_hold
                 FROM property_rooms r
                 LEFT JOIN property_bedspaces b ON b.room_id = r.id
                 LEFT JOIN tenants active
                   ON active.room_id = r.id AND active.bedspace_id = b.id AND active.status = 'active'
                 WHERE r.status = 'active'
                 ORDER BY r.room_number, b.label"
            )->fetchAll();
            $registrationRooms = bamstay_build_registration_rooms_from_rows($roomRows, $seedRooms, true);
        } catch (Throwable $exception) {
            error_log('BAMStay registration live hold lookup unavailable, falling back to base room availability: ' . $exception->getMessage());
            $roomRows = $pdo->query(
                "SELECT r.id AS room_id, r.name, r.description, r.monthly_rate,
                        b.id AS bed_id, b.label AS bed_label, b.status AS bed_status,
                        active.id AS active_tenant_id
                 FROM property_rooms r
                 LEFT JOIN property_bedspaces b ON b.room_id = r.id
                 LEFT JOIN tenants active
                   ON active.room_id = r.id AND active.bedspace_id = b.id AND active.status = 'active'
                 WHERE r.status = 'active'
                 ORDER BY r.room_number, b.label"
            )->fetchAll();
            $registrationRooms = bamstay_build_registration_rooms_from_rows($roomRows, $seedRooms, false);
            $catalogError = $registrationRooms !== []
                ? 'Live deposit-hold availability is temporarily unavailable. Current room and tenant occupancy are shown, but final bed availability will be confirmed by the BAMStay team before registration is finalized.'
                : $catalogError;
        }
        $catalogIsLive = $registrationRooms !== [];
    } catch (Throwable $exception) {
        error_log('BAMStay registration room availability lookup failed: ' . $exception->getMessage());
        $registrationRooms = [];
    }

    if ($registrationRooms === []) {
        $registrationRooms = bamstay_build_seed_catalog($seedRoomsCatalog);
        if (!$catalogIsLive) {
            $catalogError = $registrationRooms !== []
                ? 'Live room availability is temporarily unavailable. You can still send a question or choose a room, but bed availability will be confirmed by the BAMStay team before registration is finalized.'
                : 'Room availability is temporarily unavailable. You can still send a question, or try again later to request registration.';
        }
    }

    return [
        'rooms' => $registrationRooms,
        'catalogError' => $catalogError,
        'catalogIsLive' => $catalogIsLive,
    ];
}

/** @return array<string, mixed>|null */
function bamstay_find_room(array $registrationRooms, string $roomId): ?array
{
    foreach ($registrationRooms as $room) {
        if ($room['id'] === $roomId) {
            return $room;
        }
    }
    return null;
}

/** @return array{room: array, bed: array}|null */
function bamstay_find_available_bed(array $registrationRooms, string $bedId): ?array
{
    foreach ($registrationRooms as $room) {
        foreach ($room['beds'] as $bed) {
            if ($bed['id'] === $bedId && $bed['status'] === 'available') {
                return ['room' => $room, 'bed' => $bed];
            }
        }
    }
    return null;
}
