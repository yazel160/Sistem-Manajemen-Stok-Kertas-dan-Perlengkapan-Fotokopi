<?php
/**
 * Kerangka halaman: bilah atas berbentuk pil (logo + menu utama + alat), judul halaman,
 * rel ikon di kiri (aksi cepat), lalu isi halaman.
 * Pakai:
 *   layout_start('Judul', 'menu_aktif');
 *   ... isi halaman ...
 *   layout_end();
 */
function layout_initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $init = '';
    foreach (array_slice($parts, 0, 2) as $p) {
        if ($p !== '') {
            $init .= mb_strtoupper(mb_substr($p, 0, 1));
        }
    }
    return $init !== '' ? $init : 'U';
}

function layout_tanggal_hari_ini(): string
{
    $bulan = ['01'=>'Jan','02'=>'Feb','03'=>'Mar','04'=>'Apr','05'=>'Mei','06'=>'Jun','07'=>'Jul','08'=>'Agu','09'=>'Sep','10'=>'Okt','11'=>'Nov','12'=>'Des'];
    return (int) date('j') . ' ' . ($bulan[date('m')] ?? date('M')) . ' ' . date('Y');
}

function layout_start(string $title, string $active, array $opts = []): void
{
    $u         = user();
    $greeting  = !empty($opts['greeting']);
    $searchVal = $opts['search_value'] ?? ($_GET['q'] ?? '');
    $nama      = (string) ($u['nama'] ?? 'User');
    $initials  = layout_initials($nama);
    $petugas   = is_petugas();

    // Jumlah barang kritis untuk lencana lonceng
    $kritisCount = 0;
    try {
        $kritisCount = (int) db()->query('SELECT COUNT(*) FROM barang WHERE aktif = 1 AND stok <= stok_minimum')->fetchColumn();
    } catch (Throwable $ex) {
        $kritisCount = 0;
    }

    // Menu utama (pil di atas): [kunci, label, tujuan]
    $top = [
        ['dashboard', 'Dashboard',      'dashboard.php'],
        ['barang',    'Data Barang',    'barang.php'],
        ['mutasi',    'Riwayat Mutasi', 'mutasi.php'],
        ['laporan',   'Laporan',        'laporan.php'],
    ];

    // Rel ikon di kiri: [kunci, label, tujuan, ikon]
    if ($petugas) {
        $rail1 = [
            ['transaksi_masuk',  'Barang Masuk',  'transaksi.php?jenis=masuk',   'down'],
            ['transaksi_keluar', 'Barang Keluar', 'transaksi.php?jenis=keluar',  'up'],
            ['pemakaian_harian', 'Pemakaian Harian', 'pemakaian.php',            'layers'],
            ['supplier',         'Supplier',      'supplier.php',                'truck'],
        ];
    } else {
        $rail1 = [
            ['barang',  'Data Barang',    'barang.php',  'box'],
            ['mutasi',  'Riwayat Mutasi', 'mutasi.php',  'list'],
            ['laporan', 'Laporan',        'laporan.php', 'chart'],
        ];
    }
    $rail2 = [
        ['pengaturan', 'Pengaturan', 'pengaturan.php', 'sliders'],
    ];

    // Bilah bawah untuk layar kecil: semua menu
    $mobile = [
        ['dashboard',        'Dashboard',      'dashboard.php',              'home',    false],
        ['barang',           'Data Barang',    'barang.php',                 'box',     false],
        ['transaksi_masuk',  'Barang Masuk',   'transaksi.php?jenis=masuk',  'down',    true],
        ['transaksi_keluar', 'Barang Keluar',  'transaksi.php?jenis=keluar', 'up',      true],
        ['pemakaian_harian', 'Pemakaian Harian', 'pemakaian.php',            'layers',  true],
        ['mutasi',           'Riwayat Mutasi', 'mutasi.php',                 'list',    false],
        ['supplier',         'Supplier',       'supplier.php',               'truck',   true],
        ['laporan',          'Laporan',        'laporan.php',                'chart',   false],
        ['pengaturan',       'Pengaturan',     'pengaturan.php',             'sliders', false],
    ];
    $mobile = array_filter($mobile, fn($n) => !$n[4] || $petugas);
    ?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> - <?= e(APP_NAME) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css?v=<?= @filemtime(__DIR__ . '/../assets/style.css') ?: 1 ?>">
<?php if (!empty($opts['has_chart'])): ?>
<script defer src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
<?php endif; ?>
<script defer src="assets/app.js?v=<?= @filemtime(__DIR__ . '/../assets/app.js') ?: 1 ?>"></script>
</head>
<body>
<div class="app-viewport">
  <div class="app-shell">

    <header class="nav-bar no-print">
      <a href="dashboard.php" class="brand" title="<?= e(APP_NAME) ?>">
        <span class="brand-mark"><?= icon('printer', 20) ?></span>
        <span class="brand-name">StokFotokopi</span>
      </a>

      <nav class="pill-nav" aria-label="Menu utama">
        <?php foreach ($top as [$key, $label, $href]): ?>
          <a href="<?= e($href) ?>" class="<?= $key === $active ? 'active' : '' ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
      </nav>

      <div class="nav-tools">
        <form class="topbar-search" action="barang.php" method="get" role="search">
          <?= icon('search', 16) ?>
          <input type="text" name="q" value="<?= e($searchVal) ?>" placeholder="Cari barang..." aria-label="Cari barang">
        </form>
        <a href="barang.php?tampil=kritis" class="round-btn" title="Stok kritis" aria-label="Stok kritis">
          <?= icon('bell', 18) ?>
          <?php if ($kritisCount > 0): ?><span class="dot"><?= $kritisCount ?></span><?php endif; ?>
        </a>
        <a href="pengaturan.php" class="userpill" title="<?= e($nama) ?> &middot; <?= e($u['role'] ?? '') ?>">
          <span class="userpill-avatar" aria-hidden="true"><?= e($initials) ?></span>
          <span class="userpill-meta">
            <strong><?= e($nama) ?></strong>
            <small><?= e($u['role'] ?? '') ?></small>
          </span>
        </a>
      </div>
    </header>

    <nav class="mobile-bar no-print" aria-label="Menu">
      <?php foreach ($mobile as [$key, $label, $href, $ic]): ?>
        <a href="<?= e($href) ?>" class="mb-item <?= $key === $active ? 'active' : '' ?>" title="<?= e($label) ?>" aria-label="<?= e($label) ?>"><?= icon($ic, 19) ?></a>
      <?php endforeach; ?>
      <a href="logout.php" class="mb-item" title="Logout" aria-label="Logout"><?= icon('logout', 19) ?></a>
    </nav>

    <div class="page-head">
      <h1>
        <?php if ($greeting): ?>
          Halo, <span class="soft"><?= e($nama) ?></span>
        <?php else: ?>
          <?= e($title) ?>
        <?php endif; ?>
      </h1>
      <div class="head-actions no-print">
        <span class="chip"><?= icon('list', 16) ?> <?= e(layout_tanggal_hari_ini()) ?></span>
        <?php if ($petugas): ?>
          <a href="transaksi.php?jenis=masuk" class="chip chip-link"><?= icon('plus', 16) ?> Catat Transaksi</a>
        <?php else: ?>
          <a href="laporan.php" class="chip chip-link"><?= icon('chart', 16) ?> Lihat Laporan</a>
        <?php endif; ?>
      </div>
    </div>

    <div class="layout-body">
      <aside class="rail no-print" aria-label="Aksi cepat">
        <div class="rail-group">
          <?php foreach ($rail1 as [$key, $label, $href, $ic]): ?>
            <a href="<?= e($href) ?>" class="rail-item <?= $key === $active ? 'active' : '' ?>" data-tooltip="<?= e($label) ?>" title="<?= e($label) ?>" aria-label="<?= e($label) ?>"><?= icon($ic, 19) ?></a>
          <?php endforeach; ?>
        </div>
        <div class="rail-group">
          <?php foreach ($rail2 as [$key, $label, $href, $ic]): ?>
            <a href="<?= e($href) ?>" class="rail-item <?= $key === $active ? 'active' : '' ?>" data-tooltip="<?= e($label) ?>" title="<?= e($label) ?>" aria-label="<?= e($label) ?>"><?= icon($ic, 19) ?></a>
          <?php endforeach; ?>
          <a href="logout.php" class="rail-item nav-logout" data-tooltip="Logout" title="Logout" aria-label="Logout"><?= icon('logout', 19) ?></a>
        </div>
      </aside>

      <div class="main">
        <main class="content">
          <?php foreach (flashes() as $f): ?>
            <div class="alert alert-<?= e($f['type']) ?>">
              <?= icon($f['type'] === 'success' ? 'check' : 'alert', 20) ?>
              <span><?= e($f['msg']) ?></span>
            </div>
          <?php endforeach; ?>
<?php
}

function layout_end(): void
{
    ?>
        </main>
      </div>
    </div>
  </div>
</div>
</body>
</html>
<?php
}
