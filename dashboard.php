<?php
// Flowchart: Menu utama. Peringatan stok kritis juga ditampilkan di sini.
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';
require_login();

$pdo = db();

$totalBarang   = (int) $pdo->query('SELECT COUNT(*) FROM barang WHERE aktif = 1')->fetchColumn();
$totalUnitStok = (int) $pdo->query('SELECT COALESCE(SUM(stok), 0) FROM barang WHERE aktif = 1')->fetchColumn();
$totalSupplier = (int) $pdo->query('SELECT COUNT(*) FROM supplier')->fetchColumn();
$mutasiHariIni = (int) $pdo->query('SELECT COUNT(*) FROM mutasi_stok WHERE tanggal = CURDATE()')->fetchColumn();
$masukHariIni  = (int) $pdo->query("SELECT COALESCE(SUM(jumlah), 0) FROM mutasi_stok WHERE tanggal = CURDATE() AND jenis IN ('masuk','awal')")->fetchColumn();
$keluarHariIni = (int) $pdo->query("SELECT COALESCE(SUM(jumlah), 0) FROM mutasi_stok WHERE tanggal = CURDATE() AND jenis = 'keluar'")->fetchColumn();

$totalMasuk30  = (int) $pdo->query("SELECT COALESCE(SUM(jumlah), 0) FROM mutasi_stok WHERE jenis IN ('masuk','awal') AND tanggal >= CURDATE() - INTERVAL 30 DAY")->fetchColumn();
$totalKeluar30 = (int) $pdo->query("SELECT COALESCE(SUM(jumlah), 0) FROM mutasi_stok WHERE jenis = 'keluar' AND tanggal >= CURDATE() - INTERVAL 30 DAY")->fetchColumn();

$nilaiPersediaan = (int) $pdo->query('SELECT COALESCE(SUM(stok * harga_beli), 0) FROM barang WHERE aktif = 1')->fetchColumn();
$omzet30 = (int) $pdo->query("SELECT COALESCE(SUM(m.jumlah * b.harga_jual), 0) FROM mutasi_stok m JOIN barang b ON b.id = m.barang_id WHERE m.jenis = 'keluar' AND m.tanggal >= CURDATE() - INTERVAL 30 DAY")->fetchColumn();

$kritis = $pdo->query('SELECT id, nama, stok, stok_minimum, satuan, kategori FROM barang WHERE aktif = 1 AND stok <= stok_minimum ORDER BY (stok - stok_minimum), nama')->fetchAll();
$amanCount = max(0, $totalBarang - count($kritis));
$kapasitasPersen = $totalBarang > 0 ? (int) round(($amanCount / $totalBarang) * 100) : 100;

// Data grafik 10 hari terakhir
$rawHarian = $pdo->query(
    "SELECT tanggal,
            SUM(CASE WHEN jenis IN ('masuk','awal') THEN jumlah ELSE 0 END) AS masuk,
            SUM(CASE WHEN jenis = 'keluar' THEN jumlah ELSE 0 END) AS keluar
       FROM mutasi_stok
      WHERE tanggal >= CURDATE() - INTERVAL 9 DAY
      GROUP BY tanggal"
)->fetchAll();
$mapHarian = [];
foreach ($rawHarian as $r) {
    $mapHarian[$r['tanggal']] = ['masuk' => (int) $r['masuk'], 'keluar' => (int) $r['keluar']];
}
$labelsHarian = [];
$masukHarian  = [];
$keluarHarian = [];
$bulanSingkat = ['01'=>'Jan','02'=>'Feb','03'=>'Mar','04'=>'Apr','05'=>'Mei','06'=>'Jun','07'=>'Jul','08'=>'Agu','09'=>'Sep','10'=>'Okt','11'=>'Nov','12'=>'Des'];
for ($i = 9; $i >= 0; $i--) {
    $ts = strtotime("-{$i} days");
    $tglKey = date('Y-m-d', $ts);
    $labelsHarian[] = date('d', $ts) . ' ' . ($bulanSingkat[date('m', $ts)] ?? date('M', $ts));
    $masukHarian[]  = $mapHarian[$tglKey]['masuk'] ?? 0;
    $keluarHarian[] = $mapHarian[$tglKey]['keluar'] ?? 0;
}

