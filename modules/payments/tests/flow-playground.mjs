// NIVEL: BANCO DE TRABAJO — not a test the runner discovers (no «.test.mjs»): the whole way of a payment as WordPress serves it, run BY HAND before a pull request that touches payments.
//
//     node tests/run.mjs --serve                          (in another terminal: the test WordPress)
//     node modules/payments/tests/flow-playground.mjs     4 cases, ~15 s
//
// WHY IT IS NOT IN THE BATTERY (David, 05-12-2026, third case of «OVER THE BUDGET…» in
// tests/test-budget.test.mjs): as a level 2 file it took the budget to 59 of 58, and the budget is
// not raised. Every DECISION it relied on went to level 1 (pure.test.mjs: amount_problem,
// payment_row, landing, paid_markers, can_move, Stripe's signature and events), so what is left here
// only exists with WordPress: forms' submit endpoint asking the module through its two filters, the
// guarded UPDATE that lets only one notice win, the «go» and «return» redirects, the fake provider's
// page on template_redirect, Notifier::send_event() from the stored submission and the admin list.
// Who runs it: whoever touches modules/payments or the forms filters it hooks into, and says in the
// pull request that it passed. It exits 1 if a case fails.
//
// With the FAKE provider (includes/class-fake.php; ESTRATEGIA_WEB_PAYMENTS_FAKE is defined in
// tests/wp/estrategia-web-test-env.php) and without a browser: every request is crafted, as the
// visitor's browser would make it. The module is off by default, so EVERY request here carries
// ?ew-test-modules=site,forms,payments (tests/wp/estrategia-web-site-test.php): nothing is saved
// to the module list, and the other files keep seeing it off.
//
// How to maintain: a new case of the flow is a new test here, with the minimum requests (each one
// costs ~1,3 s). What Stripe itself answers is not tested here (no internet in the test
// WordPress): that is the first real run in test mode, written in the pull request.
// Seen red (04-12-2026): with «always» on the team notice firing on «paid» too, the paid case found
// two emails; with Store::move() not guarded by the state, «Pay, and the notice arrives twice» sent
// the thanks twice.
import { test, before } from "node:test";
import assert from "node:assert/strict";
import { BASE, seed, loadForm, state, waitMinTime } from "../../forms/tests/lib.mjs";
import { adminSession } from "../../../tests/lib.mjs";

const MODS = "ew-test-modules=site,forms,payments";
const withMods = (url) => url + (url.includes("?") ? "&" : "?") + MODS;
const TEAM = "equipo@ejemplo.test";
const NAME = "Ana Pérez " + Date.now().toString(36); // This run's rows in the list, whatever earlier runs left.

const FORM = `<!-- wp:estrategia-web-forms/form {"formId":"aportacion","title":"Aportación","payment":true,"paymentProvider":"fake","paymentAmountField":"importe","paymentOtherField":"otra_cantidad","paymentConceptPrefix":"Aportación","paymentConceptField":"nombre","paymentEmailField":"email","paymentMin":1,"paymentMax":500} -->
<!-- wp:estrategia-web-forms/select {"label":"Importe","name":"importe","required":true,"options":"1 €\\n5 €\\nOtra cantidad"} /-->
<!-- wp:estrategia-web-forms/text {"label":"Otra cantidad","name":"otra_cantidad"} /-->
<!-- wp:estrategia-web-forms/text {"label":"Nombre","name":"nombre","required":true} /-->
<!-- wp:estrategia-web-forms/email {"label":"Correo","name":"email","required":true} /-->
<!-- wp:estrategia-web-forms/submit {"text":"Aportar"} /-->
<!-- wp:estrategia-web-forms/notification {"label":"Aviso al equipo","to":"${TEAM}","subject":"Nueva aportación de {{nombre}}","when":"always"} /-->
<!-- wp:estrategia-web-forms/notification {"label":"Gracias","to":"{{email}}","subject":"Gracias por tu aportación","body":"Importe: {{payment_amount}}\\nConcepto: {{payment_concept}}\\nReferencia: {{payment_reference}}","when":"paid"} /-->
<!-- /wp:estrategia-web-forms/form -->`;

// 2.25.0: the same form ending on a thank-you page, and a form without payment that does too.
const FORM_THANKS = FORM.replace('{"formId":"aportacion",', '{"formId":"aportacion-gracias","successPage":{{id:gracias}},');
const PLAIN_THANKS = `<!-- wp:estrategia-web-forms/form {"formId":"contacto-gracias","title":"Contacto","successPage":{{id:gracias}}} -->
<!-- wp:estrategia-web-forms/text {"label":"Nombre","name":"nombre","required":true} /-->
<!-- wp:estrategia-web-forms/submit {"text":"Enviar"} /-->
<!-- /wp:estrategia-web-forms/form -->`;

