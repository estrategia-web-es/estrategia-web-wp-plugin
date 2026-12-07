// NIVEL: 1 — no browser or emulator. The pure classes (markers, IP, token, preselection) with the machine's PHP, and one rule of the base CSS.
//
// If there is no `php` in the PATH, the test FAILS (it is not skipped): a test
// that is silently skipped looks like it covers something. On this machine it is in
// C:\wamp64\bin\php\php8.3.6.
import { test } from "node:test";
import assert from "node:assert/strict";
import { spawnSync } from "node:child_process";
import path from "node:path";
import fs from "node:fs";

const r = spawnSync("php", [path.join(import.meta.dirname, "php", "pure.php")], { encoding: "utf8" });
assert.equal(r.status, 0, "php did not run: " + (r.error?.message || r.stderr));
const out = JSON.parse(r.stdout);

test("markers: known, with spaces and uppercase, empty and unknown", () => {
  assert.equal(out.known, "Hola Ana <b>");
  assert.equal(out.spaces_case, "Hola Ana <b>");
  assert.equal(out.empty_known, "Tel: .", "an empty optional field is replaced by nothing");
  assert.equal(out.unknown_kept, "Mal: {{emial}}", "a typo in the template has to be visible in the email");
});

test("markers: escaped in HTML except those declared as already-built HTML", () => {
  assert.equal(out.escaped, "Ana &lt;b&gt;");
  assert.equal(out.raw_not_escaped, "<table>");
});

test("fixed markers: the English names; the old Spanish ones are no longer aliases (2.0.1)", () => {
  assert.equal(out.fixed_current, "Nombre: Ana|15/10/2026 10:00|https://example.test/contacto/|Lavandería");
  // Unknown markers stay verbatim, and {{fecha}} is now the FIELD «fecha».
  assert.equal(out.fixed_old, "{{todos_los_campos}}|el 3 de mayo|{{url_pagina}}|{{ Nombre_Sitio }}");
});

// 2.0.1: Marker_Migration's pure part. Seen red (28-10-2026) with a mutant
// that gave every notification the FIRST form's identifier («presupuesto»'s
// Copia came out as «contacto»).
test("markers migration: the four old names, with spaces and capitals; nothing else", () => {
  assert.equal(out.mig_text, "{{all_fields}}|{{submission_date}}|{{page_url}}|{{site_name}}|{{nombre}}|{{fechas}}");
});

