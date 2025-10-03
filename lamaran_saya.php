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

// hanya untuk mahasiswa/alumni
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['mahasiswa','alumni'], true)) {
  header("Location: login.php"); exit;
}

// koneksi
$host="localhost"; $user="root"; $pass=""; $db="ibbicareercenter";
$conn=new mysqli($host,$user,$pass,$db);
if($conn->connect_error){ die("Koneksi gagal: ".$conn->connect_error); }
$conn->set_charset('utf8mb4');

// helper
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function tgl($s){ $t=strtotime((string)$s); return $t?date('d M Y H:i',$t):'-'; }
function auto_link($text){
  // jadikan http/https menjadi link
  return preg_replace('~(https?://[^\s<]+)~i','<a href="$1" target="_blank" rel="noopener">$1</a>', h($text));
}

// user
$user_id = (int)($_SESSION['user_id'] ?? 0);
if($user_id<=0){ die("Sesi user tidak valid."); }

// ambil lamaran user + info pekerjaan & perusahaan
$sql = "
  SELECT 
    l.id, l.tanggal, l.status, l.interview_datetime, l.interview_info,
    p.id AS pekerjaan_id, p.pekerjaan, p.lokasi,
    pr.nama_perusahaan
  FROM lamaran l
  JOIN pekerjaan p   ON p.id = l.pekerjaan_id
  JOIN perusahaan pr ON pr.id = p.perusahaan_id
  WHERE l.user_id = ?
  ORDER BY l.tanggal DESC, l.id DESC
";
$st = $conn->prepare($sql);
if(!$st){ die("SQL error: ".$conn->error); }
$st->bind_param("i",$user_id);
$st->execute();
$rows = $st->get_result();
$st->close();

