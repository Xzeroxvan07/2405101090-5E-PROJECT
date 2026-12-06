<?php
require __DIR__ . '/config.php';
cek_database();
?>
<!doctype html>
<html lang="id" data-tema="hijau">
  <head>
    <meta charset="utf-8" />
    <meta
      name="viewport"
      content="width=device-width, initial-scale=1, viewport-fit=cover"
    />
    <title>GameVault – Top Up Game dan Pulsa | UTS-5E</title>
    <link rel="stylesheet" href="css/style.css" />
  </head>
  <body data-app="shop">
    <header class="nv" id="nav"></header>
    <main class="wr" id="app"></main>
    <footer>
      © 2026 GameVault · Dibuat oleh Bhakti Saputra · 2405101090 · 5E<br />Proyek
      UTS Pemrograman Web · UTS-5E (HTML, CSS, JavaScript, PHP, PostgreSQL) ·
      <a href="admin.php">Panel Admin</a><br /><small id="dm"></small>
    </footer>
    <div id="mo"></div>
    <div id="tsw"></div>
    <script src="js/qrcode.js"></script>
    <script src="js/script.js"></script>
  </body>
</html>
