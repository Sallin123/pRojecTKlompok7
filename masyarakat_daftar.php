<?php
require_once __DIR__ . '/masyarakat_auth.php';
require_once __DIR__ . '/admin/auth.php';
require_once __DIR__ . '/koneksi.php';

function masyarakat_daftar_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

$namaLengkap = '';
$email = '';
$errorMessage = '';
$csrfToken = masyarakat_csrf_token();

if (admin_is_authenticated()) {
    header('Location: admin/index.php');
    exit;
}
if (masyarakat_is_authenticated()) {
    header('Location: profil_saya.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    $rawNamaLengkap = $_POST['nama_lengkap'] ?? '';
    $rawEmail = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    $namaLengkap = is_string($rawNamaLengkap) ? trim($rawNamaLengkap) : '';
    $email = is_string($rawEmail) ? strtolower(trim($rawEmail)) : '';

    if (!masyarakat_csrf_is_valid($submittedToken)) {
        $errorMessage = 'Sesi formulir tidak valid. Muat ulang halaman dan coba lagi.';
    } elseif (!is_string($rawNamaLengkap) || !is_string($rawEmail) || !is_string($password)) {
        $errorMessage = 'Data pendaftaran tidak valid.';
    } elseif ($namaLengkap === '' || mb_strlen($namaLengkap, 'UTF-8') > 100) {
        $errorMessage = 'Nama lengkap wajib diisi dan maksimal 100 karakter.';
    } elseif (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $errorMessage = 'Masukkan alamat email yang valid.';
    } elseif ($password === '') {
        $errorMessage = 'Password wajib diisi.';
    } else {
        try {
            $normalizedPassword = base64_encode(hash('sha384', $password, true));
            $passwordHash = password_hash($normalizedPassword, PASSWORD_DEFAULT);
            if (!is_string($passwordHash)) {
                throw new RuntimeException('Password hashing failed.');
            }

            $statement = $koneksi->prepare(
                'INSERT INTO akun_masyarakat (nama_lengkap, email, password_hash, status) VALUES (?, ?, ?, ?)'
            );
            if (!$statement) {
                throw new RuntimeException('Registration statement could not be prepared.');
            }
            $status = 'pending';
            if (!$statement->bind_param('ssss', $namaLengkap, $email, $passwordHash, $status) || !$statement->execute()) {
                $statement->close();
                throw new RuntimeException('Registration statement could not be executed.');
            }
            $statement->close();

            header('Location: login.php?registered=1');
            exit;
        } catch (mysqli_sql_exception $exception) {
            if ((int) $exception->getCode() === 1062) {
                $errorMessage = 'Alamat email tidak dapat digunakan. Silakan masuk atau hubungi admin.';
            } else {
                error_log('Community account registration failed: ' . $exception->getMessage());
                $errorMessage = 'Pendaftaran belum dapat diproses. Silakan coba kembali nanti.';
            }
        } catch (Throwable $exception) {
            error_log('Community account registration failed: ' . $exception->getMessage());
            $errorMessage = 'Pendaftaran belum dapat diproses. Silakan coba kembali nanti.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Akun Masyarakat - Desa Pemayahan</title>
    <link rel="stylesheet" href="assets/css/login.css?v=20261130-auth-consistent">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body class="login-page">
    <main class="login-layout">
        <?php require __DIR__ . '/includes/auth_visual.php'; ?>
        <section class="login-main">
            <div class="login-card">
                <div class="login-card-content">
                    <header class="login-heading">
                        <p class="login-label">AKUN DESA</p>
                        <h2>Registrasi</h2>
                        <p class="login-description">Masukkan nama lengkap, email, dan buat password akun Anda.</p>
                    </header>
                <?php if ($errorMessage !== ''): ?>
                    <div role="alert" class="login-message login-message-error"><?php echo masyarakat_daftar_escape($errorMessage); ?></div>
                <?php endif; ?>
                <form method="POST" action="masyarakat_daftar.php" class="login-form">
                    <input type="hidden" name="csrf_token" value="<?php echo masyarakat_daftar_escape($csrfToken); ?>">
                    <div class="login-fields">
                        <div class="login-field">
                            <label for="nama_lengkap">Nama Lengkap</label>
                            <input id="nama_lengkap" name="nama_lengkap" type="text" autocomplete="name" required maxlength="100" value="<?php echo masyarakat_daftar_escape($namaLengkap); ?>" placeholder="Masukkan nama lengkap Anda" class="login-input">
                        </div>
                        <div class="login-field">
                            <label for="email">Email</label>
                            <input id="email" name="email" type="email" autocomplete="email" required maxlength="254" value="<?php echo masyarakat_daftar_escape($email); ?>" placeholder="Masukkan email Anda" class="login-input">
                        </div>
                        <div class="login-field">
                            <label for="password">Password</label>
                            <div class="login-password-wrap">
                                <input id="password" name="password" type="password" autocomplete="new-password" required placeholder="Buat password Anda" class="login-input login-input-password">
                                <button type="button" id="toggle-password" class="login-password-toggle" aria-label="Tampilkan password" aria-pressed="false">Lihat</button>
                            </div>
                        </div>
                        <button type="submit" class="login-submit">
                            <span>Daftar</span>
                        </button>
                    </div>
                    <p class="login-register">Sudah punya akun? <a href="login.php">Masuk</a></p>
                    <a href="index.php" class="login-back-link">Kembali ke website publik</a>
                </form>
                </div>
            </div>
        </section>
    </main>
    <script>
        const passwordInput = document.getElementById('password');
        const togglePassword = document.getElementById('toggle-password');
        togglePassword.addEventListener('click', function () {
            const isHidden = passwordInput.type === 'password';
            passwordInput.type = isHidden ? 'text' : 'password';
            togglePassword.textContent = isHidden ? 'Sembunyikan' : 'Lihat';
            togglePassword.setAttribute('aria-label', isHidden ? 'Sembunyikan password' : 'Tampilkan password');
            togglePassword.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
        });
    </script>
</body>
</html>