// warna badge status
function status_badge($s){
  $map = [
    'Pending'   => 'secondary',
    'Diundang'  => 'info',
    'Diterima'  => 'success',
    'Ditolak'   => 'danger',
  ];
  $cls = $map[$s] ?? 'secondary';
  return '<span class="badge bg-'.$cls.'">'.h($s).'</span>';
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Lamaran Saya</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<!-- NAVBAR Mahasiswa/Alumni -->
<nav class="navbar navbar-expand-lg bg-light shadow-sm mb-4">
  <div class="container">
    <a class="navbar-brand fw-bold" href="main.php">IBBI Career Center</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMain">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="navMain">
      <ul class="navbar-nav me-auto mb-2 mb-lg-0">
        <li class="nav-item"><a class="nav-link" href="main.php">Menu</a></li>
        <li class="nav-item"><a class="nav-link" href="pekerjaan.php">Pekerjaan</a></li>
        <li class="nav-item"><a class="nav-link" href="perusahaan.php">Perusahaan</a></li>
        <li class="nav-item"><a class="nav-link active fw-bold" href="lamaran_saya.php">Lamaran Saya</a></li>
        <li class="nav-item"><a class="nav-link" href="profil.php">Profil</a></li>
      </ul>
      <a class="btn btn-danger btn-sm" href="logout.php">Logout</a>
    </div>
  </div>
</nav>

<div class="container">
  <h1 class="h5 mb-3">Lamaran Saya</h1>

  <div class="card">
    <div class="card-body">
      <div class="table-responsive">
        <table class="table table-bordered align-middle">
          <thead class="table-blue">
            <tr>
              <th style="width:60px;">#</th>
              <th>Tanggal Lamar</th>
              <th>Pekerjaan</th>
              <th>Perusahaan</th>
              <th>Status</th>
              <th>Undangan</th>
              <th style="width:120px;">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if($rows && $rows->num_rows>0): $no=1; while($r=$rows->fetch_assoc()): 
              $invPretty = !empty($r['interview_datetime']) ? date('d M Y H:i', strtotime($r['interview_datetime'])) : '';
            ?>
              <tr>
                <td><?= $no++ ?></td>
                <td><?= h(tgl($r['tanggal'])) ?></td>
                <td>
                  <?= h($r['pekerjaan']) ?>
                  <?php if(!empty($r['lokasi'])): ?>
                    <div class="small text-muted"><?= h($r['lokasi']) ?></div>
                  <?php endif; ?>
                </td>
                <td><?= h($r['nama_perusahaan']) ?></td>
                <td><?= status_badge((string)$r['status']) ?></td>
                <td>
                  <?php if(!empty($r['interview_datetime']) || !empty($r['interview_info'])): ?>
                    <div><b><?= $invPretty ? h($invPretty) : '-' ?></b></div>
                    <div class="small"><?= !empty($r['interview_info']) ? auto_link($r['interview_info']) : '' ?></div>
                  <?php else: ?>
                    <span class="text-muted">—</span>
                  <?php endif; ?>
                </td>
                <td>
                  <!-- TOMBOL DETAIL -> MODAL (tanpa CV) -->
                  <button type="button"
                          class="btn btn-sm btn-outline-primary"
                          data-bs-toggle="modal"
                          data-bs-target="#detailModal"
                          data-pekerjaan="<?= h($r['pekerjaan']) ?>"
                          data-perusahaan="<?= h($r['nama_perusahaan']) ?>"
                          data-lokasi="<?= h($r['lokasi'] ?? '') ?>"
                          data-status="<?= h($r['status']) ?>"
                          data-undangan-waktu="<?= h($invPretty) ?>"
                          data-undangan-info="<?= h($r['interview_info'] ?? '') ?>">
                    Detail
                  </button>
                </td>
              </tr>
            <?php endwhile; else: ?>
              <tr><td colspan="7" class="text-center">Belum ada lamaran.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- MODAL DETAIL (tanpa tombol CV) -->
<div class="modal fade" id="detailModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Detail Lamaran</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="mb-2"><b>Pekerjaan:</b> <span id="md-pekerjaan">-</span></div>
        <div class="mb-2"><b>Perusahaan:</b> <span id="md-perusahaan">-</span></div>
        <div class="mb-2"><b>Lokasi:</b> <span id="md-lokasi">-</span></div>
        <div class="mb-2"><b>Status:</b> <span id="md-status" class="badge bg-secondary">-</span></div>
        <hr>
        <div class="mb-2 d-none" id="md-undangan-wrap">
          <div class="alert alert-info py-2 px-3 mb-2">
            <div class="fw-bold mb-1">Undangan Wawancara</div>
            <div><b>Waktu:</b> <span id="md-undangan-waktu">-</span></div>
            <div><b>Info:</b> <span id="md-undangan-info">-</span></div>
          </div>
        </div>
        <div class="small text-muted">Gunakan informasi di atas untuk mempersiapkan wawancara. Jika ada kendala, hubungi perusahaan terkait.</div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Tutup</button>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Isi modal saat tombol Detail diklik (tanpa CV)
const detailModal = document.getElementById('detailModal');
detailModal.addEventListener('show.bs.modal', function (event) {
  const btn = event.relatedTarget;

  const pekerjaan  = btn.getAttribute('data-pekerjaan') || '-';
  const perusahaan = btn.getAttribute('data-perusahaan') || '-';
  const lokasi     = btn.getAttribute('data-lokasi') || '-';
  const status     = btn.getAttribute('data-status') || '-';
  const undWaktu   = btn.getAttribute('data-undangan-waktu') || '';
  const undInfo    = btn.getAttribute('data-undangan-info') || '';

  // set teks
  detailModal.querySelector('#md-pekerjaan').textContent  = pekerjaan;
  detailModal.querySelector('#md-perusahaan').textContent = perusahaan;
  detailModal.querySelector('#md-lokasi').textContent     = lokasi;

  const statusEl = detailModal.querySelector('#md-status');
  statusEl.textContent = status;
  statusEl.className = 'badge'; // reset
  // pewarnaan badge sederhana
  let cls = 'bg-secondary';
  if (status === 'Diundang') cls = 'bg-info';
  else if (status === 'Diterima') cls = 'bg-success';
  else if (status === 'Ditolak') cls = 'bg-danger';
  statusEl.classList.add(cls);

  // undangan
  const wrap = detailModal.querySelector('#md-undangan-wrap');
  if (undWaktu || undInfo) {
    detailModal.querySelector('#md-undangan-waktu').textContent = undWaktu || '-';
    detailModal.querySelector('#md-undangan-info').innerHTML  = undInfo
      ? undInfo.replace(/(https?:\/\/[^\s<]+)/g,'<a href="$1" target="_blank" rel="noopener">$1</a>')
      : '-';
    wrap.classList.remove('d-none');
  } else {
    wrap.classList.add('d-none');
  }
});
</script>
</body>
</html>
