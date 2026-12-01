<?php
require_once __DIR__ . '/masyarakat_auth.php';
require_once __DIR__ . '/koneksi.php';
require_once __DIR__ . '/masyarakat_notifikasi.php';

function notifikasi_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

masyarakat_require_authentication('notifikasi.php');
try {
    $account = masyarakat_current_account($koneksi);
} catch (Throwable $exception) {
    error_log('Community notification account lookup failed: ' . $exception->getMessage());
    http_response_code(503);
    exit('Notifikasi belum dapat dimuat saat ini. Silakan coba kembali.');
}
if ($account === null) {
    header('Location: login.php');
    exit;
}

$errorMessage = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    $action = $_POST['action'] ?? '';

    if (!masyarakat_csrf_is_valid($submittedToken)) {
        $errorMessage = 'Sesi formulir tidak valid. Muat ulang halaman dan coba lagi.';
    } elseif ($action === 'mark_all_read') {
        try {
            masyarakat_notification_mark_all_read($koneksi, $account['id']);
            header('Location: notifikasi.php?dibaca=semua', true, 303);
            exit;
        } catch (Throwable $exception) {
            error_log('Community mark-all-notifications-read failed: ' . $exception->getMessage());
            $errorMessage = 'Notifikasi belum dapat diperbarui. Silakan coba kembali.';
        }
    } elseif ($action === 'open') {
        $rawNotificationId = $_POST['notification_id'] ?? '';
        if (!is_string($rawNotificationId) || !ctype_digit($rawNotificationId) || (int) $rawNotificationId < 1) {
            $errorMessage = 'Notifikasi yang diminta tidak valid.';
        } else {
            try {
                $notification = masyarakat_notification_find_for_account(
                    $koneksi,
                    $account['id'],
                    (int) $rawNotificationId
                );
                if ($notification === null) {
                    $errorMessage = 'Notifikasi tidak ditemukan.';
                } else {
                    masyarakat_notification_mark_read($koneksi, $account['id'], $notification['id']);
                    $target = 'riwayat_layanan.php?layanan='
                        . rawurlencode($notification['layanan'])
                        . '&id=' . $notification['layanan_id'];
                    header('Location: ' . $target, true, 303);
                    exit;
                }
            } catch (Throwable $exception) {
                error_log('Community notification open failed: ' . $exception->getMessage());
                $errorMessage = 'Notifikasi belum dapat dibuka. Silakan coba kembali.';
            }
        }
    } else {
        $errorMessage = 'Tindakan notifikasi tidak valid.';
    }
}

$notifications = [];
$unreadCount = 0;
try {
    $unreadCount = masyarakat_notification_unread_count($koneksi, $account['id']);
    $statement = $koneksi->prepare(
        "SELECT n.id, n.layanan, n.layanan_id, n.jenis_event, n.status_baru, n.created_at, n.read_at,
            COALESCE(s.jenis_surat, a.kategori) AS jenis_layanan,
            COALESCE(s.status, a.status) AS status_sekarang,
            COALESCE(s.id, a.id) AS pengajuan_tersedia
        FROM masyarakat_notifikasi n
        LEFT JOIN surat s
            ON n.layanan = 'surat' AND s.id = n.layanan_id
            AND s.akun_masyarakat_id = n.akun_masyarakat_id
        LEFT JOIN aduan a
            ON n.layanan = 'aduan' AND a.id = n.layanan_id
            AND a.akun_masyarakat_id = n.akun_masyarakat_id
        WHERE n.akun_masyarakat_id = ?
            AND ((n.layanan = 'surat' AND s.id IS NOT NULL)
                OR (n.layanan = 'aduan' AND a.id IS NOT NULL))
        ORDER BY n.created_at DESC, n.id DESC
        LIMIT 100"
    );
    if (!$statement) {
        throw new RuntimeException('Notification page query could not be prepared.');
    }
    $statement->bind_param('i', $account['id']);
    if (!$statement->execute()) {
        $statement->close();
        throw new RuntimeException('Notification page query could not be executed.');
    }
    $result = $statement->get_result();
    if (!$result) {
        $statement->close();
        throw new RuntimeException('Notification page results could not be read.');
    }
    $notifications = $result->fetch_all(MYSQLI_ASSOC);
    $statement->close();
} catch (Throwable $exception) {
    error_log('Community notifications could not be loaded: ' . $exception->getMessage());
    $errorMessage = $errorMessage !== ''
        ? $errorMessage
        : 'Notifikasi tidak dapat dimuat saat ini. Silakan coba kembali.';
}

