// NIVEL: 1 — no browser, no emulator. The definition validator (includes/class-schema.php) with the machine's PHP: name limits, the prefix, field rules, cross-file checks, defaults, labels by locale, and that content-types.schema.json says the same as PHP.
//
// If there is no `php` on the PATH the test FAILS (it is not skipped). On
// this machine it is C:\wamp64\bin\php\php8.3.6.
//
// Seen red (15-10-2026): with MAX_TYPE at 21, «type name: … 21 are refused»
// AND the drift test failed (the JSON Schema still said 20); with the
// boolean-required rule switched off, «field rules» failed.
// Seen red (24-11-2026, repeater and time): with the item_format placeholder
// check switched off, «repeater and time» failed (no error for {where});
// with «time» out of the JSON Schema's subfield enum, the drift test failed.
import { test } from "node:test";
import assert from "node:assert/strict";
import { spawnSync } from "node:child_process";
import fs from "node:fs";
import path from "node:path";

const HERE = import.meta.dirname;
const MODULE = path.join(HERE, "..");
const php = (mode, input) => {
  const r = spawnSync("php", [path.join(HERE, "php", "schema.php"), mode], { encoding: "utf8", input: input === undefined ? "" : JSON.stringify(input) });
  assert.equal(r.status, 0, "php did not run: " + (r.error?.message || r.stderr || r.stdout));
  return JSON.parse(r.stdout);
};
const example = JSON.parse(fs.readFileSync(path.join(MODULE, "examples", "gment_restaurant.json"), "utf8"));
const schema = JSON.parse(fs.readFileSync(path.join(MODULE, "content-types.schema.json"), "utf8"));
const base = () => structuredClone(example);
const errors = (def) => php("validate", def);
const hasError = (def, re) => {
  const found = errors(def);
  assert.ok(found.some((e) => re.test(e)), `expected an error matching ${re}, got: ${JSON.stringify(found)}`);
};

test("the Gastronòmicament example (gment_restaurant) is valid", () => {
  assert.deepEqual(errors(example), []);
});

test("type name: 20 characters pass, 21 are refused (WordPress would cut it)", () => {
  const ok = base();
  ok.name = "gment_" + "r".repeat(14);
  assert.equal(ok.name.length, 20);
  assert.deepEqual(errors(ok), []);
  const long = base();
  long.name = "gment_" + "r".repeat(15);
  hasError(long, /longer than 20 characters \(21\)/);
});

test("taxonomy name: 32 characters pass, 33 are refused", () => {
  const ok = base();
  ok.taxonomies[0].name = "gment_" + "c".repeat(26);
  assert.equal(ok.taxonomies[0].name.length, 32);
  assert.deepEqual(errors(ok), []);
  const long = base();
  long.taxonomies[0].name = "gment_" + "c".repeat(27);
  hasError(long, /longer than 32 characters \(33\)/);
});

test("prefix: Estrategia Web's eweb_ and WordPress's wp_ are refused; every name must start with the prefix", () => {
  for (const prefix of ["eweb_", "wp_", "estrategia_web_", "ew_"]) {
    const def = base();
    def.prefix = prefix;
    assert.ok(errors(def).length > 0, prefix + " should be refused");
  }
  const own = base();
  own.prefix = "eweb_";
  own.name = "eweb_restaurant";
  hasError(own, /reserved/);
  const noPrefix = base();
  noPrefix.name = "restaurant";
  hasError(noPrefix, /must start with the prefix “gment_”/);
  const field = base();
  field.fields[0].name = "phone";
  hasError(field, /fields\[1\]\.name “phone” must start with the prefix/);
  const tax = base();
  tax.taxonomies[0].name = "cuisine";
  hasError(tax, /taxonomies\[1\]\.name “cuisine” must start with the prefix/);
  const bare = base();
  bare.name = "gment_";
  hasError(bare, /must start with the prefix/);
});

