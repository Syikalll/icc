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

// cek login admin
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit;
}

// koneksi database
$host = "localhost";
$user = "root";
$pass = "";
$db   = "ibbicareercenter";
$conn = new mysqli($host, $user, $pass, $db);
if ($conn->connect_error) {
    die("Koneksi gagal: " . $conn->connect_error);
}
$conn->set_charset('utf8mb4');

// ambil data perusahaan + hitung lowongan + hitung pelamar
$sql = "
    SELECT
        p.id AS id,
        p.nama_perusahaan AS perusahaan,
        p.email AS email,
        p.bidang AS bidang,
        p.alamat AS alamat,
        COUNT(DISTINCT pk.id) AS total_lowongan,
        COUNT(DISTINCT l.id)  AS total_pelamar
    FROM perusahaan p
    LEFT JOIN pekerjaan pk ON pk.perusahaan_id = p.id
    LEFT JOIN lamaran l    ON l.pekerjaan_id   = pk.id
    GROUP BY p.id, p.nama_perusahaan, p.email, p.bidang, p.alamat
    ORDER BY p.nama_perusahaan ASC
";
$result = $conn->query($sql);
if ($result === false) {
    die("Query error: " . $conn->error);
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Data Perusahaan</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<!-- NAVBAR -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
  <div class="container">
    <a class="navbar-brand" href="main_admin.php">Admin IBBI Career Center</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="navbarNav">
      <ul class="navbar-nav me-auto">
        <li class="nav-item"><a class="nav-link" href="admin_mahasiswa.php">Mahasiswa</a></li>
        <li class="nav-item"><a class="nav-link active" href="admin_perusahaan.php">Perusahaan</a></li>
        <li class="nav-item"><a class="nav-link" href="admin_pekerjaan.php">Pekerjaan</a></li>
        <li class="nav-item"><a class="nav-link" href="admin_profil.php">Profil Admin</a></li>
      </ul>
      <a href="logout.php" class="btn btn-danger btn-sm">Logout</a>
    </div>
  </div>
</nav>

<div class="container mt-4">
  <!-- Judul kiri, tombol kanan -->
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="h4 mb-0">Data Perusahaan</h2>
    <a href="tambah_perusahaan.php" class="btn btn-primary">Tambah Perusahaan</a>
  </div>

  <div class="table-responsive">
    <table class="table table-bordered align-middle">
      <thead class="table-dark">
        <tr>
          <th>No</th>
          <th>Nama Perusahaan</th>
          <th>Email</th>
          <th>Bidang</th>
          <th>Alamat</th>
          <th>Jumlah Lowongan</th>
          <th>Jumlah Pelamar</th>
          <th style="width:180px;">Aksi</th>
        </tr>
      </thead>
      <tbody>
      <?php if ($result && $result->num_rows > 0): ?>
        <?php $no=1; while ($row = $result->fetch_assoc()): ?>
          <?php $id = (int)$row['id']; ?>
          <tr>
            <td><?= $no++ ?></td>
            <td><?= htmlspecialchars($row['perusahaan'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
            <td><?= htmlspecialchars($row['email'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
            <td><?= htmlspecialchars($row['bidang'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
            <td><?= htmlspecialchars($row['alamat'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
            <td><?= (int)($row['total_lowongan'] ?? 0) ?></td>
            <td><?= (int)($row['total_pelamar'] ?? 0) ?></td>
            <td>
              <a href="edit_perusahaan.php?id=<?= $id ?>" class="btn btn-warning btn-sm">Edit</a>
              <a href="hapus_perusahaan.php?id=<?= $id ?>" class="btn btn-danger btn-sm"
                 onclick="return confirm('Yakin ingin hapus?')">Hapus</a>
            </td>
          </tr>
        <?php endwhile; ?>
      <?php else: ?>
        <tr>
          <td colspan="8" class="text-center">Belum ada data perusahaan.</td>
        </tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
