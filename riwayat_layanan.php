<?php
require_once __DIR__ . '/masyarakat_auth.php';
require_once __DIR__ . '/koneksi.php';
require_once __DIR__ . '/masyarakat_notifikasi.php';

function riwayat_layanan_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function riwayat_layanan_excerpt(string $text): string
{
    $text = trim(preg_replace('/\s+/u', ' ', strip_tags($text)) ?? '');
    return mb_strlen($text, 'UTF-8') > 150
        ? mb_substr($text, 0, 147, 'UTF-8') . '...'
        : $text;
}

function riwayat_layanan_date(?string $date): string
{
    $timestamp = $date !== null ? strtotime($date) : false;
    return $timestamp === false ? 'Tanggal tidak tersedia' : date('d M Y, H:i', $timestamp);
}

masyarakat_require_authentication('riwayat_layanan.php');
try {
    $account = masyarakat_current_account($koneksi);
} catch (Throwable $exception) {
    error_log('Community service history account lookup failed: ' . $exception->getMessage());
    http_response_code(503);
    exit('Riwayat layanan belum dapat dimuat saat ini. Silakan coba kembali.');
}
if ($account === null) {
    header('Location: login.php');
    exit;
}

$items = [];
$detail = null;
$errorMessage = '';
$detailId = null;
$serviceFilter = $_GET['layanan'] ?? '';
$rawId = $_GET['id'] ?? '';

try {
    if ($rawId !== '') {
        if (!is_string($rawId) || !ctype_digit($rawId) || (int) $rawId < 1
            || !is_string($serviceFilter) || !in_array($serviceFilter, ['surat', 'aduan'], true)) {
            throw new InvalidArgumentException('Pengajuan yang diminta tidak valid.');
        }
        $detailId = (int) $rawId;

        if ($serviceFilter === 'surat') {
            $statement = $koneksi->prepare(
                'SELECT id, tanggal, jenis_surat, status, keterangan
                FROM surat WHERE id = ? AND akun_masyarakat_id = ? LIMIT 1'
            );
        } else {
            $statement = $koneksi->prepare(
                'SELECT id, tanggal, kategori, status, judul, isi
                FROM aduan WHERE id = ? AND akun_masyarakat_id = ? LIMIT 1'
            );
        }
        if (!$statement) {
            throw new RuntimeException('Request detail query could not be prepared.');
        }
        $statement->bind_param('ii', $detailId, $account['id']);
        if (!$statement->execute()) {
            $statement->close();
            throw new RuntimeException('Request detail query could not be executed.');
        }
        $result = $statement->get_result();
        $row = $result ? $result->fetch_assoc() : null;
        $statement->close();

        if ($row === null) {
            http_response_code(404);
            $errorMessage = 'Pengajuan tidak ditemukan.';
        } elseif ($serviceFilter === 'surat') {
            $detail = [
                'id' => (int) $row['id'],
                'service' => 'Surat Online',
                'kind' => (string) $row['jenis_surat'],
                'date' => (string) ($row['tanggal'] ?? ''),
                'status' => (string) ($row['status'] ?? ''),
                'summary' => (string) ($row['keterangan'] ?? ''),
            ];
        } else {
            $detail = [
                'id' => (int) $row['id'],
                'service' => 'Aduan Masyarakat',
                'kind' => (string) $row['kategori'],
                'date' => (string) ($row['tanggal'] ?? ''),
                'status' => (string) ($row['status'] ?? ''),
                'summary' => (string) ($row['judul'] ?? '') . "\n" . (string) ($row['isi'] ?? ''),
            ];
        }
    } else {
        $statement = $koneksi->prepare(
            'SELECT id, tanggal, jenis_surat, status, keterangan
            FROM surat WHERE akun_masyarakat_id = ?
            ORDER BY tanggal DESC, id DESC LIMIT 100'
        );
        if (!$statement) {
            throw new RuntimeException('Letter history query could not be prepared.');
        }
        $statement->bind_param('i', $account['id']);
        if (!$statement->execute()) {
            $statement->close();
            throw new RuntimeException('Letter history query could not be executed.');
        }
        $result = $statement->get_result();
        if (!$result) {
            $statement->close();
            throw new RuntimeException('Letter history results could not be read.');
        }
        while ($row = $result->fetch_assoc()) {
            $items[] = [
                'id' => (int) $row['id'],
                'service' => 'surat',
                'title' => 'Surat Online',
                'kind' => (string) $row['jenis_surat'],
                'date' => (string) ($row['tanggal'] ?? ''),
                'status' => (string) ($row['status'] ?? ''),
                'summary' => riwayat_layanan_excerpt((string) ($row['keterangan'] ?? '')),
            ];
        }
        $statement->close();

        $statement = $koneksi->prepare(
            'SELECT id, tanggal, kategori, status, judul, isi
            FROM aduan WHERE akun_masyarakat_id = ?
            ORDER BY tanggal DESC, id DESC LIMIT 100'
        );
        if (!$statement) {
            throw new RuntimeException('Complaint history query could not be prepared.');
        }
        $statement->bind_param('i', $account['id']);
        if (!$statement->execute()) {
            $statement->close();
            throw new RuntimeException('Complaint history query could not be executed.');
        }
        $result = $statement->get_result();
        if (!$result) {
            $statement->close();
            throw new RuntimeException('Complaint history results could not be read.');
        }
        while ($row = $result->fetch_assoc()) {
            $items[] = [
                'id' => (int) $row['id'],
                'service' => 'aduan',
                'title' => 'Aduan Masyarakat',
                'kind' => (string) $row['kategori'],
                'date' => (string) ($row['tanggal'] ?? ''),
                'status' => (string) ($row['status'] ?? ''),
                'summary' => riwayat_layanan_excerpt((string) ($row['judul'] ?? '') . ' ' . (string) ($row['isi'] ?? '')),
            ];
        }
        $statement->close();

        usort($items, static function (array $left, array $right): int {
            $dateOrder = strcmp($right['date'], $left['date']);
            return $dateOrder !== 0 ? $dateOrder : $right['id'] <=> $left['id'];
        });
        $items = array_slice($items, 0, 100);
    }
} catch (InvalidArgumentException $exception) {
    http_response_code(400);
    $errorMessage = $exception->getMessage();
} catch (Throwable $exception) {
    error_log('Community service history query failed: ' . $exception->getMessage());
    $errorMessage = 'Riwayat layanan tidak dapat dimuat saat ini. Silakan coba kembali.';
}

