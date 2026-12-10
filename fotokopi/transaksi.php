<?php
/*
 * Flowchart transaksi (hanya petugas):
 *   Menu utama > Jenis transaksi?
 *     Stok awal : dicatat satu kali per barang
 *     Masuk     : penerimaan > tambah stok
 *     Keluar    : pemakaian > stok cukup? (Tidak: kembali ke form, stok tetap) > kurangi stok
 *   > simpan ke database > stok <= minimum? (Ya: peringatan stok / status kritis) > selesai
 */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';
require_petugas();

$pdo   = db();
$jenis = $_GET['jenis'] ?? $_POST['jenis'] ?? 'masuk';
if (!in_array($jenis, ['awal', 'masuk', 'keluar'], true)) {
    $jenis = 'masuk';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    // Formulir yang sama tidak boleh diproses dua kali (klik Simpan berulang / kirim ulang).
    if (!form_token_pakai()) {
        flash('warning', 'Formulir ini sudah pernah dikirim atau sudah kedaluwarsa, jadi tidak dicatat lagi. Cek menu Riwayat Mutasi, lalu isi ulang kalau memang belum tercatat.');
        redirect('transaksi.php?jenis=' . $jenis);
    }

    $tanggal    = $_POST['tanggal'] ?? '';
    $barangId   = (int) ($_POST['barang_id'] ?? 0);
    $minJumlah  = $jenis === 'awal' ? 0 : 1;   // stok awal boleh 0 untuk barang yang belum ada isinya
    $jumlah     = filter_var($_POST['jumlah'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => $minJumlah, 'max_range' => 1000000]]);
    $supplierId = (int) ($_POST['supplier_id'] ?? 0);
    $catatan    = trim($_POST['catatan'] ?? '');
    $balik      = 'transaksi.php?jenis=' . $jenis . '&barang=' . $barangId;

    $err = [];
    if (!tanggal_valid($tanggal) || $tanggal > date('Y-m-d')) $err[] = 'Tanggal tidak valid (tidak boleh lebih dari hari ini).';
    if ($barangId <= 0) $err[] = 'Pilih barang terlebih dahulu.';
    if ($jumlah === false) $err[] = $jenis === 'awal' ? 'Jumlah harus angka bulat 0 atau lebih.' : 'Jumlah harus berupa angka bulat positif (minimal 1).';
    if (mb_strlen($catatan) > 150) $err[] = 'Catatan maksimal 150 karakter.';
    if ($err) {
        flash('error', implode(' ', $err));
        redirect($balik);
    }

    $gagal = null;
    $b = null;
    $pdo->beginTransaction();
    try {
        // Kunci baris barang supaya dua transaksi bersamaan tidak saling menimpa stok.
        $st = $pdo->prepare('SELECT id, nama, stok, stok_minimum, satuan, aktif FROM barang WHERE id = ? FOR UPDATE');
        $st->execute([$barangId]);
        $b = $st->fetch();

        $st = $pdo->prepare("SELECT tanggal FROM mutasi_stok WHERE barang_id = ? AND jenis = 'awal' ORDER BY id LIMIT 1");
        $st->execute([$barangId]);
        $tglAwal = $st->fetchColumn();   // false kalau stok awal belum dicatat

        if (!$b || (int) $b['aktif'] !== 1) {
            $gagal = 'Barang tidak ditemukan atau sudah dinonaktifkan.';
        } elseif ($jenis === 'awal' && $tglAwal !== false) {
            $gagal = 'Stok awal ' . $b['nama'] . ' sudah dicatat pada ' . tgl($tglAwal) . ' dan hanya boleh dicatat satu kali.';
        } elseif ($jenis !== 'awal' && $tglAwal === false) {
            $gagal = 'Catat stok awal ' . $b['nama'] . ' terlebih dahulu.';
        } elseif ($jenis !== 'awal' && $tanggal < $tglAwal) {
            $gagal = 'Tanggal tidak boleh lebih awal dari tanggal stok awal (' . tgl($tglAwal) . ').';
        } elseif ($jenis === 'keluar' && (int) $b['stok'] < $jumlah) {
            // Flowchart: stok cukup? Tidak -> kembali ke form, stok tidak berubah
            $gagal = 'Stok tidak cukup. Stok ' . $b['nama'] . ' saat ini hanya ' . angka($b['stok']) . ' ' . $b['satuan'] . '.';
        } elseif ($jenis === 'keluar') {
            $gagal = cek_saldo_tidak_negatif($pdo, $barangId, $tanggal, $jumlah);
        }

        if ($gagal === null && $jenis === 'masuk' && $supplierId > 0) {
            $cek = $pdo->prepare('SELECT COUNT(*) FROM supplier WHERE id = ?');
            $cek->execute([$supplierId]);
            if ((int) $cek->fetchColumn() === 0) {
                $gagal = 'Supplier tidak ditemukan.';
            }
        }

        if ($gagal === null) {
            if ($jenis === 'keluar') {
                $up = $pdo->prepare('UPDATE barang SET stok = stok - ? WHERE id = ? AND stok >= ?');
                $up->execute([$jumlah, $barangId, $jumlah]);
                if ($up->rowCount() !== 1) {
                    $gagal = 'Stok tidak cukup untuk jumlah tersebut.';
                }
            } else {
                $up = $pdo->prepare('UPDATE barang SET stok = stok + ? WHERE id = ?');
                $up->execute([$jumlah, $barangId]);
            }
        }

        if ($gagal === null) {
            $pdo->prepare('INSERT INTO mutasi_stok (tanggal, barang_id, jenis, jumlah, supplier_id, catatan, user_id) VALUES (?,?,?,?,?,?,?)')
                ->execute([
                    $tanggal, $barangId, $jenis, $jumlah,
                    ($jenis === 'masuk' && $supplierId > 0) ? $supplierId : null,
                    $catatan !== '' ? $catatan : null,
                    user()['id'],
                ]);
            $pdo->commit();
        } else {
            $pdo->rollBack();
        }
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }

    if ($gagal !== null) {
        flash('error', $gagal);
        redirect($balik);
    }

    $stokBaru = (int) $b['stok'] + ($jenis === 'keluar' ? -$jumlah : $jumlah);
    $aksi = ['awal' => 'dicatat sebagai stok awal', 'masuk' => 'bertambah', 'keluar' => 'berkurang'][$jenis];
    flash('success', 'Transaksi berhasil! Stok ' . $b['nama'] . ' ' . $aksi . ' ' . angka($jumlah) . ' ' . $b['satuan']
        . ', stok tersedia sekarang ' . angka($stokBaru) . ' ' . $b['satuan'] . '.');

    // Flowchart: stok <= minimum? Ya -> peringatan stok (barang berstatus kritis)
    if ($stokBaru <= (int) $b['stok_minimum']) {
        flash('warning', 'Peringatan stok: ' . $b['nama'] . ' berstatus KRITIS, tinggal ' . angka($stokBaru) . ' ' . $b['satuan']
            . ' (batas minimum ' . angka($b['stok_minimum']) . '). Segera lakukan pembelian!');
    }
    redirect('transaksi.php?jenis=' . $jenis);
}

