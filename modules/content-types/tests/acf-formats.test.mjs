// NIVEL: 1 — no browser, no emulator. The «gallery» and «group» field types and the «Ymd» date storage (includes/class-gallery.php, class-group.php, Schema::date_iso()), with the three formats ACF Pro leaves in the database as the starting point (issue #36): they are read as ACF sees them and, saved from the panel, come out in the same format. Existing data is declared with «adopt». With the machine's PHP (tests/php/acf-formats.php, which says what each WordPress shim does).
//
// If there is no `php` on the PATH the test FAILS (it is not skipped).
//
// THE THREE FORMATS (generic names):
//   gallery                    = a:2:{i:0;s:6:"120026";i:1;s:6:"120030";}
//   event_dates_start_date     = 20261126   (and …_end_date = 20261210)
//   related_entry              = 2, related_entry_0_related_item = 10000, …_1_… = 87387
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

const GALLERY = { name: "gallery", type: "gallery", label: "Gallery", adopt: true };
const ACF_GALLERY_TEXT = 'a:2:{i:0;s:6:"120026";i:1;s:6:"120030";}';
const BEGIN = { name: "event_dates_start_date", type: "date", label: "Start", storage: "Ymd" };
const DEF = {
  prefix: "demo_",
  name: "demo_place",
  labels: { singular: "Place", plural: "Places" },
  fields: [
    GALLERY,
    {
      name: "event_dates",
      type: "group",
      label: "Event dates",
      adopt: true,
      fields: [
        { name: "start_date", type: "date", label: "Start", storage: "Ymd" },
        { name: "end_date", type: "date", label: "End", storage: "Ymd" },
      ],
    },
    { name: "demo_phone", type: "tel", label: "Phone" },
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
      ["event_dates_start_date", "date", "Ymd", "event_dates"],
      ["event_dates_end_date", "date", "Ymd", "event_dates"],
      ["demo_phone", "tel", "Y-m-d", ""],
    ]
  );
  assert.equal(got[0].meta_type, "array");
});

test("group: the definition is valid with «adopt» names, and the prefix still counts for the rest", () => {
  assert.deepEqual(one("validate", DEF), []);
  const noAdopt = structuredClone(DEF);
  delete noAdopt.fields[0].adopt;
  delete noAdopt.fields[1].adopt;
  const errors = one("validate", noAdopt);
  assert.equal(errors.length, 2, errors.join(" | "));
  assert.ok(errors.every((e) => e.includes("must start with the prefix")));
});

test("group: refusals — a default, no subfields, a bad storage, a key too long for a meta", () => {
  const bad = (field) => one("validate", { ...DEF, fields: [field] }).join(" | ");
  const sub = { name: "d", type: "date", label: "D" };
  assert.match(bad({ name: "event_dates", type: "group", label: "G", adopt: true, default: "x", fields: [sub] }), /cannot have a default/);
  assert.match(bad({ name: "event_dates", type: "group", label: "G", adopt: true }), /needs “fields”/);
  assert.match(bad({ name: "event_dates", type: "group", label: "G", adopt: true, fields: [{ ...sub, storage: "d/m/Y" }] }), /storage/);
  assert.match(bad({ name: "g".repeat(40), type: "group", label: "G", adopt: true, fields: [{ name: "x".repeat(30), type: "text", label: "T" }] }), /longer than 64/);
  assert.match(bad({ name: "demo_d", type: "date", label: "D", storage: "d/m/Y" }), /storage must be one of/);
  assert.match(bad({ name: "demo_t", type: "text", label: "T", storage: "Ymd" }), /only for fields of type “date”/);
  assert.match(bad({ name: "gallery", type: "gallery", label: "G", adopt: true, default: [] }), /cannot have a default/);
  // A storage inside a repeater's subfield is not ACF's group: refused.
  assert.match(bad({ name: "demo_r", type: "repeater", label: "R", fields: [{ ...sub, storage: "Ymd" }] }), /storage|unknown/i);
  // «existing» was the first name of «adopt» (closed PR): it is not a key.
  assert.match(bad({ name: "gallery", type: "gallery", label: "G", existing: true }), /existing|unknown/i);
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
  const plain = { name: "demo_d", type: "date", label: "D" };
  assert.equal(one("sanitize", plain, "2026-11-26"), "2026-11-26", "default storage unchanged");
  assert.equal(one("sanitize", plain, "20261126"), "2026-11-26");
  assert.equal(one("format", plain, "2026-11-26", "content"), "D:2026-11-26|");
});

test("repeater, ACF's layout: NOT supported by the module's repeater (count + one meta per row)", () => {
  const entry = {
    name: "related_entry",
    type: "repeater",
    label: "Entries",
    adopt: true,
    fields: [{ name: "related_item", type: "text", label: "Item" }],
  };
  // What get_post_meta() gives for ACF's «related_entry» is the NUMBER OF ROWS (2); the rows live in
  // related_entry_0_related_item, …_1_…, other metas the repeater never reads. It stores and reads ONE
  // meta with JSON. So: no rows. Supporting it is another change (see class-repeater.php).
  assert.deepEqual(one("repeater_rows", entry, "2"), []);
  assert.deepEqual(one("repeater_rows", entry, 2), []);
  assert.deepEqual(one("repeater_rows", entry, '[{"related_item":"10000"},{"related_item":"87387"}]'), [{ related_item: "10000" }, { related_item: "87387" }], "its own JSON is read");
});
