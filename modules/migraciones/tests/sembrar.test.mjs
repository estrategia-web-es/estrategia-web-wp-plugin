// NIVEL: 1 — no browser or emulator. The decisions of «wp estrategia sembrar» with the machine's PHP (tests/php/sembrar.php → includes/class-plan.php): create/update/trash, fingerprints, markers, collection elements, menu items, WPML's modes, cookies and the plan of a language; the translation pairs, the media slug, reading a seed; and that nothing seeds on a visit.
//
// If there is no `php` on the PATH, the test FAILS (it is not skipped).
//
// Why all this is level 1 (David, 03-12-2026: «el cupo está para algo»): the
// budget of expensive tests is not raised (tests/test-budget.test.mjs, «OVER
// THE BUDGET…»), so what used to be checked only by seeding a WordPress was
// taken out of Sembrador into pure functions (Plan). What is left needs
// WordPress, WPML and WP-CLI themselves, and is seen with the workbench
// tests/sembrar-playground.mjs, the real command in Playground.
//
// Seen red (03-12-2026), one by one: replace_whole() matching inside a word
// (the «Barcos» of /Barcos/x.jpg); traducir() not failing on a pair that
// matches nothing; media_slug() without the extension; decidir() writing
// over an edited entry without --pisar; a_nombres() renaming «location» in a
// paragraph; module.php hooking on init; and in Plan: accion() recreating
// what is in the trash, rellenar() taking a not-uploaded photo (id 0) outside
// --seco, datos_elemento() keeping the photo on «imagen: ""», item_menu()
// guessing the taxonomy among two, cookie() overwriting a confirmed cookie
// without --pisar, menu_igual() comparing only the count, and cambia()
// ignoring the slug or the order of the terms.
// And the pilot's five (2.23.1, each seen red with a mutation): medio()
// taking the newest attachment (WPML's copy), casar() knowing only the
// normalised fingerprint, decidir() not adopting an entry without one that
// the seed would not change, mismo_nombre() comparing raw, and
// Registrar::pending() handing back the types already registered.
// And the translations' four (19-12-2026, tabellium.com, each seen red with a
// mutation): ruta_traducida() ignoring «sin_traducir», pisar_idioma() adding
// nothing, datos_pagina_traducida() ignoring the original's template, and
// enlace_traducido() dropping the ancestors.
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
  assert.deepEqual(o.decidir, { igual: true, editada: false, editada_pisar: true, editada_pisar_otra: false, sin_huella: false, sin_huella_local: true, editada_local: false });
  assert.deepEqual(o.normalizar, ["40", "40", "1", ["1.5"]]);
});

test("a photo is looked up in the main language: WPML's copy of it (same slug, translation of the original) is never taken", () => {
  assert.deepEqual(o.medio[0], [[10, "u10"], ""], "original + copy: the original, and no warning");
  assert.deepEqual(o.medio[1], [10, "u10"], "whatever the order");
  assert.deepEqual(o.medio[2], [5, "u5"], "uploaded before WPML (no language): it is the original");
  assert.deepEqual(o.medio[3], [14, "u14"], "two originals (uploaded twice): the newest original, not the copy");
  assert.deepEqual(o.medio[4], [12, "u12"], "only the copy left: that one, rather than uploading it again every time…");
  assert.equal(o.medio[5], true, "…and it says so");
  assert.equal(o.medio[6], true, "two originals: it says so");
  assert.equal(o.medio[7], null);
});

test("settings fingerprints of the sites' idiomas.php (not normalised) still count as untouched; edited ones do not", () => {
  assert.deepEqual(o.casar, [true, true, true, true, true]);
});

test("an entry without a fingerprint that the seed would leave as it is is adopted, not a conflict", () => {
  assert.deepEqual(o.adoptar, [true, false, false]);
});

test("a term name is compared decoded («Pre &amp; Post» is «Pre & Post»)", () => {
  assert.deepEqual(o.nombre, [true, true, false]);
});

test("a content type created by the seeding is registered in the same run: only the ones not registered yet", () => {
  assert.deepEqual(o.pendientes, ["eweb_b"]);
});

test("what exists is updated; what is only in the trash is neither recreated nor restored", () => {
  assert.deepEqual(o.accion, ["actualizar", "actualizar", "papelera", "crear"]);
});

