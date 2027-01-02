// NIVEL: 1 — no browser or emulator. The pure part of the data recipient registry (modules/consent/includes/class-recipient-registry.php) with the machine's PHP: what counts as a host name, as the site's own and as covered by a declared domain, the comparison of declared and measured, and the cap.
//
// If there is no `php` on the PATH, the test FAILS (it is not skipped).
//
// Seen red (01-01-2027): with covers() as a plain str_ends_with( $host, $domain ),
// «notgoogle.com» counted as google.com (the covers and compare tests).
import { test } from "node:test";
import assert from "node:assert/strict";
import { spawnSync } from "node:child_process";
import path from "node:path";

const r = spawnSync("php", [path.join(import.meta.dirname, "php", "recipients.php")], { encoding: "utf8" });
const out = r.status === 0 ? JSON.parse(r.stdout) : null;
const ok = () => assert.ok(out, "php did not run: " + (r.error?.message || r.stderr || r.stdout));

test("clean_host(): DNS names with a dot only", () => {
  ok();
  assert.deepEqual(out.clean, ["fonts.gstatic.com", "xn--caf-dma.es", "", "", "", "", "", "", "", ""]);
});

test("is_own() and covers(): www and subdomains, never a plain suffix", () => {
  ok();
  assert.deepEqual(out.own, [true, true, false, false]);
  assert.deepEqual(out.covers, [true, true, false]);
});

test("declared and measured: ids merged, incomplete items dropped, undeclared left over", () => {
  ok();
  assert.deepEqual(Object.keys(out.declared), ["g"]);
  assert.deepEqual(out.declared.g.domains, ["google.com", "gstatic.com"]);
  assert.equal(out.declared.g.location, "US");
  assert.deepEqual(out.measured, ["www.google.com"]);
  assert.deepEqual(out.undeclared, ["notgoogle.com"]);
});

test("merge_seen(): own and invalid hosts dropped, capped at 200 but known ones still dated", () => {
  ok();
  assert.deepEqual(out.merged, ["a.com"]);
  assert.deepEqual(out.cap, [200, false, 9]);
});
