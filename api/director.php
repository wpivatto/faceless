<?php
// POST api/director.php  { tema, duracao, nicho }
// O "diretor": tema + tempo (+ nicho) → roteiro em cenas + título + descrição + hashtags.
// Com chave da Anthropic → Claude. Sem chave → modo mock.

require __DIR__ . '/config.php';

$in = json_decode(file_get_contents('php://input'), true) ?: [];
$tema    = trim($in['tema'] ?? '');
$duracao = max(10, min(120, (int)($in['duracao'] ?? 30)));
$nicho   = trim($in['nicho'] ?? '');

if ($tema === '') {
    json_out(['error' => 'Informe o tema.'], 400);
}

$wordBudget = $duracao * 3;          // PT-BR ~3 palavras/seg
$numScenes  = max(2, min(8, (int)round($duracao / 6)));

$apiKey = anthropic_api_key();

if ($apiKey !== '') {
    $out = gerarComClaude($apiKey, $tema, $duracao, $wordBudget, $nicho);
    if ($out !== null) {
        $out['meta'] = ['source' => 'claude', 'targetSeconds' => $duracao];
        json_out($out);
    }
}

// Mock
$out = gerarMock($tema, $numScenes);
$out['meta'] = ['source' => 'mock', 'targetSeconds' => $duracao];
json_out($out);


// ============================================================

// Tom de cada formato de canal dark (faceless).
function nichoTom(string $n): string {
    $m = [
        'curiosidades' => "FORMATO: curiosidades. Tom instigante e informativo. Revele fatos surpreendentes que a maioria não conhece, encadeados, do interessante ao mais impactante.",
        'top5'         => "FORMATO: top 5 / lista. Faça uma contagem (ex.: 5 fatos, 5 lugares, 5 segredos). Cada cena apresenta um item, do menos pro mais impactante; anuncie a contagem no gancho.",
        'historias'    => "FORMATO: história / relato. Narre uma história curta e envolvente, com começo, tensão e desfecho. Linguagem natural, como quem conta um caso.",
        'motivacao'    => "FORMATO: motivação. Tom intenso e inspirador. Verdades diretas, frases de impacto e um chamado à ação no fim.",
        'misterio'     => "FORMATO: mistério / caso não resolvido. Tom investigativo e intrigante. Apresente um enigma real e deixe o espectador com perguntas no ar.",
        'terror'       => "FORMATO: história de terror. Tom tenso e assustador. Construa medo crescente e termine com uma virada perturbadora.",
        'historia'     => "FORMATO: fato histórico. Conte um acontecimento real e pouco conhecido de forma envolvente e cronológica.",
    ];
    return $m[$n] ?? '';
}

function gerarComClaude(string $apiKey, string $tema, int $dur, int $wordBudget, string $nicho): ?array {
    $tom = nichoTom($nicho);

    $system = "Você é roteirista de vídeos curtos verticais (TikTok/Reels/Shorts) no formato faceless. "
        . ($tom !== '' ? $tom . " " : "")
        . "O pedido do usuário pode ser um TEMA curto ou um BRIEFING detalhado. "
        . "Se houver instruções específicas no pedido (tom, público, pontos a cobrir, estrutura, gancho desejado), SIGA-AS com prioridade. "
        . "GANCHO: a PRIMEIRA cena precisa prender nos 3 primeiros segundos — uma pergunta forte ou afirmação chocante. "
        . "VOCÊ decide quantas cenas o roteiro precisa: uma cena nova a cada mudança de ideia/beat, quantas o conteúdo pedir. "
        . "Cada cena: 'text' = narração em PT-BR (natural, falada); "
        . "'visualPrompt' = descrição EM INGLÊS do CONTEÚDO da imagem (assunto, composição, cenário, ação) — "
        . "NÃO inclua palavras de estilo ('cinematic', 'realistic', 'dark' etc.), o estilo é aplicado à parte; "
        . "'zoom' = true. "
        . "Além das cenas, gere: 'title' = título curto e chamativo em PT-BR (gera curiosidade, estilo viral); "
        . "'description' = 1-2 frases de descrição para o post; "
        . "'hashtags' = 5 a 8 hashtags relevantes em PT-BR, SEM o símbolo # (só a palavra). "
        . "RESTRIÇÃO DE TEMPO: vídeo ~{$dur}s; use NO TOTAL ~{$wordBudget} palavras somando as cenas. "
        . "Sem emojis na narração.";

    $sceneSchema = [
        'type' => 'object',
        'properties' => [
            'text'         => ['type' => 'string'],
            'visualPrompt' => ['type' => 'string'],
            'zoom'         => ['type' => 'boolean'],
        ],
        'required' => ['text', 'visualPrompt', 'zoom'],
        'additionalProperties' => false,
    ];
    $schema = [
        'type' => 'object',
        'properties' => [
            'title'       => ['type' => 'string'],
            'description' => ['type' => 'string'],
            'hashtags'    => ['type' => 'array', 'items' => ['type' => 'string']],
            'scenes'      => ['type' => 'array', 'items' => $sceneSchema],
        ],
        'required' => ['title', 'description', 'hashtags', 'scenes'],
        'additionalProperties' => false,
    ];

    $body = [
        'model' => 'claude-opus-4-8',
        'max_tokens' => 2500,
        'output_config' => ['effort' => 'low', 'format' => ['type' => 'json_schema', 'schema' => $schema]],
        'system' => $system,
        'messages' => [['role' => 'user', 'content' => "Pedido do usuário (tema ou briefing do vídeo):\n{$tema}"]],
    ];

    $ch = curl_init('https://api.anthropic.com/v1/messages');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['x-api-key: ' . $apiKey, 'anthropic-version: 2023-06-01', 'content-type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($body),
        CURLOPT_TIMEOUT => 60,
    ]);
    $raw = curl_exec($ch);
    curl_close($ch);
    if ($raw === false) {
        return null;
    }

    $data = json_decode($raw, true);
    $text = null;
    foreach ($data['content'] ?? [] as $block) {
        if (($block['type'] ?? '') === 'text') {
            $text = $block['text'];
            break;
        }
    }
    if ($text === null) {
        return null;
    }
    $parsed = json_decode($text, true);
    if (!is_array($parsed) || empty($parsed['scenes'])) {
        return null;
    }

    return [
        'title'       => (string)($parsed['title'] ?? ''),
        'description' => (string)($parsed['description'] ?? ''),
        'hashtags'    => array_values(array_map('strval', $parsed['hashtags'] ?? [])),
        'scenes'      => array_map(function ($s) {
            return [
                'text'         => (string)($s['text'] ?? ''),
                'visualPrompt' => (string)($s['visualPrompt'] ?? ''),
                'zoom'         => (bool)($s['zoom'] ?? true),
            ];
        }, $parsed['scenes']),
    ];
}

function gerarMock(string $tema, int $numScenes): array {
    $scenes = [];
    for ($i = 1; $i <= $numScenes; $i++) {
        $scenes[] = [
            'text' => $i === 1
                ? "[Gancho — abertura forte sobre: {$tema}]"
                : "[Cena {$i} — continue a narração sobre: {$tema}]",
            'visualPrompt' => "scene related to {$tema}, part {$i}, vertical composition",
            'zoom' => true,
        ];
    }
    return [
        'title'       => "[Título sobre {$tema}]",
        'description' => "[Descrição do vídeo — configure a chave da Anthropic para gerar de verdade]",
        'hashtags'    => ['darkchannel', 'curiosidades', 'viral'],
        'scenes'      => $scenes,
    ];
}
