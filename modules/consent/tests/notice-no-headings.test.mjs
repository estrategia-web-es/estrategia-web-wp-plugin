// NIVEL: 1 — no browser, no WordPress, no PHP: reads the module's templates as text. The consent notice must not print any heading (<h1>…<h6>).
//
// Why: the notice is printed on EVERY page, before the content. A heading in
// it becomes the first heading of each page for Google and the SEO tools.
// Baron Bamboo found it on llardestels.com (22-12-2026): the first <h2> of
// every page was «Galetes». The dialog keeps its accessible name through
// aria-labelledby="estrategia-web-consent-title", so the title is a <p> with
// that id (and tabindex="-1", which view.js focuses when the notice opens).
//
// How to maintain: a new template of this module that prints markup on the
// public pages goes into FILES. Styles target .estrategia-web-consent__title,
// never a tag. If a site really wants a heading there, that is a filter to
// add, not a change to the default.
//
// Seen red (22-12-2026): with the old <h2 id="estrategia-web-consent-title">
// in class-consent.php, both asserts failed.
import { test } from "node:test";
import assert from "node:assert/strict";
import fs from "node:fs";
import path from "node:path";

const MODULE = path.join(import.meta.dirname, "..");
const FILES = ["includes/class-consent.php", "blocks/consent/render.php"];

test("consent: the notice and the block print no heading", () => {
  for (const f of FILES) {
    const src = fs.readFileSync(path.join(MODULE, f), "utf8");
    const m = src.match(/<h[1-6][\s>][^\n]*/i);
    assert.ok(!m, `${f} prints a heading: ${m?.[0]}`);
  }
});

test("consent: the dialog's title keeps the id aria-labelledby points to, and stays focusable", () => {
  const src = fs.readFileSync(path.join(MODULE, "includes/class-consent.php"), "utf8");
  assert.ok(src.includes('aria-labelledby="estrategia-web-consent-title"'), "the dialog lost aria-labelledby");
  assert.ok(src.includes('<p id="estrategia-web-consent-title" class="estrategia-web-consent__title" tabindex="-1">'), "the title is not the <p> with its id and tabindex");
});