test("a typo in a key is an error, not ignored", () => {
  const def = base();
  def.fields[1].requird = true;
  hasError(def, /Unknown key “fields\[2\]\.requird”/);
  const top = base();
  top.label = "x";
  hasError(top, /Unknown key “label”/);
});

test("field rules: select, relation, number, date, boolean, image, duplicates, wpml", () => {
  const cases = [
    [(d) => delete d.fields[2].options, /a select needs “options”/],
    [(d) => (d.fields[2].default = "€€€€"), /default must be the value of one of the options/],
    [(d) => d.fields[2].options.push("€"), /two options have the same value/],
    [(d) => d.fields.push({ name: "gment_chef", type: "relation", label: "Chef" }), /a relation needs “post_type”/],
    [(d) => d.fields.push({ name: "gment_chef", type: "relation", label: "Chef", post_type: "gment_chef", default: 3 }), /a relation cannot have a default/],
    [(d) => d.fields.push({ name: "gment_seats", type: "number", label: "Seats", min: 10, max: 5 }), /min is greater than max/],
    [(d) => d.fields.push({ name: "gment_seats", type: "number", label: "Seats", integer: true, default: 2.5 }), /default must be a number/],
    [(d) => d.fields.push({ name: "gment_seats", type: "number", label: "Seats", max: 100, default: 101 }), /default must be a number within min and max/],
    [(d) => d.fields.push({ name: "gment_opened", type: "date", label: "Opened", default: "2026-02-30" }), /YYYY-MM-DD/],
    [(d) => d.fields.push({ name: "gment_terrace", type: "boolean", label: "Terrace", required: true }), /a boolean cannot be required/],
    [(d) => d.fields.push({ name: "gment_logo", type: "image", label: "Logo", default: 5 }), /an image cannot have a default/],
    [(d) => d.fields.push({ name: "gment_phone", type: "text", label: "Again" }), /declared twice/],
    [(d) => (d.fields[0].wpml = "duplicate"), /wpml must be one of: copy, translate, ignore/],
    [(d) => (d.fields[0].type = "gallery"), /type must be one of/],
    [(d) => (d.fields[0].options = ["a"]), /options is only for fields of type “select”/],
    [(d) => (d.fields[0].label = { catalan: "Telèfon" }), /label is required/],
    [(d) => (d.labels = { singular: "Restaurant" }), /labels\.plural is required/],
    [(d) => (d.slug = "/restaurants/"), /slug must be a URL path/],
    [(d) => (d.slug = { ca: "restaurants", es: "Restaurantes" }), /slug must be a URL path/],
    [(d) => (d.slug = { ca: "restaurants", es: "cafès" }), /slug must be a URL path/, "ASCII only: a «è» would be a percent-encoded URL"],
    [(d) => (d.slug = { catalan: "restaurants" }), /slug must be a URL path/],
    [(d) => (d.slug = {}), /slug must be a URL path/],
    [(d) => (d.taxonomies[0].slug = { ca: "cuina", es: "co_cina" }), /taxonomies\[1\]\.slug must be a URL path/],
    [(d) => (d.supports = ["title", "editr"]), /unknown value “editr”/],
    [(d) => (d.icon = "food"), /Dashicons/],
    [(d) => (d.fields[0].true_label = "Yes"), /true_label is only for fields of type “boolean”/],
    [(d) => d.fields.push({ name: "gment_terrace", type: "boolean", label: "Terrace", false_label: 0 }), /false_label must be a string/],
  ];
  for (const [change, re] of cases) {
    const def = base();
    change(def);
    hasError(def, re);
  }
  // And what IS allowed: a nested slug, a number within range, a relation to two types.
  const ok = base();
  ok.slug = "carta/restaurants";
  assert.deepEqual(errors({ ...base(), slug: { ca: "carta/restaurants", es_ES: "carta/restaurantes" } }), [], "a slug per locale, nested");
  ok.fields.push({ name: "gment_seats", type: "number", label: "Seats", integer: true, min: 0, max: 500, default: 40 });
  ok.fields.push({ name: "gment_related", type: "relation", label: "Related", post_type: ["gment_restaurant", "post"] });
  ok.fields.push({ name: "gment_terrace", type: "boolean", label: "Terrace", default: true, true_label: { ca: "Amb terrassa", es: "Con terraza" }, false_label: "" });
  assert.deepEqual(errors(ok), []);
});

