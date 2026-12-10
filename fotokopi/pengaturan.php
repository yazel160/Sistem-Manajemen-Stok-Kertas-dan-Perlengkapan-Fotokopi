<?php
// Pengaturan akun: ubah password sendiri.
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';
require_login();

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $lama    = $_POST['lama'] ?? '';
    $baru    = $_POST['baru'] ?? '';
    $konfirm = $_POST['konfirmasi'] ?? '';

    $st = $pdo->prepare('SELECT password FROM users WHERE id = ?');
    $st->execute([user()['id']]);
    $hash = $st->fetchColumn();

    if (!$hash || !password_verify($lama, $hash)) {
        flash('error', 'Password lama salah.');
    } elseif (strlen($baru) < 6) {
        flash('error', 'Password baru minimal 6 karakter.');
    } elseif ($baru !== $konfirm) {
        flash('error', 'Konfirmasi password tidak sama dengan password baru.');
    } else {
        $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')
            ->execute([password_hash($baru, PASSWORD_DEFAULT), user()['id']]);
        flash('success', 'Password berhasil diubah.');
    }
    redirect('pengaturan.php');
}

layout_start('Pengaturan Akun', 'pengaturan');
?>
<div class="grid cols-2">
  <div class="card profile">
    <div class="avatar"><?= icon('user', 34) ?></div>
    <h2 style="margin-bottom:4px"><?= e(user()['nama']) ?></h2>
    <div class="profile-meta">@<?= e(user()['username']) ?> &middot; <span class="badge badge-awal" style="text-transform:capitalize"><?= e(user()['role']) ?></span></div>
  </div>

  <div class="card">
    <h2>Ubah Password</h2>
    <form method="post" autocomplete="off">
      <?= csrf_field() ?>
      <div class="field"><label for="lama">Password lama</label><input type="password" id="lama" name="lama" required></div>
      <div class="field"><label for="baru">Password baru</label><input type="password" id="baru" name="baru" minlength="6" placeholder="Minimal 6 karakter" required></div>
      <div class="field"><label for="konfirmasi">Konfirmasi password baru</label><input type="password" id="konfirmasi" name="konfirmasi" minlength="6" required></div>
      <button class="btn btn-blue" type="submit">Simpan Perubahan</button>
    </form>
  </div>
</div>
<?php layout_end();