test("plugin keys become registered names only inside the blocks that name a type", () => {
  assert.match(o.nombres, /"postType":"eweb_portfolio","taxQuery":\{"eweb_portfolio_category":\[12\]\}/);
  assert.match(o.nombres, /Nuestra location en Palma/);
  assert.match(o.nombres, /"type":"eweb_client_sector"/);
  assert.match(o.nombres, /wp:paragraph \{"postType":"portfolio"\}/);
  assert.deepEqual(o.tipo, ["eweb_location", "page"]);
  assert.deepEqual(o.json, [true, false]);
});

test("markers: every kind resolves, the forms' own stay, and what is missing stops it (placeholders only in --seco)", () => {
  assert.equal(o.marcas, "http://x/tema/a.svg http://x/logo.png 7 http://x/ 9 11 5 5 42 {{nombre}}");
  assert.deepEqual(o.marca_mala, ["error", "paginas/x.html: no sé resolver {{pagina:nope}}"]);
  assert.deepEqual(o.medio_falta, [
    ["error", "paginas/x.html: no sé resolver {{media:fotos/nueva.jpg}}"],
    ["error", "paginas/x.html: no sé resolver {{media-id:fotos/nueva.jpg}}"],
  ], "a photo not uploaded (id 0) is an error outside --seco, its id too");
  assert.deepEqual(o.marcas_seco, ["ok", "(seco:fotos/nueva.jpg) 0 0"]);
});

test("a collection element becomes post fields: content with markers, photo, terms, meta, author, parent, order", () => {
  assert.deepEqual(o.elemento, {
    post_title: "María & Toni",
    post_status: "publish",
    menu_order: 3,
    post_content: "<p>historias/maria.html 5</p>",
    post_excerpt: "Sóller",
    thumbnail: 21,
    meta: { k: "v" },
    comment_status: "closed",
    ping_status: "closed",
    sticky: true,
    post_author: 2,
    post_parent: 30,
    terms: { eweb_portfolio_category: [5] },
  });
  assert.deepEqual(o.sin_imagen, { post_title: "x", post_status: "publish", menu_order: 9, thumbnail: 0 }, "«imagen»: \"\" removes the photo");
  assert.deepEqual(o.pagina, { post_title: "A", post_status: "publish", post_parent: 3, menu_order: 4, post_content: "<p>x</p>", page_template: "portada", post_excerpt: "D" });
});