test("repeater and time (24-11-2026): the Llar d'Estels example is valid, and what a repeater may not say", () => {
  const esquela = JSON.parse(fs.readFileSync(path.join(MODULE, "examples", "llest_esquela.json"), "utf8"));
  assert.deepEqual(errors(esquela), [], "examples/llest_esquela.json");
  const acts = () => structuredClone(esquela.fields[0]);
  const withField = (f) => ({ ...base(), fields: [f] });
  const cases = [
    [{ ...acts(), fields: [] }, /a repeater needs “fields”, a non-empty list/],
    [(() => { const f = acts(); delete f.fields; return f; })(), /a repeater needs “fields”/],
    [{ ...acts(), default: "[]" }, /a repeater cannot have a default/],
    [{ ...acts(), min: 3, max: 2 }, /min is greater than max/],
    [{ ...acts(), min: 1.5 }, /min must be a whole number of rows/],
    [{ ...acts(), max: 0 }, /max must be at least 1/],
    [{ ...acts(), item_format: "{tipus} at {where}" }, /item_format: “\{where\}” is not one of its subfields/],
    [{ ...acts(), item_label: "" }, /item_label must be a string/],
    [{ ...acts(), integer: true }, /integer is only for fields of type “number”/],
    [{ ...acts(), fields: [...acts().fields, { name: "dia", type: "date", label: "Again" }] }, /the subfield “dia” is declared twice/],
    [{ ...acts(), fields: [{ name: "Dia", type: "date", label: "D" }] }, /fields\[1\]\.name must be lowercase letters/],
    [{ ...acts(), fields: [{ name: "x".repeat(33), type: "text", label: "D" }] }, /at most 32 characters/],
    [{ ...acts(), fields: [{ name: "photo", type: "image", label: "P" }] }, /fields\[1\]\.type must be one of: text, textarea, number, date, time, select, url, email, tel/],
    [{ ...acts(), fields: [{ name: "kind", type: "select", label: "K" }] }, /a select needs “options”/],
    [{ ...acts(), fields: [{ name: "kind", type: "text", label: "K", options: ["a"] }] }, /options is only for fields of type “select”/],
    [{ ...acts(), fields: [{ name: "kind", type: "text", label: "K", requird: true }] }, /Unknown key “fields\[1\]\.fields\[1\]\.requird”/],
    [{ ...acts(), fields: [{ name: "kind", type: "text" }] }, /fields\[1\]\.label is required/],
    [{ name: "gment_photos", type: "text", label: "P", fields: [] }, /fields is only for fields of type “repeater”/],
    [{ name: "gment_photos", type: "text", label: "P", item_format: "{a}" }, /item_format is only for fields of type “repeater”/],
    [{ name: "gment_photos", type: "text", label: "P", max: 3 }, /max is only for fields of type “number, repeater”/],
    [{ name: "gment_opens", type: "time", label: "Opens", default: "9:00" }, /default must be a time as HH:MM/],
  ];
  for (const [field, re] of cases) {
    const def = withField(field.name.startsWith("llest_") ? { ...field, name: "gment_actes" } : field);
    hasError(def, re);
  }
  assert.deepEqual(errors(withField({ name: "gment_opens", type: "time", label: "Opens", default: "09:00", required: true })), [], "a time field with its default");
  assert.deepEqual(errors(withField({ ...acts(), name: "gment_actes", required: true, min: 1, item_format: { ca: "{tipus}: {dia}", es: "{tipus}, {dia}" } })), [], "required, min, a format per language");
});

