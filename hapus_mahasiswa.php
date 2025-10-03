<?php
$host = "localhost";
$user = "root";
$pass = "";
$db   = "ibbicareercenter";
$conn = new mysqli($host, $user, $pass, $db);

$id = $_GET['id'];
$conn->query("DELETE FROM mahasiswa WHERE ID=$id");

header("Location: admin_mahasiswa.php");
exit;
