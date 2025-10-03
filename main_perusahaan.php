<?php
session_start();

// load config dan buka koneksi via config.php (salinan dari config.example.php)
$cfg = require __DIR__ . '/config.php';

date_default_timezone_set($cfg['app']['timezone'] ?? 'Asia/Jakarta');

$conn = new mysqli(
  $cfg['db']['host'],
  $cfg['db']['user'],
  $cfg['db']['pass'],
  $cfg['db']['name']    // <- yang benar 'name', bukan 'ibbicareercenter'
);
if ($conn->connect_error) {
  die("Koneksi gagal: " . $conn->connect_error);
}
$conn->set_charset($cfg['db']['charset'] ?? 'utf8mb4');

// (opsional debug)
// ini_set('display_errors',1); ini_set('display_startup_errors',1); error_reporting(E_ALL);

// hanya role perusahaan yang boleh akses
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'perusahaan') {
  header("Location: login.php"); exit;
}

// ------------------ KONEKSI DB ------------------
$host="localhost"; $user="root"; $pass=""; $db="ibbicareercenter";
$conn=new mysqli($host,$user,$pass,$db);
if($conn->connect_error){ die("Koneksi gagal: ".$conn->connect_error); }
$conn->set_charset('utf8mb4');

// ------------------ KONFIGURASI SKEMA ------------------
$TABLE_USERS       = 'users';
$TABLE_PERUSAHAAN  = 'perusahaan';
$TABLE_PEKERJAAN   = 'pekerjaan';
$TABLE_LAMARAN     = 'lamaran';         // ganti ke 'pelamar' jika itu nama tabelmu
$TABLE_MAHASISWA   = 'mahasiswa';       // jika beda, ganti di sini
$COL_PEKERJAAN_ID  = 'pekerjaan_id';    // ganti ke 'pekerjaan' jika itu nama kolom relasi di lamaran/pelamar
$COL_TGL_LAMAR     = 'tanggal';         // ganti jika kolom tanggal lamaran bernama lain

