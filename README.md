# Estúdio Faceless

Estúdio para criar vídeos curtos verticais (TikTok / Reels / Shorts) para **canais faceless / dark** — sem aparecer.

Você dá um **tema ou briefing** e um **formato** (curiosidades, top 5, histórias, motivação, mistério, terror, fatos históricos); a IA escreve o roteiro, divide em cenas, gera os visuais e monta um MP4 vertical — com narração, legenda animada, movimento (Ken Burns), transições e trilha sonora.

## Como funciona

- **Diretor IA** (Claude) → escreve a narração, decide as cenas e cria título + descrição + hashtags.
- **JSON2Video** → gera as imagens por IA (ou usa upload do usuário), narra (TTS Azure), transcreve a legenda e renderiza o MP4.
- O backend PHP é só um **proxy**: segura as chaves e fala com as APIs. As chaves nunca chegam ao navegador.

## Requisitos

- **XAMPP** (Apache + PHP 8 com cURL) — ou qualquer Apache/PHP.
- Uma chave da **JSON2Video** (obrigatória).
- Uma chave da **Anthropic / Claude** (opcional — sem ela, o diretor roda em modo mock).

## Configuração

As chaves ficam em arquivos **fora do versionamento** (veja `.gitignore`). Copie os modelos e cole as suas:

```bash
# JSON2Video (obrigatória)
cp api/secret.example.php api/secret.php
#   → edite e cole sua chave em: return 'SUA_CHAVE';

# Anthropic / Claude (opcional)
cp api/secret-anthropic.example.php api/secret-anthropic.php
#   → edite e cole sua chave
```

Como alternativa às chaves em arquivo, dá pra usar variáveis de ambiente:
`JSON2VIDEO_API_KEY` e `ANTHROPIC_API_KEY`.

Depois, sirva a pasta pelo Apache e acesse `http://localhost/json2video/`.

## Estrutura

```
index.html              Estúdio (UI)
assets/app.js           Lógica do front
assets/style.css        Estilo
api/config.php          Carrega chaves + helpers cURL
api/director.php        Diretor IA (Claude → roteiro/cenas/título/hashtags)
api/render.php          Monta o movie multi-cena e dispara o render
api/status.php          Polling do status do render
api/upload.php          Upload de foto/vídeo/música → storage do JSON2Video
test-json2video.mjs     Smoke test (Node) do render ponta a ponta
```

## Segurança

As chaves de API **nunca** vão para o repositório (`api/secret.php` e `api/secret-anthropic.php` estão no `.gitignore`). Nunca cole chaves em commits, prints ou mensagens.
