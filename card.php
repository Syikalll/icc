<?php
session_start();

/* Koneksi */
$host = "localhost";
$user = "root";
$pass = "";
$db   = "ibbicareercenter";
$conn = new mysqli($host, $user, $pass, $db);
if ($conn->connect_error) die("Koneksi gagal: " . $conn->connect_error);
$conn->set_charset('utf8mb4');

/* Helper */
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function is_image_ext($ext){ return in_array(strtolower($ext), ['jpg','jpeg','png','gif','webp'], true); }
function rupiah($n){ return 'Rp'.number_format((int)$n,0,',','.'); }

/* Flag role mahasiswa/alumni */
$role = $_SESSION['role'] ?? '';
$is_student = in_array($role, ['mahasiswa','alumni'], true);

/* Untuk navbar aktif */
$path = basename($_SERVER['PHP_SELF']);
$isMenu        = ($path === 'main.php');
$isPekerjaan   = (strpos($path,'pekerjaan') !== false);
$isPerusahaan  = (strpos($path,'perusahaan') !== false && !$isPekerjaan);
$isProfil      = (strpos($path,'profil') !== false);

/* Ambil id lowongan */
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id<=0) die("ID tidak valid.");

/* Ambil data pekerjaan + perusahaan */
$sql = "SELECT p.id, p.pekerjaan, p.deskripsi, p.gambar, p.lokasi,
               p.gaji_min, p.gaji_max, p.deadline, p.updated_at,
               p.perusahaan_id, pr.nama_perusahaan, pr.email, pr.no_telepon, pr.alamat
        FROM pekerjaan p
        INNER JOIN perusahaan pr ON p.perusahaan_id = pr.id
        WHERE p.id = ?";
$stmt = $conn->prepare($sql);
if(!$stmt) die("SQL error: ".$conn->error);
$stmt->bind_param("i", $id);
$stmt->execute();
$res = $stmt->get_result();
if (!$res || $res->num_rows===0) die("Lowongan tidak ditemukan!");
$row = $res->fetch_assoc();
$stmt->close();

/* Cek apakah user sudah pernah apply lowongan ini */
$hasApplied = false;
if ($is_student) {
  $uid = (int)($_SESSION['user_id'] ?? 0);
  $pid = (int)($row['id'] ?? 0);
  if ($uid > 0 && $pid > 0) {
    $st = $conn->prepare("SELECT 1 FROM lamaran WHERE user_id=? AND pekerjaan_id=? LIMIT 1");
    if (!$st) { die("SQL error: ".$conn->error); }
    $st->bind_param("ii", $uid, $pid);
    $st->execute();
    $st->store_result(); // aman tanpa mysqlnd
    $hasApplied = ($st->num_rows > 0);
    $st->close();
  }
}

/* Teks gaji (min/max) */
$gaji_str = '-';
$min = $row['gaji_min']; $max = $row['gaji_max'];
if ($min!==null && $min!=='') {
  $gaji_str = ($max!==null && $max!=='')
            ? rupiah($min).' – '.rupiah($max)
            : '≥ '.rupiah($min);
} elseif ($max!==null && $max!=='') {
  $gaji_str = '≤ '.rupiah($max);
}

/* Poster/Flyer */
$poster = (string)($row['gambar'] ?? '');
$poster_ext = $poster !== '' ? strtolower(pathinfo($poster, PATHINFO_EXTENSION)) : '';
$is_image = $poster && is_image_ext($poster_ext);
$is_pdf   = $poster && ($poster_ext === 'pdf');
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= h($row['pekerjaan']) ?> - <?= h($row['nama_perusahaan']) ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    .poster-thumb{
      width:100%;
      max-height:160px;
      object-fit:contain;
      background:#fff;
      border:1px solid #ddd;
      border-radius:.5rem;
    }
    .poster-box{ max-width:240px; }
  </style>
</head>
<body class="bg-light">

