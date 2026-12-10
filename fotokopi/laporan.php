<?php
/*
 * Dua laporan manajerial (bisa dicetak lewat tombol Cetak di peramban):
 *   1. Persediaan dan mutasi per periode : saldo awal periode, penerimaan, pengeluaran, saldo akhir
 *   2. Pemakaian barang dan stok kritis  : total pengeluaran selama periode + saldo untuk prioritas pembelian
 * Semua angka dihitung dari tabel mutasi_stok.
 */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';
require_login();

$pdo = db();
$daftarKategori = ['Kertas', 'Tinta & Toner', 'Alat Tulis', 'Lainnya'];

$jenis  = ($_GET['jenis'] ?? 'persediaan') === 'pemakaian' ? 'pemakaian' : 'persediaan';
$dari   = $_GET['dari']   ?? date('Y-m-01');
$sampai = $_GET['sampai'] ?? date('Y-m-d');
$kat    = $_GET['kategori'] ?? '';
if (!tanggal_valid($dari))   $dari   = date('Y-m-01');
if (!tanggal_valid($sampai)) $sampai = date('Y-m-d');
if ($dari > $sampai) {
    [$dari, $sampai] = [$sampai, $dari];
}
if (!in_array($kat, $daftarKategori, true)) $kat = '';
$filterKat = $kat !== '' ? ' WHERE b.kategori = ?' : '';

if ($jenis === 'persediaan') {
    // Saldo awal periode = seluruh mutasi SEBELUM tanggal "dari" (termasuk dari periode-periode sebelumnya).
    // Penerimaan periode ikut menghitung stok awal yang dicatat di dalam periode.
    $st = $pdo->prepare(
        "SELECT b.kode, b.nama, b.satuan, b.aktif, b.harga_beli, b.harga_jual,
                COALESCE(SUM(CASE WHEN m.tanggal < ? THEN (CASE WHEN m.jenis = 'keluar' THEN -m.jumlah ELSE m.jumlah END) END), 0) AS saldo_awal,
                COALESCE(SUM(CASE WHEN m.tanggal BETWEEN ? AND ? AND m.jenis IN ('awal','masuk') THEN m.jumlah END), 0) AS penerimaan,
                COALESCE(SUM(CASE WHEN m.tanggal BETWEEN ? AND ? AND m.jenis = 'keluar' THEN m.jumlah END), 0) AS pengeluaran
           FROM barang b
           LEFT JOIN mutasi_stok m ON m.barang_id = b.id AND m.tanggal <= ?"
        . $filterKat .
        ' GROUP BY b.id, b.kode, b.nama, b.satuan, b.aktif, b.harga_beli, b.harga_jual ORDER BY b.kode'
    );
    $args = [$dari, $dari, $sampai, $dari, $sampai, $sampai];
    if ($kat !== '') $args[] = $kat;
    $st->execute($args);
    $rows = $st->fetchAll();
} else {
    $st = $pdo->prepare(
        "SELECT b.kode, b.nama, b.satuan, b.stok_minimum, b.harga_beli, b.harga_jual,
                COALESCE(SUM(CASE WHEN m.jenis = 'keluar' AND m.tanggal BETWEEN ? AND ? THEN m.jumlah END), 0) AS pemakaian,
                COALESCE(SUM(CASE WHEN m.jenis = 'keluar' THEN -m.jumlah ELSE m.jumlah END), 0) AS saldo
           FROM barang b
           LEFT JOIN mutasi_stok m ON m.barang_id = b.id AND m.tanggal <= ?
          WHERE b.aktif = 1" . ($kat !== '' ? ' AND b.kategori = ?' : '') .
        ' GROUP BY b.id, b.kode, b.nama, b.satuan, b.stok_minimum, b.harga_beli, b.harga_jual'
    );
    $args = [$dari, $sampai, $sampai];
    if ($kat !== '') $args[] = $kat;
    $st->execute($args);
    $rows = $st->fetchAll();

    foreach ($rows as &$r) {
        $r['kritis']     = (int) $r['saldo'] <= (int) $r['stok_minimum'];
        $r['kekurangan'] = max(0, (int) $r['stok_minimum'] - (int) $r['saldo']);
    }
    unset($r);
    // Urutan prioritas pembelian: yang kritis dulu (paling tipis di atas), lalu yang pemakaiannya terbanyak.
    usort($rows, function ($a, $b) {
        if ($a['kritis'] !== $b['kritis']) return $a['kritis'] ? -1 : 1;
        if ($a['kritis']) {
            $sel = ((int) $a['saldo'] - (int) $a['stok_minimum']) <=> ((int) $b['saldo'] - (int) $b['stok_minimum']);
            if ($sel !== 0) return $sel;
        }
        return (int) $b['pemakaian'] <=> (int) $a['pemakaian'];
    });
    $no = 0;
    foreach ($rows as &$r) {
        $r['prioritas'] = $r['kritis'] ? ++$no : null;
    }
    unset($r);
}

