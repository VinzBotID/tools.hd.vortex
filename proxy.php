<?php
// Selalu balas JSON, apa pun yang terjadi
header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', '0');
@set_time_limit(180);
@ini_set('max_execution_time', '180');

const API = 'https://api.nexadev.my.id/tools/hd/';
const UA  = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0.0.0';

function out($ok, $msg, $extra = []) {
    echo json_encode(array_merge(['status' => $ok, 'message' => $msg], $extra));
    exit;
}

// Tangkap fatal error supaya tidak jadi respons kosong
register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        if (!headers_sent()) header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status' => false, 'message' => 'Error PHP: ' . $e['message']]);
    }
});

if (!function_exists('curl_init')) out(false, 'Ekstensi cURL belum aktif di hosting ini.');

function http($url, $opts = []) {
    $ch = curl_init($url);
    curl_setopt_array($ch, $opts + [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_USERAGENT      => UA,
        CURLOPT_CONNECTTIMEOUT => 20,
        CURLOPT_TIMEOUT        => 150,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $body = curl_exec($ch);
    $err  = curl_error($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$body, $err, $code];
}

$imageUrl = $_GET['image'] ?? '';

// ---- 1) Ada file diunggah → titip ke uguu.se untuk dapat link publik
if (isset($_FILES['file'])) {
    $f = $_FILES['file'];
    if ($f['error'] !== UPLOAD_ERR_OK) {
        $reason = $f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE
            ? 'File melebihi batas upload_max_filesize di server.'
            : 'Upload gagal (kode ' . $f['error'] . ').';
        out(false, $reason);
    }
    if ($f['size'] > 10 * 1024 * 1024) out(false, 'Ukuran file maksimal 10 MB.');
    if (@getimagesize($f['tmp_name']) === false) out(false, 'File harus berupa gambar valid.');

    $type = $f['type'] ?: 'image/jpeg';
    [$body, $err, $code] = http('https://uguu.se/upload', [
        CURLOPT_POST       => true,
        CURLOPT_POSTFIELDS => ['files[]' => new CURLFile($f['tmp_name'], $type, $f['name'])],
    ]);
    if ($body === false || $body === '') out(false, "Gagal menghubungi uguu.se ($err, HTTP $code).");

    $up = json_decode($body, true);
    $imageUrl = $up['files'][0]['url'] ?? '';
    if (!$imageUrl && preg_match('#^https?://\S+$#', trim($body))) $imageUrl = trim($body); // balasan teks biasa
    if (!$imageUrl) out(false, 'uguu.se menolak file: ' . substr($body, 0, 150));
}

if (!preg_match('#^https?://#i', $imageUrl)) out(false, 'Link gambar tidak valid.');

// ---- 2) Panggil API HD
[$res, $err, $code] = http(API . '?image=' . urlencode($imageUrl));
if ($res === false || $res === '') out(false, "API HD tidak merespons ($err, HTTP $code).");

$json = json_decode($res, true);
if ($json === null) out(false, 'Balasan API bukan JSON: ' . substr(strip_tags($res), 0, 150));

echo json_encode($json);
