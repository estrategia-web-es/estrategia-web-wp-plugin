// NIVEL: 1 — no browser or emulator. Every PHP file that ships in the package has the direct-file-access protection where Plugin Check looks for it.
//
// Why (2.29.0, 08-12-2026): the release stopped at Plugin Check with
// `missing_direct_file_access_protection` on modules/banners/module.php. The
// file HAD `defined( 'ABSPATH' ) || exit;`, but on line 52, and Plugin Check's
// Direct_File_Access_Check only looks at the first 50 lines (it reads
// `array_slice( $lines, 0, 50 )`). Adding one line to the header pushed it out.
//
// Same criterion as Plugin Check (WordPress/plugin-check,
// Direct_File_Access_Check.php, regex fallback):
//  - comments are stripped from the first 50 lines, then one of these must match:
//    `defined( 'ABSPATH'|'WPINC' ) || exit|die ...;`  or
//    `if ( ! defined( 'ABSPATH'|'WPINC' ) ) { | exit | die` (named argument
//    `constant_name:` accepted too).
//  - Exceptions it also makes, imitated here:
//      · uninstall.php (it has its own check);
//      · files that only declare classes/interfaces/traits (plus namespace/use).
//  NOT imitated (Plugin Check does it with a PHP parser, which we do not have
//  here, so this test is stricter and a file that only Plugin Check would
//  exempt gets flagged — put the protection in it): files that return a plain
//  array/asset manifest, `if ( class_exists(...) )` wrappers and `require`
//  following. The compiled languages/*.l10n.php return an array.
//  Packaged files = `git ls-files` minus `export-ignore` of .gitattributes.
import { test } from "node:test";
import assert from "node:assert/strict";
import fs from "node:fs";
import { execFileSync } from "node:child_process";

const LIMIT = 50;
const CONST = "(?:constant_name\\s*:\\s*)?['\"](?:ABSPATH|WPINC)['\"]";
const PATTERNS = [
  new RegExp(`defined\\s*\\(\\s*${CONST}\\s*\\)\\s*(?:\\|\\||or)\\s*(?:exit|die)\\s*(?:\\([^)]*\\))?\\s*;`, "i"),
  new RegExp(`if\\s*\\(\\s*!\\s*defined\\s*\\(\\s*${CONST}\\s*\\)\\s*\\)\\s*(?:\\{|exit|die)`, "i"),
];

export function stripComments(code) {
  return code.replace(/\/\*[\s\S]*?\*\//g, "").replace(/\/\/.*$/gm, "").replace(/^\s*#.*$/gm, "");
}

export function hasProtection(contents) {
  const first = contents.split("\n").slice(0, LIMIT).join("\n");
  const clean = stripComments(first);
  return PATTERNS.some((re) => re.test(clean));
}

// Only namespace / use / class / interface / trait / enum declarations at the top level.
export function onlyDeclares(contents) {
  const code = stripComments(contents).replace(/^\s*<\?php/, "").replace(/\?>\s*$/, "");
  let i = 0;
  let sawDecl = false;
  const n = code.length;
  const skipWs = () => { while (i < n && /\s/.test(code[i])) i++; };
  const skipBlock = () => {
    // at "{": skip balanced braces, ignoring strings
    let depth = 0;
    while (i < n) {
      const c = code[i];
      if (c === "'" || c === '"') {
        const q = c; i++;
        while (i < n && code[i] !== q) { if (code[i] === "\\") i++; i++; }
      } else if (c === "{") depth++;
      else if (c === "}") { depth--; if (depth === 0) { i++; return; } }
      i++;
    }
  };
  while (true) {
    skipWs();
    if (i >= n) return sawDecl;
    const rest = code.slice(i);
    let m;
    if ((m = /^declare\s*\([^)]*\)\s*;/.exec(rest)) || (m = /^(?:namespace\s+[\w\\]*|use\s+[^;{]*)\s*;/.exec(rest))) { i += m[0].length; continue; }
    if ((m = /^namespace\s+[\w\\]*\s*\{/.exec(rest))) { i += m[0].length - 1; skipBlock(); continue; }
    if ((m = /^(?:(?:abstract|final|readonly)\s+)*(?:class|interface|trait|enum)\s+\w+[^{;]*\{/.exec(rest))) {
      i += m[0].length - 1; skipBlock(); sawDecl = true; continue;
    }
    return false;
  }
}

export function packagedPhp() {
  // `git archive` is what packs the zip and honours export-ignore (a directory
  // rule does not reach its contents in `git check-attr`, so ask archive itself).
  // Includes the working tree's tracked files: use the index tree.
  const tree = execFileSync("git", ["write-tree"], { encoding: "utf8" }).trim();
  const tar = execFileSync("git", ["archive", "--format=tar", tree], { maxBuffer: 1 << 30 });
  const list = execFileSync("tar", ["-t"], { input: tar, encoding: "utf8", maxBuffer: 1 << 28 });
  return list.split("\n").filter((f) => f.endsWith(".php"));
}

test("the matcher accepts and rejects what Plugin Check does", () => {
  assert.ok(hasProtection("<?php\ndefined( 'ABSPATH' ) || exit;\n"));
  assert.ok(hasProtection("<?php\ndefined( \"WPINC\" ) or die;\n"));
  assert.ok(hasProtection("<?php\nif ( ! defined( 'ABSPATH' ) ) {\n\texit;\n}\n"));
  assert.ok(!hasProtection("<?php\n// defined( 'ABSPATH' ) || exit;\n"));
  assert.ok(!hasProtection("<?php\n" + "\n".repeat(50) + "defined( 'ABSPATH' ) || exit;\n"), "line 52 is out of range");
  assert.ok(hasProtection("<?php\n" + "\n".repeat(47) + "defined( 'ABSPATH' ) || exit;\n"), "line 49 is in range");
  assert.ok(onlyDeclares("<?php\nnamespace A;\nuse B\\C;\nfinal class X { function f() { return '}'; } }\n"));
  assert.ok(!onlyDeclares("<?php\nnamespace A;\nadd_action( 'init', 'x' );\nclass X {}\n"));
  assert.ok(!onlyDeclares("<?php\nreturn array();\n"));
});

test("every packaged PHP file has the direct-access protection in its first 50 lines (as Plugin Check)", () => {
  const bad = [];
  for (const f of packagedPhp()) {
    if (f === "uninstall.php") continue;
    // Compiled translations (tools/i18n.mjs): a bare `return array(...)`. Plugin Check
    // exempts files that only return an array; we cannot parse PHP, so they are named.
    if (/^languages\/[^/]+\.l10n\.php$/.test(f)) continue;
    const contents = fs.readFileSync(f, "utf8");
    if (hasProtection(contents)) continue;
    if (onlyDeclares(contents)) continue;
    bad.push(f);
  }
  assert.deepEqual(bad, [], "put `defined( 'ABSPATH' ) || exit;` right after `namespace` and before the long header (see modules/banners/module.php)");
});
