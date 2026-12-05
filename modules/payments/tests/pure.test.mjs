// NIVEL: 1 — no browser or emulator. The pure part of the payments module (includes/class-rules.php) with the machine's PHP: the amount the server recomputes, the concept, the state machine, Stripe's session parameters, its webhook signature and what each of its events means.
//
// If there is no `php` on the PATH, the test FAILS (it is not skipped).
//
// How to maintain: a case here is a key in php/pure.php. The rules these
// cases guard are in the header of includes/class-rules.php.
// Seen red (04-12-2026): can_move() letting «paid» go to «failed» (the weak spot of Lolo Pamanes's gateway),
// the signature check without the time tolerance, and amount() reading «Otra cantidad» + «» as 0 € each fail their test.
import { test } from "node:test";
import assert from "node:assert/strict";
import { spawnSync } from "node:child_process";
import path from "node:path";
import fs from "node:fs";

const r = spawnSync("php", [path.join(import.meta.dirname, "php", "pure.php")], { encoding: "utf8" });
assert.equal(r.status, 0, "php did not run: " + (r.error?.message || r.stderr || r.stdout));
const out = JSON.parse(r.stdout);

const ok = (cents) => ({ cents, error: null });
const no = (error) => ({ cents: null, error });

test("amount: the option's own number, else the other field; cents; never 0 €; within the limits", () => {
  const a = out.amount;
  assert.deepEqual(a.option, ok(500));
  assert.deepEqual(a.option_decimals, ok(250));
  assert.deepEqual(a.option_wins, ok(1000), "an option with a number wins over what was typed in «other»");
  assert.deepEqual(a.other, ok(2000));
  assert.deepEqual(a.other_decimals, ok(2050));
  assert.deepEqual(a.other_euro, ok(2000), "«20 €» typed is 20");
  assert.deepEqual(a.other_empty, no("missing"), "«Otra cantidad» and nothing typed: missing, not 0 €");
  assert.deepEqual(a.nothing, no("missing"));
  assert.deepEqual(a.other_text, no("invalid"));
  assert.deepEqual(a.other_negative, no("invalid"), "«-5» is not read as 5");
  assert.deepEqual(a.other_thousands, no("invalid"), "«1.000» (a thousand, in Spain) is refused, never charged as 1 €");
  assert.deepEqual(a.zero, no("invalid"));
  assert.deepEqual(a.below, no("below"));
  assert.deepEqual(a.above, no("above"));
  assert.deepEqual(a.at_max, ok(1000000), "the maximum itself is allowed");
  assert.deepEqual(a.no_max, ok(9999900), "max 0 = no maximum");
});

test("concept: prefix + field in one line, the form's title when both are empty, at most 200 characters", () => {
  const c = out.concept;
  assert.equal(c.both, "Aportación Ana Pérez");
  assert.equal(c.no_name, "Aportación");
  assert.equal(c.none, "Aportación a la campaña");
  assert.equal(c.one_line, "A Ana Bcc: x", "a line break typed in the name does not reach the bank");
  assert.equal(c.long, 200, "200 characters, not bytes");
});

test("states: pending moves anywhere; paid is final; failed and cancelled only to paid (the money arrived)", () => {
  const allowed = Object.entries(out.states).filter(([, v]) => v).map(([k]) => k).sort();
  assert.deepEqual(allowed, ["cancelled>paid", "failed>paid", "pending>cancelled", "pending>failed", "pending>paid"]);
  assert.equal(out.states["paid>failed"], false, "a late «failed» never undoes a confirmed payment");
  assert.equal(out.states["paid>paid"], false, "the duplicate notice changes nothing, so the «paid» notifications go out once");
});

test("amounts as read in a notification", () => {
  assert.deepEqual(out.format, { eur: "5,00 €", thousand: "12.345,67 €", pen: "20,50 PEN" });
});

test("Stripe session: one line with the amount in cents, our token as client_reference_id, the receipt to the form's email", () => {
  const p = out.session.params;
  assert.equal(p.mode, "payment");
  assert.equal(p.client_reference_id, "a".repeat(32));
  assert.deepEqual(p.line_items, [{ quantity: 1, price_data: { currency: "eur", unit_amount: 500, product_data: { name: "Aportación Ana Pérez" } } }]);
  assert.equal(p.payment_intent_data.description, "Aportación Ana Pérez", "the concept is what the bank statement and the dashboard show");
  assert.equal(p.payment_intent_data.metadata.payment, "a".repeat(32));
  assert.equal(p.customer_email, "ana@x.test");
  assert.equal(p.payment_intent_data.receipt_email, "ana@x.test");
  assert.deepEqual(p.metadata, { payment: "a".repeat(32), form: "aportacion", site: "espanacoopera.com" });
  assert.ok(p.success_url.endsWith("session_id={CHECKOUT_SESSION_ID}"), "Stripe's placeholder travels as is");
  const enc = out.session.encoded;
  assert.ok(enc.includes("line_items%5B0%5D%5Bprice_data%5D%5Bunit_amount%5D=500"), "Stripe's bracket encoding");
  assert.ok(!("customer_email" in out.session.no_email) && !("receipt_email" in out.session.no_email.payment_intent_data), "no email field: none sent");
  assert.equal(out.session.no_email.line_items[0].price_data.currency, "pen");
});

