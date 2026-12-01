<?php
require_once __DIR__ . '/masyarakat_auth.php';
require_once __DIR__ . '/koneksi.php';

function profil_saya_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function profil_saya_save_account_field(
    mysqli $connection,
    int $accountId,
    string $column,
    ?string $value
): void {
    if (!in_array($column, ['no_hp', 'alamat_domisili'], true)) {
        throw new InvalidArgumentException('Profile field is not editable.');
    }

    $statement = $connection->prepare(
        'UPDATE akun_masyarakat SET ' . $column . ' = ? WHERE id = ?'
    );
    if (!$statement) {
        throw new RuntimeException('Profile update could not be prepared.');
    }
    try {
        if (!$statement->bind_param('si', $value, $accountId) || !$statement->execute()) {
            throw new RuntimeException('Profile update could not be executed.');
        }
    } finally {
        $statement->close();
    }

    $verification = $connection->prepare(
        'SELECT ' . $column . ' FROM akun_masyarakat WHERE id = ? LIMIT 1'
    );
    if (!$verification) {
        throw new RuntimeException('Profile update verification could not be prepared.');
    }
    try {
        if (!$verification->bind_param('i', $accountId)
            || !$verification->execute()
            || !$verification->bind_result($storedValue)) {
            throw new RuntimeException('Profile update verification could not be executed.');
        }
        if ($verification->fetch() !== true || $storedValue !== $value) {
            throw new RuntimeException('Profile update could not be confirmed.');
        }
    } finally {
        $verification->close();
    }
}

masyarakat_require_authentication('profil_saya.php');
try {
    $account = masyarakat_current_account($koneksi);
} catch (Throwable $exception) {
    error_log('Community profile lookup failed: ' . $exception->getMessage());
    http_response_code(503);
    exit('Profil belum dapat dimuat saat ini. Silakan coba kembali.');
}
if ($account === null) {
    header('Location: login.php');
    exit;
}