test("markers migration: only inside notification blocks, byte for byte around them, idempotent", () => {
  const page = out.mig_page;
  assert.match(page, /<p>Escribe \{\{fecha\}\} en tu plantilla<\/p>/, "a paragraph that mentions a marker is not a notification");
  assert.match(page, /"name":"fecha"/, "a field named fecha stays");
  assert.match(page, /"subject":"Nuevo \{\{nombre\}\} el \{\{submission_date\}\}","body":"Desde \{\{page_url\}\} en \{\{site_name\}\}:\\n\\n\{\{all_fields\}\}"/);
  assert.match(page, /"label":"Copia","to":"x@ejemplo.test","body":"\{\{submission_date\}\}"/);
  assert.doesNotMatch(page.split("\n").filter((l) => l.includes("/notification")).join("\n"), /todos_los_campos|url_pagina|nombre_sitio|\{\{\s*fecha/i);
  // Before → after per notification, with the form it belongs to; «Ya nuevo» had nothing to change.
  assert.deepEqual(out.mig_changes, [
    { form_id: "contacto", aviso: "Aviso al equipo", cambios: {
      subject: { antes: "Nuevo {{nombre}} el {{ Fecha }}", despues: "Nuevo {{nombre}} el {{submission_date}}" },
      body: { antes: "Desde {{url_pagina}} en {{nombre_sitio}}:\n\n{{todos_los_campos}}", despues: "Desde {{page_url}} en {{site_name}}:\n\n{{all_fields}}" },
    } },
    { form_id: "presupuesto", aviso: "Copia", cambios: { body: { antes: "{{fecha}}", despues: "{{submission_date}}" } } },
  ]);
  assert.deepEqual(out.mig_again, [true, []], "the second pass changes nothing");
});

test("markers migration: a stored snapshot's notifications; an already new one is null", () => {
  assert.equal(out.mig_snapshot.notifications[0].subject, "{{submission_date}}");
  assert.equal(out.mig_snapshot.notifications[0].body, "{{all_fields}}");
  assert.deepEqual(out.mig_snapshot.fields, [{ name: "fecha" }]);
  assert.equal(out.mig_snapshot_new, null);
});

test("subject on a single line: no header injection", () => {
  assert.equal(out.single_line, "Asunto Bcc: x@y.z");
});

test("truncated IP (GDPR)", () => {
  assert.equal(out.ipv4, "203.0.113.0");
  assert.equal(out.ipv6, "2001:db8:85a3::");
  assert.equal(out.ip_bad, "");
});

test("token: good, too fast, expired, from another definition, tampered", () => {
  assert.equal(out.token_ok, "ok");
  assert.equal(out.token_fast, "too_fast");
  assert.equal(out.token_expired, "expired");
  assert.equal(out.token_other_def, "invalid");
  assert.equal(out.token_tampered, "invalid", "changing the token's time breaks the signature");
  assert.equal(out.token_garbage, "invalid");
});

test("preselection: by position, by exact text and by slug", () => {
  assert.equal(out.pre_position, "Lavandería para barcos y yates", "position starts at 1");
  assert.equal(out.pre_position_str, "Lavandería para barcos y yates", "the position also arrives as text (URL)");
  assert.equal(out.pre_text, "Lavandería para restaurantes");
  assert.equal(out.pre_slug, "Lavandería para restaurantes", "the slug avoids %20 and accents in links");
});

test("preselection: what is not among the options is never rendered", () => {
  assert.equal(out.pre_out_of_range, "", "position outside the list");
  assert.equal(out.pre_zero, "", "0 means «none»");
  assert.equal(out.pre_unknown, "", "a text that is not an option does not leak into the select");
  assert.equal(out.pre_empty_slug, "", "an empty slug matches nothing");
  assert.equal(out.pre_negative, "");
});

test("base style: the plugin does not remove the dropdown's native arrow (the custom chevron belongs to the theme)", () => {
  const css = fs.readFileSync(path.join(import.meta.dirname, "..", "assets", "style.css"), "utf8").replace(/\/\*[\s\S]*?\*\//g, "");
  assert.doesNotMatch(css, /appearance\s*:\s*none/, "with appearance:none in the plugin, a theme that paints its background with the «background» shorthand leaves the select as a plain box");
});

// 2.11.0: the File field's pure parts (includes/class-files.php).
test("files: the type comes from the first bytes, never from the name", () => {
  const f = out.files;
  assert.deepEqual([f.sniff_pdf, f.sniff_jpg, f.sniff_png], ["pdf", "jpg", "png"]);
  assert.equal(f.sniff_html, "", "an HTML page called factura.pdf is not a PDF");
  assert.equal(f.sniff_pdf_late, "", "the signature has to be at the very start");
});

test("files: accepted types, the accept attribute and the names shown", () => {
  const f = out.files;
  assert.deepEqual(f.accepted, ["pdf", "jpg", "png"], "case, dots, jpeg=jpg, unknown and repeated ones dropped");
  assert.deepEqual(f.accepted_none, ["pdf", "jpg", "png"], "nothing valid: all the known types, not none");
  assert.equal(f.accept_attr, ".pdf,application/pdf,.jpg,.jpeg,image/jpeg");
  assert.equal(f.name_path, "escrituras 2026.pdf", "no path, no quotes, and the extension of what it really is");
  assert.equal(f.name_empty, "file.pdf");
  assert.equal(f.name_keeps_utf8, "Modelo 036 — Stanila.pdf");
});

test("files: $_FILES as PHP builds it for files[field][], without the empty slots", () => {
  assert.deepEqual(out.files.normalize, {
    docs: [{ name: "a.pdf", tmp: "/tmp/a", size: 10, error: 0 }],
    foto: [{ name: "b.jpg", tmp: "/tmp/b", size: 20, error: 1 }],
  });
});

// Moved down from level 2 (20-11-2026: the server budget is not raised, David).
test("files: what is wrong with an upload, in order — size (also PHP's limit), received, type by its bytes", () => {
  assert.deepEqual(out.files.problem, {
    ok: "",
    too_big: "too_big",
    php_limit: "too_big",
    not_upload: "not_received",
    partial: "not_received",
    html_as_pdf: "type",
    png_not_ok: "type",
  });
});

test("files: after a save — one-file fields replace (the old one goes), several-files add, «Remove» drops", () => {
  const ids = (r) => ({ files: Object.fromEntries(Object.entries(r.files).map(([k, v]) => [k, v.map((x) => x.id)])), dropped: r.dropped.map((x) => x.id) });
  const m = out.files.merge;
  assert.deepEqual(ids(m.replace_one), { files: { e: ["b"] }, dropped: ["a"] });
  assert.deepEqual(ids(m.add_several), { files: { o: ["a", "b"] }, dropped: [] });
  assert.deepEqual(ids(m.remove), { files: { o: ["a"] }, dropped: ["c"] });
  assert.deepEqual(ids(m.untouched), { files: { e: ["a"] }, dropped: [] });
  assert.deepEqual(ids(m.first_time), { files: { e: ["a"] }, dropped: [] });
});

test("dossier: which notifications go out when it is created and when it is changed", () => {
  assert.deepEqual(out.dossier.on_created, ["team", "ack", "old snapshot"], "a notification without «when» is «created»");
  assert.deepEqual(out.dossier.on_updated, ["team", "changes"], "the client's link is not sent again on every save");
  // Payments module (04-12-2026). Seen red: with «always» matching every event, «team» came out here too.
  assert.deepEqual(out.dossier.on_paid, ["receipt"], "«paid» only: «always» means every save, and a payment is not a save");
});

// 2.25.0 (David, 05-12-2026): any form can end on a thank-you page or on the message, as until now.
test("thank-you page: the form's page when it has one; the message without it; never for a dossier or a form already going somewhere", () => {
  const t = out.dossier.thanks;
  assert.equal(t.page, 42);
  assert.equal(t.none, 0, "0 is «show the message»");
  assert.equal(t.format_4, 0, "a format-4 snapshot of a cached page shows the message, as it did");
  assert.equal(t.negative, 0);
  assert.equal(t.dossier, 0, "a dossier's answer is its private link: a thank-you page would hide it");
  assert.equal(t.has_target, 0, "a submission that already goes somewhere (the dossier's link) keeps going there");
});

// 2.27.0 (David, 05-12-2026): more corporate emails without configuring anything.
test("emails: the band and links take the theme's «primary», else «contrast», only as a plain hex colour", () => {
  const a = out.dossier.accent;
  assert.equal(a.primary, "#c8102e", "primary wins, lowercased");
  assert.equal(a.contrast, "#14213d", "without primary, contrast");
  assert.equal(a.short_hex, "#c00");
  assert.equal(a.variable, "#14213d", "a CSS variable means nothing in an email: the next one");
  assert.equal(a.gradient, "#1e1e1e");
  assert.equal(a.none, "#1e1e1e", "a theme without palette: dark grey");
  assert.equal(a.other_slugs, "#1e1e1e", "not any colour: a pale «accent» would make the links unreadable");
});

// 2.26.0 (David, 05-12-2026): /gracias/ opened without sending anything shows something neutral.
test("thank-you page: af-if-sent only right after sending, af-if-not-sent otherwise; other blocks are not ours", () => {
  const v = out.dossier.visibility;
  assert.deepEqual([v.sent_with, v.sent_without], [true, false]);
  assert.deepEqual([v.not_with, v.not_without], [false, true], "among other classes too");
  assert.equal(v.neither, null, "a block without either class is left alone");
  assert.equal(v.both, false, "both at once is a mistake: hidden, so whoever checks the page sees it");
  assert.equal(v.prefix_only, null, "a whole class, not a prefix");
  assert.equal(v.spaces, false, "classes separated by any whitespace");
});

test("dossier: a link opens only while it has a hash, has not expired, and on its own form", () => {
  assert.deepEqual(out.dossier.open, { valid: true, any_form: true, other_form: false, expired: false, revoked: false, no_expiry: false });
});

// 2.11.0: the dossier's pure parts (includes/class-dossier.php).
test("dossier: who receives the link and what a save cannot go without", () => {
  const d = out.dossier;
  assert.equal(d.owner_marked, "email", "the first email field marked «Required to save», not simply the first");
  assert.equal(d.owner_first, "email_copia", "none marked: the first email field");
  assert.deepEqual(d.needed, ["empresa", "email", "privacidad"], "marked ones, the owner's email and the consent; not IAE nor the files");
});

test("dossier: what is missing, what changed and the labels", () => {
  const d = out.dossier;
  assert.deepEqual(d.missing_before, ["email", "iae", "escrituras", "privacidad"], "required and empty; a file field without files");
  assert.deepEqual(d.missing_after, ["email", "privacidad"]);
  assert.deepEqual(d.changed, ["iae", "escrituras"], "a new file is a change even with the same text");
  assert.deepEqual(d.labels, ["IAE", "Escrituras", "otros"], "a field without a label shows its name");
});

test("dossier: the token is 32 random bytes in base64url and only its sha256 is stored", () => {
  const d = out.dossier;
  assert.equal(d.token_shape, true);
  assert.equal(d.token_unique, true);
  assert.deepEqual(d.token_bad, [false, false, false]);
  assert.equal(d.hash_is_sha256, true);
});

// 2.14.0 (24-11-2026): the entry the form is shown in (an obituary). Token::context() and the
// {{post_*}} markers of class-markers.php; what WordPress adds (the hidden field, the entry still public,
// the Cc header that leaves) is level 2 in form-ref.test.mjs.
// Seen red (24-11-2026), one mutant at a time, each test at least once: context_id() returning the id
// without checking the signature (other_def → 4242); sign_context() without the definition hash
// (other_def → 4242); the context signed with the TOKEN's label «estrategia-web-forms|» (a_token →
// 1790000000: a form token passed for a context); addresses() without the control-character check
// (injection kept «familia@…\nBcc: spam@…»); trim(' ') instead of trim() (trailing_nl → []);
// post_field_key() without its prefix step (prefixed → "correu_familia") and without $is_protected
// (filtered → "secret"; a key with «_» is also refused by the key's own pattern, two guards); and the
// marker pattern without «post_field:» (the subject kept {{post_title}}… verbatim).
test("entry context: a signed id comes back only with its signature, its definition and its secret", () => {
  const c = out.context;
  assert.equal(c.ok, 4242);
  assert.equal(c.shape, true, "«<id>.<40 hex>»");
  assert.equal(c.absent, 0, "no _af_ctx: no context, and the submission goes on");
  assert.equal(c.none_for_0, "", "outside a singular view there is nothing to sign");
  assert.equal(c.other_def, 0, "copied from another form (another obituary): it does not hold");
  assert.equal(c.other_id, 0, "changing the id breaks the signature");
  assert.equal(c.tampered_sig, 0);
  assert.equal(c.other_secret, 0, "signed by another site");
  assert.equal(c.a_token, 0, "the form token is not a context");
  assert.equal(c.garbage, 0);
  assert.equal(c.leading_zero, 0, "only one way to write an id");
});

test("entry markers: title, url and post_field, case-insensitive; unknown ones stay; escaped in HTML", () => {
  const e = out.entry;
  assert.equal(e.subject, "Condol: Joan Mas Riera (familia@example.test) https://example.test/esqueles/joan-mas/");
  assert.equal(e.protected, "[]", "a refused key is known and empty, never verbatim");
  assert.equal(e.typo_kept, "{{post_feld:x}}|{{post_field:}}", "a typo shows in the email");
  assert.equal(e.html_escaped, "Joan &lt;b&gt;");
  assert.deepEqual(e.keys, ["correu_familia", "lle_data_funeral"], "only the post_field markers, lowercased, once");
});

test("entry markers: which meta {{post_field:<key>}} may read — registered, with the type's prefix, public; never «_»", () => {
  assert.deepEqual(out.entry.key, {
    registered: "lle_correu_familia",
    prefixed: "lle_correu_familia",
    public: "acf_email",
    no_prefix: "correu_familia",
    exact_first: "shared_key",
    underscore: "",
    filtered: "",
    bad_chars: "",
  });
});

test("addresses after the markers: one by one, bad and repeated ones dropped, a line break never adds a header", () => {
  const a = out.entry.addresses;
  assert.deepEqual(a.list, ["funeraria@example.test", "familia@example.test"], "commas and semicolons; the invalid, the empty and the repeated (any case) out");
  assert.deepEqual(a.injection, [], "«familia@…\\nBcc: spam@…» is dropped whole, not cut at the break");
  assert.deepEqual(a.cr_injection, ["ok@example.test"], "the poisoned one goes, the good one next to it stays");
  assert.deepEqual(a.trailing_nl, ["familia@example.test"], "a meta saved from a textarea ends in a line break: that is not an injection");
  assert.deepEqual(a.empty, []);
  assert.deepEqual(a.except_to, ["familia@example.test"], "the Cc does not repeat the To");
  assert.deepEqual(out.entry.addresses_trusting, [], "even with an is_email that accepts anything, a control character inside is dropped");
});

test("preselection: the first valid source wins; an invalid one yields to the next", () => {
  assert.equal(out.pre_first_wins, "Lavandería para hoteles");
  assert.equal(out.pre_falls_through, "Lavandería para barcos y yates", "a bad URL does not erase the page's value");
  assert.equal(out.pre_none, "");
});

// 2.22.0: the Checkboxes field (includes/class-choices.php). Seen red (03-12-2026) with three mutants:
// pick() keeping the order the boxes were sent in (list_order), pick() dropping a foreign value in
// silence (foreign) and checked() splitting the text by «, » (comma and prefix_long).
test("checkboxes: the chosen options in the LIST's order, once, joined by «, »; a foreign value is reported", () => {
  const c = out.choices;
  assert.deepEqual(c.list_order, { value: "Fotografía, Sesión preboda", foreign: false }, "the list's order, not the order they were sent in");
  assert.deepEqual(c.repeated, { value: "Vídeo", foreign: false }, "a repeated or padded value counts once");
  assert.deepEqual(c.comma, { value: "Vídeo, Álbum, impreso", foreign: false });
  for (const k of ["none", "empty_values", "missing"]) assert.deepEqual(c[k], { value: "", foreign: false }, k);
  assert.deepEqual(c.foreign, { value: "Vídeo", foreign: true }, "what is not an option is an error, and the good ones are kept for the return");
  assert.deepEqual(c.nested, { value: "", foreign: true }, "an array inside the array is not an option");
  assert.deepEqual(c.lone_string, { value: "Vídeo", foreign: false }, "a request built by hand with fields[name]=…");
  assert.deepEqual(c.case_differs, { value: "", foreign: true }, "compared exactly");
});

test("checkboxes: a stored value checks its boxes again, an option with a comma included", () => {
  const c = out.choices;
  assert.deepEqual(c.checked_back, ["Fotografía", "Álbum, impreso", "Sesión preboda"]);
  assert.deepEqual(c.checked_none, []);
  assert.deepEqual(c.checked_old, ["Fotografía"], "an option removed since: the ones that still exist stay checked");
  assert.deepEqual(c.prefix_long, ["A, B"], "«A, B» is one option, not «A» and a stray «B»");
  assert.deepEqual(c.prefix_both, ["A", "A, B", "C"]);
});

test("checkboxes: the base CSS removes the fieldset's own box with ONE class per rule", () => {
  const css = fs.readFileSync(path.join(import.meta.dirname, "..", "assets", "style.css"), "utf8").replace(/\/\*[\s\S]*?\*\//g, "");
  const rule = css.match(/\.estrategia-web-forms__field--checkboxes\s*\{([^}]*)\}/)?.[1] ?? "";
  assert.match(rule, /border\s*:\s*0/, "the browser's fieldset border goes");
  assert.match(rule, /min-inline-size\s*:\s*0/, "a fieldset does not shrink below its content without it: a long option would overflow on a phone");
  assert.doesNotMatch(css, /\.estrategia-web-forms__[a-z-]+\s+\.estrategia-web-forms__(legend|options?|sr-only)\b/, "a theme rule with one class must win");
});
