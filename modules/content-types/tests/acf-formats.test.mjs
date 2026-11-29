// NIVEL: 1 — no browser, no emulator. The «gallery» and «group» field types and the «Ymd» date storage (includes/class-gallery.php, class-group.php, Schema::date_iso()), with the three formats ACF Pro left in gastronomicament.cat as the starting point (issue #36): they are read as ACF sees them and, saved from the panel, come out in the same format. With the machine's PHP (tests/php/acf-formats.php, which says what each WordPress shim does).
//
// If there is no `php` on the PATH the test FAILS (it is not skipped).
//
// THE THREE FORMATS (from the issue):
//   gallery                    = a:2:{i:0;s:6:"120026";i:1;s:6:"120030";}
//   home_date_home_begin_date  = 20261126   (and …_home_end_date = 20261210)
//   selected_post_entry        = 2, selected_post_entry_0_selected_post_item = 10000, …_1_… = 87387
// The third is NOT supported by the module's repeater: the last test says so
// with the data in hand (see the header of class-repeater.php and the PR).
import { test } from "node:test";
import assert from "node:assert/strict";
import { spawnSync } from "node:child_process";
import path from "node:path";

const HERE = import.meta.dirname;
const run = (cases) => {
  const r = spawnSync("php", [path.join(HERE, "php", "acf-formats.php")], { encoding: "utf8", input: JSON.stringify(cases) });
  assert.equal(r.status, 0, "php did not run: " + (r.error?.message || r.stderr || r.stdout));
  return JSON.parse(r.stdout);
};
const one = (fn, ...args) => run([{ fn, args }])[0];

const GALLERY = { name: "gallery", type: "gallery", label: "Gallery", existing: true };
const ACF_GALLERY_TEXT = 'a:2:{i:0;s:6:"120026";i:1;s:6:"120030";}';
const BEGIN = { name: "home_date_home_begin_date", type: "date", label: "Begin", storage: "Ymd" };
const DEF = {
  prefix: "gment_",
  name: "gment_restaurant",
  labels: { singular: "Restaurant", plural: "Restaurants" },
  fields: [
    GALLERY,
    {
      name: "home_date",
      type: "group",
      label: "Home date",
      existing: true,
      fields: [
        { name: "home_begin_date", type: "date", label: "Begin", storage: "Ymd" },
        { name: "home_end_date", type: "date", label: "End", storage: "Ymd" },
      ],
    },
    { name: "gment_phone", type: "tel", label: "Phone" },
  ],
};

test("gallery: the stored value is ACF's (an array of ID strings, serialized once)", () => {
  // get_post_meta() on ACF's row returns the unserialized array; saving the same IDs writes the same bytes.
  assert.equal(one("serialized", GALLERY, ["120026", "120030"]), ACF_GALLERY_TEXT);
  assert.deepEqual(one("sanitize", GALLERY, ["120026", "120030"]), ["120026", "120030"]);
});

test("gallery: from the panel (REST integers), the classic box (a «1, 2» text) or ACF's text: the same stored array, in order", () => {
  for (const sent of [[120026, 120030], "120026, 120030", ACF_GALLERY_TEXT]) {
    assert.deepEqual(one("sanitize", GALLERY, sent), ["120026", "120030"], JSON.stringify(sent));
  }
  assert.deepEqual(one("sanitize", GALLERY, [120030, 120026]), ["120030", "120026"], "the order the editor chose is kept");
});

test("gallery: what is not an image, a repeat or not an ID is dropped; empty is an empty array", () => {
  assert.deepEqual(one("sanitize", GALLERY, ["120026", "999", "120026", "abc", "-5", 0, "120030"]), ["120026", "120030"]);
  assert.deepEqual(one("sanitize", GALLERY, ""), []);
  assert.deepEqual(one("sanitize", GALLERY, null), []);
});

test("gallery: REST shows a list of integers, whatever is stored (array, ACF's text, an emptied \"\")", () => {
  assert.deepEqual(one("rest", GALLERY, ["120026", "120030"]), [120026, 120030]);
  assert.deepEqual(one("rest", GALLERY, ACF_GALLERY_TEXT), [120026, 120030]);
  assert.deepEqual(one("rest", GALLERY, ""), []);
  assert.deepEqual(one("ids", ACF_GALLERY_TEXT), [120026, 120030]);
});

test("gallery: the binding gives the IDs («id») and the first image's URL (url), nothing as text", () => {
  const stored = ["120026", "120030"];
  assert.equal(one("format", GALLERY, stored, "id"), "120026,120030");
  assert.equal(one("format", GALLERY, stored, "url", { size: "medium" }), "https://example.test/120026-medium.jpg");
  assert.equal(one("format", GALLERY, stored, "content"), "");
  assert.equal(one("format", GALLERY, [], "id"), "");
});

