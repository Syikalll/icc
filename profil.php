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
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'] ?? '', ['mahasiswa','alumni'], true)) {
    header("Location: login.php"); exit();
}

/* Koneksi */
$host="localhost"; $user="root"; $pass=""; $db="ibbicareercenter";
$conn=new mysqli($host,$user,$pass,$db);
if($conn->connect_error){ die("Koneksi gagal: ".$conn->connect_error); }
$conn->set_charset('utf8mb4');

/* Helper */
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function tgl($s){ $t=strtotime((string)$s); return $t?date('d M Y H:i',$t):'-'; }
function badge_status($s){
  $map=['Pending'=>'secondary','Diundang'=>'warning','Diterima'=>'success','Ditolak'=>'danger'];
  $cls=$map[$s]??'secondary';
  return '<span class="badge bg-'.$cls.'">'.h($s).'</span>';
}
function column_exists(mysqli $c, string $table, string $col): bool{
  $q="SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=? LIMIT 1";
  $st=$c->prepare($q); if(!$st) return false;
  $st->bind_param("ss",$table,$col); $st->execute();
  $r=$st->get_result(); $ok=$r && $r->num_rows>0; $st->close(); return $ok;
}
function money_idr($n){ if($n===null||$n==='') return ''; return 'Rp'.number_format((int)$n,0,',','.'); }

$user_id=(int)($_SESSION['user_id'] ?? 0);

/* Data profil */
$st=$conn->prepare("SELECT * FROM mahasiswa WHERE user_id=? LIMIT 1");
$st->bind_param("i",$user_id); $st->execute();
$mhs=$st->get_result()->fetch_assoc(); $st->close();