// 2.26.0: what only someone who has just sent may read, and the neutral version.
const GRACIAS = `<!-- wp:group {"className":"af-if-sent"} --><div class="wp-block-group af-if-sent"><!-- wp:paragraph --><p>Hemos recibido tu pago</p><!-- /wp:paragraph --></div><!-- /wp:group -->
<!-- wp:group {"className":"af-if-not-sent"} --><div class="wp-block-group af-if-not-sent"><!-- wp:paragraph --><p>Gracias por tu interés</p><!-- /wp:paragraph --></div><!-- /wp:group -->`;

let pageUrl;
let hidden;
let thanksUrl;
const forms = {};

/** The form as the JS sends it, to the submit endpoint with the module on. */
async function send(fields, h = hidden) {
  const body = new URLSearchParams();
  for (const [k, v] of Object.entries(h)) body.append(k, v);
  for (const [k, v] of Object.entries(fields)) body.append(`fields[${k}]`, v);
  body.append("_af_js", "1");
  const res = await fetch(withMods(BASE + "/wp-json/estrategia-web-forms/v1/submit"), { method: "POST", body, headers: { "User-Agent": "estrategia-web-payments-test/1.0" } });
  return { status: res.status, json: await res.json() };
}

/** A GET that does not follow the redirect: where it sends the visitor. */
async function hop(url) {
  const res = await fetch(withMods(url.split("#")[0]), { redirect: "manual" });
  return { status: res.status, location: res.headers.get("location") || "" };
}

/** From the submission to the fake page, then one of its buttons, then back: the page the visitor lands on. */
async function payWith(button, fields, { h = hidden, lands = pageUrl } = {}) {
  const sent = await send(fields, h);
  assert.equal(sent.status, 200, JSON.stringify(sent.json));
  assert.match(sent.json.redirect || "", /\/payments\/go\?p=[a-z0-9]{32}/, "the visitor goes to «go», on this site");
  const go = await hop(sent.json.redirect);
  assert.equal(go.status, 302);
  assert.match(go.location, /estrategia_web_fake_payment=[a-z0-9]{32}/, "«go» sends to the provider's page");
  const clicked = await hop(go.location + "&do=" + button);
  assert.match(clicked.location, /\/payments\/return\?p=[a-z0-9]{32}&r=(ok|cancel)/);
  const back = await hop(clicked.location);
  assert.equal(back.status, 303, "forms' own way back: a 303 to the page with its result");
  assert.ok(back.location.startsWith(lands), back.location);
  const res = await fetch(back.location.split("#")[0]);
  return { html: await res.text(), location: back.location };
}

before(async () => {
  const { pages } = await seed({
    pages: [
      { key: "gracias", slug: "gracias", title: "Gracias", content: GRACIAS },
      { key: "pay", slug: "aportar", content: FORM },
      { key: "payThanks", slug: "aportar-gracias", content: FORM_THANKS },
      { key: "plainThanks", slug: "contacto-gracias", content: PLAIN_THANKS },
    ],
  });
  pageUrl = pages.pay.url;
  thanksUrl = pages.gracias.url;
  ({ hidden } = await loadForm(pageUrl));
  forms.payThanks = { url: pages.payThanks.url, hidden: (await loadForm(pages.payThanks.url)).hidden };
  forms.plainThanks = { url: pages.plainThanks.url, hidden: (await loadForm(pages.plainThanks.url)).hidden };
  await waitMinTime();
});

test("the amount is checked before anything is stored: «Otra cantidad» empty, not a number, over the maximum", async () => {
  const base = { nombre: NAME, email: "ana@ejemplo.test" };
  const empty = await send({ ...base, importe: "Otra cantidad", otra_cantidad: "" });
  assert.equal(empty.status, 422);
  assert.deepEqual(Object.keys(empty.json.errors), ["otra_cantidad"], "the error goes under the field to fill");
  const text = await send({ ...base, importe: "Otra cantidad", otra_cantidad: "veinte" });
  assert.equal(text.status, 422);
  const over = await send({ ...base, importe: "Otra cantidad", otra_cantidad: "501" });
  assert.equal(over.status, 422);
  assert.match(over.json.errors.otra_cantidad, /500,00 €/);
  const { submissions, mails } = await state();
  assert.equal(submissions.length, 0, "nothing stored");
  assert.equal(mails.length, 0, "nothing sent");
});

