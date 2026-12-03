// NIVEL: BANCO DE TRABAJO — not a test the runner discovers (no «.test.mjs»): the story of «wp estrategia sembrar» on a REAL WordPress, with real WPML if the copy is there.
/**
 *     node modules/migraciones/tests/sembrar-playground.mjs
 *
 * Boots ONE Playground (the CLI of tests/run.mjs, WordPress 7.1.4, PHP 8.3)
 * with the plugin mounted and, if there is a WPML copy (EW_WPML_DIR, or the
 * places tests/run.mjs looks in), WPML too, set up by tests/wp/setup-site.php
 * and setup-wpml.php as in the battery. Then runs tests/php/sembrar-wp.php
 * with Playground's own PHP: dry run on an empty site, seeding of
 * tests/semilla/ (es + ca), seeding again, an edit in the admin that is not
 * overwritten, a dry run with --pisar that writes nothing, and --pisar. It
 * prints the checks and exits 1 if one fails.
 *
 * Why it is not a level 2 test: the budget of expensive tests
 * (tests/test-budget.json) only goes down without David's OK, and what this
 * checks that level 1 (tests/sembrar.test.mjs) cannot is WordPress's and
 * WPML's side. It is the check for whoever changes Sembrador or Wpml, and the
 * piloto's first step.
 *
 * Why not WP-CLI itself: Playground CAN run it (`wp-playground php
 * /path/wp-cli.phar …`, or a blueprint with "extraLibraries": ["wp-cli"] and
 * a «wp-cli» step), but it needs wp-cli.phar from the network, and this
 * script stays offline. It calls Sembrador directly, which is all «sembrar»
 * does besides printing.
 *
 * How to maintain: whoever touches Sembrador, Wpml or the test seed runs it
 * before the pull request and says the result there. The trap: the CLI is
 * the one tests/run.mjs installs in tests/.cache (run `node tests/run.mjs
 * --nivel 1` once if it is not there); with Git Bash, paths given to
 * Playground on the command line get mangled, so they go through spawn()
 * from here, never typed.
 */
import { spawn, spawnSync } from "node:child_process";
import fs from "node:fs";
import os from "node:os";
import path from "node:path";

const ROOT = path.resolve(import.meta.dirname, "..", "..", "..");
const CLI_VERSION = /const CLI_VERSION = "([^"]+)"/.exec(fs.readFileSync(path.join(ROOT, "tests", "run.mjs"), "utf8"))[1];
const CLI = path.join(ROOT, "tests", ".cache", `playground-cli-${CLI_VERSION}`, "node_modules", "@wp-playground", "cli", "wp-playground.js");
if (!fs.existsSync(CLI)) {
  console.error(`✗ falta el CLI de Playground (${CLI}): node tests/run.mjs --nivel 1 lo instala`);
  process.exit(1);
}
// EW_WPML_DIR=none: without WPML (the «idiomas» phase must say so and go on), as tests/run.mjs.
const WPML = process.env.EW_WPML_DIR === "none" ? null : [process.env.EW_WPML_DIR, path.join(ROOT, "tests", "fixtures", "wpml"), "E:/Repositories/lavanderia-mallorca/tests/fixtures/wpml"].find((d) => d && fs.existsSync(path.join(d, "sitepress-multilingual-cms")));

const tmp = fs.mkdtempSync(path.join(os.tmpdir(), "ew-sembrar-"));
const blueprint = path.join(tmp, "blueprint.json");
const setup = (file) => ({ step: "runPHP", code: `<?php require_once '/wordpress/wp-load.php'; require WP_CONTENT_DIR . '/plugins/estrategia-web/tests/wp/${file}';` });
fs.writeFileSync(blueprint, JSON.stringify({ steps: [setup("setup-site.php"), setup("setup-wpml.php")] }));