test("not a JSON object: one clear error", () => {
  assert.deepEqual(errors([1, 2]), ["The file is not a JSON object."]);
});

test("across files: the same type twice, the same taxonomy twice, a reference to an undeclared taxonomy", () => {
  const recipe = { prefix: "gment_", name: "gment_recipe", labels: { singular: "Recipe", plural: "Recipes" }, taxonomies: ["gment_cuisine", "category"] };
  assert.deepEqual(php("check-all", { "a.json": example, "b.json": recipe }), {}, "a reference to a taxonomy declared in another file, and category, are fine");
  const out = php("check-all", { "a.json": example, "b.json": example, "c.json": { ...recipe, taxonomies: ["gment_wine_region"] } });
  assert.match(out["b.json"].join(" "), /type “gment_restaurant” is already declared in a\.json/);
  assert.match(out["b.json"].join(" "), /name “gment_cuisine” is already declared in a\.json/);
  assert.match(out["c.json"].join(" "), /taxonomy “gment_wine_region” is not declared/);
  assert.equal(out["a.json"], undefined, "the first one keeps its name");
  // Slugs: a URL per type and language. The example has restaurants/cuina in ca and restaurantes/cocina in es.
  const bar = (slug) => ({ prefix: "gment_", name: "gment_bar", slug, labels: { singular: "Bar", plural: "Bars" } });
  assert.deepEqual(php("check-all", { "a.json": example, "b.json": bar({ ca: "bars", es: "restaurants" }) }), {}, "«restaurants» in es (bar) and in ca (restaurant) are different URLs");
  const sameEs = php("check-all", { "a.json": example, "b.json": bar({ ca: "bars", es: "restaurantes" }) });
  assert.match(sameEs["b.json"].join(" "), /slug “restaurantes” \(language “es”\) is already the URL of “gment_restaurant” in a\.json/);
  const plain = php("check-all", { "a.json": example, "b.json": bar("cuina") });
  assert.equal(plain["b.json"].length, 1, "a plain slug clashes in ca (the taxonomy's cuina) and is reported once: " + JSON.stringify(plain));
  assert.match(plain["b.json"][0], /“cuina” \(language “ca”\) is already the URL of “gment_cuisine”/);
  const own = php("check-all", { "a.json": { ...example, taxonomies: [{ ...example.taxonomies[0], slug: { ca: "restaurants", es: "cocina" } }] } });
  assert.match(own["a.json"].join(" "), /“restaurants” \(language “ca”\) is already the URL of “gment_restaurant”/, "a type and its own taxonomy");
  const derived = php("check-all", { "a.json": { prefix: "gment_", name: "gment_wine", labels: { singular: "W", plural: "W" } }, "b.json": bar("wine") });
  assert.match(derived["b.json"].join(" "), /“wine” .* “gment_wine”/, "the default slug (name without prefix) counts too");
  const clash = php("check-all", { "a.json": example, "b.json": { ...recipe, fields: [{ name: "gment_phone", type: "tel", label: "Phone", wpml: "translate" }] } });
  assert.match(clash["b.json"].join(" "), /“gment_phone” has wpml “translate” here and “copy” in a\.json/);
});