$errorMessage = '';
$phoneValue = (string) ($account['no_hp'] ?? '');
$addressValue = (string) ($account['alamat_domisili'] ?? '');
$showEditForm = $_SERVER['REQUEST_METHOD'] === 'POST';
$flash = $_SESSION['masyarakat_profile_flash'] ?? null;
unset($_SESSION['masyarakat_profile_flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    $profileAction = $_POST['profile_action'] ?? '';
    $rawPhone = $_POST['no_hp'] ?? '';
    $rawAddress = $_POST['alamat_domisili'] ?? '';
    $phoneValue = is_string($rawPhone) ? trim($rawPhone) : '';
    $addressValue = is_string($rawAddress) ? trim($rawAddress) : '';
    $phoneDigits = preg_match_all('/[0-9]/', $phoneValue);

    if (!masyarakat_csrf_is_valid($submittedToken)) {
        $errorMessage = 'Sesi formulir tidak valid. Muat ulang halaman dan coba lagi.';
    } elseif (!is_string($profileAction) || $profileAction !== 'save_profile') {
        $errorMessage = 'Permintaan perubahan profil tidak valid. Silakan coba kembali.';
    } elseif (!is_string($rawPhone)
        || strlen($rawPhone) > 20
        || ($phoneValue !== ''
            && (preg_match('/\A[0-9+().\- ]{6,20}\z/', $phoneValue) !== 1 || $phoneDigits < 6))) {
        $errorMessage = 'Nomor HP opsional. Jika diisi, masukkan 6–20 karakter dengan sedikitnya 6 angka.';
    } elseif (!is_string($rawAddress) || preg_match('/\A.{0,1000}\z/us', $rawAddress) !== 1) {
        $errorMessage = 'Alamat domisili opsional dan maksimal 1.000 karakter.';
    } else {
        $transactionStarted = false;
        try {
            if (!$koneksi->begin_transaction()) {
                throw new RuntimeException('Profile update transaction could not be started.');
            }
            $transactionStarted = true;

            $storedPhone = $phoneValue === '' ? null : $phoneValue;
            $storedAddress = $addressValue === '' ? null : $addressValue;
            $accountId = (int) $account['id'];
            profil_saya_save_account_field($koneksi, $accountId, 'no_hp', $storedPhone);
            profil_saya_save_account_field($koneksi, $accountId, 'alamat_domisili', $storedAddress);
            if (!$koneksi->commit()) {
                throw new RuntimeException('Profile update transaction could not be committed.');
            }
            $transactionStarted = false;

            $_SESSION['masyarakat_profile_flash'] = [
                'type' => 'success',
                'message' => 'Perubahan profil berhasil disimpan.',
            ];
            header('Location: profil_saya.php', true, 303);
            exit;
        } catch (Throwable $exception) {
            if ($transactionStarted) {
                $koneksi->rollback();
            }
            error_log('Community profile update failed: ' . $exception->getMessage());
            $errorMessage = 'Perubahan profil belum dapat disimpan saat ini. Periksa kembali lalu coba lagi.';
        }
    }
}

$suratHistory = [];
$suratHistoryError = false;
$historyStatement = null;
try {
    $historyStatement = $koneksi->prepare(
        'SELECT id, jenis_surat, tanggal, status
        FROM surat
        WHERE akun_masyarakat_id = ?
        ORDER BY tanggal DESC, id DESC'
    );
    if (!$historyStatement) {
        throw new RuntimeException('Community surat history query could not be prepared.');
    }
    if (!$historyStatement->bind_param('i', $account['id']) || !$historyStatement->execute()) {
        throw new RuntimeException('Community surat history query could not be executed.');
    }
    $historyResult = $historyStatement->get_result();
    if (!$historyResult) {
        throw new RuntimeException('Community surat history results could not be read.');
    }
    $suratHistory = $historyResult->fetch_all(MYSQLI_ASSOC);
} catch (Throwable $exception) {
    error_log('Community surat history could not be loaded: ' . $exception->getMessage());
    $suratHistoryError = true;
} finally {
    if ($historyStatement instanceof mysqli_stmt) {
        $historyStatement->close();
    }
}

$pictureUrl = masyarakat_google_picture_url($account['google_picture'] ?? null);
$displayName = trim((string) $account['nama_lengkap']);
if ($displayName === '') {
    $displayName = (string) $account['email'];
}
$initial = mb_strtoupper(mb_substr($displayName, 0, 1, 'UTF-8'), 'UTF-8');
$createdAt = strtotime((string) $account['created_at']);
$createdAtLabel = $createdAt === false ? 'Tidak tersedia' : date('d M Y', $createdAt);
$accountStatus = [
    'pending' => 'Menunggu persetujuan',
    'approved' => 'Aktif',
    'rejected' => 'Belum disetujui',
][$account['status']] ?? 'Status tidak diketahui';
$phoneIsComplete = trim((string) ($account['no_hp'] ?? '')) !== '';
$addressIsComplete = trim((string) ($account['alamat_domisili'] ?? '')) !== '';
$profileComplete = $phoneIsComplete && $addressIsComplete;
$csrfToken = masyarakat_csrf_token();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil Saya - Desa Pemayahan</title>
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
        <div class="mb-7">
            <p class="text-xs font-extrabold uppercase tracking-[0.2em] text-amber-700">Akun Masyarakat</p>
            <h1 class="mt-2 text-3xl font-black tracking-tight text-slate-950">Profil Saya</h1>
            <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-600">Lihat informasi akun dan perbarui nomor HP serta alamat domisili untuk layanan desa.</p>
        </div>

        <?php if (is_array($flash) && isset($flash['message'])): ?>
            <div role="status" class="mb-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-semibold text-amber-950">
                <?php echo profil_saya_escape((string) $flash['message']); ?>
            </div>
        <?php endif; ?>
        <?php if ($errorMessage !== ''): ?>
            <div role="alert" class="mb-5 rounded-xl border border-red-200 bg-white px-4 py-3 text-sm font-semibold text-red-800">
                <?php echo profil_saya_escape($errorMessage); ?>
            </div>
        <?php endif; ?>

        <div class="grid gap-6 lg:grid-cols-[minmax(0,1.3fr)_minmax(18rem,.7fr)]">
            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
                <div class="flex flex-col gap-5 border-b border-slate-100 pb-6 sm:flex-row sm:items-center">
                    <?php if ($pictureUrl !== null): ?>
                        <img src="<?php echo profil_saya_escape($pictureUrl); ?>" alt="" referrerpolicy="no-referrer" class="h-20 w-20 rounded-2xl border border-slate-200 object-cover">
                    <?php else: ?>
                        <span aria-hidden="true" class="grid h-20 w-20 place-items-center rounded-2xl bg-amber-100 text-3xl font-black text-slate-900">
                            <?php echo profil_saya_escape($initial); ?>
                        </span>
                    <?php endif; ?>
                    <div class="min-w-0">
                        <h2 class="break-words text-xl font-black text-slate-950"><?php echo profil_saya_escape($displayName); ?></h2>
                        <p class="mt-1 break-all text-sm text-slate-600"><?php echo profil_saya_escape((string) $account['email']); ?></p>
                        <span class="mt-3 inline-flex rounded-full border border-amber-200 bg-amber-50 px-3 py-1 text-xs font-bold text-amber-900">
                            <?php echo profil_saya_escape($accountStatus); ?>
                        </span>
                    </div>
                </div>

                <dl class="grid gap-5 py-6 sm:grid-cols-2">
                    <div>
                        <dt class="text-xs font-bold uppercase tracking-wider text-slate-500">Nama lengkap</dt>
                        <dd class="mt-1 break-words text-sm font-semibold text-slate-900"><?php echo profil_saya_escape($displayName); ?></dd>
                    </div>
                    <div>
                        <dt class="text-xs font-bold uppercase tracking-wider text-slate-500">Email akun</dt>
                        <dd class="mt-1 break-all text-sm font-semibold text-slate-900"><?php echo profil_saya_escape((string) $account['email']); ?></dd>
                    </div>
                    <div>
                        <dt class="text-xs font-bold uppercase tracking-wider text-slate-500">Terdaftar sejak</dt>
                        <dd class="mt-1 text-sm font-semibold text-slate-900"><?php echo profil_saya_escape($createdAtLabel); ?></dd>
                    </div>
                    <div>
                        <dt class="text-xs font-bold uppercase tracking-wider text-slate-500">Nomor HP</dt>
                        <dd class="mt-1 break-words text-sm font-semibold text-slate-900">
                            <?php echo $phoneIsComplete ? profil_saya_escape((string) $account['no_hp']) : 'Belum dilengkapi'; ?>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs font-bold uppercase tracking-wider text-slate-500">Alamat domisili</dt>
                        <dd class="mt-1 break-words text-sm font-semibold text-slate-900">
                            <?php echo $addressIsComplete ? nl2br(profil_saya_escape((string) $account['alamat_domisili'])) : 'Belum dilengkapi'; ?>
                        </dd>
                    </div>
                    <div class="sm:col-span-2 flex flex-col gap-3 border-t border-slate-100 pt-5 sm:flex-row sm:items-center sm:justify-between">
                        <?php if ($profileComplete): ?>
                            <span class="inline-flex w-fit rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1 text-xs font-bold text-emerald-800">Profil Lengkap</span>
                        <?php else: ?>
                            <span class="inline-flex w-fit rounded-full border border-amber-200 bg-amber-50 px-3 py-1 text-xs font-bold text-amber-900">Profil belum lengkap</span>
                        <?php endif; ?>
                        <button id="edit-profile-button" type="button" aria-controls="edit-profile-form" aria-expanded="<?php echo $showEditForm ? 'true' : 'false'; ?>" class="rounded-xl bg-amber-500 px-5 py-3 text-sm font-extrabold text-slate-950 transition hover:bg-amber-400">
                            Edit Profil
                        </button>
                    </div>
                </dl>

                <form id="edit-profile-form" method="POST" action="profil_saya.php" class="border-t border-slate-100 pt-6" <?php echo $showEditForm ? '' : 'hidden'; ?>>
                    <input type="hidden" name="csrf_token" value="<?php echo profil_saya_escape($csrfToken); ?>">
                    <input type="hidden" name="profile_action" value="save_profile">
                    <p class="text-xs leading-5 text-slate-500">Nama dan email tetap mengikuti data akun dan tidak dapat diubah di sini.</p>
                    <div class="mt-4">
                        <label for="no_hp" class="block text-sm font-extrabold text-slate-900">Nomor HP</label>
                        <input id="no_hp" name="no_hp" type="tel" inputmode="tel" autocomplete="tel" maxlength="20" value="<?php echo profil_saya_escape($phoneValue); ?>" data-original-value="<?php echo profil_saya_escape((string) ($account['no_hp'] ?? '')); ?>" placeholder="Contoh: 081234567890" class="mt-2 w-full rounded-xl border border-slate-300 bg-slate-50 px-4 py-3 text-sm outline-none transition focus:border-amber-500 focus:ring-4 focus:ring-amber-500/15">
                    </div>
                    <div class="mt-4">
                        <label for="alamat_domisili" class="block text-sm font-extrabold text-slate-900">Alamat Domisili</label>
                        <p class="mt-1 text-xs leading-5 text-slate-500">Opsional, maksimal 1.000 karakter.</p>
                        <textarea id="alamat_domisili" name="alamat_domisili" rows="4" maxlength="1000" data-original-value="<?php echo profil_saya_escape((string) ($account['alamat_domisili'] ?? '')); ?>" placeholder="Contoh: Dusun ..., RT ..., RW ..., Desa Pemayahan." class="mt-2 w-full rounded-xl border border-slate-300 bg-slate-50 px-4 py-3 text-sm outline-none transition focus:border-amber-500 focus:ring-4 focus:ring-amber-500/15"><?php echo profil_saya_escape($addressValue); ?></textarea>
                    </div>
                    <div class="mt-5 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                        <button id="cancel-edit-profile" type="button" class="rounded-xl border border-slate-300 px-5 py-3 text-sm font-bold text-slate-700 transition hover:bg-slate-100">Batal</button>
                        <button type="submit" class="rounded-xl bg-amber-500 px-5 py-3 text-sm font-extrabold text-slate-950 transition hover:bg-amber-400">Simpan Perubahan</button>
                    </div>
                </form>
            </section>

            <aside class="rounded-2xl border border-slate-200 bg-slate-950 p-6 text-white shadow-sm sm:p-7">
                <p class="text-xs font-extrabold uppercase tracking-[0.18em] text-amber-400">Ringkasan akun</p>
                <h2 class="mt-3 text-lg font-black">Akun Masyarakat</h2>
                <p class="mt-2 text-sm leading-6 text-slate-300">Profil ini terhubung ke akun yang sedang masuk. Riwayat dan notifikasi hanya memuat layanan milik akun ini.</p>
                <a href="riwayat_layanan.php" class="mt-6 inline-flex rounded-xl border border-white/20 px-4 py-3 text-xs font-extrabold text-white transition hover:border-amber-400 hover:text-amber-300">Lihat riwayat layanan</a>
            </aside>
        </div>

        <section class="mt-8 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-6 py-5 sm:px-8">
                <p class="text-xs font-extrabold uppercase tracking-[0.18em] text-amber-700">Layanan Surat Online</p>
                <h2 class="mt-2 text-xl font-black text-slate-950">Riwayat Bukti Pengajuan Surat</h2>
                <p class="mt-1 text-sm text-slate-600">Daftar pengajuan surat pada akun ini, termasuk bukti yang belum pernah dicetak.</p>
            </div>

            <?php if ($suratHistoryError): ?>
                <div role="alert" class="m-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800">
                    Riwayat pengajuan surat belum dapat dimuat saat ini. Silakan coba kembali.
                </div>
            <?php elseif ($suratHistory === []): ?>
                <p class="px-6 py-8 text-center text-sm text-slate-500 sm:px-8">Belum ada pengajuan surat pada akun ini.</p>
            <?php else: ?>
                <div class="divide-y divide-slate-100">
                    <?php foreach ($suratHistory as $surat): ?>
                        <?php
                        $ticketNumber = sprintf('PMY-SRT-%06d', (int) $surat['id']);
                        $submittedAt = strtotime((string) ($surat['tanggal'] ?? ''));
                        $submittedAtLabel = $submittedAt === false
                            ? 'Tanggal tidak tersedia'
                            : date('d M Y, H:i', $submittedAt);
                        $status = is_string($surat['status'] ?? null) && $surat['status'] !== ''
                            ? $surat['status']
                            : 'Status tidak tersedia';
                        $statusClass = [
                            'Pending' => 'border-amber-200 bg-amber-50 text-amber-900',
                            'Diproses' => 'border-blue-200 bg-blue-50 text-blue-900',
                            'Selesai' => 'border-emerald-200 bg-emerald-50 text-emerald-900',
                        ][$status] ?? 'border-slate-200 bg-slate-100 text-slate-700';
                        ?>
                        <article class="flex flex-col gap-4 px-6 py-5 sm:flex-row sm:items-center sm:justify-between sm:px-8">
                            <div class="min-w-0">
                                <h3 class="break-words font-extrabold text-slate-900"><?php echo profil_saya_escape((string) $surat['jenis_surat']); ?></h3>
                                <p class="mt-1 text-xs text-slate-500">
                                    <span class="font-bold text-slate-700"><?php echo profil_saya_escape($ticketNumber); ?></span>
                                    <span aria-hidden="true"> · </span>
                                    <?php echo profil_saya_escape($submittedAtLabel); ?>
                                </p>
                            </div>
                            <div class="flex flex-wrap items-center gap-3">
                                <span class="rounded-full border px-3 py-1 text-xs font-extrabold <?php echo $statusClass; ?>">
                                    <?php echo profil_saya_escape($status); ?>
                                </span>
                                <a href="bukti-surat.php?id=<?php echo (int) $surat['id']; ?>" class="inline-flex min-h-10 items-center justify-center rounded-xl bg-amber-500 px-4 py-2 text-xs font-extrabold text-slate-950 transition hover:bg-amber-400">
                                    Lihat Bukti
                                </a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <?php if (!$profileComplete && !$showEditForm): ?>
        <dialog id="profile-reminder" aria-labelledby="profile-reminder-title" aria-describedby="profile-reminder-description" class="w-[calc(100%-2rem)] max-w-lg rounded-2xl border border-slate-200 bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-slate-950/60">
            <div class="p-6 sm:p-8">
                <p class="text-xs font-extrabold uppercase tracking-[0.18em] text-amber-700">Akun Masyarakat</p>
                <h2 id="profile-reminder-title" class="mt-2 text-2xl font-black">Lengkapi Profil Anda</h2>
                <p id="profile-reminder-description" class="mt-3 text-sm leading-6 text-slate-600">Lengkapi informasi profil Anda untuk memudahkan proses pelayanan administrasi Desa Pemayahan.</p>
                <div class="mt-5 rounded-xl border border-amber-200 bg-amber-50 p-4">
                    <p class="text-sm font-bold text-amber-950">Data yang belum dilengkapi:</p>
                    <ul class="mt-2 list-inside list-disc space-y-1 text-sm text-amber-900">
                        <?php if (!$phoneIsComplete): ?>
                            <li>Nomor HP belum diisi.</li>
                        <?php endif; ?>
                        <?php if (!$addressIsComplete): ?>
                            <li>Alamat domisili belum diisi.</li>
                        <?php endif; ?>
                    </ul>
                </div>
                <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <button id="profile-reminder-later" type="button" class="rounded-xl border border-slate-300 px-5 py-3 text-sm font-bold text-slate-700 transition hover:bg-slate-100">Nanti Saja</button>
                    <button id="profile-reminder-edit" type="button" class="rounded-xl bg-amber-500 px-5 py-3 text-sm font-extrabold text-slate-950 transition hover:bg-amber-400">Lengkapi Sekarang</button>
                </div>
            </div>
        </dialog>
    <?php endif; ?>

    <script>
        (() => {
            const editButton = document.getElementById('edit-profile-button');
            const editForm = document.getElementById('edit-profile-form');
            const cancelButton = document.getElementById('cancel-edit-profile');
            const openEditForm = () => {
                if (!editButton || !editForm) {
                    return;
                }
                editForm.hidden = false;
                editButton.setAttribute('aria-expanded', 'true');
                editForm.scrollIntoView({ behavior: 'smooth', block: 'center' });
                editForm.querySelector('input:not([type="hidden"])').focus();
            };

            if (editButton && editForm) {
                editButton.addEventListener('click', openEditForm);
            }
            if (cancelButton && editButton && editForm) {
                cancelButton.addEventListener('click', () => {
                    editForm.querySelectorAll('[data-original-value]').forEach((field) => {
                        field.value = field.dataset.originalValue;
                    });
                    editForm.hidden = true;
                    editButton.setAttribute('aria-expanded', 'false');
                    editButton.focus();
                });
            }
            if (editForm && !editForm.hidden) {
                editForm.querySelector('input:not([type="hidden"])').focus();
            }

            const reminder = document.getElementById('profile-reminder');
            if (reminder) {
                const dismissalKey = 'pemayahan-profile-reminder-<?php echo (int) $account['id']; ?>';
                const dismissReminder = () => {
                    sessionStorage.setItem(dismissalKey, '1');
                    reminder.close();
                };
                document.getElementById('profile-reminder-later').addEventListener('click', dismissReminder);
                document.getElementById('profile-reminder-edit').addEventListener('click', () => {
                    dismissReminder();
                    openEditForm();
                });
                reminder.addEventListener('cancel', () => {
                    sessionStorage.setItem(dismissalKey, '1');
                });

                if (sessionStorage.getItem(dismissalKey) !== '1') {
                    reminder.showModal();
                }
            }
        })();
    </script>
</body>
</html>
