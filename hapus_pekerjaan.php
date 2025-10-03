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
if (!isset($_SESSION['role']) || $_SESSION['role']!=='admin'){ header("Location: login.php"); exit; }

$host="localhost"; $user="root"; $pass=""; $db="ibbicareercenter";
$conn=new mysqli($host,$user,$pass,$db);
if($conn->connect_error){ die("Koneksi gagal: ".$conn->connect_error); }
$conn->set_charset('utf8mb4');

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if($id<=0){ die("ID tidak valid"); }

// Hapus lamaran terkait (agar tidak orphan). Jika sudah pakai FK ON DELETE CASCADE, bagian ini bisa di-skip.
$stmt1 = $conn->prepare("DELETE FROM lamaran WHERE pekerjaan_id=?");
$stmt1->bind_param("i",$id);
$stmt1->execute();

// Hapus pekerjaan
$stmt2 = $conn->prepare("DELETE FROM pekerjaan WHERE id=?");
$stmt2->bind_param("i",$id);
if($stmt2->execute()){
  header("Location: admin_pekerjaan.php"); exit;
} else {
  die("Gagal hapus: ".$stmt2->error);
}
