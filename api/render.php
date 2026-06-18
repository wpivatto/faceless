<?php
// POST api/render.php
// Aceita um vídeo multi-cena (lista de cenas) OU 1 cena (compatibilidade).
// Monta o "movie" e dispara o render. Retorna { project }.

require __DIR__ . '/config.php';

$apiKey = j2v_api_key();
if ($apiKey === '') {
    json_out(['error' => 'Chave não configurada. Crie api/secret.php (veja secret.example.php).'], 500);
}

$in = json_decode(file_get_contents('php://input'), true) ?: [];

$voz    = trim($in['voz'] ?? 'pt-BR-FranciscaNeural');
$width  = (int)($in['width'] ?? 1080);
$height = (int)($in['height'] ?? 1920);

// Cenas: usa a lista se vier; senão, monta 1 cena a partir dos campos legados.
$cenasIn = $in['scenes'] ?? null;
if (!is_array($cenasIn) || count($cenasIn) === 0) {
    $cenasIn = [[
        'text'   => $in['texto'] ?? '',
        'visual' => $in['visual'] ?? [],
    ]];
}

// Legenda global (aplicada em cada cena).
$legSettings = montarLegenda($in['legenda'] ?? []);

// Transição entre cenas (anima a troca). Ligada por padrão; desliga com transicao:false.
$comTransicao = ($in['transicao'] ?? true) !== false;

// Estilo visual das imagens IA (anexado a cada prompt).
$styleSuffix = estiloSuffix($in['estilo'] ?? '');

// Monta as cenas do JSON2Video.
$scenes = [];
$idx = 0;
foreach ($cenasIn as $c) {
    $texto = trim($c['text'] ?? '');
    if ($texto === '') {
        continue; // pula cena sem narração
    }

    $elements = [];
    $vis = montarVisual($c['visual'] ?? $c, $idx, $styleSuffix); // índice = variedade do movimento
    if ($vis !== null) {
        $elements[] = $vis;
    }
    $elements[] = ['type' => 'voice', 'model' => 'azure', 'voice' => $voz, 'text' => $texto];
    if ($legSettings !== null) {
        $elements[] = ['type' => 'subtitles', 'language' => 'auto', 'settings' => $legSettings];
    }

    $scene = ['duration' => -1, 'elements' => $elements];
    if ($comTransicao) {
        $scene['transition'] = ['type' => 'xfade', 'style' => 'fade', 'duration' => 0.4];
    }
    $scenes[] = $scene;
    $idx++;
}

if (count($scenes) === 0) {
    json_out(['error' => 'Nenhuma cena com narração.'], 400);
}

$movie = ['width' => $width, 'height' => $height, 'scenes' => $scenes];

// Trilha sonora: áudio no nível do filme, toca por baixo de todas as cenas.
$mus = $in['musica'] ?? [];
$musUrl = trim($mus['url'] ?? '');
if ($musUrl !== '') {
    $vol = $mus['volume'] ?? 0.2;
    $vol = max(0.0, min(2.0, (float)$vol)); // 0.2 = bem por baixo da narração
    $movie['elements'] = [[
        'type'     => 'audio',
        'src'      => $musUrl,
        'volume'   => $vol,
        'loop'     => -1,   // repete pra cobrir o vídeo todo
        'duration' => -2,   // acompanha a duração do filme
        'fade-in'  => 0.5,
        'fade-out' => 1.5,
    ]];
}

[$data, $httpCode] = j2v_request('POST', J2V_BASE, $movie, $apiKey);

if (empty($data['project'])) {
    json_out(['error' => 'Falha ao iniciar render', 'detalhe' => $data], $httpCode ?: 502);
}

json_out(['project' => $data['project']]);


// ============================================================

