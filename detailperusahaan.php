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

// Ambil ID perusahaan dari URL
if (!isset($_GET['id'])) {
    die("ID Perusahaan tidak ditemukan.");
}
$id = intval($_GET['id']);

// Ambil data perusahaan
$sql = "SELECT * FROM perusahaan WHERE ID = $id";
$result_perusahaan = $conn->query($sql);
if (!$result_perusahaan) {
    die("Query perusahaan error: " . $conn->error);
}
$perusahaan = $result_perusahaan->fetch_assoc();
if (!$perusahaan) {
    die("Data perusahaan tidak ditemukan.");
}

// Ambil lowongan kerja dari perusahaan ini
$sql_pekerjaan = "SELECT * FROM pekerjaan WHERE Perusahaan_ID = $id";
$result_pekerjaan = $conn->query($sql_pekerjaan);
if (!$result_pekerjaan) {
    die("Query pekerjaan error: " . $conn->error);
}
?>

<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Detail Perusahaan</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
  <div class="bg-light p-3 shadow-sm mb-4">
    <h1 class="text-center">Detail Perusahaan</h1>
    <div class="text-center mb-3">
      <a href="perusahaan.php" class="btn btn-secondary btn-sm">Kembali</a>
      <a href="login.php" class="btn btn-danger btn-sm">Logout</a>
    </div>
  </div>

  <div class="container my-4">

    <!-- Lowongan kerja tampil dulu -->
    <h4 class="mb-3">Lowongan Kerja Tersedia</h4>
    <div class="row row-cols-1 row-cols-md-2 g-4 mb-5">
      <?php if ($result_pekerjaan->num_rows > 0): ?>
        <?php while($row = $result_pekerjaan->fetch_assoc()): ?>
          <div class="col">
            <a href="card.php?pekerjaan=<?php echo $row['ID']; ?>" style="text-decoration: none; color: inherit;">
              <div class="card h-100 shadow-sm">
                <div class="card-body">
                  <h5 class="card-title"><?php echo htmlspecialchars($row['Pekerjaan']); ?></h5>
                  <p><strong>Deskripsi:</strong><br><?php echo nl2br(htmlspecialchars($row['Deskripsi'])); ?></p>
                  <p><strong>Alamat Kerja:</strong> <?php echo htmlspecialchars($row['lokasi']); ?></p>
                </div>
              </div>
            </a>
          </div>
        <?php endwhile; ?>
      <?php else: ?>
        <p class="text-muted">Belum ada lowongan kerja yang ditawarkan perusahaan ini.</p>
      <?php endif; ?>
    </div>

    <!-- Detail perusahaan di bawah -->
    <div class="card shadow-sm">
      <div class="card-body">
        <h3 class="card-title"><?php echo htmlspecialchars($perusahaan['nama_perusahaan']); ?></h3>
        <p><strong>Bidang:</strong> <?php echo htmlspecialchars($perusahaan['bidang']); ?></p>
        <p><strong>Email:</strong> <?php echo htmlspecialchars($perusahaan['email']); ?></p>
        <p><strong>No. Telepon:</strong> <?php echo htmlspecialchars($perusahaan['no_telepon']); ?></p>
        <p><strong>Alamat:</strong> <?php echo htmlspecialchars($perusahaan['alamat']); ?></p>
      </div>
    </div>

  </div>
</body>
</html>