test("menu items: page, term, link with class, untranslated page as a plain link, submenu, and what is missing", () => {
  assert.equal(o.menu[0], '<!-- wp:navigation-link {"label":"Inicio","type":"page","id":3,"kind":"post-type","url":"http://x/"} /-->');
  assert.equal(o.menu[1], '<!-- wp:navigation-link {"label":"Mallorca","type":"eweb_portfolio_category","id":5,"kind":"taxonomy","url":"http://x/c/mallorca/"} /-->');
  assert.equal(o.menu[2], '<!-- wp:navigation-link {"label":"Reserva \\"ya\\"","kind":"custom","url":"https://x/r","className":"ew-nav-cta"} /-->');
  assert.equal(o.menu[3], '<!-- wp:navigation-link {"label":"Avís","kind":"custom","url":"http://x/aviso/"} /-->');
  assert.match(o.menu[4], /^<!-- wp:navigation-submenu \{"label":"Más"\} -->\n<!-- wp:navigation-link \{"label":"Inicio"[\s\S]*<!-- \/wp:navigation-submenu -->$/);
  assert.equal(o.menu[5], "<!-- (seco) página nueva aún sin crear -->");
  assert.deepEqual(o.menu_mal, [
    ["error", "menú m: no existe la página nueva"],
    ["error", "menú m: «a» necesita «taxonomia» (las colecciones declaran 2)"],
  ]);
});

test("WPML's modes: the built-in ones (patterns and menus 1: WPML locks them), each collection and its taxonomy, wpml.json over them, and only what differs", () => {
  assert.deepEqual(o.modos[0], { tipos: { page: 1, wp_block: 1, wp_navigation: 2, eweb_form: 1, eweb_portfolio: 2 }, taxonomias: { eweb_portfolio_category: 2 } });
  assert.deepEqual(o.modos[1], ["wp_block 2 → 1", "wp_navigation — → 2", "eweb_form — → 1", "eweb_portfolio_category — → 2"]);
});

test("cookies: a confirmed one changed in the admin is not overwritten without --pisar=cookies", () => {
  assert.deepEqual(o.cookies, ["igual", "conflicto", "actualizar", "actualizar", "crear"]);
});

test("the plan of a language: each page's pair or an error, its link, the menus item by item, a translated element", () => {
  assert.deepEqual(o.traducida, ["inici", "idiomas: la página «servicios» no tiene pareja en ca/paginas.json (ni está en «sin_traducir»)"]);
  assert.deepEqual(o.enlaces, ["http://x/ca/", "http://x/ca/serveis/", "http://x/ca/serveis/web/disseny/"]);
  assert.deepEqual(o.menu_igual, ["ok", "idiomas: el menú «primary» de ca/menus.json no tiene los mismos elementos que el original", "error"]);
  assert.deepEqual(o.traducido_elemento, { slug: "b", titulo: "Benvinguda", contenido: "<p>Bon dia</p>", meta: { a: 1, b: 3 } });
});

test("a translated page hangs from its translated parent: links with the translated ancestors, the chain cut at an untranslated one", () => {
  assert.deepEqual(o.rutas, ["", "serveis", "serveis/web-ca", ""]);
});

test("a translated page is written with the translated parent and the original's stored template, so WPML's copy changes nothing", () => {
  assert.deepEqual(o.pagina_traducida[0], { post_title: "Web CA", post_status: "publish", post_parent: 9, menu_order: 2, post_content: "<p>y</p>", page_template: "default", post_excerpt: "D" });
  assert.equal(o.pagina_traducida[1], "page-full", "an original with no stored template: the seed's");
});

test("translations refresh by their fingerprint alone; one edited in the admin is a CONFLICTO, overwritten only with --pisar=<lang>/<slug>", () => {
  assert.deepEqual(o.pisar_idioma, ["ca/inici", "en/home", "otra", "inici"]);
  assert.deepEqual(o.decidir_traduccion, [true, false, false, true]);
  const engine = fs.readFileSync(path.join(import.meta.dirname, "..", "includes", "class-sembrador.php"), "utf8");
  assert.doesNotMatch(engine, /ya existe; las traducciones se hacen en WPML/, "step 4 no longer skips an existing translation");
  assert.match(engine, /Plan::datos_pagina_traducida\(/);
  assert.match(engine, /\$this->pisar = Plan::pisar_idioma\( \$pisar, \$lang \);/);
});

test("what would not change is not written (with WPML, saving an original re-syncs its translations): types, order of terms and «default» template do not count as changes", () => {
  assert.deepEqual(o.cambia, [false, true, true, true, true, true, true]);
});

test("a seed is read: its languages, its photos, its pages; a folder that is not one is refused", () => {
  assert.deepEqual(o.semilla, [["ca"], ["marca/logo.png"], ["inicio.html", "servicios.html", "web.html"], "inicio"]);
  assert.equal(o.no_semilla[0], "error");
  assert.match(o.no_semilla[1], /no es una semilla/);
  assert.deepEqual(o.cabecera, ["Reserva", "<p>x</p>"]);
});

test("nothing seeds on a visit, and Plan never calls WordPress", () => {
  const module = fs.readFileSync(path.join(import.meta.dirname, "..", "module.php"), "utf8").replace(/\/\*[\s\S]*?\*\//g, "");
  assert.doesNotMatch(module, /add_action\(\s*'(init|wp_loaded|admin_init|rest_api_init|wp)'/);
  assert.match(module, /if \( defined\( 'WP_CLI' \) && WP_CLI && class_exists\( '\\WP_CLI' \) \) \{\s*foreach \( array\( 'semilla', 'traduccion', 'huellas', 'plan', 'wpml', 'fase', 'sembrador', 'cli' \)/);
  const engine = fs.readFileSync(path.join(import.meta.dirname, "..", "includes", "class-sembrador.php"), "utf8");
  assert.doesNotMatch(engine, /add_action|add_filter/);
  const plan = fs.readFileSync(path.join(import.meta.dirname, "..", "includes", "class-plan.php"), "utf8").replace(/\/\*[\s\S]*?\*\//g, "");
  assert.doesNotMatch(plan, /\$wpdb|\b(get|wp|update|add|delete)_[a-z_]+\(/, "Plan is pure: no WordPress call");
});
