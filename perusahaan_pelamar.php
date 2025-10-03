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

/* -------------------------------------------------
   Akses: hanya untuk role 'perusahaan'
--------------------------------------------------*/
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'perusahaan') {
  header("Location: login.php"); exit;
}

/* -------------------------------------------------
   Koneksi DB
--------------------------------------------------*/
$host="localhost"; $user="root"; $pass=""; $db="ibbicareercenter";
$conn = new mysqli($host,$user,$pass,$db);
if($conn->connect_error){ die("Koneksi gagal: ".$conn->connect_error); }
$conn->set_charset('utf8mb4');

/* -------------------------------------------------
   Helpers
--------------------------------------------------*/
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function tgl($s){ $t=strtotime($s); return $t?date('d M Y H:i', $t):'-'; }
function prepare_or_die(mysqli $c, string $sql){
  $st = $c->prepare($sql);
  if(!$st){ die("SQL error: ".$c->error."<br>SQL: <code>".h($sql)."</code>"); }
  return $st;
}
function column_exists(mysqli $c, string $table, string $col): bool{
  $q="SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=? LIMIT 1";
  $st=$c->prepare($q); if(!$st) return false;
  $st->bind_param("ss",$table,$col); $st->execute();
  $r=$st->get_result(); $ok=$r && $r->num_rows>0; $st->close(); return $ok;
}
/* Auto-tambah kolom undangan wawancara jika belum ada */
function ensure_lamaran_interview_cols(mysqli $c){
  if(!column_exists($c,'lamaran','interview_datetime')){ @$c->query("ALTER TABLE lamaran ADD interview_datetime DATETIME NULL"); }
  if(!column_exists($c,'lamaran','interview_info')){ @$c->query("ALTER TABLE lamaran ADD interview_info VARCHAR(255) NULL"); }
}
/* Jika status ENUM, tambahkan 'Diundang' agar aman dipakai */
function ensure_status_has_diundang(mysqli $c){
  $sql="SELECT COLUMN_TYPE FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='lamaran' AND COLUMN_NAME='status' LIMIT 1";
  $rs=$c->query($sql);
  if(!$rs || $rs->num_rows===0) return;
  $row=$rs->fetch_assoc();
  $ctype=(string)$row['COLUMN_TYPE'];
  if(stripos($ctype,'enum(')!==0) return; // bukan ENUM
  preg_match_all("/'([^']*)'/",$ctype,$m);
  $vals=$m[1] ?? [];
  if(in_array('Diundang',$vals,true)) return; // sudah ada
  $vals[]='Diundang';
  $default = in_array('Pending',$vals,true) ? 'Pending' : $vals[0];
  $enum_sql = "ENUM('".implode("','",array_map(function($v){return str_replace("'","\\'",$v);},$vals))."')";
  @$c->query("ALTER TABLE lamaran MODIFY status $enum_sql NOT NULL DEFAULT '$default'");
}
/* Cari URL CV (cek beberapa folder umum) */
function cv_url(string $f): string {
  $f = trim($f);
  if ($f === '') return '';
  if (preg_match('~^https?://~i',$f) || strpos($f,'/') !== false) return $f; // sudah path/url
  $f = ltrim($f, "/\\");
  $candidates = [
    __DIR__."/uploads/lamaran/$f" => "uploads/lamaran/$f",
    __DIR__."/uploads/$f"         => "uploads/$f",
    __DIR__."/files/$f"           => "files/$f",
  ];
  foreach($candidates as $abs=>$url){
    if (file_exists($abs)) return $url;
  }
  return $f; // fallback
}
/* Deteksi nama kolom 'perusahaan_id' / 'Perusahaan_ID', dst. */
function pekerjaan_company_col(mysqli $c): string{
  if (column_exists($c,'pekerjaan','perusahaan_id'))  return 'perusahaan_id';
  if (column_exists($c,'pekerjaan','Perusahaan_ID')) return 'Perusahaan_ID';
  return 'perusahaan_id';
}
function pekerjaan_id_col(mysqli $c): string{
  if (column_exists($c,'pekerjaan','id')) return 'id';
  if (column_exists($c,'pekerjaan','ID')) return 'ID';
  return 'id';
}
function pekerjaan_title_col(mysqli $c): string{
  if (column_exists($c,'pekerjaan','pekerjaan')) return 'pekerjaan';
  if (column_exists($c,'pekerjaan','Pekerjaan')) return 'Pekerjaan';
  return 'pekerjaan';
}

