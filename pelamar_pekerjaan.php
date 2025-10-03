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

// ====== Otorisasi dasar: admin atau perusahaan ======
$role = $_SESSION['role'] ?? null;
if (!$role || !in_array($role, ['admin','perusahaan'], true)) {
  header("Location: login.php"); exit;
}

// ====== Koneksi DB ======
$host="localhost"; $user="root"; $pass=""; $db="ibbicareercenter";
$conn = new mysqli($host,$user,$pass,$db);
if($conn->connect_error){ die("Koneksi gagal: ".$conn->connect_error); }
$conn->set_charset('utf8mb4');

// ====== Helper ======
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function tgl_id($s){ $t=strtotime($s); return $t?date('d M Y H:i', $t):'-'; }
function prepare_or_die(mysqli $c,string $sql){
  $st=$c->prepare($sql);
  if(!$st){ die("SQL error: ".$c->error."<br>SQL: <code>".h($sql)."</code>"); }
  return $st;
}
// cari URL CV (kalau hanya nama file, cek beberapa folder umum)
function cv_url(string $f): string{
  $f = trim($f);
  if($f==='') return '';
  if(preg_match('~^https?://~i',$f) || strpos($f,'/')!==false) return $f; // sudah url/path
  $f = ltrim($f, "/\\");
  $cands = [
    __DIR__."/uploads/lamaran/$f" => "uploads/lamaran/$f",
    __DIR__."/uploads/$f"         => "uploads/$f",
    __DIR__."/files/$f"           => "files/$f",
  ];
  foreach($cands as $abs=>$rel){ if(file_exists($abs)) return $rel; }
  return "uploads/lamaran/$f"; // fallback
}

// ====== Param pekerjaan ======
$pekerjaan_id = isset($_GET['pekerjaan_id']) ? (int)$_GET['pekerjaan_id'] : (isset($_GET['id']) ? (int)$_GET['id'] : 0);
if($pekerjaan_id<=0){ die("Parameter pekerjaan_id/id tidak valid."); }

// ====== Ambil data perusahaan login (jika role perusahaan) ======
$perusahaan_id = null;
if ($role === 'perusahaan') {
  $user_id = (int)($_SESSION['user_id'] ?? 0);
  if($user_id<=0){ die("Sesi user tidak valid."); }
  $st = prepare_or_die($conn, "SELECT id, nama_perusahaan FROM perusahaan WHERE user_id=? LIMIT 1");
  $st->bind_param("i", $user_id);
  $st->execute();
  $perusahaan = $st->get_result()->fetch_assoc();
  $st->close();
  if(!$perusahaan){ die("Data perusahaan tidak ditemukan."); }
  $perusahaan_id = (int)$perusahaan['id'];
}

// ====== Ambil info lowongan (validasi kepemilikan bila perusahaan) ======
if ($role === 'perusahaan') {
  $sql = "SELECT p.id, p.pekerjaan, p.perusahaan_id, pr.nama_perusahaan
          FROM pekerjaan p JOIN perusahaan pr ON pr.id=p.perusahaan_id
          WHERE p.id=? AND p.perusahaan_id=? LIMIT 1";
  $st = prepare_or_die($conn, $sql);
  $st->bind_param("ii", $pekerjaan_id, $perusahaan_id);
} else { // admin
  $sql = "SELECT p.id, p.pekerjaan, p.perusahaan_id, pr.nama_perusahaan
          FROM pekerjaan p JOIN perusahaan pr ON pr.id=p.perusahaan_id
          WHERE p.id=? LIMIT 1";
  $st = prepare_or_die($conn, $sql);
  $st->bind_param("i", $pekerjaan_id);
}
$st->execute();
$lowongan = $st->get_result()->fetch_assoc();
$st->close();
if(!$lowongan){ die("Lowongan tidak ditemukan atau bukan milik Anda."); }