test("group: each subfield is a field named <group>_<subfield>, the group's meta keys in ACF", () => {
  const got = one("normalize", DEF);
  assert.deepEqual(
    got.map((f) => [f.name, f.type, f.storage, f.parent]),
    [
      ["gallery", "gallery", "Y-m-d", ""],
      ["home_date_home_begin_date", "date", "Ymd", "home_date"],
      ["home_date_home_end_date", "date", "Ymd", "home_date"],
      ["gment_phone", "tel", "Y-m-d", ""],
    ]
  );
  assert.equal(got[0].meta_type, "array");
});

test("group: the definition is valid with «existing» names, and the prefix still counts for the rest", () => {
  assert.deepEqual(one("validate", DEF), []);
  const noExisting = structuredClone(DEF);
  delete noExisting.fields[0].existing;
  delete noExisting.fields[1].existing;
  const errors = one("validate", noExisting);
  assert.equal(errors.length, 2, errors.join(" | "));
  assert.ok(errors.every((e) => e.includes("must start with the prefix")));
});

test("group: refusals — a default, no subfields, a bad storage, a key too long for a meta", () => {
  const bad = (field) => one("validate", { ...DEF, fields: [field] }).join(" | ");
  const sub = { name: "d", type: "date", label: "D" };
  assert.match(bad({ name: "home_date", type: "group", label: "G", existing: true, default: "x", fields: [sub] }), /cannot have a default/);
  assert.match(bad({ name: "home_date", type: "group", label: "G", existing: true }), /needs “fields”/);
  assert.match(bad({ name: "home_date", type: "group", label: "G", existing: true, fields: [{ ...sub, storage: "d/m/Y" }] }), /storage/);
  assert.match(bad({ name: "home_date", type: "group", label: "G", existing: true, fields: [{ name: "x".repeat(60), type: "text", label: "T" }] }), /longer than 64/);
  assert.match(bad({ name: "gment_d", type: "date", label: "D", storage: "d/m/Y" }), /storage must be one of/);
  assert.match(bad({ name: "gment_t", type: "text", label: "T", storage: "Ymd" }), /only for fields of type “date”/);
  assert.match(bad({ name: "gallery", type: "gallery", label: "G", existing: true, default: [] }), /cannot have a default/);
  // A storage inside a repeater's subfield is not ACF's group: refused.
  assert.match(bad({ name: "gment_r", type: "repeater", label: "R", fields: [{ ...sub, storage: "Ymd" }] }), /storage|unknown/i);
});

test("date «Ymd»: read as ACF stores it, shown as Y-m-d, saved back as Ymd", () => {
  assert.equal(one("rest", BEGIN, "20261126"), "2026-11-26", "REST/panel see Y-m-d");
  assert.equal(one("sanitize", BEGIN, "2026-11-26"), "20261126", "the panel sends Y-m-d, the meta gets 20261126");
  assert.equal(one("sanitize", BEGIN, "20261126"), "20261126", "saving a value already as stored is stable");
  assert.equal(one("sanitize", BEGIN, "2026-02-30"), "", "not a real day");
  assert.equal(one("sanitize", BEGIN, "26/11/2026"), "");
  assert.equal(one("sanitize", BEGIN, ""), "");
  assert.equal(one("rest", BEGIN, ""), "");
});

test("date «Ymd»: the binding formats it; a plain date (storage Y-m-d) reads both shapes", () => {
  assert.equal(one("format", BEGIN, "20261126", "content"), "D:2026-11-26|");
  assert.equal(one("format", BEGIN, "20261126", "content", { format: "d/m/Y" }), "D:2026-11-26|d/m/Y");
  const plain = { name: "gment_d", type: "date", label: "D" };
  assert.equal(one("sanitize", plain, "2026-11-26"), "2026-11-26", "default storage unchanged");
  assert.equal(one("sanitize", plain, "20261126"), "2026-11-26");
  assert.equal(one("format", plain, "2026-11-26", "content"), "D:2026-11-26|");
});

test("repeater, ACF's layout: NOT read by the module's repeater (count + one meta per row)", () => {
  const entry = {
    name: "selected_post_entry",
    type: "repeater",
    label: "Entries",
    fields: [{ name: "selected_post_item", type: "text", label: "Post" }],
  };
  // What get_post_meta() gives for ACF's «selected_post_entry» is the NUMBER OF ROWS (2); the rows live in
  // selected_post_entry_0_selected_post_item, …_1_…, other metas the repeater never reads. It stores and
  // reads ONE meta with JSON. So: no rows. The PR proposes the way (a «storage: acf» layout).
  assert.deepEqual(one("repeater_rows", entry, "2"), []);
  assert.deepEqual(one("repeater_rows", entry, 2), []);
  assert.deepEqual(one("repeater_rows", entry, '[{"selected_post_item":"10000"},{"selected_post_item":"87387"}]'), [{ selected_post_item: "10000" }, { selected_post_item: "87387" }], "its own JSON is read");
});