/* -------------------------------------------------
   Pastikan kolom pendukung ada
--------------------------------------------------*/
ensure_lamaran_interview_cols($conn);
ensure_status_has_diundang($conn);

/* -------------------------------------------------
   Perusahaan yang login
--------------------------------------------------*/
$user_id = (int)($_SESSION['user_id'] ?? 0);
if ($user_id <= 0) { die("Sesi user tidak valid."); }

$st = prepare_or_die($conn, "SELECT `id`, `nama_perusahaan` FROM `perusahaan` WHERE `user_id` = ? LIMIT 1");
$st->bind_param("i", $user_id);
$st->execute();
$perusahaan = $st->get_result()->fetch_assoc();
$st->close();
if (!$perusahaan) { die("Data perusahaan untuk user ini tidak ditemukan."); }
$perusahaan_id = (int)$perusahaan['id'];

/* -------------------------------------------------
   Parameter pekerjaan_id (opsional)
--------------------------------------------------*/
$pekerjaan_id = isset($_GET['pekerjaan_id']) ? (int)$_GET['pekerjaan_id'] : 0;

$companyCol = pekerjaan_company_col($conn);
$idCol      = pekerjaan_id_col($conn);
$titleCol   = pekerjaan_title_col($conn);

/* -------------------------------------------------
   MODE 1: PICKER (kalau pekerjaan_id kosong/invalid)
--------------------------------------------------*/
if ($pekerjaan_id <= 0) {
  // Daftar lowongan milik perusahaan + hitung pelamar
  $sqlList = "
    SELECT p.`$idCol`   AS id,
           p.`$titleCol` AS pekerjaan,
           (SELECT COUNT(1) 
            FROM lamaran l 
            WHERE l.pekerjaan_id = p.`$idCol` AND l.perusahaan_id = ?) AS jumlah_pelamar
    FROM pekerjaan p
    WHERE p.`$companyCol` = ?
    ORDER BY p.`$idCol` DESC
  ";
  $st = prepare_or_die($conn, $sqlList);
  $st->bind_param("ii", $perusahaan_id, $perusahaan_id);
  $st->execute();
  $jobs = $st->get_result();
  $st->close();
  ?>
  <!doctype html>
  <html lang="id">
  <head>
    <meta charset="utf-8">
    <title>Pilih Lowongan · Pelamar</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  </head>
  <body class="bg-light">

  <!-- NAVBAR Perusahaan -->
  <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container">
      <a class="navbar-brand" href="main_perusahaan.php">IBBI Career Center - Perusahaan</a>
      <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMain"><span class="navbar-toggler-icon"></span></button>
      <div id="navMain" class="collapse navbar-collapse">
        <ul class="navbar-nav me-auto">
          <li class="nav-item"><a class="nav-link" href="main_perusahaan.php">Dashboard</a></li>
          <li class="nav-item"><a class="nav-link" href="perusahaan_pekerjaan.php">Lowongan</a></li>
          <li class="nav-item"><a class="nav-link active" href="perusahaan_pelamar.php">Pelamar</a></li>
          <li class="nav-item"><a class="nav-link" href="perusahaan_profil.php">Profil Perusahaan</a></li>
        </ul>
        <a href="logout.php" class="btn btn-danger btn-sm">Logout</a>
      </div>
    </div>
  </nav>

  <div class="container py-4">
    <h1 class="h5 mb-3">Pelamar · Pilih Lowongan</h1>
    <?php if($jobs && $jobs->num_rows>0): ?>
      <div class="list-group">
        <?php while($j = $jobs->fetch_assoc()): ?>
          <a class="list-group-item list-group-item-action d-flex justify-content-between align-items-center"
             href="perusahaan_pelamar.php?pekerjaan_id=<?= (int)$j['id'] ?>">
            <span><?= h($j['pekerjaan']) ?></span>
            <span class="badge rounded-pill text-bg-secondary">
              <?= (int)$j['jumlah_pelamar'] ?> pelamar
            </span>
          </a>
        <?php endwhile; ?>
      </div>
    <?php else: ?>
      <div class="alert alert-info">Belum ada lowongan. Silakan buat di menu <b>Lowongan</b>.</div>
    <?php endif; ?>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  </body>
  </html>
  <?php
  exit;
}