$semuaBarang = $pdo->query(
    "SELECT b.id, b.kode, b.nama, b.stok, b.stok_minimum, b.satuan,
            (SELECT COUNT(*) FROM mutasi_stok m WHERE m.barang_id = b.id AND m.jenis = 'awal') AS ada_awal
       FROM barang b WHERE b.aktif = 1 ORDER BY b.kode"
)->fetchAll();
// Stok awal hanya untuk barang yang belum punya stok awal; penerimaan/pemakaian hanya untuk yang sudah.
$barangList = array_values(array_filter($semuaBarang, fn($b) => $jenis === 'awal' ? (int) $b['ada_awal'] === 0 : (int) $b['ada_awal'] > 0));

$supplierList = $pdo->query('SELECT id, nama FROM supplier ORDER BY nama')->fetchAll();
$pilih        = (int) ($_GET['barang'] ?? 0);
$terbaru      = $pdo->query(
    'SELECT m.tanggal, m.jenis, m.jumlah, b.nama AS barang, b.satuan
       FROM mutasi_stok m JOIN barang b ON b.id = m.barang_id
      ORDER BY m.tanggal DESC, m.id DESC LIMIT 6'
)->fetchAll();

$judul = ['awal' => 'Catat stok awal (satu kali per barang)', 'masuk' => 'Catat penerimaan barang (barang masuk)', 'keluar' => 'Catat pemakaian barang (barang keluar)'][$jenis];
$activeMenu = $jenis === 'keluar' ? 'transaksi_keluar' : 'transaksi_masuk';

