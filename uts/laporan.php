<?php
require __DIR__ . '/config.php';
cek_database();
$u = pengguna();
if (!$u || $u['role'] !== 'admin') {
    header('Location: admin.php');
    exit;
}
$h = fn($s) => htmlspecialchars((string) $s);

// gabungan tabel transaksi, users, produk, dan kategori
$daftar = db()->query("SELECT t.id_transaksi, t.tanggal, u.username, k.nama_game, p.nama_item, t.request_teks,
        t.target_id_game, t.metode_bayar, t.total, t.status
    FROM transaksi t
    JOIN users u ON u.id_user = t.id_user
    JOIN produk p ON p.id_produk = t.id_produk
    JOIN kategori k ON k.id_kategori = p.id_kategori
    ORDER BY t.tanggal DESC, t.id_transaksi DESC")->fetchAll();

// omzet pesanan sukses per kategori
$rekap = db()->query("SELECT k.nama_game, COUNT(*) AS jumlah, SUM(t.total) AS omzet
    FROM transaksi t
    JOIN produk p ON p.id_produk = t.id_produk
    JOIN kategori k ON k.id_kategori = p.id_kategori
    WHERE t.status = 'sukses'
    GROUP BY k.id_kategori, k.nama_game
    ORDER BY omzet DESC")->fetchAll();
$total = array_sum(array_column($rekap, 'omzet'));
?>
<!doctype html>
<html lang="id" data-tema="hijau">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Laporan Transaksi | GameVault</title>
  <link rel="stylesheet" href="css/style.css">
</head>
<body>
  <header class="nv">
    <a class="lg" href="admin.php"><span>GameVault Admin</span></a>
    <a class="l" href="admin.php">Kembali ke panel</a>
  </header>
  <main class="wr">
    <div class="pg">
      <h2 class="sh">Laporan Transaksi</h2>
      <p class="mu">Data diambil langsung dari database lewat query JOIN tabel transaksi, users, produk, dan kategori.</p>

      <h3 style="margin:24px 0 10px">Omzet pesanan sukses per kategori</h3>
      <div class="tw"><table>
        <tr><th>Kategori</th><th>Jumlah pesanan</th><th>Omzet</th></tr>
        <?php foreach ($rekap as $r): ?>
          <tr><td><?= $h($r['nama_game']) ?></td><td><?= (int) $r['jumlah'] ?></td><td><?= rupiah((int) $r['omzet']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$rekap): ?><tr><td colspan="3" class="mu">Belum ada pesanan sukses.</td></tr><?php endif; ?>
        <tr><td><b>Total</b></td><td></td><td><b><?= rupiah((int) $total) ?></b></td></tr>
      </table></div>

      <h3 style="margin:28px 0 10px">Semua transaksi</h3>
      <div class="tw"><table>
        <tr><th>Nota</th><th>Tanggal</th><th>Pembeli</th><th>Item</th><th>Tujuan</th><th>Bayar</th><th>Total</th><th>Status</th></tr>
        <?php foreach ($daftar as $r): ?>
          <tr>
            <td>GV-<?= str_pad($r['id_transaksi'], 4, '0', STR_PAD_LEFT) ?></td>
            <td><?= $h(format_tanggal($r['tanggal'])) ?></td>
            <td><?= $h($r['username']) ?></td>
            <td><?= $h($r['request_teks'] ?: $r['nama_game'] . ' - ' . $r['nama_item']) ?></td>
            <td><?= $h($r['target_id_game']) ?></td>
            <td><?= $h($r['metode_bayar']) ?></td>
            <td><?= rupiah((int) $r['total']) ?></td>
            <td><span class="bd <?= $h($r['status']) ?>"><?= $h($r['status']) ?></span></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$daftar): ?><tr><td colspan="8" class="mu">Belum ada transaksi.</td></tr><?php endif; ?>
      </table></div>
    </div>
  </main>
</body>
</html>