// Data grafik bulanan (8 bulan terakhir)
$rawBulanan = $pdo->query(
    "SELECT DATE_FORMAT(tanggal, '%Y-%m') AS ym,
            SUM(CASE WHEN jenis IN ('masuk','awal') THEN jumlah ELSE 0 END) AS masuk,
            SUM(CASE WHEN jenis = 'keluar' THEN jumlah ELSE 0 END) AS keluar
       FROM mutasi_stok
      WHERE tanggal >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 7 MONTH), '%Y-%m-01')
      GROUP BY ym"
)->fetchAll();
$mapBulanan = [];
$bulanAktifCount = 0;
foreach ($rawBulanan as $r) {
    $mapBulanan[$r['ym']] = ['masuk' => (int) $r['masuk'], 'keluar' => (int) $r['keluar']];
    if ((int) $r['masuk'] > 0 || (int) $r['keluar'] > 0) {
        $bulanAktifCount++;
    }
}
$labelsBulanan = [];
$masukBulanan  = [];
$keluarBulanan = [];
for ($i = 7; $i >= 0; $i--) {
    $ts = strtotime(date('Y-m-01') . " -{$i} months");
    $ym = date('Y-m', $ts);
    $labelsBulanan[] = $bulanSingkat[date('m', $ts)] ?? date('M', $ts);
    $masukBulanan[]  = $mapBulanan[$ym]['masuk'] ?? 0;
    $keluarBulanan[] = $mapBulanan[$ym]['keluar'] ?? 0;
}

$defaultPeriode = $bulanAktifCount >= 3 ? 'bulanan' : 'harian';
$chartPayload = [
    'default' => $defaultPeriode,
    'harian'  => [
        'labels' => $labelsHarian,
        'masuk'  => $masukHarian,
        'keluar' => $keluarHarian,
    ],
    'bulanan' => [
        'labels' => $labelsBulanan,
        'masuk'  => $masukBulanan,
        'keluar' => $keluarBulanan,
    ],
];

// Ringkasan 3 kategori utama untuk 3 kartu bawah
$rawKat = $pdo->query(
    "SELECT kategori,
            COUNT(*) AS jml_item,
            COALESCE(SUM(stok), 0) AS total_stok,
            COALESCE(SUM(stok_minimum), 0) AS total_min,
            SUM(CASE WHEN stok <= stok_minimum THEN 1 ELSE 0 END) AS jml_kritis
       FROM barang
      WHERE aktif = 1
      GROUP BY kategori"
)->fetchAll();
$mapKat = [];
foreach ($rawKat as $rk) {
    $mapKat[$rk['kategori']] = $rk;
}
$kategoriShowcase = [
    ['nama' => 'Kertas',        'sub' => 'Kertas & Media Cetak',   'icon' => 'layers',  'badge_cls' => 'cat-icon-purple'],
    ['nama' => 'Tinta & Toner', 'sub' => 'Tinta Printer & Toner',  'icon' => 'droplet', 'badge_cls' => 'cat-icon-indigo'],
    ['nama' => 'Alat Tulis',    'sub' => 'ATK & Perlengkapan',     'icon' => 'pen',     'badge_cls' => 'cat-icon-violet'],
];

// Riwayat aktivitas terbaru untuk panel kanan
$terbaru = $pdo->query(
    'SELECT m.id, m.tanggal, m.jenis, m.jumlah, m.created_at,
            b.id AS barang_id, b.nama AS barang, b.satuan,
            u.nama AS petugas
       FROM mutasi_stok m
       JOIN barang b ON b.id = m.barang_id
       LEFT JOIN users u ON u.id = m.user_id
      ORDER BY m.tanggal DESC, m.id DESC
      LIMIT 12'
)->fetchAll();

function waktu_relatif(?string $createdAt, string $tanggal): string
{
    $ref = $createdAt ? strtotime($createdAt) : strtotime($tanggal . ' 12:00:00');
    if (!$ref) {
        return tgl($tanggal);
    }
    $diff = time() - $ref;
    if ($diff < 60) return 'Baru saja';
    if ($diff < 3600) return floor($diff / 60) . ' min ago';
    if ($diff < 86400) return floor($diff / 3600) . ' jam lalu';
    if ($diff < 604800) return floor($diff / 86400) . ' hari lalu';
    return tgl($tanggal);
}


