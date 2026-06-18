// Front: Diretor IA → editor de cenas (IA ou arquivo) → render multi-cena via proxy PHP.
// A chave fica no servidor (api/), nunca aqui.

const $ = (id) => document.getElementById(id);
const cenasBox = $("cenas");
const tpl = $("cenaTpl");
let radioSeq = 0;

// ---------- editor de cenas ----------
function novaCena(text = "", prompt = "", zoom = true) {
  const node = tpl.content.firstElementChild.cloneNode(true);
  node.querySelector(".cena-text").value = text;
  node.querySelector(".cena-prompt").value = prompt;
  node.querySelector(".cena-zoom").checked = zoom;

  // rádios IA/Arquivo precisam de nome único por cena pra alternarem isolados
  const gname = "vm-" + ++radioSeq;
  node.querySelectorAll(".vm").forEach((r) => {
    r.name = gname;
    r.addEventListener("change", () => aplicarModo(node));
  });
  node.querySelector(".cena-file").addEventListener("change", (e) => enviarArquivo(node, e.target));
  node.querySelector(".rm").addEventListener("click", () => {
    node.remove();
    renumerar();
  });

  cenasBox.appendChild(node);
  aplicarModo(node);
  renumerar();
}

function aplicarModo(node) {
  const mode = node.querySelector(".vm:checked").value;
  node.querySelector(".vm-ai").hidden = mode !== "ai";
  node.querySelector(".vm-file").hidden = mode !== "file";
}

function renumerar() {
  const cenas = [...cenasBox.querySelectorAll(".cena")];
  cenas.forEach((c, i) => (c.querySelector(".cena-num").textContent = `Cena ${i + 1}`));
  $("contaCenas").textContent = cenas.length ? `(${cenas.length})` : "";
}

function setCenas(lista) {
  cenasBox.innerHTML = "";
  lista.forEach((s) => novaCena(s.text || "", s.visualPrompt || "", s.zoom !== false));
  if (!lista.length) novaCena();
}

// upload de um arquivo da cena → vai pro storage do JSON2Video, devolve a URL
async function enviarArquivo(cena, input) {
  const file = input.files[0];
  const statusEl = cena.querySelector(".cena-file-status");
  if (!file) return;
  cena.dataset.fileurl = "";
  statusEl.className = "cena-file-status hint";
  statusEl.innerHTML = `<span class="spinner"></span>Enviando ${file.name}…`;
  try {
    const fd = new FormData();
    fd.append("file", file);
    const r = await fetch("api/upload.php", { method: "POST", body: fd });
    const data = await r.json();
    if (!r.ok || !data.url) throw new Error(data.error || "falha no upload");
    cena.dataset.fileurl = data.url;
    cena.dataset.filekind = data.kind;
    statusEl.textContent = `✅ ${data.kind === "video" ? "Vídeo" : "Imagem"} enviado: ${file.name}`;
  } catch (e) {
    statusEl.textContent = "❌ " + e.message;
  }
}

function lerCenas() {
  return [...cenasBox.querySelectorAll(".cena")].map((c) => ({
    text: c.querySelector(".cena-text").value.trim(),
    mode: c.querySelector(".vm:checked").value,
    prompt: c.querySelector(".cena-prompt").value.trim(),
    zoom: c.querySelector(".cena-zoom").checked,
    fileUrl: c.dataset.fileurl || "",
  }));
}

// ---------- Diretor IA ----------
async function gerarRoteiro() {
  const tema = $("tema").value.trim();
  const duracao = Number($("duracao").value) || 30;
  const nicho = $("nicho").value;
  if (!tema) {
    $("diretorStatus").textContent = "Informe o tema.";
    return;
  }
  const btn = $("gerarRoteiro");
  btn.disabled = true;
  $("diretorStatus").innerHTML = `<span class="spinner"></span>Escrevendo o roteiro…`;
  try {
    const r = await fetch("api/director.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ tema, duracao, nicho }),
    });
    const data = await r.json();
    if (!r.ok || !data.scenes) throw new Error(data.error || "falha no diretor");
    setCenas(data.scenes);
    preencherPost(data);
    $("diretorStatus").textContent =
      data.meta?.source === "claude"
        ? "✅ Roteiro gerado pela IA. Edite o que quiser."
        : "⚠️ Modo mock (sem chave da Anthropic): esqueleto de exemplo — edite os textos, ou configure a chave para roteiro real.";
  } catch (e) {
    $("diretorStatus").textContent = "❌ " + e.message;
  } finally {
    btn.disabled = false;
  }
}

