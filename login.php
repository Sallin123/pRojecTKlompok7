<?php
require_once __DIR__ . '/masyarakat_auth.php';
require_once __DIR__ . '/admin/auth.php';
require_once __DIR__ . '/koneksi.php';
require_once __DIR__ . '/surat_draft.php';

$googleConfigFile = __DIR__ . '/config/google.php';
$googleClientId = is_file($googleConfigFile) ? require $googleConfigFile : '';
$googleClientId = is_string($googleClientId) ? trim($googleClientId) : '';

$identifier = '';
$error = '';
$notice = ($_GET['registered'] ?? '') === '1'
    ? 'Pendaftaran diterima. Akun menunggu persetujuan admin; masuk untuk melihat statusnya.'
    : '';
$returnTo = masyarakat_safe_return_path($_GET['next'] ?? null);
$csrfToken = masyarakat_csrf_token();

function login_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function login_verify_password(string $password, string $passwordHash): bool
{
    if (password_verify($password, $passwordHash)) {
        return true;
    }

    $normalizedPassword = base64_encode(hash('sha384', $password, true));
    return password_verify($normalizedPassword, $passwordHash);
}

function login_is_locked(): bool
{
    $until = $_SESSION['login_locked_until'] ?? 0;
    return is_int($until) && $until > time();
}

function login_failed_attempt(): void
{
    $count = (isset($_SESSION['login_attempts']) && is_int($_SESSION['login_attempts']))
        ? $_SESSION['login_attempts'] + 1
        : 1;
    $_SESSION['login_attempts'] = $count;
    if ($count >= 5) {
        $_SESSION['login_locked_until'] = time() + 900;
    }
}

function login_clear_attempts(): void
{
    unset($_SESSION['login_attempts'], $_SESSION['login_locked_until']);
}

function login_establish_user_session(string $role, ?int $accountId = null, ?string $adminUsername = null, bool $remember = false): void
{
    session_regenerate_id(true);
    unset($_SESSION['masyarakat_account_id'], $_SESSION['admin_username']);
    $_SESSION['auth_role'] = $role;

    if ($role === 'masyarakat' && $accountId !== null) {
        $_SESSION['masyarakat_account_id'] = $accountId;
    } elseif ($role === 'admin' && $adminUsername !== null) {
        $_SESSION['admin_username'] = $adminUsername;
    }

    if ($remember) {
        $params = session_get_cookie_params();
        setcookie(session_name(), session_id(), [
            'expires' => time() + 2592000,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }

    unset($_SESSION['masyarakat_csrf_token'], $_SESSION['admin_csrf_token']);
    $_SESSION['masyarakat_csrf_token'] = bin2hex(random_bytes(32));
    login_clear_attempts();
}

function login_verify_google_token(string $idToken, string $clientId): ?array
{
    $url = 'https://oauth2.googleapis.com/tokeninfo?id_token=' . rawurlencode($idToken);
    $json = null;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);
        $json = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($status !== 200 || !is_string($json)) {
            return null;
        }
    } elseif (ini_get('allow_url_fopen')) {
        $response = @file_get_contents($url);
        $json = is_string($response) ? $response : null;
    }

    if (!is_string($json) || $json === '') {
        return null;
    }
    $payload = json_decode($json, true);
    if (!is_array($payload)) {
        return null;
    }

    $issuer = (string) ($payload['iss'] ?? '');
    $audience = (string) ($payload['aud'] ?? '');
    $expiresAt = (int) ($payload['exp'] ?? 0);
    $subject = (string) ($payload['sub'] ?? '');
    $email = strtolower(trim((string) ($payload['email'] ?? '')));
    $emailVerified = filter_var($payload['email_verified'] ?? false, FILTER_VALIDATE_BOOL);

    if ($issuer !== 'accounts.google.com' && $issuer !== 'https://accounts.google.com') {
        return null;
    }
    if ($audience !== $clientId || $expiresAt < time() || $subject === '' || $email === '') {
        return null;
    }
    if ($emailVerified !== true || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        return null;
    }

    $picture = masyarakat_google_picture_url($payload['picture'] ?? null);

    return [
        'sub' => $subject,
        'email' => $email,
        'name' => trim((string) ($payload['name'] ?? '')),
        'picture' => $picture,
    ];
}

