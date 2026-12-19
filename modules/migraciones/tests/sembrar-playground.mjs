// NIVEL: BANCO DE TRABAJO — not a test the runner discovers (no «.test.mjs»): the REAL command «wp estrategia sembrar», run by WP-CLI inside Playground, with real WPML if the copy is there.
/**
 *     node modules/migraciones/tests/sembrar-playground.mjs
 *
 * What it does: ONE Playground boot (the CLI of tests/run.mjs, WordPress
 * 7.1.4, PHP 8.3) with the plugin mounted and, if there is a WPML copy
 * (EW_WPML_DIR, or where tests/run.mjs looks; EW_WPML_DIR=none for without),
 * WPML too, and a blueprint whose steps alternate the real WP-CLI
 * (`wp estrategia sembrar tests/semilla …`, each command its own request) and
 * tests/php/sembrar-paso.php, which prepares and looks. The story: a dry run
 * on an empty site writes nothing; seeding (es + ca, --activar-idioma); again,
 * and a third time all «igual»; an edit in the admin that the next seeding
 * does not overwrite (CONFLICTO); a dry run with --pisar that writes nothing;
 * --pisar with --fases; and an unknown phase that ends in an error. With WPML,
 * the translations too (19-12-2026): the Catalan child page under the
 * Catalan parent and linked at /ca/serveis/disseny-web/; the front page's
 * translation with the template its original has stored; a translation
 * edited in the admin is a CONFLICTO and stays; an untouched one with an older
 * text is refreshed with no --pisar; --pisar=ca/disseny-web overwrites the
 * edited one. Those five were seen red against the previous Sembrador (the
 * parent alone was not: this WPML copy syncs it by itself). It prints
 * the checks and exits 1 if one fails. ~2 minutes.
 *
 * How WP-CLI runs here: like Playground's own «wp-cli» blueprint step (a
 * runPHP that sets argv and requires the phar), but writing STDOUT and
 * STDERR to /ewout/<step>.out so the output can be read, and with
 * $_SERVER['argv'] set too: in a request it is '', and WPML, which reads it
 * when it sees WP-CLI (Plugins::stopPluginActivation), dies with a TypeError
 * — Playground's own «wp-cli» step has that problem with WPML. Three traps found
 * on 03-12-2026, all of the harness and not of sembrar:
 * - one boot per command (WordPress kept on disk between boots) broke: WPML's
 *   trid allocator could not take its lock on the mounted SQLite and, after
 *   ten boots, «Cannot escape data without an active database connection»;
 * - a PHP process inside Playground cannot spawn another one
 *   (passthru('php …') gives 1 and no output), so the commands cannot be
 *   chained from one script either;
 * - every boot has its own port, and the URLs written into the content
 *   changed between commands (three «actualizar» on every seeding).
 *
 * Why it is a workbench and not a level 2 test: the budget of expensive tests
 * is not raised (tests/test-budget.test.mjs, «OVER THE BUDGET…»). The rules
 * of the seeding are pure functions tested at level 1
 * (includes/class-plan.php, tests/sembrar.test.mjs); this is what only exists
 * with WordPress, WPML and WP-CLI: run it before a pull request that touches
 * sembrar, and say the result there.
 *
 * WP-CLI: tests/.cache/wp-cli.phar, or EW_WP_CLI_PHAR. How to get it and
 * check it: the module's README, «Tests». Without it the command cannot be
 * tried locally and this script says so and stops.
 *
 * How to maintain: whoever touches Sembrador, Plan, Wpml, the CLI or the
 * test seed. The trap: with Git Bash, paths typed for Playground on the
 * command line get mangled; they go through spawn() from here.
 */
import { spawn, spawnSync } from "node:child_process";
import fs from "node:fs";
import os from "node:os";
import path from "node:path";

const ROOT = path.resolve(import.meta.dirname, "..", "..", "..");
const CLI_VERSION = /const CLI_VERSION = "([^"]+)"/.exec(fs.readFileSync(path.join(ROOT, "tests", "run.mjs"), "utf8"))[1];
const CLI = path.join(ROOT, "tests", ".cache", `playground-cli-${CLI_VERSION}`, "node_modules", "@wp-playground", "cli", "wp-playground.js");
const PHAR = process.env.EW_WP_CLI_PHAR || path.join(ROOT, "tests", ".cache", "wp-cli.phar");
for (const [what, file, how] of [
  ["el CLI de Playground", CLI, "node tests/run.mjs --nivel 1 lo instala"],
  ["wp-cli.phar", PHAR, "cómo se baja y se comprueba: modules/migraciones/README.md, «Tests»"],
]) {
  if (!fs.existsSync(file)) {
    console.error(`✗ falta ${what} (${file}): ${how}`);
    process.exit(1);
  }
}
const WPML = process.env.EW_WPML_DIR === "none" ? null : [process.env.EW_WPML_DIR, path.join(ROOT, "tests", "fixtures", "wpml"), "E:/Repositories/lavanderia-mallorca/tests/fixtures/wpml"].find((d) => d && fs.existsSync(path.join(d, "sitepress-multilingual-cms")));

