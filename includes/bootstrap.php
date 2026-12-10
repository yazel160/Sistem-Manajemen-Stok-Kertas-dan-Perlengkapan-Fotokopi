<?php
require_once __DIR__ . '/../config.php';

date_default_timezone_set('Asia/Jakarta');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

/* ---------- Database ---------- */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO(
                'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
        } catch (PDOException $ex) {
            http_response_code(500);
            exit('<h3>Database belum bisa dibuka</h3><p>Pastikan MySQL di XAMPP sudah Start, '
                . 'file <code>database.sql</code> sudah di-import, dan isi <code>config.php</code> sudah benar.</p>');
        }
    }
    return $pdo;
}

/* ---------- Helper umum ---------- */
function e($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function redirect(string $url)
{
    header('Location: ' . $url);
    exit;
}

function angka($n): string
{
    return number_format((int) $n, 0, ',', '.');
}

function rupiah($n): string
{
    return 'Rp ' . number_format((int) round((float) $n), 0, ',', '.');
}

function tgl(string $d): string
{
    $t = strtotime($d);
    return $t ? date('d/m/Y', $t) : $d;
}

function tanggal_valid(string $d): bool
{
    $x = DateTime::createFromFormat('Y-m-d', $d);
    return $x && $x->format('Y-m-d') === $d;
}

function stok_menipis(array $b): bool
{
    return (int) $b['stok'] <= (int) $b['stok_minimum'];
}

/* ---------- Pesan notifikasi (flash) ---------- */
function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}

function flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

/* ---------- Keamanan form (CSRF) ---------- */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(419);
        exit('Sesi formulir kedaluwarsa. Kembali ke halaman sebelumnya lalu coba lagi.');
    }
}

/* ---------- Cegah transaksi tersimpan ganda ----------
 * Setiap formulir transaksi membawa token sekali pakai. Token dihabiskan saat transaksi diproses,
 * jadi klik Simpan berulang atau kirim ulang formulir yang sama tidak mencatat transaksi dua kali. */
function form_token_field(): string
{
    $t = bin2hex(random_bytes(16));
    $_SESSION['form_tokens'][$t] = time();
    if (count($_SESSION['form_tokens']) > 30) {
        $_SESSION['form_tokens'] = array_slice($_SESSION['form_tokens'], -30, null, true);
    }
    return '<input type="hidden" name="form_token" value="' . e($t) . '">';
}

function form_token_pakai(): bool
{
    $t = $_POST['form_token'] ?? '';
    if (!is_string($t) || !isset($_SESSION['form_tokens'][$t])) {
        return false;
    }
    unset($_SESSION['form_tokens'][$t]);
    return true;
}

/* ---------- Login dan level akses ---------- */
function user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function is_petugas(): bool
{
    return (user()['role'] ?? '') === 'petugas';
}

function require_login(): void
{
    if (!user()) {
        redirect('index.php');
    }
}

// Hanya petugas yang boleh mengubah data (barang, supplier, mutasi stok). Pemilik hanya memantau.
function require_petugas(): void
{
    require_login();
    if (!is_petugas()) {
        flash('error', 'Menu ini hanya untuk petugas.');
        redirect('dashboard.php');
    }
}

/* ---------- Aturan stok ---------- */
function label_jenis(string $j): string
{
    return ['awal' => 'Stok Awal', 'masuk' => 'Penerimaan', 'keluar' => 'Pemakaian'][$j] ?? $j;
}

/**
 * Pastikan pemakaian baru tidak membuat saldo negatif di tanggal mana pun
 * (penting kalau petugas mencatat pemakaian dengan tanggal yang sudah lewat).
 * Mengembalikan pesan kesalahan, atau null kalau aman.
 */
function cek_saldo_tidak_negatif(PDO $pdo, int $barangId, string $tanggal, int $jumlah): ?string
{
    $st = $pdo->prepare('SELECT tanggal, jenis, jumlah FROM mutasi_stok WHERE barang_id = ?');
    $st->execute([$barangId]);
    $ev = $st->fetchAll();
    $ev[] = ['tanggal' => $tanggal, 'jenis' => 'keluar', 'jumlah' => $jumlah];

    $urut = ['awal' => 0, 'masuk' => 1, 'keluar' => 2];   // di hari yang sama, penerimaan dihitung dulu
    usort($ev, fn($a, $b) => [$a['tanggal'], $urut[$a['jenis']]] <=> [$b['tanggal'], $urut[$b['jenis']]]);

    $saldo = 0;
    foreach ($ev as $e) {
        $saldo += $e['jenis'] === 'keluar' ? -(int) $e['jumlah'] : (int) $e['jumlah'];
        if ($saldo < 0) {
            return 'Pemakaian ini membuat saldo stok menjadi negatif pada ' . tgl($e['tanggal']) . '.';
        }
    }
    return null;
}

/* ---------- Ikon (SVG sederhana) ---------- */
function icon(string $name, int $size = 18): string
{
    static $p = [
        'home'    => '<path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>',
        'box'     => '<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/>',
        'swap'    => '<polyline points="17 1 21 5 17 9"/><path d="M3 11V9a4 4 0 0 1 4-4h14"/><polyline points="7 23 3 19 7 15"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/>',
        'truck'   => '<rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/>',
        'chart'   => '<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>',
        'sliders' => '<line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/>',
        'logout'  => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
        'plus'    => '<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>',
        'search'  => '<circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>',
        'edit'    => '<path d="M17 3a2.828 2.828 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3z"/>',
        'trash'   => '<polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/>',
        'alert'   => '<path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
        'check'   => '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>',
        'printer' => '<polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
        'down'    => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>',
        'up'      => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/>',
        'user'    => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'list'        => '<line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/>',
        'lock'        => '<rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'bell'        => '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
        'arrow-right' => '<polyline points="9 18 15 12 9 6"/>',
        'dots'        => '<circle cx="12" cy="5" r="1.5" fill="currentColor" stroke="none"/><circle cx="12" cy="12" r="1.5" fill="currentColor" stroke="none"/><circle cx="12" cy="19" r="1.5" fill="currentColor" stroke="none"/>',
        'mail'        => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>',
        'layers'      => '<polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/>',
        'droplet'     => '<path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/>',
        'pen'         => '<path d="M12 19l7-7 3 3-7 7-3-3z"/><path d="M18 13l-1.5-7.5L2 2l3.5 14.5L13 18l5-5z"/><path d="M2 2l7.586 7.586"/>',
        'map-pin'     => '<path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/>',
        'users'       => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
    ];
    return '<svg class="ic" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" '
        . 'stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . ($p[$name] ?? '') . '</svg>';
}
