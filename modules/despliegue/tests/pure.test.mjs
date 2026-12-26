// NIVEL: 1 — no browser or emulator. The despliegue module (includes/class-*.php) with the machine's PHP, stubs and temp folders: the zip checks, the swap, the automatic roll-back, undo, the lock, the log, the purge and the chunked dump.
//
// If there is no `php` on the PATH, the test FAILS (it is not skipped). Without
// the zip extension, pure.php puts a stand-in for ZipArchive (see there).
//
// Seen red: with ruta_segura() accepting «..» (the path test and the «sale» one),
// with the hash not compared (the sha test), with desplegar() not calling
// revertir() (the roll-back test), with deshacer() deleting instead of swapping,
// with lock() always true, with the dump's do-while turned into a while (the
// pieces test, structure written twice), with literal() keeping core's
// placeholder (the «%» test), without the ftruncate() on resume (the cut test),
// with fuera_de_raiz() not looking at DOCUMENT_ROOT (the folder test), with estado
// asking class_exists( Runner ) (the migraciones test) and with a require added to
// class-paquete.php (the trap test), with visitar() failing on a 4xx (the visit
// test) and with rechazo_envio() not looking at post_max_size (the upload test).
// And on 26-12-2026, against the dump before it checked anything: the failed
// SELECT, structure, keys and table list tests and the short write one, all red.
//
// What this CANNOT prove: that the roll-back survives replacing THIS plugin's own
// files on a real host (old code in memory, new on disk). That is the real test
// of the issue, on the staging, with curl.
import { test } from "node:test";
import assert from "node:assert/strict";
import { spawnSync } from "node:child_process";
import fs from "node:fs";
import path from "node:path";

const MOD = path.resolve(import.meta.dirname, "..");
const r = spawnSync("php", [path.join(import.meta.dirname, "php", "pure.php")], { encoding: "utf8", timeout: 120000 });
assert.equal(r.status, 0, "php did not run: " + (r.error?.message || r.stderr || r.stdout));
const o = JSON.parse(r.stdout);

test("a path is safe only inside «<slug>/»: no «..», no absolute path, no backslash, no drive, no NUL", () => {
  assert.deepEqual(o.rutas, { ok: true, dir: true, sube: false, sube2: false, absoluta: false, otra: false, prefijo: false, barra_inv: false, unidad: false, nul: false });
});

test("a zip whose sha256 does not match, or with a path that leaves its folder, or of another folder, or without style.css, touches nothing", () => {
  assert.deepEqual(o.sha_mal, [false, "v0", false]);
  assert.equal(o.ruta_sale[0], false);
  assert.match(o.ruta_sale[1], /sale de su carpeta/);
  assert.deepEqual(o.ruta_sale.slice(2), ["v0", false, false, false]);
  assert.deepEqual(o.otra_carpeta, [false, "v0"]);
  assert.deepEqual(o.sin_style, [false, "v0", false]);
});

test("a good zip: the current goes to .ant, .nou becomes the current, and the next one replaces the old .ant", () => {
  assert.deepEqual(o.v1, [true, "v1", "<?php // a", "v0", false]);
  assert.deepEqual(o.v2, [true, "AVISO: sin conexión", "v2", "v1", false], "a visit that cannot connect is a warning, not a roll-back; the hash is accepted in capitals");
});

test("THE ROLL-BACK: a visit that answers with an error puts the old one back at once and leaves no .fallo or .nou", () => {
  assert.deepEqual(o.revierte, [false, true, "v2", false, false]);
});

test("a first install whose visit fails leaves nothing behind", () => {
  assert.deepEqual(o.nuevo_roto, [false, true, false, false]);
});

test("the visit: only a 5xx is a failure; a 4xx is not, and a site that cannot be reached is an AVISO", () => {
  assert.deepEqual(o.visita, ["", "", "http://x/wp-json/ contesta 500.", "http://x/ contesta 503.", "AVISO", "http://x/wp-json/ contesta 500."]);
});

test("a zip above post_max_size (empty request) or upload_max_filesize gets a 413 that names the limit, not «missing field»", () => {
  const [post, upload, sinZip, sinSha, bien, sinLimite] = o.envio;
  assert.equal(post[0], 413);
  assert.match(post[1], /post_max_size \(8M\)/);
  assert.equal(upload[0], 413);
  assert.match(upload[1], /upload_max_filesize \(2M\)/);
  assert.equal(sinZip[0], 400);
  assert.deepEqual(sinSha, [400, "Faltan campos: sha256."]);
  assert.deepEqual([bien, sinLimite], [null, null]);
});

test("undo puts .ant back and the current becomes .ant (twice returns); a bad slug or type is refused", () => {
  assert.deepEqual(o.deshacer, [true, "v2", "v4"]);
  assert.deepEqual(o.deshacer_2, [true, "v4", "v2"]);
  assert.equal(o.deshacer_sin_ant, false);
  assert.deepEqual(o.slug_malo, [false, false, false]);
});