const tmp = fs.mkdtempSync(path.join(os.tmpdir(), "ew-sembrar-"));
const OUT = path.join(tmp, "out");
fs.mkdirSync(OUT);
const PLUGIN = "/wordpress/wp-content/plugins/estrategia-web";
const SEED = `${PLUGIN}/modules/migraciones/tests/semilla`;
const php = (code) => ({ step: "runPHP", code: `<?php ${code}` });
const load = (code) => php(`require_once '/wordpress/wp-load.php'; ${code}`);
const q = (s) => `'${s.replace(/\\/g, "\\\\").replace(/'/g, "\\'")}'`;
// A WP-CLI command: «wp estrategia sembrar <seed> <args>», its output in /ewout/<name>.out.
const wp = (name, ...args) =>
  php(
    `putenv('SHELL_PIPE=0'); $GLOBALS['argv'] = array( '/ewcli/wp-cli.phar', '--path=/wordpress', 'estrategia', 'sembrar', ${q(SEED)}${args.map((a) => ", " + q(a)).join("")} ); $_SERVER['argv'] = $GLOBALS['argv']; $_SERVER['argc'] = count( $GLOBALS['argv'] );` +
      ` define( 'STDIN', fopen( 'php://memory', 'r' ) ); define( 'STDOUT', fopen( '/ewout/${name}.out', 'wb' ) ); define( 'STDERR', STDOUT );` +
      ` require '/ewcli/${path.basename(PHAR)}';`
  );
const paso = (name) => php(`$argv = array( '', '${name}' ); require '${PLUGIN}/modules/migraciones/tests/php/sembrar-paso.php';`);
const steps = [
  load("require WP_CONTENT_DIR . '/plugins/estrategia-web/tests/wp/setup-site.php';"),
  load("require WP_CONTENT_DIR . '/plugins/estrategia-web/tests/wp/setup-wpml.php';"),
  // The module on (it is off by default); with WPML, es + en (the plugin's test setup) + ca (the seed's), wizard step 1 NOT done (--activar-idioma does it).
  load(
    "update_option( 'estrategia_web_modules', array_values( array_unique( array_merge( \\EstrategiaWeb\\Modules::loaded(), array( 'migraciones' ) ) ) ) );" +
      " if ( isset( $GLOBALS['sitepress'] ) ) { global $wpdb, $sitepress; ( new WPML_Installation( $wpdb, $sitepress ) )->set_active_languages( array( 'es', 'en', 'ca' ) ); $sitepress->set_setting( 'existing_content_language_verified', 0, true ); }"
  ),
  paso("inicio"),
  wp("seco", "--seco"),
  paso("seco1"),
  wp("siembra", "--activar-idioma"),
  paso("piloto"),
  wp("otra-vez", "--activar-idioma"),
  paso("piloto2"),
  wp("tercera", "--activar-idioma"),
  paso("siembra"),
  wp("editado"),
  paso("editada"),
  wp("seco-pisar", "--seco", "--pisar=inicio,ajustes"),
  paso("seco2"),
  wp("pisar", "--pisar=inicio,ajustes,ca/disseny-web", "--fases=ajustes,paginas,idiomas"),
  paso("pisada"),
  wp("fase-mala", "--fases=nope"), // Last: it ends in exit(1), and that stops the blueprint.
];
const blueprint = path.join(tmp, "blueprint.json");
fs.writeFileSync(blueprint, JSON.stringify({ steps }));