test("paid: the page thanks, the «paid» notice goes out ONCE with amount, concept and reference, and «always» does not repeat", async () => {
  const { html: landed } = await payWith("twice", { importe: "Otra cantidad", otra_cantidad: "20,50", nombre: NAME, email: "ana@ejemplo.test" });
  assert.match(landed, /Thank you! Your payment has been received\./);
  const { mails, submissions } = await state();
  const thanks = mails.filter((m) => /Gracias por tu aportaci/.test(m.subject));
  assert.equal(thanks.length, 1, "the duplicate notice sends nothing: " + mails.map((m) => m.subject).join(" | "));
  assert.match(thanks[0].text || thanks[0].message || "", /Importe: 20,50 €/);
  assert.match(thanks[0].text || thanks[0].message || "", new RegExp("Concepto: Aportación " + NAME));
  assert.match(thanks[0].text || thanks[0].message || "", /Referencia: fake_[a-z0-9]{8}/);
  assert.equal(mails.filter((m) => /Nueva aportaci/.test(m.subject)).length, 1, "«always» = every SAVE: once on «created», not again on «paid»");
  assert.equal(submissions.length, 1);
  const log = submissions[0].notifications.map((n) => `${n.label}:${n.event || "created"}:${n.status}`);
  assert.deepEqual(log, ["Aviso al equipo:created:sent", "Gracias:paid:sent"], "the «paid» results are appended to the submission's log, with their event");
});

test("cancelled: nothing charged, no «paid» notice, and the form comes back filled in to try again", async () => {
  const before = (await state()).mails.length;
  const { html: landed } = await payWith("cancel", { importe: "5 €", otra_cantidad: "", nombre: NAME, email: "ana@ejemplo.test" });
  assert.match(landed, /The payment was not completed and nothing has been charged/);
  assert.match(landed, new RegExp('value="' + NAME + '"'), "what they typed is there again");
  const mails = (await state()).mails.slice(before);
  assert.deepEqual(mails.map((m) => m.subject), ["Nueva aportación de " + NAME], "only the «created» notice of this second submission");
});

// 2.25.0: the thank-you page (forms' Definitions::thanks_page(); its rule is at level 1).
test("thank-you page: a confirmed payment lands there plain; a cancelled one comes back to the form", async () => {
  const fields = { importe: "1 €", otra_cantidad: "", nombre: "Bea " + NAME, email: "ana@ejemplo.test" };
  const paid = await payWith("pay", fields, { h: forms.payThanks.hidden, lands: thanksUrl });
  assert.match(paid.location, new RegExp("^" + thanksUrl.replace(/[.?]/g, "\\$&") + "\\?af_thanks=[a-z0-9]{20}$"), "no ?af_result nor anchor: its own key instead");
  assert.match(paid.html, /Hemos recibido tu pago/);
  assert.doesNotMatch(paid.html, /Gracias por tu interés/);
  const direct = await (await fetch(thanksUrl)).text();
  assert.match(direct, /Gracias por tu interés/, "opened without sending: the neutral version");
  assert.doesNotMatch(direct, /Hemos recibido tu pago/);
  const forged = await (await fetch(thanksUrl + "?af_thanks=aaaaaaaaaaaaaaaaaaaa")).text();
  assert.doesNotMatch(forged, /Hemos recibido tu pago/, "a made-up key is no key");
  const cancelled = await payWith("cancel", fields, { h: forms.payThanks.hidden, lands: forms.payThanks.url });
  assert.match(cancelled.html, /The payment was not completed/);
});

test("thank-you page: a form without payment goes straight there", async () => {
  const sent = await send({ nombre: NAME }, forms.plainThanks.hidden);
  assert.equal(sent.status, 200, JSON.stringify(sent.json));
  assert.match(sent.json.redirect, new RegExp("^" + thanksUrl.replace(/[.?]/g, "\\$&") + "\\?af_thanks=[a-z0-9]{20}$"));
  assert.match(await (await fetch(sent.json.redirect)).text(), /Hemos recibido tu pago/);
});

test("Forms › Payments lists both, with the paid one as paid and the test tag", async () => {
  const admin = await adminSession();
  const list = await admin.get(withMods("/wp-admin/admin.php?page=estrategia-web-payments"));
  assert.equal(list.status, 200);
  const rows = list.text.split("<tr>").filter((r) => r.includes("Aportación " + NAME));
  assert.equal(rows.length, 2, "this run's two payments");
  assert.ok(rows.some((r) => r.includes("20,50 €") && r.includes("Paid") && r.includes("Test")), "the paid one");
  assert.ok(rows.some((r) => r.includes("5,00 €") && r.includes("Cancelled")), "the cancelled one");
});