$csrfToken = masyarakat_csrf_token();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifikasi - Desa Pemayahan</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="assets/css/public-nav.css?v=20261126-account-nav-4" rel="stylesheet">
    <style>body { font-family: 'Plus Jakarta Sans', sans-serif; }</style>
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
    <header class="sticky top-0 z-50 border-b border-slate-200 bg-white shadow-sm">
        <div class="mx-auto flex h-20 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
            <a href="index.php" class="flex items-center gap-3 font-extrabold tracking-tight">
                <span class="grid h-10 w-10 place-items-center rounded-xl bg-amber-500 text-xl text-slate-950">D</span>
                <span>DESA <span class="text-amber-600">PEMAYAHAN</span></span>
            </a>
            <?php require __DIR__ . '/includes/public_nav.php'; ?>
        </div>
    </header>

    <main class="mx-auto max-w-5xl px-4 py-10 sm:px-6 lg:py-14">
        <div class="mb-7 flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-xs font-extrabold uppercase tracking-[0.2em] text-amber-700">Akun Masyarakat</p>
                <h1 class="mt-2 text-3xl font-black tracking-tight text-slate-950">Notifikasi</h1>
                <p class="mt-2 text-sm text-slate-600"><?php echo $unreadCount; ?> belum dibaca</p>
            </div>
            <?php if ($unreadCount > 0): ?>
                <form method="POST" action="notifikasi.php">
                    <input type="hidden" name="csrf_token" value="<?php echo notifikasi_escape($csrfToken); ?>">
                    <input type="hidden" name="action" value="mark_all_read">
                    <button type="submit" class="rounded-xl border border-slate-300 bg-white px-4 py-3 text-xs font-extrabold text-slate-700 transition hover:border-amber-400 hover:text-amber-800">Tandai semua dibaca</button>
                </form>
            <?php endif; ?>
        </div>

        <?php if ($errorMessage !== ''): ?>
            <div role="alert" class="mb-5 rounded-xl border border-amber-200 bg-white px-4 py-3 text-sm font-semibold text-slate-800"><?php echo notifikasi_escape($errorMessage); ?></div>
        <?php endif; ?>

        <?php if ($notifications === [] && $errorMessage === ''): ?>
            <section class="rounded-2xl border border-slate-200 bg-white px-6 py-12 text-center shadow-sm">
                <span aria-hidden="true" class="mx-auto grid h-14 w-14 place-items-center rounded-2xl bg-amber-100 text-slate-900">
                    <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/></svg>
                </span>
                <h2 class="mt-4 text-lg font-black text-slate-950">Belum ada notifikasi</h2>
                <p class="mx-auto mt-2 max-w-md text-sm leading-6 text-slate-600">Kami akan menampilkan pemberitahuan saat pengajuan layanan Anda diterima atau statusnya berubah.</p>
                <a href="riwayat_layanan.php" class="mt-5 inline-flex rounded-xl bg-amber-500 px-4 py-3 text-xs font-extrabold text-slate-950 hover:bg-amber-400">Lihat riwayat layanan</a>
            </section>
        <?php else: ?>
            <div class="space-y-3">
                <?php foreach ($notifications as $notification): ?>
                    <?php
                    $isUnread = $notification['read_at'] === null;
                    $serviceName = $notification['layanan'] === 'surat' ? 'Surat Online' : 'Aduan Masyarakat';
                    $eventTitle = $notification['jenis_event'] === 'submitted'
                        ? 'Pengajuan berhasil dikirim'
                        : 'Status pengajuan diperbarui';
                    $status = $notification['status_baru'] ?? $notification['status_sekarang'];
                    $createdAt = strtotime((string) $notification['created_at']);
                    ?>
                    <article class="rounded-2xl border <?php echo $isUnread ? 'border-amber-300 bg-amber-50/60' : 'border-slate-200 bg-white'; ?> p-5 shadow-sm sm:p-6">
                        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-xs font-extrabold uppercase tracking-wider text-amber-800"><?php echo notifikasi_escape($serviceName); ?> · #<?php echo (int) $notification['layanan_id']; ?></span>
                                    <?php if ($isUnread): ?><span class="rounded-full bg-amber-500 px-2 py-1 text-[10px] font-black uppercase tracking-wider text-slate-950">Baru</span><?php endif; ?>
                                </div>
                                <h2 class="mt-2 text-base font-black text-slate-950"><?php echo notifikasi_escape($eventTitle); ?></h2>
                                <p class="mt-1 break-words text-sm text-slate-700"><?php echo notifikasi_escape((string) $notification['jenis_layanan']); ?></p>
                                <?php if (is_string($status) && $status !== ''): ?>
                                    <p class="mt-2 text-xs font-semibold text-slate-600">Status: <?php echo notifikasi_escape($status); ?></p>
                                <?php endif; ?>
                                <time class="mt-2 block text-xs text-slate-500" datetime="<?php echo notifikasi_escape((string) $notification['created_at']); ?>"><?php echo notifikasi_escape($createdAt === false ? 'Waktu tidak tersedia' : date('d M Y, H:i', $createdAt)); ?></time>
                            </div>
                            <form method="POST" action="notifikasi.php" class="shrink-0">
                                <input type="hidden" name="csrf_token" value="<?php echo notifikasi_escape($csrfToken); ?>">
                                <input type="hidden" name="action" value="open">
                                <input type="hidden" name="notification_id" value="<?php echo (int) $notification['id']; ?>">
                                <button type="submit" class="rounded-xl border border-slate-300 bg-white px-4 py-3 text-xs font-extrabold text-slate-800 transition hover:border-amber-400 hover:text-amber-800">Buka pengajuan</button>
                            </form>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>
</body>
</html>
