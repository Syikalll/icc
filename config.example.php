<?php
// config.example.php
return [
  'db' => [
   'host' => 'localhost',
    'user' => 'root',
    'pass' => '',
    'name' => 'ibbicareercenter',
    'charset' => 'utf8mb4',
  ],
  'app' => [
    'timezone' => 'Asia/Jakarta',
    'env'      => 'production', // atau 'local'
  ],
  'upload' => [
    'base_dir'      => __DIR__ . '/uploads',
    'pekerjaan_dir' => __DIR__ . '/uploads/pekerjaan',
    'lamaran_dir'   => __DIR__ . '/uploads/lamaran',
    'max_bytes'     => 5 * 1024 * 1024,
    'allowed_ext'   => ['jpg','jpeg','png','gif','webp','pdf'],
    'allowed_mime'  => ['image/jpeg','image/png','image/gif','image/webp','application/pdf'],
  ],
  'smtp' => [
    'enabled' => false,
    'host'    => 'smtp.hostingmu.com',
    'user'    => 'noreply@domainmu.com',
    'pass'    => 'SMTP_PASSWORD',
    'port'    => 587,
    'secure'  => 'tls',
    'from'    => ['email'=>'noreply@domainmu.com','name'=>'IBBI Career Center'],
  ],
];