test("normalize: the defaults, WPML per field type, and custom-fields added when there are fields", () => {
  const n = php("normalize", { prefix: "gment_", name: "gment_wine_cellar", labels: { singular: "Winery", plural: "Wineries" }, supports: ["title"], fields: [{ name: "gment_notes", type: "textarea", label: "Notes" }, { name: "gment_founded", type: "number", label: "Founded", integer: true }, { name: "gment_logo", type: "image", label: "Logo" }] });
  assert.equal(n.slug, "wine-cellar");
  assert.deepEqual(n.supports, ["title", "custom-fields"]);
  assert.equal(n.wpml, "display-as-translated", "default since 16-10-2026: a list must not go empty in an untranslated language");
  assert.equal(n.has_archive, true);
  assert.deepEqual(n.fields.map((f) => [f.name, f.meta_type, f.wpml, f.default]), [
    ["gment_notes", "string", "translate", ""],
    ["gment_founded", "integer", "copy", 0],
    ["gment_logo", "integer", "copy", 0],
  ]);
  const esquela = php("normalize", JSON.parse(fs.readFileSync(path.join(MODULE, "examples", "llest_esquela.json"), "utf8")));
  const acts = esquela.fields[0];
  assert.deepEqual([acts.meta_type, acts.wpml, acts.default, acts.max, acts.min], ["string", "translate", "", 10, null], "a repeater: JSON text, translate (it has a text subfield; the rest is copied by Wpml::sync()), no default");
  assert.deepEqual(acts.fields.map((s) => [s.name, s.type, s.required]), [["tipus", "select", true], ["dia", "date", true], ["hora", "time", false], ["fins", "time", false], ["lloc", "text", false]]);
  assert.deepEqual(acts.fields[0].options[3], { value: "Exèquies", label: { ca: "Exèquies", es: "Exequias" } }, "a subfield's options normalized like a select's");
  const noText = php("normalize", { prefix: "gment_", name: "gment_x", labels: { singular: "X", plural: "X" }, fields: [{ name: "gment_times", type: "repeater", label: "T", fields: [{ name: "at", type: "time", label: "At" }] }, { name: "gment_opens", type: "time", label: "O" }] });
  assert.deepEqual(noText.fields.map((f) => f.wpml), ["copy", "copy"], "no text subfield: copied whole by WPML; a time is copied");
  const ex = php("normalize", example);
  assert.equal(ex.taxonomies[0].hierarchical, true);
  assert.deepEqual(ex.fields[2].options[0], { value: "€", label: { ca: "€ — econòmic", es: "€ — económico", en: "€ — budget" } });
});

test("labels by locale: exact, then language, then en, then the first one", () => {
  const text = { ca: "Restaurant (ca)", es_ES: "Restaurante", en: "Restaurant" };
  assert.equal(php("text", { text, locale: "es_ES" }), "Restaurante");
  assert.equal(php("text", { text, locale: "ca_ES" }), "Restaurant (ca)");
  assert.equal(php("text", { text, locale: "de_DE" }), "Restaurant");
  assert.equal(php("text", { text: { fr: "Restaurant (fr)", it: "Ristorante" }, locale: "de_DE" }), "Restaurant (fr)");
  assert.equal(php("text", { text: "Plain", locale: "ca" }), "Plain");
});

test("content-types.schema.json says the same as the PHP validator (no drift)", () => {
  const lists = php("lists");
  const keys = (o) => Object.keys(o).sort();
  assert.deepEqual(keys(schema.properties), [...lists.type_keys].sort(), "type keys");
  assert.deepEqual(keys(schema.$defs.taxonomy.properties), [...lists.taxonomy_keys].sort(), "taxonomy keys");
  assert.deepEqual(keys(schema.$defs.field.properties), [...lists.field_keys].sort(), "field keys");
  assert.deepEqual(keys(schema.$defs.labels.properties), [...lists.label_keys].sort(), "label keys (a taxonomy's)");
  assert.deepEqual(keys(schema.$defs.typeLabels.properties), [...lists.type_label_keys].sort(), "label keys (a type's, with the optional ones)");
  assert.deepEqual(schema.$defs.typeLabels.required, lists.label_keys, "a type's required labels");
  assert.deepEqual(schema.$defs.field.properties.type.enum, lists.field_types, "field types");
  assert.deepEqual(schema.properties.supports.items.enum, lists.supports, "supports");
  assert.deepEqual(schema.$defs.field.properties.wpml.enum, lists.field_wpml, "field wpml");
  assert.deepEqual(schema.$defs.typeWpml.enum, lists.type_wpml, "type wpml");
  assert.deepEqual([...schema.then.properties.prefix.not.enum].sort(), [...lists.reserved].sort(), "reserved prefixes (refused unless the definition comes from a template)");
  assert.deepEqual(schema.if, { not: { required: ["template"] } });
  assert.equal(schema.properties.name.maxLength, lists.max_type);
  assert.equal(schema.$defs.taxonomy.properties.name.maxLength, lists.max_taxonomy);
  assert.equal(schema.$defs.field.properties.name.maxLength, lists.max_field);
  assert.equal(schema.additionalProperties, false);
  assert.equal(schema.$defs.field.additionalProperties, false);
  // A repeater's subfields (24-11-2026).
  assert.deepEqual(keys(schema.$defs.subfield.properties), [...lists.subfield_keys].sort(), "subfield keys");
  assert.deepEqual(schema.$defs.subfield.properties.type.enum, lists.subfield_types, "subfield types");
  assert.equal(schema.$defs.subfield.properties.name.maxLength, lists.max_subfield);
  assert.equal(schema.$defs.subfield.additionalProperties, false);
  assert.deepEqual(schema.$defs.field.properties.fields.items, { $ref: "#/$defs/subfield" });
});

