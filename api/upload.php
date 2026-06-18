<?php
// POST api/upload.php  (multipart, campo "file")
// Sobe a foto/vídeo da cena pro storage do JSON2Video e devolve a URL pública.
// Fluxo: pede URL assinada (POST /v2/media/file) → PUT do arquivo → retorna fileUrl.

require __DIR__ . '/config.php';

$apiKey = j2v_api_key();
if ($apiKey === '') {
    json_out(['error' => 'Chave do JSON2Video não configurada (api/secret.php).'], 500);
}

if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
    json_out(['error' => 'Falha no envio do arquivo (código ' . ($_FILES['file']['error'] ?? '—') . ').'], 400);
}

$f = $_FILES['file'];
$maxBytes = 60 * 1024 * 1024; // 60 MB
if ($f['size'] <= 0 || $f['size'] > $maxBytes) {
    json_out(['error' => 'Arquivo vazio ou acima de 60 MB.'], 400);
}

$type = function_exists('mime_content_type') ? (mime_content_type($f['tmp_name']) ?: $f['type']) : $f['type'];
$okImg = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
$okVid = ['video/mp4', 'video/quicktime', 'video/webm'];
$okAud = ['audio/mpeg', 'audio/mp3', 'audio/wav', 'audio/x-wav', 'audio/mp4', 'audio/aac', 'audio/ogg', 'audio/webm'];
if (!in_array($type, array_merge($okImg, $okVid, $okAud), true)) {
    json_out(['error' => 'Tipo não suportado: ' . $type], 400);
}

$ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
if ($ext === '') {
    $ext = in_array($type, $okVid, true) ? 'mp4' : (in_array($type, $okAud, true) ? 'mp3' : 'png');
}
$name = bin2hex(random_bytes(6)) . '.' . $ext; // nome único (evita conflito no storage)

// 1) URL assinada
[$d, $c] = j2v_request('POST', 'https://api.json2video.com/v2/media/file',
    ['name' => $name, 'contentType' => $type, 'size' => (int)$f['size']], $apiKey);
if (empty($d['uploadUrl']) || empty($d['fileUrl'])) {
    json_out(['error' => 'Falha ao preparar o upload.', 'detalhe' => $d], $c ?: 502);
}

// 2) PUT do arquivo no storage
$ch = curl_init($d['uploadUrl']);
curl_setopt_array($ch, [
    CURLOPT_CUSTOMREQUEST  => 'PUT',
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER     => ['Content-Type: ' . $type],
    CURLOPT_POSTFIELDS     => file_get_contents($f['tmp_name']),
    CURLOPT_TIMEOUT        => 120,
]);
$putResp = curl_exec($ch);
$putCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$putErr  = curl_error($ch);
curl_close($ch);

if ($putCode < 200 || $putCode >= 300) {
    json_out(['error' => 'Falha ao enviar o arquivo (HTTP ' . $putCode . ').', 'detalhe' => $putErr], 502);
}

$kind = in_array($type, $okAud, true) ? 'audio' : (in_array($type, $okVid, true) ? 'video' : 'image');
json_out(['url' => $d['fileUrl'], 'kind' => $kind]);
