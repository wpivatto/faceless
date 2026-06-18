<?php
// Carrega a chave do JSON2Video SEM nunca escrevê-la no código.
// Ordem de procura:
//   1. variável de ambiente JSON2VIDEO_API_KEY
//   2. arquivo api/secret.php (NÃO versionado — veja secret.example.php)
//
// A chave nunca sai daqui: o navegador só fala com render.php/status.php.

function j2v_api_key(): string {
    $key = getenv('JSON2VIDEO_API_KEY');
    if ($key) {
        return trim($key);
    }
    $secret = __DIR__ . '/secret.php';
    if (is_file($secret)) {
        $key = require $secret; // o arquivo deve `return 'sua-chave';`
        if (is_string($key) && $key !== '') {
            return trim($key);
        }
    }
    return '';
}

// Chave da Anthropic (Claude) — opcional. Mesma lógica: env OU api/secret-anthropic.php.
// Sem ela, o "diretor" roda em modo mock (gera cenas de exemplo, sem custo).
function anthropic_api_key(): string {
    $key = getenv('ANTHROPIC_API_KEY');
    if ($key) {
        return trim($key);
    }
    $secret = __DIR__ . '/secret-anthropic.php';
    if (is_file($secret)) {
        $key = require $secret;
        if (is_string($key) && $key !== '') {
            return trim($key);
        }
    }
    return '';
}

const J2V_BASE = 'https://api.json2video.com/v2/movies';

// Helper: resposta JSON + encerra.
function json_out($data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

// Helper: chamada HTTP via cURL. Retorna [corpo_decodificado, http_code].
function j2v_request(string $method, string $url, ?array $body, string $apiKey): array {
    $ch = curl_init($url);
    $headers = ['x-api-key: ' . $apiKey];
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_TIMEOUT        => 30,
    ]);
    $raw = curl_exec($ch);
    if ($raw === false) {
        $err = curl_error($ch);
        curl_close($ch);
        json_out(['error' => 'Falha de conexão: ' . $err], 502);
    }
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [json_decode($raw, true), $httpCode];
}