test("Stripe webhook signature: HMAC of «t.body» with the whole whsec_, any v1, 5 minutes", () => {
  assert.deepEqual(out.signature, {
    good: true,
    second_v1: true,
    other_secret: false,
    body_changed: false,
    too_old: false,
    just_in_time: true,
    no_secret: false,
    no_header: false,
    only_v0: false,
  });
});

test("Stripe events: paid only when Stripe says paid; unpaid completion waits; expired cancels; the rest changes nothing", () => {
  const e = out.event;
  assert.deepEqual(e.completed_paid, { token: "tok", outcome: "paid", reference: "pi_1", live: false });
  assert.equal(e.completed_unpaid.outcome, null, "a completed session still unpaid (a bank transfer) waits for async_payment_*");
  assert.deepEqual(e.async_ok, { token: "tok", outcome: "paid", reference: "pi_2", live: true });
  assert.equal(e.async_failed.outcome, "failed");
  assert.deepEqual(e.expired, { token: "tok2", outcome: "cancelled", reference: "cs_test_1", live: false }, "the token from metadata when there is no client_reference_id");
  assert.equal(e.other.outcome, null);
});

test("Stripe session read on the way back: paid, still open, expired", () => {
  assert.deepEqual(out.read, {
    paid: { outcome: "paid", reference: "pi_9" },
    open: { outcome: null, reference: "cs_test_1" },
    expired: { outcome: "cancelled", reference: "cs_test_1" },
  });
});

// The flow's decisions (05-12-2026). They were checked by a level 2 test that would have taken the budget to 59 of 58;
// here they cost nothing, and only what needs WordPress is left to the workbench tests/flow-playground.mjs.
const at = (field, code, limit = 0) => ({ field, code, limit });

test("amount_problem: the error goes under the field the visitor has to fix, before anything is stored", () => {
  const p = out.flow.problem;
  assert.equal(p.fine, null);
  assert.deepEqual(p.other_empty, at("otra_cantidad", "write"), "«Otra cantidad» and nothing typed: under the field to fill");
  assert.deepEqual(p.nothing, at("importe", "choose"));
  assert.deepEqual(p.text, at("otra_cantidad", "invalid"));
  assert.deepEqual(p.over, at("otra_cantidad", "above", 50000), "the limit in cents, for «The maximum is 500,00 €»");
  assert.deepEqual(p.under, at("otra_cantidad", "below", 100));
  assert.deepEqual(p.not_ready, at("importe", "unavailable"), "a provider without keys refuses, it does not store a payment nobody can pay");
  assert.deepEqual(p.bad_currency, at("importe", "unavailable"), "a currency without two decimals is refused, never charged ×100");
  assert.deepEqual(p.no_field, at("_form", "unavailable"));
  assert.deepEqual(p.no_other, at("importe", "write"), "no other field configured: the error stays on the amount field");
});

test("payment_row: the amount recomputed, the concept, the origin; the fake provider is always «test»", () => {
  const r = out.flow.row;
  assert.deepEqual(r.other, { provider: "stripe", mode: "live", amount: 2050, currency: "EUR", concept: "Aportación Ana Pérez", form_id: "aportacion", submission_id: 7, page_url: "https://x.test/aportar/", lang: "es" });
  assert.equal(r.option.amount, 500, "«5 €» wins over the 400 left typed in «other»");
  assert.equal(r.option.concept, "Aportación");
  assert.equal(r.option.mode, "test");
  assert.equal(r.fake.mode, "test", "the fake provider never counts as live money, whatever the site's mode");
  assert.equal(r.invalid, null, "an amount out of limits creates no payment");
});

test("landing: thanks when paid, «confirming» when Stripe has not said yet, and the form filled in again only when it was not paid", () => {
  const l = out.flow.landing;
  assert.deepEqual(l.paid, { result: "ok", message: "paid", refill: false });
  assert.deepEqual(l.paid_cancel, l.paid, "paid is final: a late «cancel» on the way back still thanks");
  assert.deepEqual(l.pending_ok, { result: "ok", message: "confirming", refill: false }, "«r=ok» alone never says paid");
  assert.deepEqual(l.cancelled, { result: "payment_cancel", message: "not_completed", refill: true });
  assert.deepEqual(l.unavailable, { result: "payment_unavailable", message: "unavailable", refill: true });
  assert.deepEqual(l.go_again_failed, { result: "payment_failed", message: "not_completed", refill: true });
});

test("paid_markers: amount formatted, concept and reference, under forms' marker names", () => {
  assert.deepEqual(out.flow.markers, { payment_amount: "20,50 €", payment_concept: "Aportación Ana Pérez", payment_reference: "pi_1" });
  const markers = fs.readFileSync(path.join(import.meta.dirname, "..", "..", "forms", "includes", "class-markers.php"), "utf8");
  for (const name of Object.keys(out.flow.markers)) {
    assert.match(markers, new RegExp(`PAYMENT_\\w+\\s*=\\s*'${name}'`), `forms' Markers declares «${name}»: a rename there would leave the notification's {{${name}}} empty`);
  }
});