const mounts = ["--mount-dir", ROOT, PLUGIN, "--mount-dir", path.dirname(PHAR), "/ewcli", "--mount-dir", OUT, "/ewout"];
for (const p of WPML ? ["sitepress-multilingual-cms", "wpml-string-translation"] : []) {
  if (fs.existsSync(path.join(WPML, p))) mounts.push("--mount-dir-before-install", path.join(WPML, p), `/wordpress/wp-content/plugins/${p}`);
}
console.log(`· Playground ${CLI_VERSION}${WPML ? " con WPML" : " SIN WPML"}, ${path.basename(PHAR)}, ${steps.length} pasos en un arranque`);
const t0 = Date.now();
const res = await new Promise((resolve) => {
  const child = spawn(process.execPath, [CLI, "run-blueprint", "--wp=7.1.4", "--php=8.3", `--blueprint=${blueprint}`, ...mounts], { cwd: ROOT, stdio: ["ignore", "pipe", "pipe"], env: { ...process.env, TEMP: tmp, TMP: tmp, TMPDIR: tmp } });
  let text = "";
  child.stdout.on("data", (d) => (text += d));
  child.stderr.on("data", (d) => (text += d));
  const timer = setTimeout(() => {
    text += "\n✗ más de 10 minutos: se para";
    if (process.platform === "win32") spawnSync("taskkill", ["/pid", String(child.pid), "/T", "/F"], { stdio: "ignore" });
    else child.kill();
  }, 600_000);
  child.on("exit", (code) => (clearTimeout(timer), resolve({ code, text })));
});
fs.writeFileSync(path.join(OUT, "playground.log"), res.text);
console.log(`  Playground: salida ${res.code} (${Math.round((Date.now() - t0) / 1000)} s)`);

const read = (f) => (fs.existsSync(path.join(OUT, f)) ? fs.readFileSync(path.join(OUT, f), "utf8") : "");
const out = (n) => read(`${n}.out`);
const json = (n) => JSON.parse(read(`${n}.json`) || "{}");
const counts = (n) => (/(\d+) creados, (\d+) actualizados, (\d+) ya estaban/.exec(out(n)) || []).slice(1).map(Number);
const ok = (n) => /Success:/.test(out(n)) && !/Error:/.test(out(n));
const checks = [];
const check = (name, good, got) => checks.push([name, !!good, got]);