<!-- NAVBAR -->
<nav class="navbar navbar-expand-lg bg-light shadow-sm mb-4">
  <div class="container">
    <a class="navbar-brand fw-bold" href="main.php">IBBI Career Center</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="mainNav">
      <ul class="navbar-nav me-auto mb-2 mb-lg-0">
        <li class="nav-item">
          <a class="nav-link <?= $isMenu ? 'active fw-bold' : '' ?>" href="main.php">Menu</a>
        </li>
        <li class="nav-item">
          <a class="nav-link <?= $isPekerjaan ? 'active fw-bold' : '' ?>" href="pekerjaan.php">Pekerjaan</a>
        </li>
        <li class="nav-item">
          <a class="nav-link <?= $isPerusahaan ? 'active fw-bold' : '' ?>" href="perusahaan.php">Perusahaan</a>
        </li>
        <li class="nav-item"><a class="nav-link" href="lamaran_saya.php">Lamaran Saya</a></li>
        <li class="nav-item">
          <a class="nav-link <?= $isProfil ? 'active fw-bold' : '' ?>" href="profil.php">Profil</a>
        </li>
      </ul>
      <a class="btn btn-danger btn-sm" href="logout.php">Logout</a>
    </div>
  </div>
</nav>

<div class="container">
  <div class="card shadow-sm">
    <div class="card-body">
      <div class="row g-3 align-items-start">
        <!-- Poster kecil di kiri -->
        <?php if($poster): ?>
        <div class="col-md-3 poster-box">
          <div class="mb-2">
            <?php if($is_image): ?>
              <img class="poster-thumb" src="<?= h($poster) ?>" alt="Poster Lowongan">
            <?php elseif($is_pdf): ?>
              <div class="poster-thumb d-flex align-items-center justify-content-center">
                <span class="text-muted small">Poster (PDF)</span>
              </div>
            <?php else: ?>
              <div class="poster-thumb d-flex align-items-center justify-content-center">
                <span class="text-muted small">Poster</span>
              </div>
            <?php endif; ?>
          </div>
          <div class="d-flex gap-2 mb-3">
            <a class="btn btn-sm btn-outline-primary" href="<?= h($poster) ?>" target="_blank" rel="noopener">Lihat</a>
            <a class="btn btn-sm btn-outline-secondary" href="<?= h($poster) ?>" download>Unduh</a>
          </div>
        </div>
        <?php endif; ?>

        <!-- Konten utama -->
        <div class="<?= $poster ? 'col-md-9' : 'col-12' ?>">
          <h3 class="mb-1"><?= h($row['pekerjaan']) ?></h3>
          <h5 class="text-muted mb-3"><?= h($row['nama_perusahaan']) ?></h5>

          <p><?= nl2br(h($row['deskripsi'])) ?></p>

          <div class="row g-2 mb-2">
            <div class="col-md-6"><b>Lokasi:</b> <?= h($row['lokasi']) ?: '-' ?></div>
            <div class="col-md-6"><b>Gaji:</b> <?= $gaji_str ?></div>
          </div>

          <div class="row g-2 mb-2">
            <div class="col-md-6"><b>Alamat Perusahaan:</b> <?= h($row['alamat']) ?: '-' ?></div>
            <div class="col-md-6">
              <b>Email:</b> <?= h($row['email']) ?: '-' ?>
              &nbsp;|&nbsp; <b>Telp:</b> <?= h($row['no_telepon']) ?: '-' ?>
            </div>
          </div>

          <?php if(!empty($row['deadline'])): ?>
            <div class="mb-2"><b>Deadline:</b> <?= h($row['deadline']) ?></div>
          <?php endif; ?>

          <p><small class="text-muted">Last updated: <?= h($row['updated_at'] ?? '-') ?></small></p>

          <!-- Area Apply -->
          <?php if ($is_student): ?>
            <?php if ($hasApplied): ?>
              <div class="alert alert-success mt-3 mb-0">Anda sudah melamar lowongan ini.</div>
            <?php else: ?>
              <hr>
              <form action="applyprocess.php" method="post" enctype="multipart/form-data">
                <input type="hidden" name="pekerjaan_id" value="<?= (int)$row['id'] ?>">
                <input type="hidden" name="perusahaan_id" value="<?= (int)$row['perusahaan_id'] ?>">
                <div class="mb-2">
                  <label class="form-label">Upload CV / Lamaran (PDF)</label>
                  <input type="file" name="file" class="form-control" accept="application/pdf">
                </div>
                <button type="submit" class="btn btn-primary">Apply</button>
              </form>
            <?php endif; ?>
          <?php else: ?>
            <div class="alert alert-light border mt-3 mb-0">Silakan login sebagai mahasiswa/alumni untuk apply.</div>
          <?php endif; ?>

        </div>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
