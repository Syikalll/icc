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

// cek apakah user login & role sesuai
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['mahasiswa', 'alumni'])) {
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

// Query ambil data pekerjaan
$sql = "SELECT * FROM pekerjaan ORDER BY updated_at DESC LIMIT 6";
$result = $conn->query($sql);
?>

<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>IBBI Career Center</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
  </head>
  <body>
    <nav class="navbar navbar-expand-lg bg-light shadow-sm mb-4">
  <div class="container">
    <a class="navbar-brand fw-bold" href="main.php">IBBI Career Center</a>
    <div class="collapse navbar-collapse">
      <ul class="navbar-nav me-auto mb-2 mb-lg-0">
        <li class="nav-item">
          <a class="nav-link active fw-bold" href="main.php">Menu</a>
        </li>
        <li class="nav-item">
          <a class="nav-link" href="pekerjaan.php">Pekerjaan</a>
        </li>
        <li class="nav-item">
          <a class="nav-link" href="perusahaan.php">Perusahaan</a>
        </li>
        <li class="nav-item">
          <a class="nav-link" href="lamaran_saya.php">Lamaran Saya</a>
        </li>
        <li class="nav-item">
          <a class="nav-link" href="profil.php">Profil</a>
        </li>
      </ul>
      <a class="btn btn-danger btn-sm" href="login.php">Logout</a>
    </div>
  </div>
</nav>


    </div>

    <nav class="navbar bg-light">
      <form class="container-fluid">
        <div class="input-group">
          <span class="input-group-text"></span>
          <input type="text" class="form-control" placeholder="Search">
        </div>
      </form>
    </nav>

    <div class="container my-4">
      <h3 class="mb-3">Lowongan Terbaru</h3>
      <div class="row row-cols-1 row-cols-md-3 g-4">
        <?php if ($result->num_rows > 0): ?>
          <?php while($row = $result->fetch_assoc()): ?>
            <div class="col">
              <div class="card h-100">
                <div class="row g-0">
                  <div class="col-md-4">
                    <img src="uploads/<?php echo $row['gambar']; ?>" class="img-fluid rounded-start" alt="<?php echo $row['Pekerjaan']; ?>">
                  </div>
                  <div class="col-md-8">
                    <div class="card-body">
                      <h5 class="card-title">
                        <a href="card.php?id=<?php echo $row['ID']; ?>" class="text-decoration-none">
                        <?php echo $row['Pekerjaan']; ?>
                        </a>
                      </h5> 
                      <p class="card-text"><?php echo substr($row['Deskripsi'], 0, 100); ?>...</p>
                      <p class="card-text"><small class="text-muted">Last updated <?php echo $row['updated_at']; ?></small></p>
                      <a href="card.php?id=<?php echo $row['ID']; ?>" class="btn btn-primary btn-sm">Lihat Detail</a>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          <?php endwhile; ?>
        <?php else: ?>
          <p>Tidak ada pekerjaan tersedia.</p>
        <?php endif; ?>
      </div>
    </div>

    <footer class="text-center py-3">
      <p>&copy; 2025 IBBI CAREER CENTER - Universitas IBBI</p>
    </footer>
  </body>
</html>