/* -------------------------------------------------
   MODE 2: DETAIL (pekerjaan_id valid) 
--------------------------------------------------*/

/* Validasi lowongan milik perusahaan */
$sqlJob = "SELECT `$idCol` AS id, `$titleCol` AS pekerjaan
           FROM `pekerjaan` WHERE `$idCol`=? AND `$companyCol`=? LIMIT 1";
$st = prepare_or_die($conn, $sqlJob);
$st->bind_param("ii", $pekerjaan_id, $perusahaan_id);
$st->execute();
$low = $st->get_result()->fetch_assoc();
$st->close();
if (!$low) { die("Lowongan tidak ditemukan atau bukan milik perusahaan Anda."); }

/* Proses POST: ubah status */
$msg = $err = '';
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['aksi']??'')==='status') {
  $lamaran_id = (int)($_POST['lamaran_id'] ?? 0);
  $status     = $_POST['status'] ?? '';
  $allowed    = ['Pending','Diundang','Diterima','Ditolak'];
  if ($lamaran_id > 0 && in_array($status, $allowed, true)) {
    $sql = "UPDATE `lamaran` SET `status`=? WHERE `id`=? AND `perusahaan_id`=? LIMIT 1";
    $st = prepare_or_die($conn, $sql);
    $st->bind_param("sii", $status, $lamaran_id, $perusahaan_id);
    if($st->execute() && $st->affected_rows>0){ $msg = "Status lamaran #{$lamaran_id} diperbarui menjadi $status."; }
    else { $err = "Gagal memperbarui status (data tidak cocok)."; }
    $st->close();
  } else { $err = "Data status tidak valid."; }
}

/* Proses POST: Undang wawancara */
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['aksi']??'')==='undang') {
  $lamaran_id = (int)($_POST['lamaran_id'] ?? 0);
  $dt         = trim($_POST['interview_datetime'] ?? ''); // 2025-10-02T10:30
  $info       = trim($_POST['interview_info'] ?? '');
  // Normalisasi ke "Y-m-d H:i:s"
  $dt_sql = null;
  if ($dt !== '') {
    $dt_sql = str_replace('T',' ',$dt);
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/',$dt_sql)) { $dt_sql .= ':00'; }
  }
  if ($lamaran_id>0 && $dt_sql && $info!=='') {
    $sql = "UPDATE lamaran
            SET status='Diundang', interview_datetime=?, interview_info=?
            WHERE id=? AND perusahaan_id=?";
    $st = prepare_or_die($conn, $sql);
    $st->bind_param("ssii", $dt_sql, $info, $lamaran_id, $perusahaan_id);
    if($st->execute() && $st->affected_rows>0){ $msg = "Undangan wawancara dikirim untuk lamaran #{$lamaran_id}."; }
    else { $err = "Gagal menyimpan undangan (data tidak cocok)."; }
    $st->close();
  } else { $err = "Isi waktu dan info undangan dengan benar."; }
}

/* Ambil daftar pelamar */
$sql = "
  SELECT l.`id`, l.`tanggal`, l.`status`, l.`file`,
         l.`interview_datetime`, l.`interview_info`,
         m.`nama`, m.`email`
  FROM `lamaran` AS l
  LEFT JOIN `mahasiswa` AS m ON m.`user_id` = l.`user_id`
  WHERE l.`pekerjaan_id` = ? AND l.`perusahaan_id` = ?
  ORDER BY l.`tanggal` DESC, l.`id` DESC
";
$st = prepare_or_die($conn, $sql);
$st->bind_param("ii", $pekerjaan_id, $perusahaan_id);
$st->execute();
$pelamar = $st->get_result();
$st->close();
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Pelamar · <?= h($low['pekerjaan']) ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<!-- NAVBAR Perusahaan -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
  <div class="container">
    <a class="navbar-brand" href="main_perusahaan.php">IBBI Career Center - Perusahaan</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMain"><span class="navbar-toggler-icon"></span></button>
    <div id="navMain" class="collapse navbar-collapse">
      <ul class="navbar-nav me-auto">
        <li class="nav-item"><a class="nav-link" href="main_perusahaan.php">Dashboard</a></li>
        <li class="nav-item"><a class="nav-link" href="perusahaan_pekerjaan.php">Lowongan</a></li>
        <li class="nav-item"><a class="nav-link active" href="perusahaan_pelamar.php">Pelamar</a></li>
        <li class="nav-item"><a class="nav-link" href="perusahaan_profil.php">Profil Perusahaan</a></li>
      </ul>
      <a href="logout.php" class="btn btn-danger btn-sm">Logout</a>
    </div>
  </div>