if (masyarakat_is_authenticated()) {
    try {
        $account = masyarakat_current_account($koneksi);
        if ($account !== null) {
            if ($returnTo !== null) {
                header('Location: ' . $returnTo);
                exit;
            }
            header('Location: profil_saya.php');
            exit;
        }
    } catch (Throwable $exception) {
        error_log('Community account redirect lookup failed: ' . $exception->getMessage());
    }
}
if (admin_is_authenticated()) {
    header('Location: admin/index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (login_is_locked()) {
        $error = 'Terlalu banyak percobaan gagal. Coba kembali sekitar 15 menit.';
    } else {
        $submittedToken = $_POST['csrf_token'] ?? '';
        if (!is_string($submittedToken) || !hash_equals($csrfToken, $submittedToken)) {
            $error = 'Sesi formulir tidak valid. Muat ulang halaman dan coba lagi.';
        } elseif (isset($_POST['google_credential'])) {
            $credential = $_POST['google_credential'];
            if ($googleClientId === '' || !is_string($credential) || $credential === '') {
                $error = 'Login Google belum dikonfigurasi. Hubungi pengelola website.';
            } else {
                $googleAccount = login_verify_google_token($credential, $googleClientId);
                if ($googleAccount === null) {
                    login_failed_attempt();
                    $error = 'Verifikasi akun Google gagal atau sudah kedaluwarsa.';
                } else {
                    try {
                        $email = $googleAccount['email'];
                        $subject = $googleAccount['sub'];
                        $name = $googleAccount['name'] !== '' ? $googleAccount['name'] : 'Pengguna Google';
                        $googlePicture = $googleAccount['picture'];

                        $statement = $koneksi->prepare(
                            'SELECT id, email, status FROM akun_masyarakat WHERE google_subject = ? LIMIT 1'
                        );
                        $statement->bind_param('s', $subject);
                        $statement->execute();
                        $statement->bind_result($accountId, $accountEmail, $accountStatus);
                        $googleFound = $statement->fetch();
                        $statement->close();

                        if ($googleFound !== true) {
                            $statement = $koneksi->prepare(
                                'SELECT id, email, status, google_subject FROM akun_masyarakat WHERE email = ? LIMIT 1'
                            );
                            $statement->bind_param('s', $email);
                            $statement->execute();
                            $statement->bind_result($accountId, $accountEmail, $accountStatus, $linkedGoogleSubject);
                            $emailFound = $statement->fetch();
                            $statement->close();

                            if ($emailFound === true) {
                                if (is_string($linkedGoogleSubject) && $linkedGoogleSubject !== '' && $linkedGoogleSubject !== $subject) {
                                    throw new RuntimeException('Email is already linked to another Google account.');
                                }
                                $statement = $koneksi->prepare(
                                    'UPDATE akun_masyarakat SET google_subject = ?, google_email = ?, google_linked_at = CURRENT_TIMESTAMP WHERE id = ?'
                                );
                                $statement->bind_param('ssi', $subject, $email, $accountId);
                                $statement->execute();
                                $statement->close();
                            } else {
                                $randomPassword = bin2hex(random_bytes(32));
                                $passwordHash = password_hash($randomPassword, PASSWORD_DEFAULT);
                                $approved = 'approved';
                                $statement = $koneksi->prepare(
                                    'INSERT INTO akun_masyarakat (nama_lengkap, email, password_hash, status, google_subject, google_email, google_linked_at) VALUES (?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)'
                                );
                                $statement->bind_param('ssssss', $name, $email, $passwordHash, $approved, $subject, $email);
                                $statement->execute();
                                $accountId = $koneksi->insert_id;
                                $accountStatus = 'approved';
                                $statement->close();
                            }
                        }

                        if ($googlePicture !== null) {
                            try {
                                $statement = $koneksi->prepare(
                                    'UPDATE akun_masyarakat SET google_picture = ? WHERE id = ?'
                                );
                                if (!$statement) {
                                    error_log('Google profile picture update could not be prepared.');
                                } else {
                                    try {
                                        if (!$statement->bind_param('si', $googlePicture, $accountId)
                                            || !$statement->execute()) {
                                            error_log('Google profile picture update could not be executed.');
                                        }
                                    } finally {
                                        $statement->close();
                                    }
                                }
                            } catch (mysqli_sql_exception $pictureException) {
                                error_log('Google profile picture update failed: ' . $pictureException->getMessage());
                            }
                        }

                        login_establish_user_session('masyarakat', (int) $accountId);
                        if ($returnTo !== null) {
                            header('Location: ' . $returnTo);
                            exit;
                        }
                        if ($accountStatus === 'approved' && surat_draft_get() !== null) {
                            header('Location: surat.php?confirm=1');
                            exit;
                        }
                        header('Location: profil_saya.php');
                        exit;
                    } catch (Throwable $exception) {
                        error_log('Google account login failed: ' . $exception->getMessage());
                        $error = 'Login Google belum dapat diproses. Silakan coba kembali nanti.';
                    }
                }
            }
        } else {
            $rawIdentifier = $_POST['email'] ?? '';
            $password = $_POST['password'] ?? '';
            $remember = ($_POST['remember'] ?? '') === '1';
            $identifier = is_string($rawIdentifier) ? trim($rawIdentifier) : '';

            if (!is_string($password) || $identifier === '' || $password === '') {
                login_failed_attempt();
                $error = 'Email dan password tidak valid.';
            } else {
                try {
                    $adminFound = false;
                    $adminUsername = '';
                    $adminPasswordHash = '';
                    $adminStatement = $koneksi->prepare(
                        'SELECT username, password FROM admin WHERE username = ? LIMIT 1'
                    );
                    $adminStatement->bind_param('s', $identifier);
                    $adminStatement->execute();
                    $adminStatement->bind_result($adminUsername, $adminPasswordHash);
                    $adminFound = $adminStatement->fetch();
                    $adminStatement->close();

                    if ($adminFound === true && password_verify($password, (string) $adminPasswordHash)) {
                        login_establish_user_session('admin', null, $adminUsername, $remember);
                        header('Location: admin/index.php');
                        exit;
                    }

                    $communityEmail = strtolower($identifier);
                    $communityFound = false;
                    $communityId = 0;
                    $communityHash = '';
                    $communityStatus = '';
                    $communityStatement = $koneksi->prepare(
                        'SELECT id, password_hash, status FROM akun_masyarakat WHERE email = ? LIMIT 1'
                    );
                    $communityStatement->bind_param('s', $communityEmail);
                    $communityStatement->execute();
                    $communityStatement->bind_result($communityId, $communityHash, $communityStatus);
                    $communityFound = $communityStatement->fetch();
                    $communityStatement->close();

                    if ($communityFound === true && login_verify_password($password, (string) $communityHash)) {
                        masyarakat_establish_session((int) $communityId);
                        login_establish_user_session('masyarakat', (int) $communityId, null, $remember);
                        if ($returnTo !== null) {
                            header('Location: ' . $returnTo);
                            exit;
                        }
                        if ($communityStatus === 'approved' && surat_draft_get() !== null) {
                            header('Location: surat.php?confirm=1');
                            exit;
                        }
                        header('Location: profil_saya.php');
                        exit;
                    }

                    login_failed_attempt();
                    $error = 'Email atau password tidak sesuai.';
                } catch (Throwable $exception) {
                    error_log('Unified login failed: ' . $exception->getMessage());
                    $error = 'Login belum dapat diproses. Silakan coba kembali nanti.';
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Desa Pemayahan</title>
    <link rel="stylesheet" href="assets/css/login.css?v=20261130-satpam-loading-fix1">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body class="login-page">
    <main class="login-layout">
        <section class="login-visual-panel" aria-label="Portal Desa Pemayahan">
            <div class="login-visual-glow login-visual-glow-one" aria-hidden="true"></div>
            <div class="login-visual-glow login-visual-glow-two" aria-hidden="true"></div>
            <a href="index.php" class="login-brand" aria-label="Kembali ke website Desa Pemayahan">
                <span class="login-brand-mark" aria-hidden="true">D</span>
                <span class="login-brand-copy">
                    <span class="login-brand-name">DESA <span>PEMAYAHAN</span></span>
                    <span class="login-brand-caption">PORTAL LAYANAN DESA</span>
                </span>
            </a>
            <div class="login-visual-content">
                <div class="login-visual-art" aria-hidden="true">
                    <svg class="login-village-illustration" viewBox="0 0 640 440" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <defs>
                            <linearGradient id="illustration-sky" x1="320" y1="0" x2="320" y2="440" gradientUnits="userSpaceOnUse">
                                <stop stop-color="#213C5C"/>
                                <stop offset="1" stop-color="#10253E"/>
                            </linearGradient>
                            <linearGradient id="illustration-road" x1="320" y1="235" x2="320" y2="440" gradientUnits="userSpaceOnUse">
                                <stop stop-color="#FBBF24"/>
                                <stop offset="1" stop-color="#F59E0B"/>
                            </linearGradient>
                        </defs>
                        <rect x="28" y="24" width="584" height="388" rx="34" fill="url(#illustration-sky)" stroke="#66809D" stroke-opacity=".38"/>
                        <circle cx="488" cy="104" r="44" fill="#F59E0B"/>
                        <circle cx="488" cy="104" r="59" stroke="#F59E0B" stroke-opacity=".2" stroke-width="2"/>
                        <path d="M28 257C113 202 186 219 257 262C337 310 419 183 612 236V412H28V257Z" fill="#243E5C"/>
                        <path d="M28 296C116 258 201 275 279 311C381 357 467 242 612 277V412H28V296Z" fill="#304B69"/>
                        <path d="M261 412C294 351 313 316 311 277C309 244 290 222 273 204L302 190C335 219 352 251 350 286C348 331 331 370 318 412H261Z" fill="url(#illustration-road)" fill-opacity=".92"/>
                        <path d="M279 412C306 360 323 323 323 285" stroke="#FFF7E6" stroke-opacity=".78" stroke-width="3" stroke-dasharray="10 13"/>
                        <g>
                            <path d="M108 233L166 192L224 233V302H108V233Z" fill="#F8FAFC"/>
                            <path d="M97 235L166 184L235 235H216L166 199L116 235H97Z" fill="#F59E0B"/>
                            <rect x="126" y="247" width="21" height="25" rx="3" fill="#D9E2EC"/>
                            <rect x="184" y="247" width="21" height="25" rx="3" fill="#D9E2EC"/>
                            <rect x="156" y="260" width="20" height="42" rx="4" fill="#24364B"/>
                        </g>
                        <g>
                            <path d="M371 237L421 202L471 237V296H371V237Z" fill="#E8EEF5"/>
                            <path d="M361 239L421 194L481 239H464L421 207L378 239H361Z" fill="#D8A34B"/>
                            <rect x="387" y="249" width="19" height="21" rx="3" fill="#C5D2E0"/>
                            <rect x="437" y="249" width="19" height="21" rx="3" fill="#C5D2E0"/>
                            <rect x="414" y="259" width="15" height="37" rx="4" fill="#263B54"/>
                        </g>
                        <g>
                            <path d="M266 218V156H374V218" stroke="#DCE5EF" stroke-width="8" stroke-linecap="round"/>
                            <path d="M250 160L320 112L390 160H250Z" fill="#F59E0B"/>
                            <rect x="278" y="167" width="84" height="62" rx="6" fill="#F8FAFC"/>
                            <rect x="290" y="180" width="18" height="20" rx="3" fill="#B7C7D8"/>
                            <rect x="331" y="180" width="18" height="20" rx="3" fill="#B7C7D8"/>
                            <rect x="312" y="190" width="17" height="39" rx="4" fill="#24364B"/>
                        </g>
                        <path d="M320 99V76" stroke="#F8FAFC" stroke-opacity=".8" stroke-width="3" stroke-linecap="round"/>
                        <path d="M320 77H350L340 87H320" fill="#F59E0B"/>
                    </svg>
                    <div class="login-floating-card login-floating-card-top">
                        <span class="login-floating-icon" aria-hidden="true">D</span>
                        <span><strong>Layanan Desa</strong><small>Lebih mudah diakses</small></span>
                    </div>
                    <div class="login-floating-card login-floating-card-bottom">
                        <span class="login-status-dot" aria-hidden="true"></span>
                        <span><strong>Portal Pemayahan</strong><small>Informasi dan layanan terpadu</small></span>
                    </div>
                </div>
                <div class="login-visual-message">
                    <p class="login-visual-eyebrow">Portal Akun Desa</p>
                    <h1>Satu akun untuk seluruh layanan Desa Pemayahan.</h1>
                    <p>Masyarakat menggunakan akun untuk mengakses layanan desa. Admin menggunakan akun yang telah ditetapkan untuk mengelola website.</p>
                </div>
            </div>
            <p class="login-visual-copyright">&copy; <?php echo date('Y'); ?> Portal Resmi Desa Pemayahan</p>
        </section>

        <section class="login-main">
            <div class="login-card">
                <div class="login-card-content">
                    <header class="login-heading">
                        <p class="login-label">AKUN DESA</p>
                        <h2>Masuk</h2>
                        <p class="login-description">Silakan login untuk mengakses halaman ini.</p>
                    </header>

                    <?php if ($notice !== ''): ?>
                        <div role="status" class="login-message login-message-notice"><?php echo login_escape($notice); ?></div>
                    <?php endif; ?>
                    <?php if ($error !== ''): ?>
                        <div role="alert" class="login-message login-message-error"><?php echo login_escape($error); ?></div>
                    <?php endif; ?>

                    <form method="POST" action="login.php" class="login-form">
                        <input type="hidden" name="csrf_token" value="<?php echo login_escape($csrfToken); ?>">
                        <input type="hidden" name="next" value="<?php echo login_escape($returnTo ?? ''); ?>">
                        <div class="login-fields">
                            <div class="login-field">
                                <label for="email">Email</label>
                                <input id="email" name="email" type="text" autocomplete="username" required maxlength="254" placeholder="Masukkan email Anda" class="login-input">
                            </div>
                            <div class="login-field">
                                <label for="password">Password</label>
                                <div class="login-password-wrap">
                                    <input id="password" name="password" type="password" autocomplete="current-password" required placeholder="Masukkan password Anda" class="login-input login-input-password">
                                    <button type="button" id="toggle-password" class="login-password-toggle" aria-label="Tampilkan password" aria-pressed="false">Lihat</button>
                                </div>
                            </div>
                            <div class="login-options">
                                <label class="login-remember">
                                    <input type="checkbox" name="remember" value="1">
                                    Ingat saya
                                </label>
                                <span class="login-forgot">Lupa password?</span>
                            </div>
                            <button type="submit" class="login-submit">
                                <span class="login-submit-label" aria-live="polite">Masuk</span>
                            </button>
                        </div>

                        <div class="login-divider" aria-label="Atau">
                            <span></span>
                            <span>ATAU</span>
                            <span></span>
                        </div>
                        <?php if ($googleClientId !== ''): ?>
                            <div id="g_id_onload" data-client_id="<?php echo login_escape($googleClientId); ?>" data-context="signin" data-ux_mode="popup" data-callback="handleGoogleCredential" data-auto_prompt="false"></div>
                            <div class="login-google g_id_signin" data-type="standard" data-shape="rectangular" data-theme="outline" data-text="signin_with" data-size="medium" data-logo_alignment="center" data-width="359" data-locale="id"></div>
                        <?php else: ?>
                            <button type="button" disabled aria-describedby="google-login-status" class="login-google-disabled" title="Login Google belum dikonfigurasi">
                                <svg aria-hidden="true" viewBox="0 0 24 24"><path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92a5.06 5.06 0 0 1-2.2 3.32v2.77h3.57c2.09-1.92 3.27-4.75 3.27-8.1Z"/><path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.65l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.15v2.84A11 11 0 0 0 12 23Z"/><path fill="#FBBC05" d="M5.84 14.11A6.6 6.6 0 0 1 5.5 12c0-.73.13-1.44.34-2.11V7.05H2.15A11 11 0 0 0 1 12c0 1.78.43 3.46 1.15 4.95l3.69-2.84Z"/><path fill="#EA4335" d="M12 5.36c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1a11 11 0 0 0-9.85 6.05l3.69 2.84C6.71 7.29 9.14 5.36 12 5.36Z"/></svg>
                                Masuk dengan Google
                            </button>
                            <p id="google-login-status" class="login-google-status">Login Google belum dikonfigurasi.</p>
                        <?php endif; ?>

                        <p class="login-register">Belum punya akun? <a href="masyarakat_daftar.php">Daftar</a></p>
                    </form>
                    <?php if ($googleClientId !== ''): ?>
                        <form id="google-login-form" method="POST" action="login.php" class="hidden">
                            <input type="hidden" name="csrf_token" value="<?php echo login_escape($csrfToken); ?>">
                            <input type="hidden" name="next" value="<?php echo login_escape($returnTo ?? ''); ?>">
                            <input id="google-credential" type="hidden" name="google_credential" value="">
                        </form>
                    <?php endif; ?>

                    <a href="index.php" class="login-back-link">Kembali ke website publik</a>
                </div>

                <div id="login-loading-view" class="login-loading-view" role="status" aria-live="polite" aria-hidden="true">
                    <div class="login-loading-scene" aria-hidden="true">
                        <span class="login-loading-scan"></span>
                        <span class="login-loading-ground"></span>
                        <span class="login-hansip-walker">
                            <svg class="login-hansip-mascot" viewBox="0 0 96 96" aria-hidden="true" focusable="false">
                                <circle cx="48" cy="48" r="48" fill="#dce8d8" />
                                <path d="M13 96c1-20 8-33 22-38l13 8 13-8c14 5 21 18 22 38H13Z" fill="#278c58" />
                                <path d="m35 58 13 10 13-10 5 5-8 13H38l-8-13 5-5Z" fill="#e6eadb" />
                                <path d="m44 67 4 4 4-4-1 10h-6l-1-10Z" fill="#b83d36" />
                                <path d="M31 28c1-12 8-18 17-18s16 6 17 18l-3 9H34l-3-9Z" fill="#188652" />
                                <path d="M26 29c10-8 34-8 44 0l-2 7H28l-2-7Z" fill="#17683f" />
                                <path d="M39 18h18v3H39z" fill="#f3d54e" />
                                <path d="m44 15 4 5 4-5m-4 5v4m-6-4 6 4 6-4" fill="none" stroke="#f3d54e" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" />
                                <circle cx="48" cy="41" r="16" fill="#e7ae83" />
                                <path d="M32 39c2-10 9-15 16-15s14 5 16 15c-5-4-10-6-16-6s-11 2-16 6Z" fill="#342d26" />
                                <path d="m38 37 8 2m12-2-8 2" stroke="#342d26" stroke-width="2" stroke-linecap="round" />
                                <circle cx="41" cy="43" r="2" fill="#292821" />
                                <circle cx="55" cy="43" r="2" fill="#292821" />
                                <path d="M47 44c2 2 2 4 0 5m-4 3c3 3 8 3 11 0" fill="none" stroke="#9e453d" stroke-width="1.8" stroke-linecap="round" />
                                <path d="M18 65c4-5 10-7 16-6l7 8-5 8-15-1-6-4 3-5Z" fill="#17683f" />
                                <path d="M23 70c4-3 8-3 12 0l4 5-4 4-12-2-4-3 4-4Z" fill="#e7ae83" />
                                <path d="M63 59c7-2 13 1 16 7l4 8-9 5-11-8-5-7 5-5Z" fill="#17683f" />
                                <path d="M70 64c4-2 8 0 10 4l-3 5-8-2-3-4 4-3Z" fill="#e7ae83" />
                                <path d="M41 63h14v19H41z" fill="#278c58" />
                                <path d="M31 81h34v3H31z" fill="#f3d54e" />
                                <path d="M34 70h8v9h-8zm20 0h8v9h-8z" fill="#20764c" />
                                <g class="desa-chatbot__baton-swing">
                                    <path d="m72 65-31 13" stroke="#523a2a" stroke-width="4.5" stroke-linecap="round" />
                                    <path d="m41 78-3 1" stroke="#d7bd85" stroke-width="4.5" stroke-linecap="round" />
                                    <path d="m72 65 3-1" stroke="#d7bd85" stroke-width="4.5" stroke-linecap="round" />
                                </g>
                                <path d="M29 77c3-2 7-2 10 0l3 2-3 3-8-1-4-2 2-2Z" fill="#e7ae83" />
                                <path d="M36 78h5" stroke="#bf805d" stroke-width="1.2" stroke-linecap="round" />
                            </svg>
                        </span>
                    </div>
                    <p class="login-loading-kicker">PEMERIKSAAN AKUN</p>
                    <h2 class="login-loading-title">Sedang memeriksa akun Anda...</h2>
                    <p class="login-loading-description">Memproses login...</p>
                    <div class="login-progress-track" role="progressbar" aria-label="Proses login" aria-valuetext="Sedang memeriksa akun Anda">
                        <span></span>
                    </div>
                    <p class="login-loading-note">Mohon tunggu sebentar</p>
                </div>
            </div>
        </section>
    </main>

    <?php if ($googleClientId !== ''): ?>
        <script src="https://accounts.google.com/gsi/client" async defer></script>
        <script>
        let googleLoginSubmitting = false;

        function handleGoogleCredential(response) {
            if (!response || !response.credential || googleLoginSubmitting) return;

            googleLoginSubmitting = true;
            document.getElementById('google-credential').value = response.credential;

            const loginCard = document.querySelector('.login-card');
            const loginCardContent = document.querySelector('.login-card-content');
            const loadingView = document.getElementById('login-loading-view');
            loadingView.querySelector('.login-loading-title').textContent = 'Sedang memverifikasi akun Anda...';
            loadingView.querySelector('.login-loading-description').textContent = 'Memproses login Google...';
            loginCard.classList.add('is-loading');
            loginCardContent.setAttribute('aria-hidden', 'true');
            loadingView.setAttribute('aria-hidden', 'false');
            loadingView.setAttribute('aria-busy', 'true');

            const googleLoginForm = document.getElementById('google-login-form');
            requestAnimationFrame(function () {
                requestAnimationFrame(function () {
                    googleLoginForm.submit();
                });
            });
        }
        </script>
    <?php else: ?>
        <p class="sr-only">Login Google belum dikonfigurasi. Tambahkan Google OAuth Client ID pada konfigurasi server.</p>
    <?php endif; ?>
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

        const loginForm = document.querySelector('.login-form');
        const submitButton = loginForm.querySelector('.login-submit');
        const submitLabel = submitButton.querySelector('.login-submit-label');
        const loginCard = document.querySelector('.login-card');
        const loginCardContent = document.querySelector('.login-card-content');
        const loginLoadingView = document.getElementById('login-loading-view');
        let submitScheduled = false;
        let allowScheduledSubmit = false;

        const resetLoginButton = () => {
            submitScheduled = false;
            allowScheduledSubmit = false;
            submitButton.disabled = false;
            submitButton.removeAttribute('aria-busy');
            submitLabel.textContent = 'Masuk';
            loginCard.classList.remove('is-loading');
            loginCardContent.removeAttribute('aria-hidden');
            loginLoadingView.setAttribute('aria-hidden', 'true');
            loginLoadingView.removeAttribute('aria-busy');
        };

        loginForm.addEventListener('submit', function (event) {
            if (allowScheduledSubmit) {
                allowScheduledSubmit = false;
                return;
            }

            if (submitButton.disabled || submitScheduled) {
                event.preventDefault();
                return;
            }

            event.preventDefault();
            submitScheduled = true;
            submitButton.disabled = true;
            submitButton.setAttribute('aria-busy', 'true');
            submitLabel.textContent = 'Memproses login...';
            loginCard.classList.add('is-loading');
            loginCardContent.setAttribute('aria-hidden', 'true');
            loginLoadingView.setAttribute('aria-hidden', 'false');
            loginLoadingView.setAttribute('aria-busy', 'true');

            requestAnimationFrame(function () {
                requestAnimationFrame(function () {
                    submitScheduled = false;
                    allowScheduledSubmit = true;
                    loginForm.requestSubmit();
                });
            });
        });
        window.addEventListener('pageshow', resetLoginButton);
    </script>
</body>
</html>