$csrfToken = masyarakat_csrf_token();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat Layanan - Desa Pemayahan</title>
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
                <p class="text-xs font-extrabold uppercase tracking-[0.2em] text-amber-700">Layanan Masyarakat</p>
                <h1 class="mt-2 text-3xl font-black tracking-tight text-slate-950">Riwayat Layanan</h1>
                <p class="mt-2 text-sm leading-6 text-slate-600">Surat Online dan Aduan yang terhubung dengan akun Anda.</p>
            </div>
            <?php if ($detail !== null): ?>
                <a href="riwayat_layanan.php" class="rounded-xl border border-slate-300 bg-white px-4 py-3 text-xs font-extrabold text-slate-700 hover:border-amber-400">Kembali ke riwayat</a>
            <?php endif; ?>
        </div>

        <?php if ($errorMessage !== ''): ?>
            <div role="alert" class="mb-5 rounded-xl border border-amber-200 bg-white px-4 py-3 text-sm font-semibold text-slate-800"><?php echo riwayat_layanan_escape($errorMessage); ?></div>
        <?php endif; ?>

        <?php if ($detail !== null): ?>
            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
                <div class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-100 pb-5">
                    <div>
                        <p class="text-xs font-extrabold uppercase tracking-wider text-amber-700"><?php echo riwayat_layanan_escape($detail['service']); ?></p>
                        <h2 class="mt-2 text-xl font-black text-slate-950"><?php echo riwayat_layanan_escape($detail['kind']); ?></h2>
                        <p class="mt-1 text-sm text-slate-500">Nomor pengajuan #<?php echo $detail['id']; ?> · <?php echo riwayat_layanan_escape(riwayat_layanan_date($detail['date'])); ?></p>
                    </div>
                    <span class="rounded-full border px-3 py-1 text-xs font-extrabold <?php echo riwayat_layanan_escape(masyarakat_layanan_status_class($detail['status'])); ?>"><?php echo riwayat_layanan_escape($detail['status'] !== '' ? $detail['status'] : 'Status tidak tersedia'); ?></span>
                </div>
                <div class="pt-5">
                    <h3 class="text-xs font-extrabold uppercase tracking-wider text-slate-500">Ringkasan pengajuan</h3>
                    <p class="mt-2 whitespace-pre-wrap break-words text-sm leading-7 text-slate-700"><?php echo riwayat_layanan_escape($detail['summary'] !== '' ? $detail['summary'] : 'Tidak ada ringkasan tambahan.'); ?></p>
                </div>
            </section>
        <?php elseif ($detailId === null && $errorMessage === ''): ?>
            <?php if ($items === []): ?>
                <section class="rounded-2xl border border-slate-200 bg-white px-6 py-12 text-center shadow-sm">
                    <span aria-hidden="true" class="mx-auto grid h-14 w-14 place-items-center rounded-2xl bg-amber-100 text-2xl text-slate-900">⌂</span>
                    <h2 class="mt-4 text-lg font-black text-slate-950">Belum ada riwayat layanan</h2>
                    <p class="mx-auto mt-2 max-w-md text-sm leading-6 text-slate-600">Pengajuan Surat Online dan Aduan yang Anda kirim saat masuk akan muncul di sini.</p>
                    <div class="mt-5 flex flex-wrap justify-center gap-3">
                        <a href="surat.php" class="rounded-xl bg-amber-500 px-4 py-3 text-xs font-extrabold text-slate-950 hover:bg-amber-400">Ajukan surat</a>
                        <a href="aduan.php" class="rounded-xl border border-slate-300 px-4 py-3 text-xs font-extrabold text-slate-700 hover:border-amber-400">Kirim aduan</a>
                    </div>
                </section>
            <?php else: ?>
                <div class="space-y-4">
                    <?php foreach ($items as $item): ?>
                        <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                            <div class="flex flex-wrap items-start justify-between gap-4">
                                <div class="min-w-0">
                                    <p class="text-xs font-extrabold uppercase tracking-wider text-amber-700"><?php echo riwayat_layanan_escape($item['title']); ?> · #<?php echo $item['id']; ?></p>
                                    <h2 class="mt-2 break-words text-lg font-black text-slate-950"><?php echo riwayat_layanan_escape($item['kind']); ?></h2>
                                    <p class="mt-1 text-xs text-slate-500"><?php echo riwayat_layanan_escape(riwayat_layanan_date($item['date'])); ?></p>
                                </div>
                                <span class="rounded-full border px-3 py-1 text-xs font-extrabold <?php echo riwayat_layanan_escape(masyarakat_layanan_status_class($item['status'])); ?>"><?php echo riwayat_layanan_escape($item['status'] !== '' ? $item['status'] : 'Status tidak tersedia'); ?></span>
                            </div>
                            <?php if ($item['summary'] !== ''): ?>
                                <p class="mt-4 break-words text-sm leading-6 text-slate-600"><?php echo riwayat_layanan_escape($item['summary']); ?></p>
                            <?php endif; ?>
                            <a href="riwayat_layanan.php?layanan=<?php echo rawurlencode($item['service']); ?>&amp;id=<?php echo $item['id']; ?>" class="mt-4 inline-flex text-xs font-extrabold text-slate-800 underline decoration-amber-500 decoration-2 underline-offset-4 hover:text-amber-800">Lihat detail</a>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </main>
</body>
</html>