// ====== Hitung ringkas status ======
$st = prepare_or_die($conn, "SELECT
           COUNT(*) total,
           SUM(CASE WHEN status='Pending'  THEN 1 ELSE 0 END) pending,
           SUM(CASE WHEN status='Diterima' THEN 1 ELSE 0 END) diterima,
           SUM(CASE WHEN status='Ditolak'  THEN 1 ELSE 0 END) ditolak
         FROM lamaran WHERE pekerjaan_id=?");
$st->bind_param("i", $pekerjaan_id);
$st->execute();
$stat = $st->get_result()->fetch_assoc();
$st->close();

// ====== Ambil daftar pelamar ======
$sql = "SELECT l.id, l.tanggal, l.status, l.file,
               m.nama, m.nim, m.email AS email_mhs, m.jurusan, m.angkatan, m.no_telepon
        FROM lamaran l
        LEFT JOIN mahasiswa m ON m.user_id = l.user_id
        WHERE l.pekerjaan_id=?
        ORDER BY l.tanggal DESC, l.id DESC";
$st = prepare_or_die($conn, $sql);
$st->bind_param("i", $pekerjaan_id);
$st->execute();
$pelamar = $st->get_result();
$st->close();
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Pelamar · <?= h($lowongan['pekerjaan']) ?> – <?= h($lowongan['nama_perusahaan']) ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<!-- NAVBAR ringkas (opsional: sesuaikan jika mau) -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
  <div class="container">
    <a class="navbar-brand" href="<?= ($role==='admin'?'main_admin.php':'main_perusahaan.php') ?>">IBBI Career Center</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMain">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div id="navMain" class="collapse navbar-collapse">
      <ul class="navbar-nav me-auto">
        <?php if($role==='admin'): ?>
          <li class="nav-item"><a class="nav-link" href="admin_mahasiswa.php">Mahasiswa</a></li>
          <li class="nav-item"><a class="nav-link" href="admin_perusahaan.php">Perusahaan</a></li>
          <li class="nav-item"><a class="nav-link active" href="admin_pekerjaan.php">Pekerjaan</a></li>
          <li class="nav-item"><a class="nav-link" href="admin_profil.php">Profil Admin</a></li>
        <?php else: ?>
          <li class="nav-item"><a class="nav-link" href="perusahaan_pekerjaan.php">Lowongan</a></li>
          <li class="nav-item"><a class="nav-link active" href="#">Pelamar</a></li>
        <?php endif; ?>
      </ul>
      <a href="logout.php" class="btn btn-danger btn-sm">Logout</a>
    </div>
  </div>
</nav>


<div class="container py-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <div>
      <h1 class="h5 mb-1">Pelamar · <?= h($lowongan['pekerjaan']) ?></h1>
      <div class="text-muted">Perusahaan: <?= h($lowongan['nama_perusahaan']) ?></div>
    </div>
    <a class="btn btn-secondary" href="<?= ($role==='admin'?'admin_pekerjaan.php':'perusahaan_pekerjaan.php') ?>">Kembali</a>
  </div>

  <div class="row g-3 mb-3">
    <div class="col-md-3">
      <div class="card text-center">
        <div class="card-body">
          <div class="fw-bold">Total</div>
          <div class="display-6"><?= (int)($stat['total'] ?? 0) ?></div>
        </div>
      </div>
    </div>
    <div class="col-md-3">
      <div class="card text-center">
        <div class="card-body">
          <div class="fw-bold text-secondary">Pending</div>
          <div class="h3 mb-0"><?= (int)($stat['pending'] ?? 0) ?></div>
        </div>
      </div>
    </div>
    <div class="col-md-3">
      <div class="card text-center">
        <div class="card-body">
          <div class="fw-bold text-success">Diterima</div>
          <div class="h3 mb-0"><?= (int)($stat['diterima'] ?? 0) ?></div>
        </div>
      </div>
    </div>
    <div class="col-md-3">
      <div class="card text-center">
        <div class="card-body">
          <div class="fw-bold text-danger">Ditolak</div>
          <div class="h3 mb-0"><?= (int)($stat['ditolak'] ?? 0) ?></div>
        </div>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-body">
      <div class="table-responsive">
        <table class="table table-bordered align-middle">
          <thead class="table-dark">
            <tr>
              <th style="width:60px;">#</th>
              <th>Tanggal</th>
              <th>Nama / NIM</th>
              <th>Email</th>
              <th>Jurusan / Angkatan</th>
              <th>Telepon</th>
              <th>CV</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
          <?php if($pelamar && $pelamar->num_rows>0): $no=1; while($r=$pelamar->fetch_assoc()): ?>
            <tr>
              <td><?= $no++ ?></td>
              <td><?= h(tgl_id($r['tanggal'])) ?></td>
              <td>
                <?= h($r['nama'] ?: '-') ?><br>
                <small class="text-muted"><?= h($r['nim'] ?: '-') ?></small>
              </td>
              <td><?= h($r['email_mhs'] ?: '-') ?></td>
              <td><?= h(($r['jurusan'] ?: '-')." / ".($r['angkatan'] ?: '-')) ?></td>
              <td><?= h($r['no_telepon'] ?: '-') ?></td>
              <td>
                <?php
                  $href = cv_url((string)($r['file'] ?? ''));
                  if($href!==''){
                    echo '<a href="'.h($href).'" target="_blank" rel="noopener">Lihat</a> · ';
                    echo '<a href="'.h($href).'" download>Unduh</a>';
                  } else { echo '-'; }
                ?>
              </td>
              <td><span class="badge <?= $r['status']==='Diterima'?'bg-success':($r['status']==='Ditolak'?'bg-danger':'bg-secondary') ?>"><?= h($r['status']) ?></span></td>
            </tr>
          <?php endwhile; else: ?>
            <tr><td colspan="8" class="text-center">Belum ada pelamar.</td></tr>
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