check("arranque: el módulo encendido", json("inicio").modulos === true, json("inicio"));
check("wp estrategia sembrar --seco en vacío: dice qué haría…", ok("seco") && counts("seco")[0] > 0 && /\(en seco: nada escrito\)/.test(out("seco")), counts("seco"));
check("…y no escribe nada", json("seco1").cambios?.length === 0, json("seco1").cambios);
check("wp estrategia sembrar --activar-idioma: sale bien y sin conflictos", ok("siembra") && !/CONFLICTO/.test(out("siembra")), counts("siembra"));
const s = json("siembra");
check("la página, publicada, con su texto y su extracto", JSON.stringify(s.pagina) === JSON.stringify(["publish", "Inicio", true, "La portada de la prueba."]), s.pagina);
check("el medio y sus marcadores", s.medio?.[0] && s.medio?.[1], s.medio);
check("la opción y la portada con su logo", s.opcion === "Web de prueba" && JSON.stringify(s.portada) === JSON.stringify(["page", true, true]), [s.opcion, s.portada]);
check("el menú con la página y la categoría", s.menu?.[0] && s.menu?.[1], s.menu);
check("la colección: título, foto y su marcador", s.coleccion?.[0] === "Bienvenida" && s.coleccion?.[1] && s.coleccion?.[2], s.coleccion);
check("huella guardada", s.huella, s.huella);
if (WPML) {
  const ca = s.ca || {};
  check("ca: página inici traducida y enlazada", JSON.stringify(ca.pagina) === JSON.stringify(["inici", "Inici", true, "La portada de la prova."]), ca.pagina);
  check("ca: menú primary-ca con la página y la categoría catalanas", ca.menu?.[0] === "primary-ca" && ca.menu?.[1] && ca.menu?.[2], ca.menu);
  check("ca: la colección con su marcador catalán, término avisos-ca", ca.coleccion?.[0] === "Benvinguda" && ca.coleccion?.[1] && ca.termino === "avisos-ca", [ca.coleccion, ca.termino]);
  check("--activar-idioma: marca del paso 1", ca.paso1 === 1, ca.paso1);
  check("ca: la página hija cuelga de la madre traducida, y el enlace a ella lleva la madre (/ca/serveis/disseny-web/)", JSON.stringify(ca.hija) === JSON.stringify([true, true]), [ca.hija, ca.href, ca.href_want]);
  check("ca: la portada traducida con la plantilla que tiene guardada su original", ca.plantilla?.[0] === "default" && ca.plantilla?.[1] === "default", ca.plantilla);
}
// The pilot of lacasadelossmith-web (03-12-2026): what broke there, one check each.
const pi = json("piloto");
const pi2 = json("piloto2");
check("vacío, UNA siembra: el tipo que crea «tipos» ya sirve a «colecciones» (entrada, foto, término con «&»)", JSON.stringify(pi.una_siembra) === JSON.stringify(["Trabajo uno", true, "Pre &amp; Post"]), pi.una_siembra);
check("la siembra siguiente, sin CONFLICTO (formulario sin huella igual a la semilla, huellas viejas de ajustes y portada, «&»)", ok("otra-vez") && !/CONFLICTO/.test(out("otra-vez")), out("otra-vez").split("\n").filter((l) => /CONFLICTO|AVISO/.test(l)));
check("…el formulario sin huella se adopta: vuelve a tener huella" + (pi.entorno === "local" || pi.entorno === "development" ? ` (OJO: entorno ${pi.entorno}, ahí se adoptaba ya)` : ""), pi2.form === true, [pi.entorno, pi2.form]);
check("…la huella vieja de ajustes se reescribe a la nueva", pi.vieja_distinta === true && pi2.ajustes === true, [pi.vieja_distinta, pi2.ajustes]);
check("…el término con «&» no se renombra", !/actualizar\s+.*término.*Pre/.test(out("otra-vez")), out("otra-vez").split("\n").filter((l) => /término/.test(l)));
if (WPML) {
  check("foto en una entrada catalana (copia de WPML) + otra siembra: el castellano sigue en el ORIGINAL", JSON.stringify(pi2.es) === JSON.stringify([true, true]) && JSON.stringify(pi2.portada) === JSON.stringify([true, true]), [pi2.es, pi2.portada]);
  check("…y el catalán sigue en su copia", pi.copia?.[1]?.length === 2 && JSON.stringify(pi2.ca) === JSON.stringify([true, true]), [pi.copia, pi2.ca]);
}
check("otra vez: nada nuevo, sin conflictos",ok("otra-vez") && counts("otra-vez")[0] === 0 && !/CONFLICTO/.test(out("otra-vez")), counts("otra-vez"));
check("la tercera: todo «igual»", ok("tercera") && counts("tercera")[0] === 0 && counts("tercera")[1] === 0, counts("tercera"));
check("editado en el panel: CONFLICTO de la página y de los ajustes, y sale bien", ok("editado") && /CONFLICTO página inicio/.test(out("editado")) && /CONFLICTO ajustes/.test(out("editado")), out("editado").split("\n").filter((l) => /CONFLICTO/.test(l)));
check("…y no se pisa", JSON.stringify(json("editada").editada) === JSON.stringify([true, "Cambiado en el panel"]), json("editada").editada);
if (WPML) {
  check("traducción editada en el panel: CONFLICTO, y no se pisa", /CONFLICTO página ca\/disseny-web/.test(out("editado")) && json("editada").ca_editada?.[0] === true, [out("editado").split("\n").filter((l) => /ca\//.test(l)), json("editada").ca_editada]);
  check("traducción sin tocar con otro texto: se renueva sin --pisar", json("editada").ca_editada?.[1] === true, json("editada").ca_editada);
}
check("--seco --pisar: no escribe", ok("seco-pisar") && json("seco2").cambios?.length === 0, json("seco2").cambios);
check("--pisar con --fases=ajustes,paginas: la semilla vuelve a mandar, y solo esas fases", ok("pisar") && JSON.stringify(json("pisada").pisada) === JSON.stringify([true, "Web de prueba"]) && !/· menus/.test(out("pisar")), json("pisada").pisada);
if (WPML) check("--pisar=ca/disseny-web: la traducción editada vuelve a la semilla", json("pisada").ca_pisada === true, json("pisada").ca_pisada);
check("una fase desconocida: Error", /Error:\S*\s+Fases desconocidas: nope/.test(out("fase-mala")), out("fase-mala").slice(0, 200));

for (const [name, good, got] of checks) console.log(`${good ? "  ✓" : "  ✗"} ${name}${good ? "" : `  → ${JSON.stringify(got)}`}`);
const bad = checks.filter((c) => !c[1]).length;
console.log(`\n${bad ? `✗ ${bad} de ${checks.length} en rojo` : `✓ ${checks.length} de ${checks.length}`} (salida de WP-CLI de cada paso: ${OUT})`);
process.exit(bad ? 1 : 0);
