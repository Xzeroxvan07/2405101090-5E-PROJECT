<?php
// pengaturan koneksi PostgreSQL, password diisi di config.local.php
$konfigurasi = ['host' => 'localhost', 'port' => '5432', 'nama' => 'gamevault', 'user' => 'postgres', 'pass' => ''];
if (is_file(__DIR__ . '/config.local.php')) {
    $konfigurasi = array_merge($konfigurasi, require __DIR__ . '/config.local.php');
}

date_default_timezone_set('Asia/Jakarta');

// sesi toko dan admin dipisah ben bisa login dua duane di satu browser
$area_admin = ($_GET['area'] ?? '') === 'admin' || basename($_SERVER['SCRIPT_NAME']) === 'laporan.php';
session_name($area_admin ? 'gv_admin' : 'gv_toko');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();

class Galat extends Exception {}

function db(): PDO
{
    global $konfigurasi;
    static $pdo = null;
    if ($pdo === null) {
        $dsn = "pgsql:host={$konfigurasi['host']};port={$konfigurasi['port']};dbname={$konfigurasi['nama']};options='--client_encoding=UTF8'";
        $pdo = new PDO($dsn, $konfigurasi['user'], $konfigurasi['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec("SET TIME ZONE 'Asia/Jakarta'");
    }
    return $pdo;
}

function cek_database(): void
{
    try {
        db()->query('SELECT 1 FROM produk LIMIT 1');
    } catch (Throwable $e) {
        http_response_code(500);
        echo '<!DOCTYPE html><meta charset="utf-8"><title>Database belum siap</title>'
            . '<body style="font-family:sans-serif;max-width:560px;margin:60px auto;line-height:1.6">'
            . '<h2>Database belum siap</h2>'
            . '<p>Cek empat hal ini: PostgreSQL sudah berjalan, ekstensi <code>pdo_pgsql</code> aktif di php.ini XAMPP, password PostgreSQL sudah diisi di <code>config.local.php</code>, dan <code>database.sql</code> sudah dijalankan lewat pgAdmin.</p>'
            . '<p><small>' . htmlspecialchars($e->getMessage()) . '</small></p></body>';
        exit;
    }
}

function pengguna(): ?array
{
    if (empty($_SESSION['uid'])) {
        return null;
    }
    $s = db()->prepare('SELECT id_user, username, role FROM users WHERE id_user = ?');
    $s->execute([$_SESSION['uid']]);
    return $s->fetch() ?: null;
}

// harga dasar + biaya layanan 5% + ppn 11% atas biaya layanan (pulsa: biaya admin 1000, tanpa ppn)
function hitung_harga(int $d, bool $pulsa): array
{
    $fee = $pulsa ? 1000 : (int) round($d * 0.05);
    $ppn = $pulsa ? 0 : (int) round($fee * 0.11);
    return ['d' => $d, 'fee' => $fee, 'ppn' => $ppn, 'h' => $d + $fee + $ppn];
}

function naik_versi(): void
{
    db()->exec("UPDATE pengaturan SET nilai = nilai + 1 WHERE kunci = 'versi'");
}

function rupiah(int $n): string
{
    return 'Rp' . number_format($n, 0, ',', '.');
}

function format_tanggal(?string $waktu): string
{
    $bln = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $t = strtotime($waktu ?? 'now');
    return date('j', $t) . ' ' . $bln[(int) date('n', $t) - 1] . ' ' . date('Y, H.i', $t);
}

// panjang dan potong teks, tetap jalan walau ekstensi mbstring tidak aktif
function panjang(string $s): int
{
    return function_exists('mb_strlen') ? mb_strlen($s) : strlen($s);
}

function potong(string $s, int $mulai, int $maks): string
{
    return function_exists('mb_substr') ? mb_substr($s, $mulai, $maks) : substr($s, $mulai, $maks);
}
