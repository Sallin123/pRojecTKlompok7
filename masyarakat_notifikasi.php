<?php

function masyarakat_notification_record(
    mysqli $connection,
    int $accountId,
    string $service,
    int $serviceId,
    string $eventType,
    ?string $newStatus = null
): void {
    if ($accountId < 1 || $serviceId < 1
        || !in_array($service, ['surat', 'aduan'], true)
        || !in_array($eventType, ['submitted', 'status_changed'], true)) {
        throw new InvalidArgumentException('Notification event is invalid.');
    }

    if (($eventType === 'submitted' && $newStatus !== null)
        || ($eventType === 'status_changed'
            && !in_array($newStatus, ['Pending', 'Diproses', 'Selesai'], true))) {
        throw new InvalidArgumentException('Notification status is invalid.');
    }

    $eventKey = $eventType === 'submitted'
        ? hash('sha256', 'submission|' . $service . '|' . $serviceId)
        : bin2hex(random_bytes(32));

    try {
        $statement = $connection->prepare(
            'INSERT INTO masyarakat_notifikasi
                (akun_masyarakat_id, layanan, layanan_id, jenis_event, status_baru, event_key)
            VALUES (?, ?, ?, ?, ?, ?)'
        );
        if (!$statement) {
            throw new RuntimeException('Notification insert could not be prepared.');
        }
        if (!$statement->bind_param(
            'isisss',
            $accountId,
            $service,
            $serviceId,
            $eventType,
            $newStatus,
            $eventKey
        ) || !$statement->execute()) {
            $statement->close();
            throw new RuntimeException('Notification insert could not be executed.');
        }
        $statement->close();
    } catch (mysqli_sql_exception $exception) {
        if ($eventType !== 'submitted' || (int) $exception->getCode() !== 1062) {
            throw $exception;
        }

        $statement = $connection->prepare(
            'SELECT akun_masyarakat_id FROM masyarakat_notifikasi WHERE event_key = ? LIMIT 1'
        );
        if (!$statement) {
            throw new RuntimeException('Notification idempotency check could not be prepared.');
        }
        $statement->bind_param('s', $eventKey);
        $statement->execute();
        $statement->bind_result($storedAccountId);
        $found = $statement->fetch();
        $statement->close();

        if ($found !== true || (int) $storedAccountId !== $accountId) {
            throw new RuntimeException('Duplicate notification belongs to a different account.');
        }
    }
}

function masyarakat_notification_unread_count(mysqli $connection, int $accountId): int
{
    $statement = $connection->prepare(
        'SELECT COUNT(*) FROM masyarakat_notifikasi WHERE akun_masyarakat_id = ? AND read_at IS NULL'
    );
    if (!$statement) {
        throw new RuntimeException('Unread notification count could not be prepared.');
    }
    $statement->bind_param('i', $accountId);
    if (!$statement->execute() || !$statement->bind_result($count) || !$statement->fetch()) {
        $statement->close();
        throw new RuntimeException('Unread notification count could not be loaded.');
    }
    $statement->close();

    return (int) $count;
}

function masyarakat_notification_list(mysqli $connection, int $accountId, int $limit = 50): array
{
    $limit = max(1, min($limit, 100));
    $statement = $connection->prepare(
        'SELECT id, layanan, layanan_id, jenis_event, status_baru, created_at, read_at
        FROM masyarakat_notifikasi
        WHERE akun_masyarakat_id = ?
        ORDER BY created_at DESC, id DESC
        LIMIT ?'
    );
    if (!$statement) {
        throw new RuntimeException('Notification list could not be prepared.');
    }
    $statement->bind_param('ii', $accountId, $limit);
    if (!$statement->execute()) {
        $statement->close();
        throw new RuntimeException('Notification list could not be loaded.');
    }

    $result = $statement->get_result();
    if (!$result) {
        $statement->close();
        throw new RuntimeException('Notification results could not be read.');
    }
    $notifications = $result->fetch_all(MYSQLI_ASSOC);
    $statement->close();

    return $notifications;
}

function masyarakat_notification_find_for_account(
    mysqli $connection,
    int $accountId,
    int $notificationId
): ?array {
    $statement = $connection->prepare(
        'SELECT id, layanan, layanan_id, jenis_event, status_baru
        FROM masyarakat_notifikasi
        WHERE id = ? AND akun_masyarakat_id = ?
        LIMIT 1'
    );
    if (!$statement) {
        throw new RuntimeException('Notification lookup could not be prepared.');
    }
    $statement->bind_param('ii', $notificationId, $accountId);
    if (!$statement->execute()) {
        $statement->close();
        throw new RuntimeException('Notification lookup could not be executed.');
    }
    $statement->bind_result($id, $service, $serviceId, $eventType, $newStatus);
    $found = $statement->fetch();
    $statement->close();
    if ($found !== true) {
        return null;
    }

    return [
        'id' => (int) $id,
        'layanan' => (string) $service,
        'layanan_id' => (int) $serviceId,
        'jenis_event' => (string) $eventType,
        'status_baru' => $newStatus !== null ? (string) $newStatus : null,
    ];
}

function masyarakat_notification_mark_read(
    mysqli $connection,
    int $accountId,
    int $notificationId
): void {
    $statement = $connection->prepare(
        'UPDATE masyarakat_notifikasi
        SET read_at = COALESCE(read_at, CURRENT_TIMESTAMP)
        WHERE id = ? AND akun_masyarakat_id = ?'
    );
    if (!$statement) {
        throw new RuntimeException('Notification read update could not be prepared.');
    }
    $statement->bind_param('ii', $notificationId, $accountId);
    if (!$statement->execute()) {
        $statement->close();
        throw new RuntimeException('Notification could not be marked as read.');
    }
    $statement->close();
}

function masyarakat_notification_mark_all_read(mysqli $connection, int $accountId): void
{
    $statement = $connection->prepare(
        'UPDATE masyarakat_notifikasi
        SET read_at = CURRENT_TIMESTAMP
        WHERE akun_masyarakat_id = ? AND read_at IS NULL'
    );
    if (!$statement) {
        throw new RuntimeException('Bulk notification read update could not be prepared.');
    }
    $statement->bind_param('i', $accountId);
    if (!$statement->execute()) {
        $statement->close();
        throw new RuntimeException('Notifications could not be marked as read.');
    }
    $statement->close();
}

function masyarakat_layanan_status_class(?string $status): string
{
    return [
        'Pending' => 'border-amber-200 bg-amber-50 text-amber-900',
        'Diproses' => 'border-blue-200 bg-blue-50 text-blue-900',
        'Selesai' => 'border-slate-200 bg-slate-100 text-slate-700',
    ][$status ?? ''] ?? 'border-slate-200 bg-slate-50 text-slate-700';
}
