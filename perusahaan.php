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
// Koneksi database
$host = "localhost";
$user = "root";
$pass = "";
$db   = "ibbicareercenter";

$conn = new mysqli($host, $user, $pass, $db);

if ($conn->connect_error) {
    die("Koneksi gagal: " . $conn->connect_error);
}

// Ambil semua perusahaan (termasuk yang belum ada pekerjaan)
$sql = "SELECT p.ID, p.nama_perusahaan, p.Email, p.No_Telepon, p.Bidang, p.Alamat,
               (SELECT COUNT(*) FROM pekerjaan WHERE Perusahaan_ID = p.ID) AS jumlah_pekerjaan
        FROM perusahaan p
        ORDER BY p.nama_perusahaan ASC";
$result = $conn->query($sql);
if (!$result) {
    die("Query error: " . $conn->error);
}


?>

<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Daftar Perusahaan</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
  <nav class="navbar navbar-expand-lg bg-light shadow-sm mb-4">
  <div class="container">
    <a class="navbar-brand fw-bold" href="main.php">IBBI Career Center</a>
    <div class="collapse navbar-collapse">
      <ul class="navbar-nav me-auto mb-2 mb-lg-0">
        <li class="nav-item"><a class="nav-link" href="main.php">Menu</a></li>
        <li class="nav-item"><a class="nav-link" href="pekerjaan.php">Pekerjaan</a></li>
        <li class="nav-item"><a class="nav-link active fw-bold" href="perusahaan.php">Perusahaan</a></li>
        <li class="nav-item"><a class="nav-link" href="lamaran_saya.php">Lamaran Saya</a></li>
        <li class="nav-item"><a class="nav-link" href="profil.php">Profil</a></li>
      </ul>
      <a class="btn btn-danger btn-sm" href="login.php">Logout</a>
    </div>
  </div>
</nav>


  <div class="container my-4">
     <h1 class="text-center mb-4">Daftar Perusahaan Bergabung</h1>
 
    <div class="row row-cols-1 row-cols-md-3 g-4">
      <?php if ($result->num_rows > 0): ?>
        <?php while($row = $result->fetch_assoc()): ?>
          <div class="col">
            <div class="card h-100 shadow-sm">
              <div class="card-body">
                <h5 class="card-title"><?php echo $row['nama_perusahaan']; ?></h5>
                <p class="card-text"><strong>Bidang:</strong> <?php echo $row['Bidang']; ?></p>
                <p class="card-text"><strong>Email:</strong> <?php echo $row['Email']; ?></p>
                <p class="card-text"><strong>No. Telepon:</strong> <?php echo $row['No_Telepon']; ?></p>
                <p class="card-text"><strong>Alamat:</strong> <?php echo $row['Alamat']; ?></p>
                <p class="card-text"><strong>Lowongan:</strong> <?php echo $row['jumlah_pekerjaan']; ?></p>
              </div>
              <div class="card-footer text-center">
                <a href="detailperusahaan.php?id=<?php echo $row['ID']; ?>" class="btn btn-primary btn-sm">Lihat Detail</a>
              </div>
            </div>
          </div>
        <?php endwhile; ?>
      <?php else: ?>
        <p class="text-center">Belum ada perusahaan yang bergabung.</p>
      <?php endif; ?>
    </div>
  </div>

  <footer class="text-center py-3">
    <p>&copy; 2025 IBBI CAREER CENTER</p>
  </footer>
</body>
</html>
