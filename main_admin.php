<?php
session_start();

// Cek login admin
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit;
}

// Koneksi database
$host = "localhost";
$user = "root";
$pass = "";
$db   = "ibbicareercenter";

$conn = new mysqli($host, $user, $pass, $db);
if ($conn->connect_error) {
    die("Koneksi gagal: " . $conn->connect_error);
}
$conn->set_charset('utf8mb4');

// Query lowongan + jumlah pelamar
$sql = "
    SELECT 
        p.id AS pekerjaan_id,
        p.pekerjaan,
        pr.nama_perusahaan,
        COUNT(l.id) AS jumlah_pelamar,
        MAX(l.tanggal) AS terakhir_dilamar
    FROM pekerjaan p
    JOIN perusahaan pr ON p.perusahaan_id = pr.id
    LEFT JOIN lamaran l ON l.pekerjaan_id = p.id
    GROUP BY p.id, p.pekerjaan, pr.nama_perusahaan
    ORDER BY terakhir_dilamar DESC
";

$result = $conn->query($sql);
if ($result === false) {
    // Tampilkan error SQL agar mudah debug saat development
    die("Query error: " . $conn->error);
}

// Helper format tanggal (opsional)
function format_tanggal($dateStr) {
    if (!$dateStr) return '-';
    $t = strtotime($dateStr);
    if ($t === false) return htmlspecialchars($dateStr, ENT_QUOTES, 'UTF-8');
    return date('d M Y H:i', $t); // contoh: 21 Sep 2025 14:35
}

?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Dashboard Admin</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
  <div class="container">
    <a class="navbar-brand" href="main_admin.php">Admin IBBI Career Center</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarsExample" aria-controls="navbarsExample" aria-expanded="false" aria-label="Toggle navigation">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div id="navbarsExample" class="collapse navbar-collapse">
      <ul class="navbar-nav me-auto">
        <li class="nav-item"><a class="nav-link" href="admin_mahasiswa.php">Mahasiswa</a></li>
        <li class="nav-item"><a class="nav-link" href="admin_perusahaan.php">Perusahaan</a></li>
        <li class="nav-item"><a class="nav-link" href="admin_pekerjaan.php">Pekerjaan</a></li>
        <li class="nav-item"><a class="nav-link" href="admin_profil.php">Profil Admin</a></li>
      </ul>
      <a href="logout.php" class="btn btn-danger btn-sm">Logout</a>
    </div>
  </div>
</nav>

<div class="container my-4">
  <h1 class="h3 mb-1">Selamat Datang, Admin!</h1>
  <p class="text-muted">Berikut daftar lowongan pekerjaan dan jumlah pelamarnya.</p>

  <div class="table-responsive">
    <table class="table table-striped align-middle mt-3">
      <thead class="table-dark">
        <tr>
          <th style="width:60px;">No</th>
          <th>Pekerjaan</th>
          <th>Perusahaan</th>
          <th style="width:160px;">Jumlah Pelamar</th>
          <th style="width:220px;">Lamaran Terakhir</th>
        </tr>
      </thead>
      <tbody>
      <?php if ($result && $result->num_rows > 0): ?>
        <?php $no = 1; ?>
        <?php while ($row = $result->fetch_assoc()): ?>
          <tr>
            <td><?= $no++ ?></td>
            <td><?= htmlspecialchars($row['pekerjaan'], ENT_QUOTES, 'UTF-8') ?></td>
            <td><?= htmlspecialchars($row['nama_perusahaan'], ENT_QUOTES, 'UTF-8') ?></td>
            <td><?= (int)$row['jumlah_pelamar'] ?></td>
            <td><?= format_tanggal($row['terakhir_dilamar']) ?></td>
          </tr>
        <?php endwhile; ?>
      <?php else: ?>
        <tr>
          <td colspan="5" class="text-center">Belum ada data lowongan.</td>
        </tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