// ------------------ HELPER ------------------
function h($s){ return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8'); }
function tgl($s){ if(!$s) return '-'; $t=strtotime($s); return $t?date('d M Y H:i',$t):h($s); }
function n($x){ return number_format((int)$x,0,',','.'); }
function prepare_or_die(mysqli $conn, string $sql){
  $stmt = $conn->prepare($sql);
  if(!$stmt){
    die("SQL error: ".$conn->error."<br>SQL: <code>".htmlspecialchars($sql,ENT_QUOTES,'UTF-8')."</code>");
  }
  return $stmt;
}
function column_exists(mysqli $conn, string $table, string $column): bool {
  $sql = "SELECT 1 FROM information_schema.columns
          WHERE table_schema = DATABASE()
            AND table_name = ?
            AND column_name = ?
          LIMIT 1";
  $st = $conn->prepare($sql);
  if (!$st) return false;
  $st->bind_param("ss", $table, $column);
  $st->execute();
  $res = $st->get_result();
  $ok = ($res && $res->num_rows > 0);
  $st->close();
  return $ok;
}
function table_exists(mysqli $conn, string $table): bool {
  $sql = "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1";
  $st = $conn->prepare($sql);
  if(!$st) return false;
  $st->bind_param("s",$table);
  $st->execute();
  $res = $st->get_result();
  $ok = ($res && $res->num_rows>0);
  $st->close();
  return $ok;
}
function pick_first_existing_column(mysqli $conn, string $table, array $candidates){
  foreach($candidates as $c){
    if(column_exists($conn, $table, $c)) return $c;
  }
  return null;
}

// ------------------ AMBIL USER LOGIN ------------------
$user_id = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
$stmt = prepare_or_die($conn, "SELECT id, username, email, role, related_id FROM {$TABLE_USERS} WHERE id=? LIMIT 1");
$stmt->bind_param("i",$user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();
if(!$user){ die("User login tidak ditemukan."); }

// ------------------ TENTUKAN PERUSAHAAN ------------------
$perusahaan = null; $perusahaan_id = 0;

// 1) coba dari users.related_id
if(!empty($user['related_id'])){
  $stmt = prepare_or_die($conn, "SELECT id, nama_perusahaan, email, bidang, alamat FROM {$TABLE_PERUSAHAAN} WHERE id=? LIMIT 1");
  $stmt->bind_param("i",$user['related_id']);
  $stmt->execute();
  $perusahaan = $stmt->get_result()->fetch_assoc();
  $stmt->close();
  if($perusahaan) $perusahaan_id = (int)$perusahaan['id'];
}

// 2) fallback via email
if($perusahaan_id===0 && !empty($user['email'])){
  $stmt = prepare_or_die($conn, "SELECT id, nama_perusahaan, email, bidang, alamat FROM {$TABLE_PERUSAHAAN} WHERE email=? LIMIT 1");
  $stmt->bind_param("s",$user['email']);
  $stmt->execute();
  $perusahaan = $stmt->get_result()->fetch_assoc();
  $stmt->close();
  if($perusahaan) $perusahaan_id = (int)$perusahaan['id'];
}

// ------------------ METRIK ------------------
$metrik = ['total_lowongan'=>0,'total_pelamar'=>0,'aktif'=>0,'ditutup'=>0,'terakhir_dilamar'=>null];

if ($perusahaan_id > 0) {
  // total lowongan
  $stmt = prepare_or_die($conn, "SELECT COUNT(*) FROM {$TABLE_PEKERJAAN} WHERE perusahaan_id=?");
  $stmt->bind_param("i", $perusahaan_id);
  $stmt->execute(); $stmt->bind_result($metrik['total_lowongan']); $stmt->fetch(); $stmt->close();

  // total pelamar & terakhir dilamar
  $sql = "
    SELECT COUNT(l.id) AS total_pelamar, MAX(l.{$COL_TGL_LAMAR}) AS terakhir
    FROM {$TABLE_LAMARAN} l
    JOIN {$TABLE_PEKERJAAN} p ON p.id = l.{$COL_PEKERJAAN_ID}
    WHERE p.perusahaan_id = ?
  ";
  $stmt = prepare_or_die($conn, $sql);
  $stmt->bind_param("i", $perusahaan_id);
  $stmt->execute();
  $row = $stmt->get_result()->fetch_assoc();
  $stmt->close();
  if ($row) {
    $metrik['total_pelamar']    = (int)$row['total_pelamar'];
    $metrik['terakhir_dilamar'] = $row['terakhir'];
  }

  // aktif vs ditutup (adaptif: deadline -> status -> default aktif semua)
  if (column_exists($conn, $TABLE_PEKERJAAN, 'deadline')) {
    $stmt = prepare_or_die($conn, "
      SELECT
        SUM(CASE WHEN deadline IS NULL OR deadline >= CURDATE() THEN 1 ELSE 0 END) AS aktif,
        SUM(CASE WHEN deadline IS NOT NULL AND deadline < CURDATE() THEN 1 ELSE 0 END) AS ditutup
      FROM {$TABLE_PEKERJAAN}
      WHERE perusahaan_id=?
    ");
    $stmt->bind_param("i", $perusahaan_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($row) { $metrik['aktif'] = (int)$row['aktif']; $metrik['ditutup'] = (int)$row['ditutup']; }

  } elseif (column_exists($conn, $TABLE_PEKERJAAN, 'status')) {
    $stmt = prepare_or_die($conn, "
      SELECT
        SUM(CASE WHEN LOWER(status) IN ('aktif','active','open','dibuka') THEN 1 ELSE 0 END) AS aktif,
        SUM(CASE WHEN LOWER(status) IN ('ditutup','closed','tutup','nonaktif','inactive') THEN 1 ELSE 0 END) AS ditutup
      FROM {$TABLE_PEKERJAAN}
      WHERE perusahaan_id=?
    ");
    $stmt->bind_param("i", $perusahaan_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($row) { $metrik['aktif'] = (int)$row['aktif']; $metrik['ditutup'] = (int)$row['ditutup']; }

  } else {
    $metrik['aktif']   = (int)$metrik['total_lowongan'];
    $metrik['ditutup'] = 0;
  }
}

// ------------------ LOWONGAN + JUMLAH PELAMAR ------------------
$lowongan = null;
if($perusahaan_id>0){
  $sql = "
    SELECT p.id, p.pekerjaan,
           COUNT(l.id) AS jumlah_pelamar,
           MAX(l.{$COL_TGL_LAMAR}) AS terakhir_dilamar
    FROM {$TABLE_PEKERJAAN} p
    LEFT JOIN {$TABLE_LAMARAN} l ON l.{$COL_PEKERJAAN_ID} = p.id
    WHERE p.perusahaan_id = ?
    GROUP BY p.id, p.pekerjaan
    ORDER BY terakhir_dilamar DESC, p.id DESC
  ";
  $stmt = prepare_or_die($conn, $sql);
  $stmt->bind_param("i",$perusahaan_id);
  $stmt->execute();
  $lowongan = $stmt->get_result();
}

// ------------------ LAMARAN TERBARU (JOIN MAHASISWA + FALLBACK USERS) ------------------
$lamaran_terbaru = null;
if ($perusahaan_id > 0) {
  $canJoinMahasiswa = table_exists($conn, $TABLE_MAHASISWA);

  // cari kolom relasi ke mahasiswa di tabel lamaran
  $COL_MHS_IN_LAMAR = pick_first_existing_column(
    $conn, $TABLE_LAMARAN, ['mahasiswa_id','id_mahasiswa','mhs_id','user_id']
  );

  // default: nama/email dari mahasiswa = NULL (nanti fallback ke users)
  $selectNamaMhs  = "NULL AS nama_mahasiswa";
  $selectEmailMhs = "NULL AS email_mahasiswa";
  $joinMahasiswa  = "";

  if ($canJoinMahasiswa && $COL_MHS_IN_LAMAR !== null) {
    // dukung variasi kapitalisasi kolom di tabel mahasiswa
    $hasNamaLower  = column_exists($conn, $TABLE_MAHASISWA, 'nama');
    $hasNamaUpper  = column_exists($conn, $TABLE_MAHASISWA, 'Nama');
    $hasEmailLower = column_exists($conn, $TABLE_MAHASISWA, 'email');
    $hasEmailUpper = column_exists($conn, $TABLE_MAHASISWA, 'Email');

    $nm = $hasNamaLower ? "m.nama"  : ($hasNamaUpper  ? "m.Nama"  : "NULL");
    $em = $hasEmailLower? "m.email" : ($hasEmailUpper ? "m.Email" : "NULL");

    // tentukan ON join:
    // - jika lamaran punya user_id -> join ke m.user_id
    // - selain itu -> join ke m.id
    if ($COL_MHS_IN_LAMAR === 'user_id') {
      $joinMahasiswa = " LEFT JOIN {$TABLE_MAHASISWA} m ON m.user_id = l.user_id ";
    } else {
      $joinMahasiswa = " LEFT JOIN {$TABLE_MAHASISWA} m ON m.id = l.{$COL_MHS_IN_LAMAR} ";
    }

    $selectNamaMhs  = "{$nm} AS nama_mahasiswa";
    $selectEmailMhs = "{$em} AS email_mahasiswa";
  }

  // fallback users (selalu di-join supaya ada data minimal)
  $joinUsers   = " LEFT JOIN {$TABLE_USERS} u ON u.id = l.user_id ";
  $selectUser  = ", u.username AS nama_user, u.email AS email_user ";

  $sql = "
    SELECT 
      l.id, l.{$COL_TGL_LAMAR} AS tanggal, 
      p.pekerjaan,
      {$selectNamaMhs}, {$selectEmailMhs}
      {$selectUser}
    FROM {$TABLE_LAMARAN} l
    JOIN {$TABLE_PEKERJAAN} p ON p.id = l.{$COL_PEKERJAAN_ID}
    {$joinMahasiswa}
    {$joinUsers}
    WHERE p.perusahaan_id = ?
    ORDER BY l.{$COL_TGL_LAMAR} DESC, l.id DESC
    LIMIT 10
  ";
  $stmt2 = prepare_or_die($conn, $sql);
  $stmt2->bind_param("i", $perusahaan_id);
  $stmt2->execute();
  $lamaran_terbaru = $stmt2->get_result();
  $stmt2->close();
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Dashboard Perusahaan</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    .stat-card{border-left:5px solid #0d6efd}
    .stat-card.warning{border-left-color:#ffc107}
    .stat-card.success{border-left-color:#198754}
    .stat-card.danger{border-left-color:#dc3545}
  </style>
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
  <div class="container">
    <a class="navbar-brand" href="main_perusahaan.php">IBBI Career Center - Perusahaan</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMain"><span class="navbar-toggler-icon"></span></button>
    <div id="navMain" class="collapse navbar-collapse">
      <ul class="navbar-nav me-auto">
        <li class="nav-item"><a class="nav-link active" href="main_perusahaan.php">Dashboard</a></li>
        <li class="nav-item"><a class="nav-link" href="perusahaan_pekerjaan.php">Lowongan</a></li>
        <li class="nav-item"><a class="nav-link" href="perusahaan_pelamar.php">Pelamar</a></li>
        <li class="nav-item"><a class="nav-link" href="perusahaan_profil.php">Profil Perusahaan</a></li>
      </ul>
      <a href="logout.php" class="btn btn-danger btn-sm">Logout</a>
    </div>
  </div>
</nav>

<div class="container my-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <div>
      <h1 class="h4 mb-1">Dashboard Perusahaan</h1>
      <div class="text-muted">
        <?php if($perusahaan_id>0): ?>
          Selamat datang, <strong><?= h($perusahaan['nama_perusahaan'] ?? ($user['username'] ?? 'Perusahaan')) ?></strong>
        <?php else: ?>
          <span class="text-danger">Akun perusahaan belum tertaut ke tabel <code>perusahaan</code>.</span>
        <?php endif; ?>
      </div>
    </div>
    <div class="d-flex gap-2">
      <a href="perusahaan_laporan.php" class="btn btn-outline-secondary">Cetak Laporan</a>
      <a href="perusahaan_tambah_pekerjaan.php" class="btn btn-primary">Pasang Lowongan</a>
    </div>
  </div>

  <?php if($perusahaan_id===0): ?>
    <div class="alert alert-warning">
      Set <code>users.related_id</code> = <em>id</em> perusahaan yang sesuai,
      atau samakan <code>users.email</code> dengan <code>perusahaan.email</code> agar otomatis terdeteksi.
    </div>
  <?php endif; ?>

  <!-- Kartu ringkasan -->
  <div class="row g-3">
    <div class="col-md-3">
      <div class="card stat-card"><div class="card-body">
        <div class="text-muted">Total Lowongan</div>
        <div class="display-6"><?= n($metrik['total_lowongan']) ?></div>
      </div></div>
    </div>
    <div class="col-md-3">
      <div class="card stat-card success"><div class="card-body">
        <div class="text-muted">Lowongan Aktif</div>
        <div class="display-6"><?= n($metrik['aktif']) ?></div>
      </div></div>
    </div>
    <div class="col-md-3">
      <div class="card stat-card warning"><div class="card-body">
        <div class="text-muted">Lowongan Ditutup</div>
        <div class="display-6"><?= n($metrik['ditutup']) ?></div>
      </div></div>
    </div>
    <div class="col-md-3">
      <div class="card stat-card danger"><div class="card-body">
        <div class="text-muted">Total Pelamar</div>
        <div class="display-6"><?= n($metrik['total_pelamar']) ?></div>
        <div class="small text-muted">Terakhir: <?= tgl($metrik['terakhir_dilamar']) ?></div>
      </div></div>
    </div>
  </div>

  <!-- Tabel Lowongan -->
  <div class="card mt-4">
    <div class="card-header d-flex justify-content-between">
      <span>Lowongan Anda</span>
      <a href="perusahaan_tambah_pekerjaan.php" class="btn btn-sm btn-primary">Tambah</a>
    </div>
    <div class="card-body">
      <div class="table-responsive">
        <table class="table table-bordered align-middle">
          <thead class="table-dark">
            <tr>
              <th style="width:70px;">No</th>
              <th>Pekerjaan</th>
              <th>Jumlah Pelamar</th>
              <th>Lamaran Terakhir</th>
              <th style="width:240px;">Aksi</th>
            </tr>
          </thead>
          <tbody>
          <?php if($perusahaan_id>0 && $lowongan && $lowongan->num_rows>0): $no=1; while($row=$lowongan->fetch_assoc()): ?>
            <tr>
              <td><?= $no++ ?></td>
              <td><?= h($row['pekerjaan']) ?></td>
              <td><?= n($row['jumlah_pelamar']) ?></td>
              <td><?= tgl($row['terakhir_dilamar']) ?></td>
              <td>
                <a href="perusahaan_pelamar.php?pekerjaan_id=<?= (int)$row['id'] ?>" class="btn btn-info btn-sm">Lihat Pelamar</a>
                <a href="perusahaan_edit_pekerjaan.php?id=<?= (int)$row['id'] ?>" class="btn btn-warning btn-sm">Edit</a>
                <a href="perusahaan_hapus_pekerjaan.php?id=<?= (int)$row['id'] ?>" class="btn btn-danger btn-sm"
                   onclick="return confirm('Yakin ingin hapus lowongan ini?')">Hapus</a>
              </td>
            </tr>
          <?php endwhile; else: ?>
            <tr><td colspan="5" class="text-center">Belum ada lowongan.</td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Lamaran Terbaru -->
  <div class="card mt-4">
    <div class="card-header">Lamaran Terbaru</div>
    <div class="card-body">
      <div class="table-responsive">
        <table class="table table-striped align-middle">
          <thead class="table-light">
            <tr>
              <th style="width:60px;">#</th>
              <th>Tanggal</th>
              <th>Nama</th>
              <th>Email</th>
              <th>Pekerjaan</th>
            </tr>
          </thead>
          <tbody>
          <?php if($perusahaan_id>0 && $lamaran_terbaru && $lamaran_terbaru->num_rows>0): $no=1; while($r=$lamaran_terbaru->fetch_assoc()): ?>
            <tr>
              <td><?= $no++ ?></td>
              <td><?= tgl($r['tanggal']) ?></td>
              <td><?= h($r['nama_mahasiswa'] ?: ($r['nama_user'] ?: '-')) ?></td>
              <td><?= h($r['email_mahasiswa'] ?: ($r['email_user'] ?: '-')) ?></td>
              <td><?= h($r['pekerjaan']) ?></td>
            </tr>
          <?php endwhile; else: ?>
            <tr><td colspan="5" class="text-center">Belum ada lamaran.</td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
