<?php
// GET api/status.php?project=ID
// Consulta o status do render. Retorna { status, url, message }.

require __DIR__ . '/config.php';

$apiKey = j2v_api_key();
if ($apiKey === '') {
    json_out(['error' => 'Chave não configurada.'], 500);
}

$project = trim($_GET['project'] ?? '');
if ($project === '') {
    json_out(['error' => 'Parâmetro project ausente.'], 400);
}

$url = J2V_BASE . '?project=' . urlencode($project);
[$data, $httpCode] = j2v_request('GET', $url, null, $apiKey);

// A forma exata pode variar; cobrimos data.movie e data direto.
$movie = $data['movie'] ?? $data ?? [];

json_out([
    'status'  => $movie['status']  ?? 'unknown',
    'url'     => $movie['url']      ?? null,
    'message' => $movie['message']  ?? null,
]);
