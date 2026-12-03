// NIVEL: 1 — no browser or emulator. The pure rules of «wp estrategia sembrar» with the machine's PHP (tests/php/sembrar.php): the translation pairs, the media slug, the fingerprint decision, the type names in block markup and reading a seed; and that nothing seeds on a visit.
//
// If there is no `php` on the PATH, the test FAILS (it is not skipped).
//
// What is NOT here, and where it is: the whole story on a real WordPress with
// real WPML (seed, seed again, edited in the admin, --pisar, --seco writes
// nothing, the Catalan pages, menus and terms linked) is
// tests/sembrar-playground.mjs, a workbench script, because a new level 2
// file needs a raise of the budget of expensive tests (tests/test-budget.json).
//
// Seen red (03-12-2026), one by one: with replace_whole() matching inside a
// word (the «Barcos» of /Barcos/x.jpg), with traducir() not failing on a pair
// that matches nothing, with media_slug() without the extension, with
// decidir() writing over an edited entry without --pisar, with a_nombres()
// renaming «location» in a paragraph, and with module.php hooking Sembrador
// on init.
import { test } from "node:test";
import assert from "node:assert/strict";
import { spawnSync } from "node:child_process";
import fs from "node:fs";
import path from "node:path";

const r = spawnSync("php", [path.join(import.meta.dirname, "php", "sembrar.php")], { encoding: "utf8" });
assert.equal(r.status, 0, "php did not run: " + (r.error?.message || r.stderr || r.stdout));
const o = JSON.parse(r.stdout);

test("a translation is the original with its pairs; a pair only matches a WHOLE text", () => {
  assert.deepEqual(o.segmentos, ["Barcos", "Un barco", "Nombre", "Uno", "Dos", "Email"]);
  assert.equal(o.traducido[0], "ok");
  assert.match(o.traducido[1], /<p>Boats<\/p>/);
  assert.match(o.traducido[1], /src="\/Barcos\/x\.jpg" alt="A boat"/, "the folder «Barcos/» is not a text");
  assert.match(o.traducido[1], /"label":"Name","options":"One\\nTwo"/);
  assert.match(o.traducido[1], /<p>Email<\/p>/);
});

test("the translation stops, saying which, when the original changed or a text was forgotten", () => {
  assert.equal(o.no_casa[0], "error");
  assert.match(o.no_casa[1], /^paginas\/x\.json: 1 par\(es\) que ya no casan[\s\S]*Clientes/);
  assert.equal(o.olvidado[0], "error");
  assert.match(o.olvidado[1], /1 texto\(s\) sin traducir[\s\S]*Email/);
});

test("the media slug carries the extension, without accents (the same as the sites' mediaSlug())", () => {
  assert.deepEqual(o.slugs, ["marca-favicon-png", "marca-favicon-svg", "fotos-ano-nuevo-jpg", "clientes-hotel-cort-webp"]);
});

test("fingerprints: what was edited in the admin is overwritten only with --pisar naming it", () => {
  assert.deepEqual(o.decidir, {
    igual: true,
    editada: false,
    editada_pisar: true,
    editada_pisar_otra: false,
    sin_huella: false,
    sin_huella_local: true,
    editada_local: false,
  });
  assert.deepEqual(o.normalizar, ["40", "40", "1", ["1.5"]]);
});

test("plugin keys become registered names only inside the blocks that name a type", () => {
  assert.match(o.nombres, /"postType":"eweb_portfolio","taxQuery":\{"eweb_portfolio_category":\[12\]\}/);
  assert.match(o.nombres, /Nuestra location en Palma/);
  assert.match(o.nombres, /"type":"eweb_client_sector"/);
  assert.match(o.nombres, /wp:paragraph \{"postType":"portfolio"\}/);
  assert.deepEqual(o.tipo, ["eweb_location", "page"]);
  assert.deepEqual(o.json, [true, false]);
});

test("a seed is read: its languages, its photos, its pages; a folder that is not one is refused", () => {
  assert.deepEqual(o.semilla, [["ca"], ["marca/logo.png"], ["inicio.html"], "inicio"]);
  assert.equal(o.no_semilla[0], "error");
  assert.match(o.no_semilla[1], /no es una semilla/);
  assert.deepEqual(o.cabecera, ["Reserva", "<p>x</p>"]);
});

test("nothing seeds on a visit: Sembrador is only loaded and registered under WP-CLI", () => {
  const module = fs.readFileSync(path.join(import.meta.dirname, "..", "module.php"), "utf8");
  const code = module.replace(/\/\*[\s\S]*?\*\//g, "");
  assert.doesNotMatch(code, /add_action\(\s*'(init|wp_loaded|admin_init|rest_api_init|wp)'/);
  assert.match(code, /if \( defined\( 'WP_CLI' \) && WP_CLI && class_exists\( '\\WP_CLI' \) \) \{\s*foreach \( array\( 'semilla', 'traduccion', 'huellas', 'wpml', 'fase', 'sembrador', 'cli' \)/);
  const engine = fs.readFileSync(path.join(import.meta.dirname, "..", "includes", "class-sembrador.php"), "utf8");
  assert.doesNotMatch(engine, /add_action|add_filter/);
});