layout_start('Transaksi Persediaan', $activeMenu, ['eyebrow' => 'Mutasi Stok']);
?>
<div class="tabs">
  <a class="tab <?= $jenis === 'awal' ? 'active' : '' ?>" href="transaksi.php?jenis=awal"><?= icon('plus', 15) ?> Stok Awal</a>
  <a class="tab <?= $jenis === 'masuk' ? 'active' : '' ?>" href="transaksi.php?jenis=masuk"><?= icon('down', 15) ?> Penerimaan</a>
  <a class="tab <?= $jenis === 'keluar' ? 'active' : '' ?>" href="transaksi.php?jenis=keluar"><?= icon('up', 15) ?> Pemakaian</a>
  <a class="tab" href="pemakaian.php"><?= icon('layers', 15) ?> Pemakaian Harian</a>
</div>

<div class="grid cols-split">
  <div class="card">
    <h2><?= e($judul) ?></h2>
    <form method="post" data-sekali>
      <?= csrf_field() ?>
      <?= form_token_field() ?>
      <input type="hidden" name="jenis" value="<?= e($jenis) ?>">

      <div class="field">
        <label for="tanggal">Tanggal</label>
        <input type="date" id="tanggal" name="tanggal" value="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>" required>
      </div>

      <div class="field">
        <label for="barang_id">Barang</label>
        <select id="barang_id" name="barang_id" required>
          <option value="">-- Pilih barang --</option>
          <?php foreach ($barangList as $b): ?>
            <option value="<?= (int) $b['id'] ?>"
                    data-stok="<?= (int) $b['stok'] ?>" data-satuan="<?= e($b['satuan']) ?>" data-min="<?= (int) $b['stok_minimum'] ?>"
                    <?= $pilih === (int) $b['id'] ? 'selected' : '' ?>>
              <?= e($b['kode']) ?> - <?= e($b['nama']) ?> (<?= e($b['satuan']) ?>)
            </option>
          <?php endforeach; ?>
        </select>
        <div class="stok-preview" id="stok-info"></div>
        <?php if (!$barangList): ?>
          <div class="hint">
            <?php if ($jenis === 'awal'): ?>Semua barang aktif sudah punya stok awal. Tambah barang baru di <a href="barang.php">Data Barang</a>.
            <?php else: ?>Belum ada barang dengan stok awal. Catat dulu di tab <a href="transaksi.php?jenis=awal">Stok Awal</a>.<?php endif; ?>
          </div>
        <?php endif; ?>
      </div>

      <?php if ($jenis === 'masuk'): ?>
        <div class="field">
          <label for="supplier_id">Supplier (opsional)</label>
          <select id="supplier_id" name="supplier_id">
            <option value="0">-- Tanpa supplier --</option>
            <?php foreach ($supplierList as $s): ?>
              <option value="<?= (int) $s['id'] ?>"><?= e($s['nama']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>

      <div class="field">
        <label for="jumlah">Jumlah (dalam satuan dasar barang)</label>
        <input type="number" id="jumlah" name="jumlah" min="<?= $jenis === 'awal' ? 0 : 1 ?>" step="1" placeholder="0" required>
        <?php if ($jenis === 'awal'): ?><div class="hint">Isi 0 jika barang baru belum ada isinya.</div><?php endif; ?>
      </div>

      <div class="field">
        <label for="catatan">Catatan (opsional)</label>
        <input type="text" id="catatan" name="catatan" maxlength="150" placeholder="Contoh: Pembelian mingguan / Pemakaian cetak">
      </div>

      <button class="btn btn-blue" type="submit"><?= icon('check', 16) ?> Simpan Transaksi</button>
    </form>
  </div>

  <div class="card">
    <h2>Mutasi Terakhir</h2>
    <?php if (!$terbaru): ?>
      <p class="empty">Belum ada mutasi.</p>
    <?php else: ?>
      <ul class="recent">
        <?php foreach ($terbaru as $t):
            $badge = $t['jenis'] === 'keluar' ? 'badge-out' : ($t['jenis'] === 'awal' ? 'badge-awal' : 'badge-in'); ?>
          <li>
            <div><strong><?= e($t['barang']) ?></strong><small><?= e(tgl($t['tanggal'])) ?> &middot; <?= e(label_jenis($t['jenis'])) ?></small></div>
            <div><span class="badge <?= $badge ?>"><?= $t['jenis'] === 'keluar' ? '-' : '+' ?><?= angka($t['jumlah']) ?> <?= e($t['satuan']) ?></span></div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <p class="hint" style="margin-top:14px">Riwayat lengkap dan penyaringan ada di menu <a href="mutasi.php">Riwayat Mutasi</a>.</p>
  </div>
</div>
<?php layout_end();
