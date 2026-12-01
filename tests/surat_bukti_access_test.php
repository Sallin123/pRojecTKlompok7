<?php

require_once __DIR__ . '/../surat_bukti_access.php';

function assert_surat_bukti_access(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$_SESSION = [];
$token = str_repeat('a', 64);
surat_bukti_guest_access_store(17, $token);

assert_surat_bukti_access(
    surat_bukti_guest_access_token(17) === $token,
    'The guest session must grant access to its own submission.'
);
assert_surat_bukti_access(
    surat_bukti_guest_access_token(18) === null,
    'The guest session must not grant access to another submission.'
);

$_SESSION['surat_bukti_guest_access'] = 'invalid-session-data';
assert_surat_bukti_access(
    surat_bukti_guest_access_token(17) === null,
    'Malformed guest access data must be rejected.'
);

surat_bukti_guest_access_store(17, $token);
$_SESSION['surat_bukti_guest_access']['17']['created_at'] = time() - SURAT_BUKTI_GUEST_ACCESS_TTL - 1;
assert_surat_bukti_access(
    surat_bukti_guest_access_token(17) === null,
    'Expired guest proof access must be rejected.'
);

echo "Surat proof access checks passed.\n";
