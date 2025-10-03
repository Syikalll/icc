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

// ini_set('display_errors',1); ini_set('display_startup_errors',1); error_reporting(E_ALL);

// cek login admin
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php"); exit;
}

// koneksi database
$host="localhost"; $user="root"; $pass=""; $db="ibbicareercenter";
$conn = new mysqli($host,$user,$pass,$db);
if ($conn->connect_error) { die("Koneksi gagal: ".$conn->connect_error); }
$conn->set_charset('utf8mb4');

/*
  Asumsi skema:
  - perusahaan(id, nama_perusahaan, ...)
  - pekerjaan(id, perusahaan_id, pekerjaan, deskripsi, lokasi, gaji_min, gaji_max, deadline, created_at)
  - lamaran(id, pekerjaan_id, mahasiswa_id, tanggal, ...)
  Jika nama tabel/kolom berbeda, sesuaikan di SELECT/JOIN (atau alias-kan).
*/

$sql = "
  SELECT 
    p.id AS pekerjaan_id,
    p.pekerjaan,
    pr.nama_perusahaan AS perusahaan,
    COUNT(l.id) AS jumlah_pelamar,
    MAX(l.tanggal) AS terakhir_dilamar
  FROM pekerjaan p
  JOIN perusahaan pr ON pr.id = p.perusahaan_id
  LEFT JOIN lamaran l  ON l.pekerjaan_id = p.id
  GROUP BY p.id, p.pekerjaan, pr.nama_perusahaan
  ORDER BY terakhir_dilamar DESC, p.id DESC
";
$result = $conn->query($sql);
if ($result === false) { die("Query error: ".$conn->error); }

function tgl($s){ if(!$s) return '-'; $t=strtotime($s); return $t?date('d M Y H:i',$t):htmlspecialchars($s,ENT_QUOTES,'UTF-8'); }
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Data Pekerjaan</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
  <div class="container">
    <a class="navbar-brand" href="main_admin.php">Admin IBBI Career Center</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMain"><span class="navbar-toggler-icon"></span></button>
    <div id="navMain" class="collapse navbar-collapse">
      <ul class="navbar-nav me-auto">
        <li class="nav-item"><a class="nav-link" href="admin_mahasiswa.php">Mahasiswa</a></li>
        <li class="nav-item"><a class="nav-link" href="admin_perusahaan.php">Perusahaan</a></li>
        <li class="nav-item"><a class="nav-link active" href="admin_pekerjaan.php">Pekerjaan</a></li>
        <li class="nav-item"><a class="nav-link" href="admin_profil.php">Profil Admin</a></li>
      </ul>
      <a href="logout.php" class="btn btn-danger btn-sm">Logout</a>
    </div>
  </div>
</nav>

<div class="container mt-4">
  <div class="d-flex justify-content-between align-items-center">
    <h2 class="h4 mb-0">Data Pekerjaan</h2>
    <div class="d-flex gap-2">
      <a href="laporan_pekerjaan.php" target="_blank" class="btn btn-outline-secondary">Cetak Laporan</a>
      <a href="tambah_pekerjaan.php" class="btn btn-primary">Tambah Pekerjaan</a>
    </div>
  </div>

  <div class="table-responsive mt-3">
    <table class="table table-bordered align-middle">
      <thead class="table-dark">
        <tr>
          <th>No</th>
          <th>Pekerjaan</th>
          <th>Perusahaan</th>
          <th>Jumlah Pelamar</th>
          <th>Lamaran Terakhir</th>
          <th style="width:260px;">Aksi</th>
        </tr>
      </thead>
      <tbody>
      <?php if ($result && $result->num_rows>0): ?>
        <?php $no=1; while($row=$result->fetch_assoc()): $id=(int)$row['pekerjaan_id']; ?>
          <tr>
            <td><?= $no++ ?></td>
            <td><?= htmlspecialchars($row['pekerjaan']??'',ENT_QUOTES,'UTF-8') ?></td>
            <td><?= htmlspecialchars($row['perusahaan']??'',ENT_QUOTES,'UTF-8') ?></td>
            <td><?= (int)($row['jumlah_pelamar']??0) ?></td>
            <td><?= tgl($row['terakhir_dilamar']??null) ?></td>
            <td>
              <a href="pelamar_pekerjaan.php?pekerjaan_id=<?= $id ?>" class="btn btn-info btn-sm">Lihat Pelamar</a>
              <a href="edit_pekerjaan.php?id=<?= $id ?>" class="btn btn-warning btn-sm">Edit</a>
              <a href="hapus_pekerjaan.php?id=<?= $id ?>" class="btn btn-danger btn-sm" onclick="return confirm('Yakin ingin hapus? Ini juga bisa menghapus lamaran terkait.')">Hapus</a>
            </td>
          </tr>
        <?php endwhile; ?>
      <?php else: ?>
        <tr><td colspan="6" class="text-center">Belum ada data pekerjaan.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