const mounts = ["--mount-dir", ROOT, "/wordpress/wp-content/plugins/estrategia-web"];
if (WPML) {
  for (const p of ["sitepress-multilingual-cms", "wpml-string-translation"]) {
    if (fs.existsSync(path.join(WPML, p))) mounts.push("--mount-dir-before-install", path.join(WPML, p), `/wordpress/wp-content/plugins/${p}`);
  }
}
const args = [CLI, "php", "--wp=7.1.4", "--php=8.3", `--blueprint=${blueprint}`, ...mounts, "--", "/wordpress/wp-content/plugins/estrategia-web/modules/migraciones/tests/php/sembrar-wp.php"];
console.log(`· Playground ${CLI_VERSION}${WPML ? " con WPML" : " SIN WPML (no hay copia)"}`);
const child = spawn(process.execPath, args, { cwd: ROOT, stdio: ["ignore", "pipe", "pipe"], env: { ...process.env, TEMP: tmp, TMP: tmp, TMPDIR: tmp } });
let text = "";
child.stdout.on("data", (d) => (text += d));
child.stderr.on("data", (d) => (text += d));
const timer = setTimeout(() => {
  console.error("✗ más de 10 minutos: se para");
  stop();
}, 600_000);
function stop() {
  if (process.platform === "win32") spawnSync("taskkill", ["/pid", String(child.pid), "/T", "/F"], { stdio: "ignore" });
  else child.kill();
}
child.on("exit", () => {
  clearTimeout(timer);
  const line = text.split("\n").find((l) => l.startsWith("@@SEMBRAR@@"));
  if (!line) {
    console.error(text.slice(-4000));
    console.error("✗ sembrar-wp.php no llegó a imprimir su resultado");
    process.exit(1);
  }
  const o = JSON.parse(line.slice(11));
  fs.writeFileSync(path.join(tmp, "resultado.json"), JSON.stringify(o, null, 2));
  const checks = [];
  const check = (name, ok, got) => checks.push([name, !!ok, got]);
  check("sin error", !o.error, o.error);
  check("seco en un WordPress vacío: dice qué haría y no escribe nada", o.seco1?.[1]?.length === 0 && o.seco1?.[0]?.crear > 0, o.seco1);
  const s = o.siembra || {};
  check("la página, publicada, con su texto y su extracto", JSON.stringify(s.pagina) === JSON.stringify(["publish", "Inicio", true, "La portada de la prueba."]), s.pagina);
  check("el medio subido y sus marcadores resueltos en la página", s.medio && s.medio[1] && s.medio[2], s.medio);
  check("la opción", s.opcion === "Web de prueba", s.opcion);
  check("portada y logo", JSON.stringify(s.portada) === JSON.stringify(["page", true, true]), s.portada);
  check("el menú enlaza la página y la categoría", s.menu && s.menu[0] && s.menu[1], s.menu);
  check("la colección: título, foto, término y su marcador", s.coleccion && s.coleccion[0] === "Bienvenida" && s.coleccion[1] && s.coleccion[2]?.[0] === "avisos" && s.coleccion[3], s.coleccion);
  check("huella guardada", s.huella, s.huella);
  check("sin conflictos al sembrar", s.conflictos?.length === 0, s.conflictos);
  if (o.wpml) {
    const ca = o.ca || {};
    check("ca: página enlazada, traducida, en catalán", JSON.stringify(ca.pagina) === JSON.stringify(["inici", "Inici", true, "La portada de la prova.", "ca"]), ca.pagina);
    check("ca: menú primary-ca con la página y la categoría catalanas", ca.menu && ca.menu[0] === "primary-ca" && ca.menu[1] && ca.menu[2], ca.menu);
    check("ca: la colección traducida con su término catalán y su marcador", ca.coleccion && ca.coleccion[0] === "Benvinguda" && ca.coleccion[1] && ca.coleccion[2], ca.coleccion);
    check("ca: término avisos-ca", ca.termino === "avisos-ca", ca.termino);
    check("WPML: marca del paso 1 (existing_content_language_verified)", ca.paso1 === 1, ca.paso1);
  }
  check("otra vez: nada nuevo ni en conflicto", o.otra_vez?.[0]?.crear === 0 && o.otra_vez?.[1]?.length === 0, o.otra_vez);
  check("y una tercera: todo «igual», ni una escritura que cambie algo", o.tercera?.[0]?.crear === 0 && o.tercera?.[0]?.actualizar === 0 && o.tercera?.[1]?.length === 0, o.tercera);
  check("editado en el panel: no se pisa (página y opción)", o.editada?.[0] === 2 && o.editada?.[1] && o.editada?.[2] === "Cambiado en el panel", o.editada);
  check("seco con --pisar después de editar: no escribe", o.seco2?.[0]?.length === 0 && o.seco2?.[1], o.seco2);
  check("--pisar: la semilla vuelve a mandar", o.pisada?.[0] === 0 && o.pisada?.[1] && o.pisada?.[2] === "Web de prueba", o.pisada);
  for (const [name, ok, got] of checks) console.log(`${ok ? "  ✓" : "  ✗"} ${name}${ok ? "" : `  → ${JSON.stringify(got)}`}`);
  const bad = checks.filter((c) => !c[1]).length;
  console.log(`\n${bad ? `✗ ${bad} de ${checks.length} en rojo` : `✓ ${checks.length} de ${checks.length}`} (detalle y registro de la siembra: ${path.join(tmp, "resultado.json")})`);
  process.exit(bad ? 1 : 0);
});
