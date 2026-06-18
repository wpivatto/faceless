// test-json2video.mjs
// Smoke test do JSON2Video — do roteiro ao MP4, ponta a ponta.
// Requer Node 18+ (usa fetch nativo).
//
// COMO RODAR:
//   1. export JSON2VIDEO_API_KEY=suachavenova      (no Windows: set JSON2VIDEO_API_KEY=...)
//   2. node test-json2video.mjs
//
// A chave NUNCA fica escrita neste arquivo. Ela vem do ambiente.

const API_KEY = process.env.JSON2VIDEO_API_KEY;
if (!API_KEY) {
  console.error("Faltando a chave. Rode antes:  export JSON2VIDEO_API_KEY=suachave");
  process.exit(1);
}

const BASE = "https://api.json2video.com/v2/movies";

// ---- edite aqui pra testar variações ----
const NARRACAO = "Esse é meu primeiro vídeo gerado por API. E funcionou.";
const VISUAL_URL = "https://assets.json2video.com/assets/videos/beach-01.mp4";
const VOZ = "pt-BR-FranciscaNeural"; // voz Azure = não gasta créditos
const BAIXAR = true; // baixa o MP4 pro disco ao final
// -----------------------------------------

// Monta o "movie" — uma cena com visual + narração + legenda automática.
function montarMovie(texto, visualUrl) {
  return {
    width: 1080,
    height: 1920,
    scenes: [{
      duration: -1, // a cena se ajusta à duração da narração
      elements: [
        { type: "video", src: visualUrl },
        { type: "voice", model: "azure", voice: VOZ, text: texto },
        { type: "subtitles", language: "auto", settings: { position: "center" } },
      ],
    }],
  };
}

async function iniciarRender(movie) {
  const res = await fetch(BASE, {
    method: "POST",
    headers: { "x-api-key": API_KEY, "Content-Type": "application/json" },
    body: JSON.stringify(movie),
  });
  const data = await res.json();
  if (!data.project) {
    throw new Error("Falha ao iniciar render: " + JSON.stringify(data));
  }
  return data.project;
}

async function esperarFicarPronto(projectId) {
  while (true) {
    await new Promise((r) => setTimeout(r, 4000)); // espera 4s entre checagens
    const res = await fetch(`${BASE}?project=${projectId}`, {
      headers: { "x-api-key": API_KEY },
    });
    const data = await res.json();
    const movie = data.movie || data; // a forma exata pode variar; cobrimos os dois casos
    const status = movie.status || "unknown";
    console.log("status:", status, movie.message ? `- ${movie.message}` : "");

    if (status === "done") return movie.url;
    if (status === "error") throw new Error("Erro no render: " + JSON.stringify(movie));
    if (status === "unknown") console.log("  (resposta crua p/ debug:", JSON.stringify(data), ")");
  }
}

async function baixar(url, nome) {
  const res = await fetch(url);
  const buf = Buffer.from(await res.arrayBuffer());
  const { writeFile } = await import("node:fs/promises");
  await writeFile(nome, buf);
  console.log("💾 Salvo em:", nome);
}

async function main() {
  console.log("Disparando render…");
  const movie = montarMovie(NARRACAO, VISUAL_URL);
  const projectId = await iniciarRender(movie);
  console.log("Job iniciado. project:", projectId);

  const url = await esperarFicarPronto(projectId);
  console.log("\n✅ Pronto! URL do vídeo:\n" + url);

  if (BAIXAR) await baixar(url, "saida.mp4");
}

main().catch((e) => {
  console.error("\n❌", e.message);
  process.exit(1);
});