// Pós-produção: título, descrição e hashtags pra postar.
function preencherPost(data) {
  const tags = (data.hashtags || []).map((t) => "#" + String(t).replace(/^#/, "")).join(" ");
  $("postTitle").value = data.title || "";
  $("postDesc").value = data.description || "";
  $("postTags").value = tags;
  $("postBox").hidden = !(data.title || data.description || tags);
}

// Ao escolher um formato, sugere estilo e voz que combinam.
function aplicarNicho() {
  const presets = {
    curiosidades: { estilo: "realista", voz: "pt-BR-AntonioNeural" },
    top5:         { estilo: "cinematografico", voz: "pt-BR-AntonioNeural" },
    historias:    { estilo: "cinematografico", voz: "pt-BR-AntonioNeural" },
    motivacao:    { estilo: "cinematografico", voz: "pt-BR-AntonioNeural" },
    misterio:     { estilo: "cinematografico", voz: "pt-BR-NicolauNeural" },
    terror:       { estilo: "sombrio", voz: "pt-BR-AntonioNeural" },
    historia:     { estilo: "realista", voz: "pt-BR-AntonioNeural" },
  };
  const p = presets[$("nicho").value];
  if (p) {
    $("aiEstilo").value = p.estilo;
    $("voz").value = p.voz;
  }
}

// ---------- montar payload de render ----------
function coletarPayload() {
  const [w, h] = $("resol").value.split("x").map(Number);
  const model = $("aiModel").value;
  const aspect = $("aiAspect").value;
  const estilo = $("aiEstilo").value;

  const scenes = lerCenas()
    .filter((c) => c.text)
    .map((c) =>
      c.mode === "file"
        ? { text: c.text, visual: { mode: "stock", url: c.fileUrl, zoom: c.zoom } }
        : { text: c.text, visual: { mode: "ai", prompt: c.prompt, model, aspect, zoom: c.zoom } }
    );

  return {
    voz: $("voz").value,
    width: w,
    height: h,
    estilo,
    transicao: true,
    musica: musicaPayload(),
    scenes,
    legenda: {
      on: $("subOn").checked,
      style: $("subStyle").value,
      position: $("subPos").value,
      font: $("subFont").value,
      size: Number($("subSize").value),
      wordColor: $("subWordColor").value,
      lineColor: $("subLineColor").value,
      outlineColor: $("subOutlineColor").value,
      outlineWidth: Number($("subOutlineWidth").value),
      maxWords: Number($("subMaxWords").value),
      caps: $("subCaps").checked,
    },
  };
}

// ---------- trilha sonora ----------
let musicaUrl = ""; // url da música enviada

function musicaPayload() {
  const mode = document.querySelector(".musmode:checked").value;
  const vol = Number($("musVol").value);
  if (mode === "file" && musicaUrl) return { url: musicaUrl, volume: vol };
  if (mode === "url") {
    const u = $("musUrl").value.trim();
    if (u) return { url: u, volume: vol };
  }
  return {}; // sem música
}

function aplicarMusMode() {
  const mode = document.querySelector(".musmode:checked").value;
  $("musFile").hidden = mode !== "file";
  $("musUrlBox").hidden = mode !== "url";
}

async function enviarMusica(input) {
  const file = input.files[0];
  const st = $("musStatus");
  if (!file) return;
  musicaUrl = "";
  st.innerHTML = `<span class="spinner"></span>Enviando ${file.name}…`;
  try {
    const fd = new FormData();
    fd.append("file", file);
    const r = await fetch("api/upload.php", { method: "POST", body: fd });
    const data = await r.json();
    if (!r.ok || !data.url) throw new Error(data.error || "falha no upload");
    musicaUrl = data.url;
    st.textContent = `✅ Música enviada: ${file.name}`;
  } catch (e) {
    st.textContent = "❌ " + e.message;
  }
}

// ---------- render ----------
const statusBox = $("status");
const dl = $("download");
const gerarBtn = $("gerar");

function setStatus(msg, kind = "") {
  statusBox.hidden = false;
  statusBox.className = "status" + (kind ? " " + kind : "");
  statusBox.innerHTML = kind === "" ? `<span class="spinner"></span>${msg}` : msg;
}

function mostrarVideo(url) {
  const player = $("player");
  player.src = url;
  player.hidden = false;
  $("placeholder").hidden = true;
  dl.href = url;
  dl.hidden = false;
}

async function gerar() {
  const payload = coletarPayload();
  if (!payload.scenes.length) {
    setStatus("Adicione pelo menos uma cena com narração.", "err");
    return;
  }
  const ruim = payload.scenes.findIndex(
    (s) => (s.visual.mode === "ai" && !s.visual.prompt) || (s.visual.mode === "stock" && !s.visual.url)
  );
  if (ruim >= 0) {
    setStatus(`Cena ${ruim + 1}: falta o prompt (IA) ou o arquivo enviado.`, "err");
    return;
  }

  gerarBtn.disabled = true;
  dl.hidden = true;
  setStatus(`Disparando render de ${payload.scenes.length} cena(s)…`);
  try {
    const r = await fetch("api/render.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(payload),
    });
    const data = await r.json();
    if (!r.ok || !data.project) throw new Error(data.error || JSON.stringify(data.detalhe || data));
    setStatus(`Renderizando… (job ${data.project})`);
    const url = await esperarFicarPronto(data.project);
    mostrarVideo(url);
    setStatus("✅ Pronto!", "ok");
  } catch (e) {
    setStatus("❌ " + e.message, "err");
  } finally {
    gerarBtn.disabled = false;
  }
}

async function esperarFicarPronto(projectId) {
  while (true) {
    await new Promise((res) => setTimeout(res, 4000));
    const r = await fetch(`api/status.php?project=${encodeURIComponent(projectId)}`);
    const data = await r.json();
    if (!r.ok) throw new Error(data.error || "falha no status");
    const status = data.status || "unknown";
    if (status === "done") return data.url;
    if (status === "error") throw new Error(data.message || "erro no render");
    setStatus(`Renderizando… (${status})`);
  }
}

// ---------- init ----------
$("gerarRoteiro").addEventListener("click", gerarRoteiro);
$("addCena").addEventListener("click", () => novaCena());
gerarBtn.addEventListener("click", gerar);
$("nicho").addEventListener("change", aplicarNicho);

$("subOn").addEventListener("change", () => {
  $("painelSub").style.opacity = $("subOn").checked ? "1" : ".4";
  $("painelSub").style.pointerEvents = $("subOn").checked ? "auto" : "none";
});

// trilha sonora
document.querySelectorAll(".musmode").forEach((r) => r.addEventListener("change", aplicarMusMode));
$("musInput").addEventListener("change", (e) => enviarMusica(e.target));
$("musVol").addEventListener("input", () => {
  const v = Number($("musVol").value).toFixed(2);
  $("musVolLabel").textContent = `${v}${v < 0.35 ? " (baixo, narração em primeiro plano)" : v > 0.6 ? " (alto, cuidado com a narração)" : ""}`;
});

// copiar pós-produção
$("copiarPost").addEventListener("click", () => {
  const txt = `${$("postTitle").value}\n\n${$("postDesc").value}\n\n${$("postTags").value}`;
  navigator.clipboard.writeText(txt).then(() => {
    $("copiarPost").textContent = "✅ Copiado!";
    setTimeout(() => ($("copiarPost").textContent = "📋 Copiar tudo"), 1500);
  });
});

novaCena();
