<?php
header('Content-Type: application/json; charset=utf-8');

const API = 'https://api.nexadev.my.id/tools/hd/';
const UA  = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0.0.0';

function fail($msg, $code = 400) {
    http_response_code($code);
    echo json_encode(['status' => false, 'message' => $msg]);
    exit;
}

// 1) Jika ada file yang diunggah → titip dulu ke uguu.se untuk dapat link publik
$imageUrl = $_GET['image'] ?? '';

if (!empty($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
    $f = $_FILES['file'];
    if ($f['size'] > 10 * 1024 * 1024) fail('Ukuran file maksimal 10 MB.');
    $mime = mime_content_type($f['tmp_name']);
    if (strpos($mime, 'image/') !== 0) fail('File harus berupa gambar.');

    $ch = curl_init('https://uguu.se/upload');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => ['files[]' => new CURLFile($f['tmp_name'], $mime, $f['name'])],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERAGENT => UA,
        CURLOPT_TIMEOUT => 60,
    ]);
    $up = json_decode(curl_exec($ch), true);
    curl_close($ch);

    $imageUrl = $up['files'][0]['url'] ?? '';
    if (!$imageUrl) fail('Gagal mengunggah gambar ke server sementara.', 502);
}

if (!preg_match('#^https?://#i', $imageUrl)) fail('Parameter image tidak valid.');

// 2) Panggil API HD
$ch = curl_init(API . '?image=' . urlencode($imageUrl));
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_USERAGENT => UA,
    CURLOPT_TIMEOUT => 120,
]);
$res = curl_exec($ch);
if ($res === false) fail('Tidak bisa menghubungi API HD.', 502);
curl_close($ch);

echo $res;