/* Ringkasan */
$stats=['total'=>0,'diundang'=>0,'diterima'=>0,'ditolak'=>0];
$st=$conn->prepare("
  SELECT COUNT(*) total,
         SUM(CASE WHEN status='Diundang' THEN 1 ELSE 0 END) diundang,
         SUM(CASE WHEN status='Diterima' THEN 1 ELSE 0 END) diterima,
         SUM(CASE WHEN status='Ditolak'  THEN 1 ELSE 0 END) ditolak
  FROM lamaran WHERE user_id=?");
$st->bind_param("i",$user_id); $st->execute();
$res=$st->get_result()->fetch_assoc(); $st->close();
if($res){ $stats=array_map('intval',$res); }

/* Build SELECT dinamis untuk field yang mungkin beda-beda */
$sel = [
  "l.id AS lamaran_id",
  "l.tanggal",
  "l.status",
  "l.interview_datetime",
  "l.interview_info",
  "p.id AS pekerjaan_id",
  "p.pekerjaan",
  "p.lokasi",
  "pr.nama_perusahaan"
];
if (column_exists($conn,'pekerjaan','deskripsi')) $sel[]="p.deskripsi";
else $sel[]="'-' AS deskripsi";

$has_gaji_min = column_exists($conn,'pekerjaan','gaji_min');
$has_gaji_max = column_exists($conn,'pekerjaan','gaji_max');
$has_gaji     = column_exists($conn,'pekerjaan','gaji');
if($has_gaji_min) $sel[]="p.gaji_min";
if($has_gaji_max) $sel[]="p.gaji_max";
if($has_gaji)     $sel[]="p.gaji";

$SQL = "
  SELECT ".implode(", ",$sel)."
  FROM lamaran l
  JOIN pekerjaan p ON p.id = l.pekerjaan_id
  JOIN perusahaan pr ON pr.id = p.perusahaan_id
  WHERE l.user_id=?
  ORDER BY l.tanggal DESC, l.id DESC";
$st=$conn->prepare($SQL);
$st->bind_param("i",$user_id);
$st->execute();
$lamaran=$st->get_result();
$st->close();

/* Fallback profil */
$foto = !empty($mhs['foto']) ? $mhs['foto'] : 'default-profile.png';
$nama = $mhs['nama'] ?? 'Pengguna';
$nim  = $mhs['nim']  ?? '—';
$email= $mhs['email']?? '—';
$telp = $mhs['no_telepon'] ?? '—';
$alamat=$mhs['alamat'] ?? '—';
$jurusan=$mhs['jurusan'] ?? '—';
$angkatan=$mhs['angkatan'] ?? '—';
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Profil Saya</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <!-- Bootstrap 5 -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    .avatar-xl{width:110px;height:110px;object-fit:cover;border-radius:50%;}
    .stat-box{border:1px solid #e5e7eb;border-radius:.75rem;padding:.85rem;background:#fff;}
  </style>
</head>
<body class="bg-light">

<!-- NAVBAR -->
<nav class="navbar navbar-expand-lg bg-white border-bottom">
  <div class="container">
    <a class="navbar-brand fw-semibold" href="main.php">IBBI Career Center</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMain">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="navMain">
      <ul class="navbar-nav me-auto mb-2 mb-lg-0">
        <li class="nav-item"><a class="nav-link" href="main.php">Menu</a></li>
        <li class="nav-item"><a class="nav-link" href="pekerjaan.php">Pekerjaan</a></li>
        <li class="nav-item"><a class="nav-link" href="perusahaan.php">Perusahaan</a></li>
        <li class="nav-item"><a class="nav-link" href="lamaran_saya.php">Lamaran Saya</a></li>
        <li class="nav-item"><a class="nav-link active fw-semibold" href="profil.php">Profil</a></li>
      </ul>
      <a class="btn btn-outline-danger btn-sm" href="logout.php">Logout</a>
    </div>
  </div>
</nav>

<div class="container py-4">
  <div class="row g-4">
    <!-- Kartu Profil -->
    <div class="col-lg-4">
      <div class="card shadow-sm border-0">
        <div class="card-body">
          <div class="d-flex align-items-center gap-3 mb-3">
            <img src="<?= h($foto) ?>" alt="Foto Profil" class="avatar-xl">
            <div>
              <h2 class="h5 mb-1"><?= h($nama) ?></h2>
              <div class="small text-muted"><?= h(ucwords($jurusan)) ?> • Angkatan <?= h($angkatan) ?></div>
            </div>
          </div>
          <ul class="list-unstyled mb-0">
            <li class="mb-2"><b>NIM:</b> <?= h($nim) ?></li>
            <li class="mb-2"><b>Email:</b> <?= h($email) ?></li>
            <li class="mb-2"><b>No. Telp:</b> <?= h($telp) ?></li>
            <li class="mb-0"><b>Alamat:</b> <?= h($alamat) ?></li>
          </ul>
        </div>
      </div>
    </div>

    <!-- Konten kanan -->
    <div class="col-lg-8">
      <!-- Ringkasan -->
      <div class="mb-3">
        <div class="row g-3">
          <div class="col-6 col-md-3"><div class="stat-box text-center"><div class="text-muted small mb-1">Total</div><div class="h5 mb-0"><?= (int)$stats['total'] ?></div></div></div>
          <div class="col-6 col-md-3"><div class="stat-box text-center"><div class="text-muted small mb-1">Diundang</div><div class="h5 mb-0"><?= (int)$stats['diundang'] ?></div></div></div>
          <div class="col-6 col-md-3"><div class="stat-box text-center"><div class="text-muted small mb-1">Diterima</div><div class="h5 mb-0"><?= (int)$stats['diterima'] ?></div></div></div>
          <div class="col-6 col-md-3"><div class="stat-box text-center"><div class="text-muted small mb-1">Ditolak</div><div class="h5 mb-0"><?= (int)$stats['ditolak'] ?></div></div></div>
        </div>
      </div>

      <!-- Riwayat Lamaran -->
      <div class="card shadow-sm border-0">
        <div class="card-body">
          <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="mb-0">Riwayat Lamaran</h5>
            <a href="pekerjaan.php" class="btn btn-sm btn-outline-secondary">Cari Lowongan</a>
          </div>

          <?php if ($lamaran && $lamaran->num_rows > 0): ?>
            <?php while ($r = $lamaran->fetch_assoc()):
              // format gaji jika ada
              $gaji_text = '';
              if (isset($r['gaji_min']) || isset($r['gaji_max'])) {
                $left  = isset($r['gaji_min']) ? money_idr($r['gaji_min']) : '';
                $right = isset($r['gaji_max']) ? money_idr($r['gaji_max']) : '';
                $gaji_text = trim($left . ($left&&$right?' - ':'') . $right);
              } elseif (isset($r['gaji'])) {
                $gaji_text = money_idr($r['gaji']);
              }
              $invTime = !empty($r['interview_datetime']) ? date('d M Y H:i', strtotime($r['interview_datetime'])) : '';
            ?>
              <div class="border rounded-3 p-3 mb-3 bg-white">
                <div class="d-flex justify-content-between flex-wrap gap-2">
                  <div>
                    <div class="fw-semibold"><?= h($r['pekerjaan']) ?></div>
                    <div class="small text-muted"><?= h($r['nama_perusahaan']) ?><?= !empty($r['lokasi']) ? ' • '.h($r['lokasi']) : '' ?></div>
                  </div>
                  <div class="text-end">
                    <?= badge_status((string)$r['status']) ?>
                    <div class="small text-muted">Dilamar: <?= h(tgl($r['tanggal'])) ?></div>
                  </div>
                </div>

                <?php if(!empty($r['interview_datetime']) || !empty($r['interview_info'])): ?>
                  <div class="alert alert-warning py-2 px-3 mt-3 mb-0">
                    <div class="fw-semibold mb-1">Undangan Wawancara</div>
                    <div class="small"><b>Waktu:</b> <?= $invTime ? h($invTime) : '-' ?></div>
                    <div class="small"><b>Info:</b> <?= !empty($r['interview_info']) ? h($r['interview_info']) : '-' ?></div>
                  </div>
                <?php endif; ?>

                <div class="mt-3">
                  <!-- Ganti LINK menjadi MODAL Detail (tidak keluar halaman) -->
                  <button type="button"
                          class="btn btn-sm btn-outline-secondary"
                          data-bs-toggle="modal"
                          data-bs-target="#detailModal"
                          data-pekerjaan="<?= h($r['pekerjaan']) ?>"
                          data-perusahaan="<?= h($r['nama_perusahaan']) ?>"
                          data-lokasi="<?= h($r['lokasi'] ?? '') ?>"
                          data-gaji="<?= h($gaji_text) ?>"
                          data-deskripsi="<?= h($r['deskripsi'] ?? '') ?>">
                    Detail Lowongan
                  </button>
                </div>
              </div>
            <?php endwhile; ?>
          <?php else: ?>
            <div class="alert alert-light border">Belum ada lamaran pekerjaan.</div>
          <?php endif; ?>

        </div>
      </div>

    </div>
  </div>
</div>

<!-- MODAL DETAIL LOWONGAN -->
<div class="modal fade" id="detailModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Detail Lowongan</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="mb-2"><b>Pekerjaan:</b> <span id="md-pekerjaan">-</span></div>
        <div class="mb-2"><b>Perusahaan:</b> <span id="md-perusahaan">-</span></div>
        <div class="mb-2"><b>Lokasi:</b> <span id="md-lokasi">-</span></div>
        <div class="mb-2"><b>Gaji:</b> <span id="md-gaji">-</span></div>
        <hr>
        <div><b>Deskripsi</b></div>
        <div id="md-deskripsi" class="small text-muted" style="white-space:pre-wrap;">-</div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Tutup</button>
      </div>
    </div>
  </div>
</div>

<!-- JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Isi modal dari data-* tombol
const detailModal = document.getElementById('detailModal');
detailModal.addEventListener('show.bs.modal', function (ev) {
  const btn = ev.relatedTarget;
  const pekerjaan  = btn.getAttribute('data-pekerjaan') || '-';
  const perusahaan = btn.getAttribute('data-perusahaan') || '-';
  const lokasi     = btn.getAttribute('data-lokasi') || '-';
  const gaji       = btn.getAttribute('data-gaji') || '-';
  const deskripsi  = btn.getAttribute('data-deskripsi') || '-';

  detailModal.querySelector('#md-pekerjaan').textContent  = pekerjaan;
  detailModal.querySelector('#md-perusahaan').textContent = perusahaan;
  detailModal.querySelector('#md-lokasi').textContent     = lokasi;
  detailModal.querySelector('#md-gaji').textContent       = gaji || '-';
  detailModal.querySelector('#md-deskripsi').textContent  = deskripsi || '-';
});
</script>
</body>
</html>