// 2.22.0 (issue #35): «adopt» — what already exists without prefix (Gastronòmicament).
// Seen red: with the `! $adopt &&` out of check_name(), «adopt» still failed on the prefix.
const adopted = () => ({
  prefix: "gment_",
  adopt: true,
  name: "restaurant",
  slug: "restaurant",
  labels: { singular: "Restaurant", plural: "Restaurants" },
  taxonomies: [
    "category",
    { adopt: true, name: "concurs_receptes_mossegades", slug: "concurs-receptes-mossegades", labels: { singular: "Concurs", plural: "Concursos" } },
  ],
  fields: [
    { adopt: true, name: "direccio", type: "text", label: "Adreça" },
    { adopt: true, name: "_wp_geo_latitude", type: "text", label: "Latitud" },
    { name: "gment_nou", type: "text", label: "Nou" },
  ],
});

test("adopt: a type, taxonomy and fields without prefix are valid and keep their exact names", () => {
  assert.deepEqual(errors(adopted()), []);
  const n = php("normalize", adopted());
  assert.equal(n.name, "restaurant");
  assert.equal(n.slug, "restaurant");
  assert.equal(n.taxonomies[1].name, "concurs_receptes_mossegades");
  assert.equal(n.taxonomies[1].slug, "concurs-receptes-mossegades");
  assert.deepEqual(n.fields.map((f) => f.name), ["direccio", "_wp_geo_latitude", "gment_nou"]);
});

test("adopt: without the marker the prefix is still required, and «_» only opens an adopted key", () => {
  const t = adopted();
  delete t.adopt;
  hasError(t, /“restaurant” must start with the prefix “gment_”/);
  const tax = adopted();
  delete tax.taxonomies[1].adopt;
  hasError(tax, /“concurs_receptes_mossegades” must start with the prefix/);
  const f = adopted();
  delete f.fields[0].adopt;
  hasError(f, /“direccio” must start with the prefix/);
  const u = adopted();
  delete u.fields[1].adopt;
  hasError(u, /fields\[2\]\.name must be lowercase/);
});

test("adopt: needs the current slug, must be a boolean, and does not open the reserved prefixes", () => {
  const a = adopted();
  delete a.slug;
  hasError(a, /“slug” is required with “adopt”/);
  const b = adopted();
  delete b.taxonomies[1].slug;
  hasError(b, /taxonomies\[2\]\.slug is required with “adopt”/);
  const c = adopted();
  c.fields[0].adopt = "yes";
  hasError(c, /fields\[1\]\.adopt must be true or false/);
  const d = adopted();
  d.fields[0].name = "eweb_direccio";
  hasError(d, /reserved prefix/);
});
