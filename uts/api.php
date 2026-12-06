<?php
require __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

const METODE = ['QRIS', 'DANA', 'GoPay', 'OVO', 'Transfer BCA'];
const STATUS = ['pending', 'diproses', 'sukses', 'batal'];

$aksi = $_GET['aksi'] ?? '';
$in = json_decode(file_get_contents('php://input') ?: '[]', true);
$in = is_array($in) ? $in : [];

function keluar(array $data, int $kode = 200): void
{
    http_response_code($kode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function wajib_login(): array
{
    $u = pengguna();
    if (!$u) {
        throw new Galat('Silakan masuk dulu');
    }
    return $u;
}

function wajib_admin(): array
{
    $u = wajib_login();
    if ($u['role'] !== 'admin') {
        throw new Galat('Hanya admin yang boleh melakukan ini');
    }
    return $u;
}

function wajib_pembeli(): array
{
    $u = wajib_login();
    if ($u['role'] !== 'pembeli') {
        throw new Galat('Gunakan akun pembeli');
    }
    return $u;
}

function info_pengguna(array $u): array
{
    return ['id' => (int) $u['id_user'], 'n' => $u['username'], 'r' => $u['role']];
}

function ambil(string $sql, array $param = []): array
{
    $s = db()->prepare($sql);
    $s->execute($param);
    return $s->fetchAll();
}

function satu(string $sql, array $param = []): ?array
{
    return ambil($sql, $param)[0] ?? null;
}

function pesan_sistem(int $idTrx, string $isi): void
{
    $s = db()->prepare("INSERT INTO pesan (id_transaksi, pengirim, isi, waktu, dibaca) VALUES (?, 'sistem', ?, NOW(), 1)");
    $s->execute([$idTrx, $isi]);
}

// pengecekan ID, Zone ID, dan nomor HP sesuai kategori
function validasi_tujuan(array $kat, string $tj): string
{
    $tj = trim($tj);
    if ($kat['pulsa']) {
        $n = preg_replace('/^\+?62/', '0', preg_replace('/[\s-]/', '', $tj));
        if (!preg_match('/^08\d{8,11}$/', $n)) {
            throw new Galat('Nomor HP harus diawali 08 dan terdiri dari 10 sampai 13 digit');
        }
        foreach (explode(',', (string) $kat['awalan_nomor']) as $awalan) {
            if (str_starts_with($n, $awalan)) {
                return $n;
            }
        }
        throw new Galat('Nomor ini bukan nomor ' . str_replace('Pulsa ', '', $kat['nama_game']) . '. Cek lagi atau pilih provider lain');
    }
    if ($kat['pakai_zone']) {
        if (!preg_match('/^[\w#.\- ]{3,} \(\d{3,5}\)$/', $tj)) {
            throw new Galat('ID dan Zone ID tidak valid');
        }
        return $tj;
    }
    if (!preg_match('/^[\w#.\- ]{3,}$/', $tj)) {
        throw new Galat($kat['label_tujuan'] . ' tidak valid');
    }
    return $tj;
}

function cek_metode(string $m): string
{
    if (!in_array($m, METODE, true)) {
        throw new Galat('Metode pembayaran tidak dikenal');
    }
    return $m;
}

function dokumen(): array
{
    $me = pengguna();
    $admin = $me && $me['role'] === 'admin';
    $ms = fn($v) => $v ? strtotime($v) * 1000 : 0;

    $k = array_map(fn($r) => [
        'id' => (int) $r['id_kategori'], 'n' => $r['nama_game'], 'f' => $r['label_tujuan'],
        'z' => (int) $r['pakai_zone'], 'hp' => (int) $r['pulsa'],
        'px' => $r['awalan_nomor'] ? explode(',', $r['awalan_nomor']) : [],
    ], ambil('SELECT * FROM kategori ORDER BY id_kategori'));

    $p = array_map(fn($r) => [
        'id' => (int) $r['id_produk'], 'k' => (int) $r['id_kategori'], 'n' => $r['nama_item'], 'u' => (int) $r['unit'],
        'd' => (int) $r['harga_dasar'], 'fee' => (int) $r['biaya_layanan'], 'ppn' => (int) $r['ppn'],
        'h' => (int) $r['harga'], 's' => (int) $r['stok'],
    ], ambil('SELECT * FROM produk ORDER BY id_produk'));

    $t = $c = $b = $u = [];
    if ($me) {
        $rt = $admin ? ambil('SELECT * FROM transaksi ORDER BY id_transaksi')
            : ambil('SELECT * FROM transaksi WHERE id_user = ? ORDER BY id_transaksi', [$me['id_user']]);
        $t = array_map(fn($r) => [
            'id' => (int) $r['id_transaksi'], 'u' => (int) $r['id_user'], 'p' => (int) $r['id_produk'],
            'tj' => $r['target_id_game'], 'm' => $r['metode_bayar'], 'd' => $ms($r['tanggal']), 'st' => $r['status'],
            'h' => (int) $r['total'], 'dd' => (int) $r['harga_dasar'], 'fee' => (int) $r['biaya_layanan'],
            'ppn' => (int) $r['ppn'], 'paid' => $ms($r['dibayar_pada']), 'rq' => $r['request_teks'],
        ], $rt);
        $ids = array_column($t, 'id');
        if ($ids) {
            $in = implode(',', array_map('intval', $ids));
            $c = array_map(fn($r) => [
                'id' => (int) $r['id_pesan'], 't' => (int) $r['id_transaksi'], 'dari' => $r['pengirim'], 'isi' => $r['isi'],
                'gb' => $r['gambar'] ?? '', 'jenis' => $r['jenis'], 'rs' => $r['resi_json'] ? json_decode($r['resi_json'], true) : null,
                'd' => $ms($r['waktu']), 'r' => (bool) $r['dibaca'],
            ], ambil("SELECT * FROM pesan WHERE id_transaksi IN ($in) ORDER BY id_pesan"));
        }
        $rb = $admin ? ambil('SELECT * FROM tiket ORDER BY id_tiket')
            : ambil('SELECT * FROM tiket WHERE id_user = ? ORDER BY id_tiket', [$me['id_user']]);
        $b = array_map(fn($r) => [
            'id' => (int) $r['id_tiket'], 'u' => (int) $r['id_user'], 'k' => $r['topik'], 't' => (int) $r['id_transaksi'],
            'm' => $r['pesan'], 'd' => $ms($r['waktu']), 'st' => $r['status'], 'r' => $r['balasan'],
        ], $rb);
        if ($admin) {
            $u = array_map('info_pengguna', ambil('SELECT id_user, username, role FROM users ORDER BY id_user'));
        }
    }
    return ['_v' => versi(), 'me' => $me ? info_pengguna($me) : null, 'k' => $k, 'p' => $p, 't' => $t, 'c' => $c, 'b' => $b, 'u' => $u];
}

function versi(): int
{
    return (int) db()->query("SELECT nilai FROM pengaturan WHERE kunci = 'versi'")->fetchColumn();
}

function aksi_login(array $in): array
{
    $area = ($_GET['area'] ?? '') === 'admin' ? 'admin' : 'toko';
    $u = satu('SELECT * FROM users WHERE LOWER(username) = LOWER(?)', [trim($in['username'] ?? '')]);
    if (!$u || !password_verify((string) ($in['password'] ?? ''), $u['password'])) {
        throw new Galat('Username atau kata sandi salah');
    }
    if ($area === 'toko' && $u['role'] === 'admin') {
        throw new Galat('Akun admin masuk lewat halaman Panel Admin (admin.php)');
    }
    if ($area === 'admin' && $u['role'] !== 'admin') {
        throw new Galat('Halaman ini khusus admin');
    }
    session_regenerate_id(true);
    $_SESSION['uid'] = (int) $u['id_user'];
    return ['ok' => true, 'me' => info_pengguna($u)];
}

function aksi_daftar(array $in): array
{
    if (($_GET['area'] ?? '') === 'admin') {
        throw new Galat('Pendaftaran hanya lewat halaman toko');
    }
    $n = trim($in['username'] ?? '');
    $p = (string) ($in['password'] ?? '');
    if (!preg_match('/^\w{4,20}$/', $n)) {
        throw new Galat('Username 4 sampai 20 karakter: huruf, angka, atau _');
    }
    if (strlen($p) < 6) {
        throw new Galat('Kata sandi minimal 6 karakter');
    }
    if (satu('SELECT 1 AS ada FROM users WHERE LOWER(username) = LOWER(?)', [$n])) {
        throw new Galat('Username sudah dipakai');
    }
    $s = db()->prepare("INSERT INTO users (username, password, role) VALUES (?, ?, 'pembeli') RETURNING id_user");
    $s->execute([$n, password_hash($p, PASSWORD_BCRYPT)]);
    session_regenerate_id(true);
    $_SESSION['uid'] = (int) $s->fetchColumn();
    naik_versi();
    return ['ok' => true];
}

function aksi_logout(): array
{
    $_SESSION = [];
    session_regenerate_id(true);
    return ['ok' => true];
}

function simpan_transaksi(int $idUser, int $idProduk, string $tj, string $metode, array $h, ?string $rq): int
{
    $s = db()->prepare("INSERT INTO transaksi (id_user, id_produk, target_id_game, metode_bayar, tanggal, status, harga_dasar, biaya_layanan, ppn, total, request_teks)
        VALUES (?, ?, ?, ?, NOW(), 'pending', ?, ?, ?, ?, ?) RETURNING id_transaksi");
    $s->execute([$idUser, $idProduk, $tj, $metode, $h['d'], $h['fee'], $h['ppn'], $h['h'], $rq]);
    $id = (int) $s->fetchColumn();
    pesan_sistem($id, 'Pesanan dibuat');
    return $id;
}

function aksi_buat_pesanan(array $in): array
{
    $u = wajib_pembeli();
    $metode = cek_metode((string) ($in['metode'] ?? ''));
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $p = satu('SELECT p.*, k.nama_game, k.label_tujuan, k.pakai_zone, k.pulsa, k.awalan_nomor
            FROM produk p JOIN kategori k ON k.id_kategori = p.id_kategori WHERE p.id_produk = ? FOR UPDATE OF p', [(int) ($in['produk'] ?? 0)]);
        if (!$p) {
            throw new Galat('Produk tidak ditemukan');
        }
        if ($p['stok'] < 1) {
            throw new Galat('Maaf, stok item ini habis');
        }
        $tj = validasi_tujuan($p, (string) ($in['tujuan'] ?? ''));
        $pdo->prepare('UPDATE produk SET stok = stok - 1 WHERE id_produk = ?')->execute([$p['id_produk']]);
        $h = ['d' => (int) $p['harga_dasar'], 'fee' => (int) $p['biaya_layanan'], 'ppn' => (int) $p['ppn'], 'h' => (int) $p['harga']];
        $id = simpan_transaksi((int) $u['id_user'], (int) $p['id_produk'], $tj, $metode, $h, null);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    naik_versi();
    return ['ok' => true, 'id' => $id];
}

function aksi_buat_request(array $in): array
{
    $u = wajib_pembeli();
    $metode = cek_metode((string) ($in['metode'] ?? ''));
    $kat = satu('SELECT * FROM kategori WHERE id_kategori = ?', [(int) ($in['kategori'] ?? 0)]);
    if (!$kat) {
        throw new Galat('Layanan tidak ditemukan');
    }
    $tj = validasi_tujuan($kat, (string) ($in['tujuan'] ?? ''));
    $semua = ambil('SELECT * FROM produk WHERE id_kategori = ? ORDER BY id_produk', [$kat['id_kategori']]);
    if (!$semua) {
        throw new Galat('Layanan belum punya produk');
    }
    if ($kat['pulsa']) {
        $n = (int) ($in['jumlah'] ?? 0);
        if ($n < 5000 || $n > 500000 || $n % 1000) {
            throw new Galat('Nominal 5.000 sampai 500.000, kelipatan 1.000');
        }
        $h = hitung_harga($n, true);
        $teks = 'Request ' . $kat['nama_game'] . ' ' . number_format($n, 0, ',', '.');
    } else {
        $jumlah = (int) ($in['jumlah'] ?? 0);
        if ($jumlah < 1 || $jumlah > 20000) {
            throw new Galat('Jumlah request 1 sampai 20.000');
        }
        $peta = array_column($semua, null, 'id_produk');
        $h = ['d' => 0, 'fee' => 0, 'ppn' => 0, 'h' => 0];
        $unit = 0;
        $bagian = [];
        foreach ((array) ($in['paket'] ?? []) as $idp => $qty) {
            $qty = (int) $qty;
            if (!isset($peta[$idp]) || $qty < 1 || $qty > 500 || !$peta[$idp]['unit']) {
                throw new Galat('Paket request tidak valid');
            }
            $r = $peta[$idp];
            $h['d'] += $r['harga_dasar'] * $qty;
            $h['fee'] += $r['biaya_layanan'] * $qty;
            $h['ppn'] += $r['ppn'] * $qty;
            $h['h'] += $r['harga'] * $qty;
            $unit += $r['unit'] * $qty;
            $bagian[] = $r['nama_item'] . ($qty > 1 ? ' × ' . $qty : '');
        }
        if (!$bagian || $unit < $jumlah) {
            throw new Galat('Jumlah paket belum mencukupi permintaan');
        }
        $satuan = explode(' ', $semua[0]['nama_item'])[1] ?? '';
        $teks = 'Request ' . number_format($jumlah, 0, ',', '.') . ' ' . $satuan . ' = ' . implode(' + ', $bagian);
    }
    $id = simpan_transaksi((int) $u['id_user'], (int) $semua[0]['id_produk'], $tj, $metode, $h, potong($teks, 0, 255));
    naik_versi();
    return ['ok' => true, 'id' => $id];
}

function trx_milik(int $id, array $u, bool $kunci = false): array
{
    $t = satu('SELECT * FROM transaksi WHERE id_transaksi = ?' . ($kunci ? ' FOR UPDATE' : ''), [$id]);
    if (!$t || ($u['role'] !== 'admin' && (int) $t['id_user'] !== (int) $u['id_user'])) {
        throw new Galat('Pesanan tidak ditemukan');
    }
    return $t;
}

function aksi_konfirmasi_bayar(array $in): array
{
    $u = wajib_pembeli();
    $t = trx_milik((int) ($in['id'] ?? 0), $u);
    if ($t['status'] !== 'pending' || $t['dibayar_pada']) {
        throw new Galat('Pesanan ini tidak bisa dikonfirmasi');
    }
    db()->prepare('UPDATE transaksi SET dibayar_pada = NOW() WHERE id_transaksi = ?')->execute([$t['id_transaksi']]);
    pesan_sistem((int) $t['id_transaksi'], 'Pembeli menandai sudah membayar');
    naik_versi();
    return ['ok' => true];
}

function aksi_ubah_status(array $in): array
{
    $u = wajib_login();
    $v = (string) ($in['v'] ?? '');
    if (!in_array($v, STATUS, true)) {
        throw new Galat('Status tidak dikenal');
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $t = trx_milik((int) ($in['id'] ?? 0), $u, true);
        if ($u['role'] !== 'admin' && !($v === 'batal' && $t['status'] === 'pending')) {
            throw new Galat('Pembeli hanya bisa membatalkan pesanan yang masih Pending');
        }
        if (!$t['request_teks']) {
            $p = satu('SELECT * FROM produk WHERE id_produk = ? FOR UPDATE', [$t['id_produk']]);
            if ($v === 'batal' && $t['status'] !== 'batal') {
                $pdo->prepare('UPDATE produk SET stok = stok + 1 WHERE id_produk = ?')->execute([$p['id_produk']]);
            }
            if ($t['status'] === 'batal' && $v !== 'batal') {
                if ($p['stok'] < 1) {
                    throw new Galat('Stok habis, status tidak bisa diaktifkan lagi');
                }
                $pdo->prepare('UPDATE produk SET stok = stok - 1 WHERE id_produk = ?')->execute([$p['id_produk']]);
            }
        }
        $pdo->prepare('UPDATE transaksi SET status = ? WHERE id_transaksi = ?')->execute([$v, $t['id_transaksi']]);
        pesan_sistem((int) $t['id_transaksi'], 'Status pesanan menjadi ' . $v);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    naik_versi();
    return ['ok' => true];
}

function aksi_produk_simpan(array $in): array
{
    wajib_admin();
    $kat = satu('SELECT * FROM kategori WHERE id_kategori = ?', [(int) ($in['kategori'] ?? 0)]);
    $nama = trim((string) ($in['nama'] ?? ''));
    $d = (int) ($in['harga_dasar'] ?? 0);
    $stok = $in['stok'] ?? null;
    if (!$kat) {
        throw new Galat('Game atau provider tidak ditemukan');
    }
    if (panjang($nama) < 2 || panjang($nama) > 100) {
        throw new Galat('Nama item wajib diisi (2 sampai 100 karakter)');
    }
    if ($d < 1) {
        throw new Galat('Harga harus lebih dari 0');
    }
    if (!is_numeric($stok) || (int) $stok != $stok || $stok < 0) {
        throw new Galat('Stok harus bilangan bulat 0 atau lebih');
    }
    $unit = 0;
    if (!$kat['pulsa'] && preg_match('/^\d+/', str_replace('.', '', $nama), $m)) {
        $unit = (int) $m[0];
    }
    $h = hitung_harga($d, (bool) $kat['pulsa']);
    $id = (int) ($in['id'] ?? 0);
    if ($id) {
        if (!satu('SELECT 1 AS ada FROM produk WHERE id_produk = ?', [$id])) {
            throw new Galat('Produk tidak ditemukan');
        }
        db()->prepare('UPDATE produk SET id_kategori=?, nama_item=?, unit=?, harga_dasar=?, biaya_layanan=?, ppn=?, harga=?, stok=? WHERE id_produk=?')
            ->execute([$kat['id_kategori'], $nama, $unit, $h['d'], $h['fee'], $h['ppn'], $h['h'], (int) $stok, $id]);
    } else {
        db()->prepare('INSERT INTO produk (id_kategori, nama_item, unit, harga_dasar, biaya_layanan, ppn, harga, stok) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$kat['id_kategori'], $nama, $unit, $h['d'], $h['fee'], $h['ppn'], $h['h'], (int) $stok]);
    }
    naik_versi();
    return ['ok' => true];
}

function aksi_produk_hapus(array $in): array
{
    wajib_admin();
    $id = (int) ($in['id'] ?? 0);
    if (satu('SELECT 1 AS ada FROM transaksi WHERE id_produk = ? LIMIT 1', [$id])) {
        throw new Galat('Produk punya riwayat transaksi, set stok 0 saja');
    }
    db()->prepare('DELETE FROM produk WHERE id_produk = ?')->execute([$id]);
    naik_versi();
    return ['ok' => true];
}

function aksi_kirim_chat(array $in): array
{
    $u = wajib_login();
    $t = trx_milik((int) ($in['id'] ?? 0), $u);
    $isi = trim((string) ($in['isi'] ?? ''));
    $gb = (string) ($in['gambar'] ?? '');
    if ($isi === '' && $gb === '') {
        throw new Galat('Tulis pesan atau lampirkan gambar');
    }
    if (panjang($isi) > 500) {
        throw new Galat('Pesan maksimal 500 karakter');
    }
    if ($gb !== '' && (strlen($gb) > 900000 || !preg_match('/^data:image\/(jpeg|png|webp|gif);base64,[A-Za-z0-9+\/=]+$/', $gb))) {
        throw new Galat('Gambar tidak valid atau terlalu besar');
    }
    db()->prepare('INSERT INTO pesan (id_transaksi, pengirim, isi, gambar, jenis, waktu, dibaca) VALUES (?, ?, ?, ?, ?, NOW(), 0)')
        ->execute([$t['id_transaksi'], $u['role'], $isi, $gb ?: null, $gb ? 'bukti' : 'teks']);
    naik_versi();
    return ['ok' => true];
}

function aksi_kirim_resi(array $in): array
{
    wajib_admin();
    $t = satu('SELECT t.*, p.nama_item FROM transaksi t JOIN produk p ON p.id_produk = t.id_produk WHERE t.id_transaksi = ?', [(int) ($in['id'] ?? 0)]);
    if (!$t) {
        throw new Galat('Pesanan tidak ditemukan');
    }
    if ($t['status'] !== 'sukses') {
        throw new Galat('Resi dikirim setelah status Sukses');
    }
    $rs = [
        'nota' => 'GV-' . str_pad($t['id_transaksi'], 4, '0', STR_PAD_LEFT), 'item' => $t['request_teks'] ?: $t['nama_item'],
        'tujuan' => $t['target_id_game'], 'metode' => $t['metode_bayar'], 'total' => rupiah((int) $t['total']),
        'waktu' => format_tanggal(null),
    ];
    db()->prepare("INSERT INTO pesan (id_transaksi, pengirim, isi, jenis, resi_json, waktu, dibaca) VALUES (?, 'admin', ?, 'resi', ?, NOW(), 0)")
        ->execute([$t['id_transaksi'], 'Terima kasih sudah berbelanja. Ini resi pesananmu.', json_encode($rs, JSON_UNESCAPED_UNICODE)]);
    naik_versi();
    return ['ok' => true];
}

function aksi_tandai_dibaca(array $in): array
{
    $u = wajib_login();
    $t = trx_milik((int) ($in['id'] ?? 0), $u);
    $s = db()->prepare("UPDATE pesan SET dibaca = 1 WHERE id_transaksi = ? AND dibaca = 0 AND pengirim NOT IN (?, 'sistem')");
    $s->execute([$t['id_transaksi'], $u['role']]);
    if ($s->rowCount()) {
        naik_versi();
    }
    return ['ok' => true];
}

function aksi_tiket_kirim(array $in): array
{
    $u = wajib_pembeli();
    $pesan = trim((string) ($in['pesan'] ?? ''));
    if (panjang($pesan) < 10 || panjang($pesan) > 500) {
        throw new Galat('Tulis pesanmu 10 sampai 500 karakter');
    }
    $idt = (int) ($in['transaksi'] ?? 0) ?: null;
    if ($idt) {
        trx_milik($idt, $u);
    }
    db()->prepare("INSERT INTO tiket (id_user, id_transaksi, topik, pesan, waktu) VALUES (?, ?, ?, ?, NOW())")
        ->execute([$u['id_user'], $idt, potong((string) ($in['topik'] ?? 'Lainnya'), 0, 50), $pesan]);
    naik_versi();
    return ['ok' => true];
}

function aksi_tiket_balas(array $in): array
{
    wajib_admin();
    $balasan = trim((string) ($in['balasan'] ?? ''));
    if ($balasan === '' || panjang($balasan) > 500) {
        throw new Galat('Tulis balasan dulu (maksimal 500 karakter)');
    }
    db()->prepare("UPDATE tiket SET balasan = ?, status = 'dijawab' WHERE id_tiket = ?")->execute([$balasan, (int) ($in['id'] ?? 0)]);
    naik_versi();
    return ['ok' => true];
}

function aksi_tiket_selesai(array $in): array
{
    wajib_admin();
    db()->prepare("UPDATE tiket SET status = 'selesai' WHERE id_tiket = ?")->execute([(int) ($in['id'] ?? 0)]);
    naik_versi();
    return ['ok' => true];
}

try {
    $hasil = match ($aksi) {
        'muat' => dokumen(),
        'versi' => ['_v' => versi()],
        'login' => aksi_login($in),
        'daftar' => aksi_daftar($in),
        'logout' => aksi_logout(),
        'buat_pesanan' => aksi_buat_pesanan($in),
        'buat_request' => aksi_buat_request($in),
        'konfirmasi_bayar' => aksi_konfirmasi_bayar($in),
        'ubah_status' => aksi_ubah_status($in),
        'produk_simpan' => aksi_produk_simpan($in),
        'produk_hapus' => aksi_produk_hapus($in),
        'kirim_chat' => aksi_kirim_chat($in),
        'kirim_resi' => aksi_kirim_resi($in),
        'tandai_dibaca' => aksi_tandai_dibaca($in),
        'tiket_kirim' => aksi_tiket_kirim($in),
        'tiket_balas' => aksi_tiket_balas($in),
        'tiket_selesai' => aksi_tiket_selesai($in),
        default => throw new Galat('Aksi tidak dikenal'),
    };
    keluar($hasil);
} catch (Galat $e) {
    keluar(['galat' => $e->getMessage()], 400);
} catch (Throwable $e) {
    keluar(['galat' => 'Kesalahan server: ' . $e->getMessage()], 500);
}