test("the lock lets one operation at a time, a stale one is replaced, and the log says who, when, release and hash", () => {
  assert.deepEqual(o.bloqueo, [true, false]);
  assert.equal(o.bloqueo_libre, true);
  assert.equal(o.bloqueo_caducado, true);
  assert.deepEqual(o.registro, ["tafona", "paquete", "v1.2.3", "abc", true]);
});

test("the purge empties the caches that exist and the object cache", () => {
  assert.deepEqual(o.purga, [["siteground", "w3-total-cache", "object-cache"], ["sg", "w3tc", "flush"]]);
});

test("the dump goes to wp-content with a random name, .htaccess and index.php when outside is not writable; outside if it is", () => {
  assert.deepEqual(o.carpeta_dentro, [true, true, true, true]);
  assert.deepEqual(o.carpeta_fuera, [true, true, false, true]);
});

test("the dump: complete, with sha256 and size; quotes and NULL escaped; no .part left", () => {
  assert.deepEqual(o.copia_entera, [true, true, true, true, 3]);
  assert.deepEqual(o.copia_sql, [true, true, false]);
});

test("the dump resumes where it stopped and ends equal to the one done in one go", () => {
  assert.deepEqual(o.copia_trozos[0], [true, false], "the first call stops by time");
  assert.equal(o.copia_trozos[1], true);
  assert.equal(o.copia_trozos[2], true);
  assert.equal(o.copia_trozos[3], true);
  assert.equal(o.copia_id_malo, false);
});

test("only the last 5 dumps are kept, in the list and on disk", () => {
  assert.deepEqual(o.cinco, [5, 5]);
});

test("deleting the plugin removes the dumps and their folder, the options and the two roles", () => {
  assert.deepEqual(o.desinstalar, [false, 0, ["tafona-lectura", "tafona-despliegue"]]);
});

test("the dump keeps every «%»: core's placeholder never reaches the .sql", () => {
  assert.deepEqual(o.copia_porcentaje, [true, false]);
});

test("a call cut in the middle is resumed with the same id and nothing is written twice", () => {
  assert.deepEqual(o.copia_cortada, [true, true]);
});

test("a folder inside DOCUMENT_ROOT is never «outside the web root»: not when created, not when saved, not in estado", () => {
  assert.deepEqual(o.carpeta_en_docroot, [false, true, true, 0]);
  assert.deepEqual(o.guardada_en_docroot, [false, false]);
});

test("estado: migraciones.modulo says whether that module is on; the pending ones are listed either way", () => {
  assert.deepEqual(o.estado_migraciones, [false, ["2026-01-una"], true, ["2026-01-una"]]);
});

test("THE TRAP: class-paquete.php loads nothing (no require, include or autoloader), and module.php requires every file of includes/ before anything runs", () => {
  const paquete = fs.readFileSync(path.join(MOD, "includes", "class-paquete.php"), "utf8").replace(/\/\*\*[\s\S]*?\*\//g, "");
  assert.doesNotMatch(paquete, /\b(require|include)(_once)?\b|spl_autoload|__\(|_x\(/);
  const module = fs.readFileSync(path.join(MOD, "module.php"), "utf8");
  for (const f of fs.readdirSync(path.join(MOD, "includes"))) {
    assert.ok(module.includes(`/includes/${f}'`), `module.php does not require includes/${f}`);
  }
});

test("the routes: reading asks for estrategia_web_leer, every write for estrategia_web_desplegar, and nothing is registered outside the module", () => {
  const api = fs.readFileSync(path.join(MOD, "includes", "class-api.php"), "utf8");
  assert.match(api, /'estado'[\s\S]{0,200}permiso_leer/);
  assert.match(api, /'methods'\s*=>\s*'POST'[\s\S]{0,200}permiso_escribir/);
  for (const ruta of ["copia", "paquete", "migrar", "deshacer", "purgar"]) assert.match(api, new RegExp(`'${ruta}'\\s*=>`));
  assert.match(fs.readFileSync(path.join(MOD, "module.php"), "utf8"), /Default: off/);
});

test("a failed SELECT, SHOW CREATE TABLE or SHOW KEYS: not complete, no .sql, nothing listed, not advanced, and the same id ends it equal", () => {
  // [ok, completa, no new .sql or entry, table, row, resumed equal]
  for (const k of ["falla_select", "falla_estructura", "falla_claves"]) assert.deepEqual(o[k], [false, false, true, 1, 0, true], k);
});

test("a failed or empty table list is an error: no .sql, no .part, no state", () => {
  assert.deepEqual(o.falla_tablas, [false, false, true]);
  assert.deepEqual(o.sin_tablas, [false, false, true]);
});

test("a short write or a failed flush (disk full): an error, the batch is not noted and the resume ends equal", () => {
  assert.deepEqual(o.corta_cabecera, [false, false, true]);
  assert.deepEqual(o.corta_estructura, [false, false, true, 0, 0, true]);
  assert.deepEqual(o.corta_insert, [false, false, true, 0, 0, true]);
  assert.deepEqual(o.corta_salto, [false, false, true, 0, 2, true]);
  assert.deepEqual(o.corta_fflush, [false, false, true, 0, 2, true]);
});