// Total rupiah untuk ringkasan laporan
$tot = ['nilai_akhir' => 0, 'nilai_terima' => 0, 'nilai_keluar' => 0, 'omzet' => 0, 'laba' => 0, 'restock' => 0];
foreach ($rows as $r) {
    if ($jenis === 'persediaan') {
        $akhir = (int) $r['saldo_awal'] + (int) $r['penerimaan'] - (int) $r['pengeluaran'];
        $tot['nilai_akhir']  += $akhir * (int) $r['harga_beli'];
        $tot['nilai_terima'] += (int) $r['penerimaan'] * (int) $r['harga_beli'];
        $tot['nilai_keluar'] += (int) $r['pengeluaran'] * (int) $r['harga_beli'];
    } else {
        $tot['omzet']   += (int) $r['pemakaian'] * (int) $r['harga_jual'];
        $tot['laba']    += (int) $r['pemakaian'] * ((int) $r['harga_jual'] - (int) $r['harga_beli']);
        $tot['restock'] += (int) $r['kekurangan'] * (int) $r['harga_beli'];
    }
}

$qs = fn(array $o) => http_build_query(array_merge(['jenis' => $jenis, 'dari' => $dari, 'sampai' => $sampai, 'kategori' => $kat], $o));

layout_start('Laporan', 'laporan');
?>
<div class="tabs no-print">
  <a class="tab <?= $jenis === 'persediaan' ? 'active' : '' ?>" href="laporan.php?<?= e($qs(['jenis' => 'persediaan'])) ?>">Persediaan dan Mutasi</a>
  <a class="tab <?= $jenis === 'pemakaian' ? 'active' : '' ?>" href="laporan.php?<?= e($qs(['jenis' => 'pemakaian'])) ?>">Pemakaian dan Stok Kritis</a>
</div>

<form class="card no-print" method="get" style="margin-bottom:18px">
  <input type="hidden" name="jenis" value="<?= e($jenis) ?>">
  <div class="toolbar" style="margin-bottom:0">
    <div class="actions" style="flex:1;align-items:end">
      <div><label for="dari">Dari tanggal</label><input type="date" id="dari" name="dari" value="<?= e($dari) ?>" required></div>
      <div><label for="sampai">Sampai tanggal</label><input type="date" id="sampai" name="sampai" value="<?= e($sampai) ?>" required></div>
      <div>
        <label for="kategori">Kategori</label>
        <select id="kategori" name="kategori">
          <option value="">Semua kategori</option>
          <?php foreach ($daftarKategori as $k): ?><option <?= $kat === $k ? 'selected' : '' ?>><?= e($k) ?></option><?php endforeach; ?>
        </select>
      </div>
      <button class="btn btn-blue" type="submit">Tampilkan</button>
    </div>
    <button class="btn btn-light" type="button" onclick="window.print()"><?= icon('printer', 16) ?> Cetak Laporan</button>
  </div>
</form>

<div class="print-only">
  <h2><?= $jenis === 'persediaan' ? 'Laporan Persediaan dan Mutasi Stok' : 'Laporan Pemakaian Barang dan Stok Kritis' ?></h2>
  <div>Fotokopi - Kertas A4 dan Perlengkapan &middot; Periode <?= e(tgl($dari)) ?> s/d <?= e(tgl($sampai)) ?><?= $kat !== '' ? ' &middot; Kategori ' . e($kat) : '' ?> &middot; Dicetak <?= e(date('d/m/Y H:i')) ?></div>
</div>

<?php if ($jenis === 'persediaan'): ?>
<div class="sum-grid">
  <div class="sum-box"><span>Nilai persediaan akhir</span><strong><?= rupiah($tot['nilai_akhir']) ?></strong></div>
  <div class="sum-box"><span>Nilai barang diterima (periode)</span><strong><?= rupiah($tot['nilai_terima']) ?></strong></div>
  <div class="sum-box"><span>Nilai barang keluar (modal)</span><strong><?= rupiah($tot['nilai_keluar']) ?></strong></div>
</div>

