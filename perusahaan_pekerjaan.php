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

// Hanya perusahaan yang boleh akses
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'perusahaan') {
  header("Location: login.php"); exit;
}

// Koneksi DB
$host="localhost"; $user="root"; $pass=""; $db="ibbicareercenter";
$conn = new mysqli($host,$user,$pass,$db);
if($conn->connect_error){ die("Koneksi gagal: ".$conn->connect_error); }
$conn->set_charset('utf8mb4');

// Helper
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function tgl($s){ if(!$s) return '-'; $t=strtotime($s); return $t?date('d M Y H:i', $t):h($s); }
function prepare_or_die(mysqli $conn, string $sql){
  $st = $conn->prepare($sql);
  if(!$st){ die("SQL error: ".$conn->error."<br>SQL: <code>".htmlspecialchars($sql,ENT_QUOTES,'UTF-8')."</code>"); }
  return $st;
}

// Ambil perusahaan dari user login (perusahaan.user_id = users.id)
$user_id = (int)($_SESSION['user_id'] ?? 0);
if ($user_id <= 0) { die("Sesi user tidak valid."); }

$st = prepare_or_die($conn, "SELECT `id`, `nama_perusahaan` FROM `perusahaan` WHERE `user_id`=? LIMIT 1");
$st->bind_param("i",$user_id);
$st->execute();
$perusahaan = $st->get_result()->fetch_assoc();
$st->close();
if(!$perusahaan){ die("Data perusahaan untuk user ini tidak ditemukan."); }
$perusahaan_id = (int)$perusahaan['id'];

// Ambil daftar lowongan + jumlah pelamar + lamaran terakhir
$sql = "
  SELECT p.`ID`, p.`Pekerjaan`,
         COUNT(l.`id`) AS jumlah_pelamar,
         MAX(l.`tanggal`) AS terakhir_dilamar
  FROM `pekerjaan` p
  LEFT JOIN `lamaran` l ON l.`pekerjaan_id` = p.`ID`
  WHERE p.`Perusahaan_ID` = ?
  GROUP BY p.`ID`, p.`Pekerjaan`
  ORDER BY terakhir_dilamar DESC, p.`ID` DESC
";
$st = prepare_or_die($conn, $sql);
$st->bind_param("i",$perusahaan_id);
$st->execute();
$lowongan = $st->get_result();
$st->close();
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Lowongan Perusahaan</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
  <div class="container">
    <a class="navbar-brand" href="main_perusahaan.php">IBBI Career Center - Perusahaan</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMain">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div id="navMain" class="collapse navbar-collapse">
      <ul class="navbar-nav me-auto">
        <li class="nav-item"><a class="nav-link" href="main_perusahaan.php">Dashboard</a></li>
        <li class="nav-item"><a class="nav-link active" href="perusahaan_pekerjaan.php">Lowongan</a></li>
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
      <h1 class="h5 mb-1">Daftar Lowongan</h1>
      <div class="text-muted">Perusahaan: <?= h($perusahaan['nama_perusahaan']) ?></div>
    </div>
    <div class="d-flex gap-2">
      <!-- Tombol "Pasang Lowongan" (alias pasang_lamaran) -->
      <a href="perusahaan_tambah_pekerjaan.php" class="btn btn-primary">Pasang Lowongan</a>
    </div>
  </div>

  <div class="card">
    <div class="card-body">
      <div class="table-responsive">
        <table class="table table-bordered align-middle">
          <thead class="table-dark">
            <tr>
              <th style="width:60px;">#</th>
              <th>Pekerjaan</th>
              <th>Jumlah Pelamar</th>
              <th>Lamaran Terakhir</th>
              <th style="width:280px;">Aksi</th>
            </tr>
          </thead>
          <tbody>
          <?php if($lowongan && $lowongan->num_rows>0): $no=1; while($row=$lowongan->fetch_assoc()): ?>
            <tr>
              <td><?= $no++ ?></td>
              <td><?= h($row['Pekerjaan']) ?></td>
              <td><?= (int)$row['jumlah_pelamar'] ?></td>
              <td><?= h(tgl($row['terakhir_dilamar'])) ?></td>
              <td class="d-flex flex-wrap gap-2">
                <a href="perusahaan_pelamar.php?pekerjaan_id=<?= (int)$row['ID'] ?>" class="btn btn-info btn-sm">Lihat Pelamar</a>
                <a href="perusahaan_edit_pekerjaan.php?id=<?= (int)$row['ID'] ?>" class="btn btn-warning btn-sm">Edit</a>
                <a href="perusahaan_hapus_pekerjaan.php?id=<?= (int)$row['ID'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Yakin hapus lowongan ini?')">Hapus</a>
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

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
