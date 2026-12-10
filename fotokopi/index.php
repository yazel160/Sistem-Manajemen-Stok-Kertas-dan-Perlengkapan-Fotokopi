<?php
// Flowchart: Mulai > Login pengguna > Data valid? (Tidak: kembali ke login, Ya: menu utama)
require __DIR__ . '/includes/bootstrap.php';

if (user()) {
    redirect('dashboard.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $st = db()->prepare('SELECT id, nama, username, password, role FROM users WHERE username = ?');
    $st->execute([$username]);
    $u = $st->fetch();

    if ($u && password_verify($password, $u['password'])) {
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id'       => (int) $u['id'],
            'nama'     => $u['nama'],
            'username' => $u['username'],
            'role'     => $u['role'],
        ];
        redirect('dashboard.php');
    }
    $error = 'Username atau password salah.';
}
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Login - <?= e(APP_NAME) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css?v=<?= @filemtime(__DIR__ . '/assets/style.css') ?: 1 ?>">
<script defer src="assets/app.js?v=<?= @filemtime(__DIR__ . '/assets/app.js') ?: 1 ?>"></script>
</head>
<body>
<div class="login-page">
  <div class="login-blob blob-tr" aria-hidden="true"></div>
  <div class="login-blob blob-bl" aria-hidden="true"></div>

  <div class="login-card stagger-item" style="--stagger: 1">
    <div class="login-grid">
      <form class="login-form" method="post" autocomplete="off">
        <h1>Login</h1>
        <p class="sub">Selamat datang di sistem manajemen stok kertas &amp; perlengkapan.</p>

        <?php if ($error): ?>
          <div class="alert alert-error"><?= icon('alert', 18) ?><span><?= e($error) ?></span></div>
        <?php endif; ?>

        <?= csrf_field() ?>
        <div class="login-field">
          <label for="username">Username</label>
          <input type="text" id="username" name="username" value="<?= e($_POST['username'] ?? '') ?>" placeholder="Masukkan username" required autofocus>
        </div>

        <div class="login-field">
          <label for="password">Password</label>
          <div class="login-pass-wrap">
            <input type="password" id="password" name="password" placeholder="Masukkan password" required>
            <button type="button" id="togglePassword" class="login-eye-btn" aria-label="Tampilkan atau sembunyikan password" title="Tampilkan password">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                <circle cx="12" cy="12" r="3"/>
              </svg>
            </button>
          </div>
        </div>

        <button class="btn btn-primary login-submit" type="submit">LOGIN</button>

        <div class="demo">Akun demo: <b>petugas</b> / petugas123 &middot; <b>pemilik</b> / pemilik123</div>
      </form>

      <div class="login-visual" aria-hidden="true">
        <svg class="login-svg" viewBox="0 0 560 400" fill="none" xmlns="http://www.w3.org/2000/svg">
          <defs>
            <linearGradient id="lgPurple" x1="0" y1="0" x2="1" y2="1">
              <stop offset="0%" stop-color="#14532D"/>
              <stop offset="100%" stop-color="#22C55E"/>
            </linearGradient>
            <linearGradient id="lgSoft" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stop-color="#A7E3B9" stop-opacity="0.72"/>
              <stop offset="100%" stop-color="#E8F7EC" stop-opacity="0.25"/>
            </linearGradient>
            <linearGradient id="lgCoral" x1="0" y1="0" x2="1" y2="1">
              <stop offset="0%" stop-color="#E11D48"/>
              <stop offset="100%" stop-color="#FB7185"/>
            </linearGradient>
            <linearGradient id="lgFloor" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stop-color="#E8F2EA"/>
              <stop offset="100%" stop-color="#FFFFFF" stop-opacity="0"/>
            </linearGradient>
            <filter id="cardShadow" x="-10%" y="-10%" width="120%" height="125%">
              <feDropShadow dx="0" dy="14" stdDeviation="14" flood-color="#14532D" flood-opacity="0.16"/>
            </filter>
          </defs>

          <!-- Floating 3D Pie Coin Top Left -->
          <g class="svg-float-slow">
            <ellipse cx="76" cy="54" rx="22" ry="15" transform="rotate(24 76 54)" fill="#22C55E"/>
            <ellipse cx="78" cy="49" rx="22" ry="15" transform="rotate(24 78 49)" fill="#C6F36B"/>
            <path d="M78 49 L97 56 A22 15 24 0 1 65 61 Z" fill="url(#lgPurple)"/>
          </g>

          <!-- Floating Coral Sphere -->
          <circle class="svg-float-fast" cx="468" cy="74" r="10" fill="url(#lgCoral)" opacity="0.88"/>

          <!-- Soft Organic Lavender Backdrop Shapes -->
          <path d="M58 292 C48 210 105 168 158 178 C176 105 246 74 304 108 C355 78 446 95 478 175 C512 200 520 262 496 292 Z" fill="url(#lgSoft)"/>
          <path d="M98 292 C98 228 130 164 166 136 C192 165 206 232 202 292 Z" fill="#BFE8CB" opacity="0.55"/>
          <path d="M402 292 C408 232 435 170 475 148 C498 186 496 244 480 292 Z" fill="#BFE8CB" opacity="0.55"/>

          <!-- Floor Shadow Plane -->
          <polygon points="90,292 495,292 542,356 42,356" fill="url(#lgFloor)"/>

          <!-- Giant Center Dashboard Mockup -->
          <g filter="url(#cardShadow)">
            <rect x="148" y="114" width="286" height="176" rx="14" fill="#FFFFFF" stroke="#14532D" stroke-width="2"/>
            <!-- Slim Purple Left Sidebar -->
            <rect x="148" y="114" width="28" height="176" rx="14" fill="url(#lgPurple)"/>
            <rect x="164" y="114" width="12" height="176" fill="url(#lgPurple)"/>
            <circle cx="162" cy="136" r="5" fill="#FFFFFF" opacity="0.95"/>
            <circle cx="162" cy="156" r="4.5" fill="#FFFFFF" opacity="0.45"/>
            <circle cx="162" cy="174" r="4.5" fill="#FFFFFF" opacity="0.45"/>
            <circle cx="162" cy="192" r="4.5" fill="#FFFFFF" opacity="0.45"/>
            <circle cx="162" cy="210" r="4.5" fill="#FFFFFF" opacity="0.45"/>

            <!-- Dashboard Top Bars -->
            <rect x="192" y="132" width="66" height="7" rx="3.5" fill="#BFE8CB"/>
            <rect x="192" y="146" width="90" height="6" rx="3" fill="#E8F2EA"/>
            <rect x="192" y="164" width="12" height="12" rx="3" fill="#7BD99A"/>
            <rect x="210" y="164" width="12" height="12" rx="3" fill="#BFE8CB"/>
            <rect x="228" y="164" width="12" height="12" rx="3" fill="#FB7185"/>

            <!-- Progress Bars -->
            <rect x="192" y="190" width="74" height="11" rx="3" fill="#EEF7F0"/>
            <rect x="192" y="190" width="52" height="11" rx="3" fill="url(#lgPurple)"/>
            <rect x="192" y="208" width="74" height="11" rx="3" fill="#EEF7F0"/>
            <rect x="192" y="208" width="64" height="11" rx="3" fill="#16A34A"/>
            <rect x="192" y="226" width="74" height="11" rx="3" fill="#EEF7F0"/>
            <rect x="192" y="226" width="38" height="11" rx="3" fill="url(#lgCoral)"/>

            <!-- Pie / Donut Chart -->
            <circle cx="332" cy="176" r="40" fill="#D5F0DD"/>
            <path d="M332 176 L332 136 A40 40 0 0 1 369 191 Z" fill="url(#lgPurple)"/>
            <path d="M332 176 L369 191 A40 40 0 0 1 312 210 Z" fill="url(#lgCoral)"/>

            <!-- Mini List Right Side -->
            <rect x="386" y="144" width="9" height="9" rx="2.5" fill="url(#lgPurple)"/>
            <rect x="400" y="146" width="22" height="5" rx="2.5" fill="#DCEFE2"/>
            <rect x="386" y="162" width="9" height="9" rx="2.5" fill="url(#lgCoral)"/>
            <rect x="400" y="164" width="22" height="5" rx="2.5" fill="#DCEFE2"/>
            <rect x="386" y="180" width="9" height="9" rx="2.5" fill="#16A34A"/>
            <rect x="400" y="182" width="22" height="5" rx="2.5" fill="#DCEFE2"/>

            <!-- Bottom 3 Status Strip Cards -->
            <rect x="188" y="254" width="234" height="24" rx="7" fill="#F6F7FB"/>
            <circle cx="204" cy="266" r="6" fill="#BFE8CB"/>
            <rect x="215" y="263" width="34" height="6" rx="3" fill="#CDEBD6"/>
            <circle cx="282" cy="266" r="6" fill="#FB7185"/>
            <rect x="293" y="263" width="34" height="6" rx="3" fill="#CDEBD6"/>
            <circle cx="360" cy="266" r="6" fill="#16A34A"/>
            <rect x="371" y="263" width="34" height="6" rx="3" fill="#CDEBD6"/>
          </g>

          <!-- Foreground 3D Rising Bars -->
          <g>
            <ellipse cx="366" cy="306" rx="26" ry="7" fill="#CDEBD6"/>
            <rect x="348" y="274" width="9" height="30" rx="2" fill="#4ADE80"/>
            <rect x="359" y="262" width="10" height="42" rx="2" fill="url(#lgPurple)"/>
            <rect x="371" y="278" width="9" height="26" rx="2" fill="url(#lgCoral)"/>
          </g>

          <!-- Right Character Holding Card -->
          <g>
            <!-- Head & Hair -->
            <circle cx="448" cy="176" r="10" fill="#FBC9B8"/>
            <path d="M438 174 C438 163 458 164 458 175 C454 172 444 173 438 174 Z" fill="#14201A"/>
            <!-- Torso -->
            <path d="M438 188 L458 188 L462 232 L434 232 Z" fill="#22C55E"/>
            <!-- Legs -->
            <path d="M437 232 L437 285 L446 285 L449 248 L458 282 L467 278 L458 232 Z" fill="#166534"/>
            <ellipse cx="436" cy="288" rx="6" ry="3.5" fill="#14201A"/>
            <ellipse cx="468" cy="282" rx="6" ry="3.5" fill="#14201A"/>
            <!-- Card Held -->
            <rect x="394" y="198" width="54" height="28" rx="6" fill="#FFFFFF" stroke="#14532D" stroke-width="1.6"/>
            <rect x="402" y="206" width="38" height="4.5" rx="2" fill="#7BD99A"/>
            <rect x="402" y="214" width="26" height="4.5" rx="2" fill="url(#lgCoral)"/>
            <!-- Arm -->
            <path d="M454 195 L442 212" stroke="#14532D" stroke-width="6" stroke-linecap="round"/>
          </g>
        </svg>
      </div>
    </div>
  </div>
</div>
</body>
</html>
