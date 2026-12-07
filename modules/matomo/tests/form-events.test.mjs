// NIVEL: 1 — no browser, no WordPress. The Matomo template (assets/matomo.js) run in a node:vm sandbox with a fake document: what reaches _paq when a form says it was sent.
//
// Form events (2.28.0): header of includes/class-matomo.php, «Form events».
// What is tested is the JS the PHP prints (script() only swaps the __TOKENS__
// with strtr), so the tokens are swapped here the same way.
//
// Seen red (07-12-2026): with the listener removed from matomo.js (cases 1
// and 2 fail: no trackEvent) and with the event name misspelled in the
// listener (same).
//
// How to maintain: a change in what the event sends (category, action, name)
// changes the expected array here AND the goal of every site that counts it
// (España Coopera, site 90: «Event category is Formularios»). The trap: the
// template's header comment is stripped by PHP (template()); here too, or the
// vm would run the same code anyway — it is a comment — but keep it in step.
import { test } from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import vm from "node:vm";

const SRC = readFileSync(new URL("../assets/matomo.js", import.meta.url), "utf8")
  .replace(/^\/\*[\s\S]*?\*\/\n/, "")
  .replaceAll("__FIRST__", "_paq.push(['disableCookies']);")
  .replaceAll("__URL__", JSON.stringify("https://stats.ejemplo.test/"))
  .replaceAll("__SITE_ID__", JSON.stringify("7"));

/** Runs the template once; returns the _paq array and a way to fire document events. */
function run() {
  const listeners = {};
  const script = { parentNode: { insertBefore() {} } };
  const document = {
    addEventListener: (type, fn) => (listeners[type] ||= []).push(fn),
    createElement: () => ({}),
    getElementsByTagName: () => [script],
  };
  const window = {};
  const ctx = vm.createContext({ window, document });
  vm.runInContext(SRC, ctx);
  const fire = (type, detail) => (listeners[type] || []).forEach((fn) => fn({ detail }));
  return { paq: window._paq, fire };
}
// JSON round trip: the vm's arrays are from another realm and deepEqual would refuse them.
const events = (paq) => JSON.parse(JSON.stringify(paq.filter((c) => c[0] === "trackEvent")));

test("1. a form sent with JavaScript becomes the event Formularios / Enviado / <form id>", () => {
  const { paq, fire } = run();
  assert.deepEqual(events(paq), []);
  fire("estrategia-web:form-sent", { form: "estrategia-web-form-contacto" });
  assert.deepEqual(events(paq), [["trackEvent", "Formularios", "Enviado", "estrategia-web-form-contacto"]]);
});

test("2. the no-JS return (detail.returned) counts the same, once per event", () => {
  const { paq, fire } = run();
  fire("estrategia-web:form-sent", { form: "f1", returned: true });
  fire("estrategia-web:form-sent", { form: "f2" });
  assert.deepEqual(events(paq).map((e) => e[3]), ["f1", "f2"]);
});

test("3. without a form id it still counts, with a visible placeholder; other events count nothing", () => {
  const { paq, fire } = run();
  fire("estrategia-web:form-sent", undefined);
  fire("estrategia-web:consent", { accepted: ["statistics"] });
  assert.deepEqual(events(paq), [["trackEvent", "Formularios", "Enviado", "(sin id)"]]);
});

test("4. the page view and the tracker setup are still there, page view first", () => {
  const { paq } = run();
  const names = JSON.parse(JSON.stringify(paq.map((c) => c[0]))); // the vm's arrays are from another realm
  assert.deepEqual(names.slice(0, 3), ["disableCookies", "trackPageView", "enableLinkTracking"]);
  assert.ok(names.includes("setTrackerUrl") && names.includes("setSiteId"));
});
