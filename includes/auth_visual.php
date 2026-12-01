<?php
$authVisualVariant = $authVisualVariant ?? 'register';
$authVisualCopy = $authVisualVariant === 'login'
    ? [
        'eyebrow' => 'Portal Akun Desa',
        'title' => 'Satu akun untuk seluruh layanan Desa Pemayahan.',
        'description' => 'Masyarakat menggunakan akun untuk mengakses layanan desa. Admin menggunakan akun yang telah ditetapkan untuk mengelola website.',
    ]
    : [
        'eyebrow' => 'Registrasi Akun Desa',
        'title' => 'Daftar untuk mengakses layanan Desa Pemayahan.',
        'description' => 'Gunakan email aktif Anda dan buat password sendiri. Akun baru menunggu persetujuan admin sebelum dapat digunakan.',
    ];
?>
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
            <p class="login-visual-eyebrow"><?php echo htmlspecialchars($authVisualCopy['eyebrow'], ENT_QUOTES, 'UTF-8'); ?></p>
            <h1><?php echo htmlspecialchars($authVisualCopy['title'], ENT_QUOTES, 'UTF-8'); ?></h1>
            <p><?php echo htmlspecialchars($authVisualCopy['description'], ENT_QUOTES, 'UTF-8'); ?></p>
        </div>
    </div>
    <p class="login-visual-copyright">&copy; <?php echo date('Y'); ?> Portal Resmi Desa Pemayahan</p>
</section>