// Perbandingan barang masuk 7 hari terakhir vs 7 hari sebelumnya
$masuk7     = (int) $pdo->query("SELECT COALESCE(SUM(jumlah), 0) FROM mutasi_stok WHERE jenis IN ('masuk','awal') AND tanggal >= CURDATE() - INTERVAL 6 DAY")->fetchColumn();
$masukPrev7 = (int) $pdo->query("SELECT COALESCE(SUM(jumlah), 0) FROM mutasi_stok WHERE jenis IN ('masuk','awal') AND tanggal >= CURDATE() - INTERVAL 13 DAY AND tanggal < CURDATE() - INTERVAL 6 DAY")->fetchColumn();
if ($masukPrev7 > 0) {
    $deltaPct = (int) round((($masuk7 - $masukPrev7) / $masukPrev7) * 100);
} else {
    $deltaPct = $masuk7 > 0 ? 100 : 0;
}

layout_start('Dashboard', 'dashboard', [
    'greeting'  => true,
    'has_chart' => true,
]);
?>

<section class="dash-grid">

  <!-- Grafik masuk vs keluar -->
  <div class="dash-card dc-chart stagger-item" style="--stagger: 1">
    <div class="dc-head">
      <div>
        <h2>Pergerakan Stok</h2>
        <p class="dash-sub">Barang masuk dibanding barang keluar</p>
      </div>
      <div class="seg" role="group" aria-label="Periode grafik">
        <button type="button" data-chart-period="harian" class="<?= $defaultPeriode === 'harian' ? 'active' : '' ?>">10 Hari</button>
        <button type="button" data-chart-period="bulanan" class="<?= $defaultPeriode === 'bulanan' ? 'active' : '' ?>">Bulanan</button>
      </div>
    </div>
    <div class="chart-big">
      <strong><span data-count="<?= $totalMasuk30 ?>"><?= angka($totalMasuk30) ?></span></strong>
      <small>unit masuk, 30 hari terakhir</small>
      <span class="delta <?= $deltaPct < 0 ? 'neg' : '' ?>" title="Dibanding 7 hari sebelumnya">
        <?= icon($deltaPct < 0 ? 'down' : 'up', 12) ?> <?= abs($deltaPct) ?>%
      </span>
    </div>
    <div class="chart-stage">
      <canvas id="stockChart"
              data-chart="<?= e(json_encode($chartPayload, JSON_UNESCAPED_UNICODE)) ?>"
              aria-label="Grafik batang stok masuk dan keluar"></canvas>
    </div>
    <div class="chart-legend">
      <span><i style="background:#166534"></i>Masuk</span>
      <span><i style="background:#C6F36B"></i>Keluar</span>
    </div>
  </div>

  <!-- KPI 1 -->
  <div class="dash-card kpi kpi-1 stagger-item" style="--stagger: 2">
    <div>
      <div class="kpi-top"><span>Nilai Persediaan</span><span class="kpi-ic"><?= icon('box', 20) ?></span></div>
      <div class="kpi-val kpi-money" style="margin-top:14px"><small>Rp</small> <span data-count="<?= $nilaiPersediaan ?>"><?= angka($nilaiPersediaan) ?></span></div>
    </div>
    <div>
      <div class="kpi-track"><div class="kpi-fill <?= $kapasitasPersen < 50 ? 'bad' : ($kapasitasPersen < 80 ? 'warn' : '') ?>" data-progress="<?= $kapasitasPersen ?>"></div></div>
      <div class="kpi-foot"><?= angka($totalBarang) ?> item &middot; <?= $amanCount ?> aman &middot; <?= count($kritis) ?> kritis &middot; <?= angka($totalUnitStok) ?> unit</div>
    </div>
  </div>

  <!-- KPI 2 -->
  <div class="dash-card kpi kpi-2 stagger-item" style="--stagger: 3">
    <div>
      <div class="kpi-top"><span>Keluar Hari Ini</span><span class="kpi-ic out"><?= icon('up', 20) ?></span></div>
      <div class="kpi-val" style="margin-top:14px"><span data-count="<?= $keluarHariIni ?>"><?= angka($keluarHariIni) ?></span> <small>unit</small></div>
    </div>
    <div class="kpi-foot">
      <?= icon('down', 14) ?> Omzet 30 hari: <?= rupiah($omzet30) ?> &middot; masuk hari ini <?= angka($masukHariIni) ?> unit &middot; <?= angka($mutasiHariIni) ?> mutasi
    </div>
  </div>

  <!-- Status stok & barang kritis -->
  <div class="dash-card dc-status stagger-item" style="--stagger: 4">
    <div class="status-hero <?= $kritis ? 'is-bad' : '' ?>">
      <div class="eyebrow"><?= $kritis ? 'Perlu restock segera' : 'Kondisi gudang' ?></div>
      <div class="big">
        <?php if ($kritis): ?>
          <span data-count="<?= count($kritis) ?>"><?= count($kritis) ?></span> <small>item kritis</small>
        <?php else: ?>
          Stok Aman
        <?php endif; ?>
      </div>
      <p>
        <?php if ($kritis): ?>
          <?= e($kritis[0]['nama']) ?> tersisa <?= angka($kritis[0]['stok']) ?> <?= e($kritis[0]['satuan']) ?>
        <?php else: ?>
          Semua barang di atas batas minimum &middot; pemakaian 30 hari: <?= angka($totalKeluar30) ?> unit
        <?php endif; ?>
      </p>
      <a class="go" href="<?= $kritis ? 'barang.php?tampil=kritis' : 'barang.php' ?>" title="Lihat detail stok" aria-label="Lihat detail stok"><?= icon('arrow-right', 18) ?></a>
    </div>

    <div>
      <div class="dc-head" style="margin-bottom:4px"><h3>Perlu Diperhatikan</h3></div>
      <div class="crit-list">
        <?php if (!$kritis): ?>
          <div class="crit-empty">Belum ada barang di bawah batas minimum.</div>
        <?php else: foreach (array_slice($kritis, 0, 4) as $k): ?>
          <a class="crit-row" href="barang.php?q=<?= urlencode($k['nama']) ?>">
            <span class="crit-ico"><?= icon('alert', 18) ?></span>
            <span><strong><?= e($k['nama']) ?></strong><small><?= e($k['kategori']) ?> &middot; min <?= angka($k['stok_minimum']) ?></small></span>
            <span class="crit-qty"><?= angka($k['stok']) ?> <?= e($k['satuan']) ?></span>
          </a>
        <?php endforeach; endif; ?>
      </div>
    </div>
  </div>

  <!-- Riwayat aktivitas -->
  <div class="dash-card dc-feed stagger-item" style="--stagger: 5">
    <div class="dc-head">
      <div>
        <h2>Riwayat Aktivitas</h2>
        <p class="dash-sub">Transaksi stok terbaru</p>
      </div>
      <div class="feed-tools">
        <div class="seg" data-feed-filter role="group" aria-label="Filter aktivitas">
          <button type="button" class="active" data-filter="all">Semua</button>
          <button type="button" data-filter="masuk">Masuk</button>
          <button type="button" data-filter="keluar">Keluar</button>
        </div>
        <a href="mutasi.php" class="feed-link">Lihat semua</a>
      </div>
    </div>

    <div class="feed-table" id="activityFeed">
      <?php if (!$terbaru): ?>
        <div class="feed-empty">
          Belum ada riwayat transaksi stok.
          <?php if (is_petugas()): ?> <a href="transaksi.php?jenis=masuk">Catat transaksi</a><?php endif; ?>
        </div>
      <?php else: foreach (array_slice($terbaru, 0, 8) as $t):
          $petugasNama = $t['petugas'] ?? 'Sistem';
          $isOut  = $t['jenis'] === 'keluar';
          $tanda  = $isOut ? '-' : '+';
      ?>
        <a class="feed-row <?= $isOut ? 'is-out' : '' ?>" style="color:inherit" href="mutasi.php?barang=<?= (int) $t['barang_id'] ?>" data-activity-type="<?= $isOut ? 'keluar' : 'masuk' ?>">
          <span class="av"><?= icon($isOut ? 'up' : 'down', 18) ?></span>
          <span><strong title="<?= e($t['barang']) ?>"><?= e($t['barang']) ?></strong><small><?= e(label_jenis($t['jenis'])) ?></small></span>
          <span class="who"><?= e($petugasNama) ?></span>
          <span class="qty <?= $isOut ? 'is-out' : 'is-in' ?>"><?= $tanda . angka($t['jumlah']) ?> <?= e($t['satuan']) ?></span>
          <span class="when"><?= e(waktu_relatif($t['created_at'] ?? null, $t['tanggal'])) ?></span>
        </a>
      <?php endforeach; ?>
        <div class="feed-empty feed-filter-empty" hidden>Tidak ada transaksi pada filter ini.</div>
      <?php endif; ?>
    </div>
  </div>

</section>

<?php layout_end(); ?>
