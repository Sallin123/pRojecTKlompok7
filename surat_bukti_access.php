<?php

const SURAT_BUKTI_GUEST_ACCESS_TTL = 2592000;

function surat_bukti_guest_access_store(int $submissionId, string $token): void
{
    if ($submissionId < 1 || preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1) {
        throw new InvalidArgumentException('Guest proof access data is invalid.');
    }

    $accessEntries = $_SESSION['surat_bukti_guest_access'] ?? [];
    if (!is_array($accessEntries)) {
        $accessEntries = [];
    }

    $now = time();
    foreach ($accessEntries as $id => $entry) {
        if (!is_array($entry)
            || !isset($entry['created_at'])
            || !is_int($entry['created_at'])
            || $entry['created_at'] > $now
            || $now - $entry['created_at'] > SURAT_BUKTI_GUEST_ACCESS_TTL) {
            unset($accessEntries[$id]);
        }
    }

    $accessEntries[(string) $submissionId] = [
        'token' => $token,
        'created_at' => $now,
    ];

    if (count($accessEntries) > 20) {
        $accessEntries = array_slice($accessEntries, -20, null, true);
    }

    $_SESSION['surat_bukti_guest_access'] = $accessEntries;
}

function surat_bukti_guest_access_token(int $submissionId): ?string
{
    $key = (string) $submissionId;
    $accessEntries = $_SESSION['surat_bukti_guest_access'] ?? [];
    if (!is_array($accessEntries)) {
        unset($_SESSION['surat_bukti_guest_access']);
        return null;
    }

    $entry = $accessEntries[$key] ?? null;
    if (!is_array($entry)
        || !isset($entry['token'], $entry['created_at'])
        || !is_string($entry['token'])
        || preg_match('/\A[a-f0-9]{64}\z/', $entry['token']) !== 1
        || !is_int($entry['created_at'])
        || $entry['created_at'] > time()
        || time() - $entry['created_at'] > SURAT_BUKTI_GUEST_ACCESS_TTL) {
        unset($_SESSION['surat_bukti_guest_access'][$key]);
        return null;
    }

    return $entry['token'];
}