</nav>

<div class="container py-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <div>
      <h1 class="h5 mb-1">Pelamar · <?= h($low['pekerjaan']) ?></h1>
      <div class="text-muted">Perusahaan: <?= h($perusahaan['nama_perusahaan']) ?></div>
    </div>
    <a class="btn btn-secondary" href="perusahaan_pelamar.php">Pilih Lowongan Lain</a>
  </div>

  <?php if($msg): ?><div class="alert alert-success"><?= h($msg) ?></div><?php endif; ?>
  <?php if($err): ?><div class="alert alert-danger"><?= h($err) ?></div><?php endif; ?>

  <div class="card">
    <div class="card-body">
      <div class="table-responsive">
        <table class="table table-bordered align-middle">
          <thead class="table-dark">
            <tr>
              <th style="width:60px;">#</th>
              <th>Tanggal</th>
              <th>Nama</th>
              <th>Email</th>
              <th>CV</th>
              <th>Status & Undangan</th>
              <th style="min-width:320px;">Aksi</th>
            </tr>
          </thead>
          <tbody>
          <?php if($pelamar && $pelamar->num_rows>0): $no=1; while($r=$pelamar->fetch_assoc()): ?>
            <tr>
              <td><?= $no++ ?></td>
              <td><?= h(tgl($r['tanggal'])) ?></td>
              <td><?= h($r['nama'] ?? '-') ?></td>
              <td><?= h($r['email'] ?? '-') ?></td>
              <td>
                <?php
                  $f = (string)($r['file'] ?? '');
                  if($f!==''){
                    $href = cv_url($f);
                    echo '<a href="'.h($href).'" target="_blank" rel="noopener">Lihat</a>';
                    echo ' · <a href="'.h($href).'" download>Unduh</a>';
                  } else { echo '-'; }
                ?>
              </td>
              <td>
                <span class="badge bg-secondary"><?= h($r['status']) ?></span>
                <?php if (!empty($r['interview_datetime'])): ?>
                  <div class="small text-muted mt-1">
                    Undangan: <?= h(date('d M Y H:i', strtotime($r['interview_datetime']))) ?>
                    · <?= h($r['interview_info']) ?>
                  </div>
                <?php endif; ?>
              </td>
              <td>
                <!-- Ubah Status -->
                <form method="post" class="d-inline-flex align-items-center gap-2 mb-2">
                  <input type="hidden" name="aksi" value="status">
                  <input type="hidden" name="lamaran_id" value="<?= (int)$r['id'] ?>">
                  <?php $opts = ['Pending','Diundang','Diterima','Ditolak']; ?>
                  <select name="status" class="form-select form-select-sm" style="max-width:160px;">
                    <?php foreach($opts as $o): ?>
                      <option <?= ($r['status']===$o)?'selected':''; ?>><?= h($o) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <button class="btn btn-sm btn-primary" type="submit">Simpan</button>
                </form>
                <br>
                <!-- Undang Wawancara -->
                <form method="post" class="d-flex flex-wrap gap-2 align-items-center">
                  <input type="hidden" name="aksi" value="undang">
                  <input type="hidden" name="lamaran_id" value="<?= (int)$r['id'] ?>">

                  <input type="datetime-local"
                         name="interview_datetime"
                         class="form-control form-control-sm"
                         required>

                  <input type="text"
                         name="interview_info"
                         class="form-control form-control-sm"
                         placeholder="Link Zoom / Alamat singkat"
                         required
                         style="min-width:220px;">

                  <button class="btn btn-sm btn-outline-primary">Undang</button>
                </form>
              </td>
            </tr>
          <?php endwhile; else: ?>
            <tr><td colspan="7" class="text-center">Belum ada pelamar.</td></tr>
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