<div class="card table-wrap">
  <div class="card-head">
    <h2>Persediaan dan Mutasi per Periode</h2>
    <span class="hint" style="margin:0"><?= e(tgl($dari)) ?> &ndash; <?= e(tgl($sampai)) ?></span>
  </div>
  <div class="table-scroll">
    <table>
      <thead>
        <tr>
          <th>No</th><th>Kode</th><th>Nama Barang</th><th>Satuan</th>
          <th class="num">Saldo Awal</th><th class="num">Penerimaan</th><th class="num">Pengeluaran</th><th class="num">Saldo Akhir</th><th class="num">Harga Beli</th><th class="num">Nilai Akhir</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$rows): ?><tr><td colspan="10" class="empty">Belum ada data barang.</td></tr><?php endif; ?>
        <?php foreach ($rows as $i => $r):
            $akhir = (int) $r['saldo_awal'] + (int) $r['penerimaan'] - (int) $r['pengeluaran']; ?>
          <tr class="<?= (int) $r['aktif'] === 0 ? 'row-off' : '' ?>">
            <td style="color:var(--muted)"><?= $i + 1 ?></td>
            <td><span class="code-pill"><?= e($r['kode']) ?></span></td>
            <td><strong><?= e($r['nama']) ?></strong><?= (int) $r['aktif'] === 0 ? ' (nonaktif)' : '' ?></td>
            <td><?= e($r['satuan']) ?></td>
            <td class="num"><?= angka($r['saldo_awal']) ?></td>
            <td class="num num-in"><?= $r['penerimaan'] > 0 ? '+' : '' ?><?= angka($r['penerimaan']) ?></td>
            <td class="num num-out"><?= $r['pengeluaran'] > 0 ? '-' : '' ?><?= angka($r['pengeluaran']) ?></td>
            <td class="num"><b><?= angka($akhir) ?></b></td>
            <td class="num"><?= rupiah($r['harga_beli']) ?></td>
            <td class="num"><b><?= rupiah($akhir * (int) $r['harga_beli']) ?></b></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
      <?php if ($rows): ?>
      <tfoot>
        <tr class="tr-total">
          <td colspan="9" style="text-align:right"><b>Total nilai persediaan akhir</b></td>
          <td class="num"><b><?= rupiah($tot['nilai_akhir']) ?></b></td>
        </tr>
      </tfoot>
      <?php endif; ?>
    </table>
  </div>
  <div class="table-foot">
    <p class="hint">Saldo awal = seluruh mutasi sebelum <?= e(tgl($dari)) ?>. Penerimaan sudah termasuk stok awal yang dicatat pada periode ini. Saldo akhir = saldo awal + penerimaan - pengeluaran, per <?= e(tgl($sampai)) ?>. Nilai akhir = saldo akhir x harga beli saat ini.</p>
  </div>
</div>

<?php else: ?>
<div class="sum-grid">
  <div class="sum-box"><span>Omzet pemakaian (harga jual)</span><strong><?= rupiah($tot['omzet']) ?></strong></div>
  <div class="sum-box"><span>Laba kotor</span><strong><?= rupiah($tot['laba']) ?></strong></div>
  <div class="sum-box"><span>Dana restock barang kritis</span><strong><?= rupiah($tot['restock']) ?></strong></div>
</div>

<div class="card table-wrap">
  <div class="card-head">
    <h2>Pemakaian Barang dan Stok Kritis</h2>
    <span class="hint" style="margin:0">Per <?= e(tgl($sampai)) ?></span>
  </div>
  <div class="table-scroll">
    <table>
      <thead>
        <tr>
          <th>Prioritas</th><th>Kode</th><th>Nama Barang</th><th>Satuan</th>
          <th class="num">Dipakai</th><th class="num">Saldo Stok</th><th class="num">Minimum</th><th class="num">Kekurangan</th><th class="num">Omzet</th><th class="num">Laba Kotor</th><th class="num">Restock</th><th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$rows): ?><tr><td colspan="12" class="empty">Belum ada data barang.</td></tr><?php endif; ?>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td><?= $r['prioritas'] ? '<span class="badge badge-low">#' . (int) $r['prioritas'] . '</span>' : '-' ?></td>
            <td><span class="code-pill"><?= e($r['kode']) ?></span></td>
            <td><strong><?= e($r['nama']) ?></strong></td>
            <td><?= e($r['satuan']) ?></td>
            <td class="num"><?= angka($r['pemakaian']) ?></td>
            <td class="num"><b><?= angka($r['saldo']) ?></b></td>
            <td class="num"><?= angka($r['stok_minimum']) ?></td>
            <td class="num"><?= $r['kekurangan'] > 0 ? '<span class="num-out">' . angka($r['kekurangan']) . '</span>' : '-' ?></td>
            <td class="num"><?= rupiah((int) $r['pemakaian'] * (int) $r['harga_jual']) ?></td>
            <td class="num num-in"><?= rupiah((int) $r['pemakaian'] * ((int) $r['harga_jual'] - (int) $r['harga_beli'])) ?></td>
            <td class="num"><?= $r['kekurangan'] > 0 ? rupiah((int) $r['kekurangan'] * (int) $r['harga_beli']) : '-' ?></td>
            <td><?= $r['kritis'] ? '<span class="badge badge-low">Kritis</span>' : '<span class="badge badge-ok">Aman</span>' ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
      <?php if ($rows): ?>
      <tfoot>
        <tr class="tr-total">
          <td colspan="8" style="text-align:right"><b>Total</b></td>
          <td class="num"><b><?= rupiah($tot['omzet']) ?></b></td>
          <td class="num"><b><?= rupiah($tot['laba']) ?></b></td>
          <td class="num"><b><?= rupiah($tot['restock']) ?></b></td>
          <td></td>
        </tr>
      </tfoot>
      <?php endif; ?>
    </table>
  </div>
  <div class="table-foot">
    <p class="hint">Barang kritis (saldo sama dengan atau di bawah batas minimum) diurutkan paling tipis lebih dulu, lalu yang pemakaiannya terbanyak. Saldo stok dihitung per <?= e(tgl($sampai)) ?>. Kekurangan = batas minimum - saldo. Omzet = pemakaian x harga jual, laba kotor = pemakaian x (harga jual - harga beli), dana restock = kekurangan x harga beli.</p>
  </div>
</div>
<?php endif; ?>
<?php layout_end();