// Monta o elemento visual de uma cena (upload/estoque por URL ou geração por IA).
function montarVisual(array $v, int $idx = 0, string $styleSuffix = ''): ?array {
    $mode = $v['mode'] ?? 'stock';

    // O diretor manda "prompt" (visualPrompt) sem "mode" → trata como IA.
    if ($mode === 'ai' || (!isset($v['mode']) && !empty($v['prompt']))) {
        $prompt = trim($v['prompt'] ?? '');
        if ($prompt === '') {
            return null;
        }
        if ($styleSuffix !== '') {
            $prompt .= ', ' . $styleSuffix; // aplica o estilo escolhido
        }
        $img = [
            'type'         => 'image',
            'model'        => $v['model'] ?? 'flux-pro',
            'prompt'       => $prompt,
            'aspect-ratio' => $v['aspect'] ?? 'vertical',
            'resize'       => 'cover',
        ];
        if (!empty($v['zoom'])) {
            $img = array_merge($img, kenBurns($idx)); // movimento variado por cena
        }
        return $img;
    }

    // Upload do usuário (foto/vídeo) ou URL de estoque.
    $url = trim($v['url'] ?? '');
    if ($url === '') {
        return null;
    }
    $ext = strtolower(pathinfo(parse_url($url, PHP_URL_PATH) ?? '', PATHINFO_EXTENSION));
    $isImagem = in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true);
    $img = ['type' => $isImagem ? 'image' : 'video', 'src' => $url, 'resize' => 'cover'];
    // Imagem ganha Ken Burns se o zoom estiver pedido; vídeo já tem movimento próprio.
    if ($isImagem && !empty($v['zoom'])) {
        $img = array_merge($img, kenBurns($idx));
    }
    return $img;
}

// Sufixo de estilo anexado aos prompts de IA.
function estiloSuffix(string $estilo): string {
    $m = [
        'realista'        => 'photorealistic, hyperrealistic, sharp focus, professional photography, natural lighting, 8k',
        'cinematografico' => 'cinematic, dramatic lighting, film still, shallow depth of field, color graded',
        'sombrio'         => 'dark moody atmosphere, low-key lighting, deep shadows, ominous, desaturated, eerie, cinematic horror aesthetic',
        'cartoon'         => 'cartoon illustration, flat bold colors, clean outlines, playful vector art style',
        'anime'           => 'anime style, cel shaded, vibrant colors, detailed background',
        '3d'              => '3d render, octane render, soft studio lighting, highly detailed, pixar-like',
        'pintura'         => 'digital painting, painterly brush strokes, concept art, artstation',
        'aquarela'        => 'watercolor painting, soft color washes, paper texture, hand painted',
        'pixel'           => 'pixel art, 16-bit retro game style, crisp pixels',
    ];
    return $m[$estilo] ?? '';
}

// Efeito Ken Burns: alterna o tipo de movimento por cena pra não ficar repetitivo.
function kenBurns(int $idx): array {
    $padroes = [
        ['zoom' => 3],                 // zoom in
        ['pan' => 'right'],            // desliza p/ direita
        ['zoom' => -3],                // zoom out
        ['pan' => 'left'],             // desliza p/ esquerda
        ['zoom' => 4],                 // zoom in mais forte
        ['pan' => 'top'],              // desliza p/ cima
    ];
    return $padroes[$idx % count($padroes)];
}

// Monta o objeto settings da legenda (ou null se desligada).
function montarLegenda(array $leg): ?array {
    if (empty($leg['on'])) {
        return null;
    }
    return [
        'style'              => $leg['style']        ?? 'classic-progressive',
        'position'           => $leg['position']     ?? 'mid-bottom-center',
        'font-family'        => $leg['font']         ?? 'Oswald Bold',
        'font-size'          => (int)($leg['size']   ?? 110),
        'word-color'         => $leg['wordColor']    ?? '#FFE600',
        'line-color'         => $leg['lineColor']    ?? '#FFFFFF',
        'outline-color'      => $leg['outlineColor'] ?? '#000000',
        'outline-width'      => (int)($leg['outlineWidth'] ?? 6),
        'max-words-per-line' => (int)($leg['maxWords'] ?? 4),
        'all-caps'           => !empty($leg['caps']),
    ];
}
