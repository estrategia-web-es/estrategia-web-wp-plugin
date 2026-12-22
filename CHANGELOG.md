# Changelog

One entry per version, newest first. It is written in the same commit that
bumps the number (README, «Versions»). If a version requires changing
something on the sites, the entry says so first, along with what to change.

Since 1.1.0 this is the CHANGELOG of the single **Estrategia Web** plugin.
The history of the forms up to their 1.0.0 is in
[modules/forms/CHANGELOG.md](modules/forms/CHANGELOG.md), and that of the
four blocks, in the theme README (armazon-wp-padre, «Versions»).

## 2.29.2 — 22-12-2026 (cookie notice title without a heading)

Nothing to change on the sites.

- **Consent**: the notice's title goes from `<h2>` to `<p>`, with the same
  id, class and tabindex. The notice is printed on every page before the
  content, so «Cookies» was the first heading of each page for Google and the
  SEO tools (Baron Bamboo, on llardestels.com). The dialog keeps its name
  through `aria-labelledby`; the CSS now sets the weight and line height that
  the theme's heading styles used to give. New level 1 test:
  `modules/consent/tests/notice-no-headings.test.mjs`.
- **Author URI (#78)**: now points to https://estrategiaweb.es/.

## 2.29.1 — 08-12-2026 (Plugin URI; direct access protection)

Nothing to change on the sites.

- **Plugin URI (#75)**: now points to the plugin page,
  https://estrategiaweb.es/toolkit/.
- **Direct file access protection (#66)**: moved to the top of three block
  templates. No change in behaviour.

## 2.29.0 — 08-12-2026 (content types: gallery and group fields; banners screen)

Nothing to change on the sites.

- **Migrations (#59)**: new `exigir()` check at the end of a migration, and a
  migration that ends with a WARNING is no longer recorded as «ok».
- **Content types (#64)**: new `gallery` and `group` field types; dates are
  stored in `Ymd` format, in ACF format.
- **Banners (#1)**: the «Bàners» menu opens one box per state instead of a
  single list.
- **Code comments made generic (#69)**. No change in behaviour.

## 2.28.1 — 07-12-2026 (Plugin Check: escaped exception messages)

Nothing to change on the sites, and nothing changes in what the plugin does.

- **The v2.28.0 release did not reach WordPress.org**: Plugin Check stopped
  it with ~30 errors «All output should be run through an escaping
  function», all in code from 2.23.0-2.24.0 that had never gone through a
  release (the last one was 2.19.0). Every `throw new \RuntimeException`
  in `modules/migraciones/includes/` whose message carries a variable now
  wraps it in `esc_html()`, and the `phpcs:ignore` that silenced some of
  them are gone (`node tools/wporg.mjs check`, rule 2, rejects them too).
  Plain '...' literals are not flagged and stay as they are.
- The fake payment page (`modules/payments/includes/class-fake.php`)
  passes its HTML through `wp_kses_post()` at the `wp_die()` instead of a
  `phpcs:ignore`.
- Pitfall for whoever writes the next exception: in WP-CLI the message is
  shown escaped, so a quote reads `&quot;`. That is the price of the rule;
  keep quotes out of the messages (use «»).
- The level 1 stub of `modules/migraciones/tests/php/sembrar.php` gains an
  `esc_html()`.
- Lesson: merging accumulates in `main` and nothing checks it against
  WordPress.org until a release. Before creating one, `node tools/wporg.mjs
  check` on `main`.

## 2.28.0 — 07-12-2026 (Matomo: form submissions as events)

Nothing to change on the sites. To count the submissions as CONVERSIONS,
each site needs a goal in its Matomo: «Event category is Formularios»
(Goals › Add). A form that redirects (a success page or a payment) sends no
event: that one is a goal on the URL it lands on.

- **Every successful form submission is a Matomo event** (David,
  07-12-2026, España Coopera: «no sé si tenemos las conversiones en Matomo
  cuando envían un formulario»; they were not counted): category
  «Formularios», action «Enviado», name = the form's DOM id. It listens to
  the same «estrategia-web:form-sent» event as Google tags, with and without
  JavaScript. Only the id travels, never what was typed
  (`modules/matomo/assets/matomo.js`; header of
  `includes/class-matomo.php`, «Form events»).
- The auditoria tool checks it on every site with a form (it looks for
  «estrategia-web:form-sent» in the Matomo script).
- Test: `modules/matomo/tests/form-events.test.mjs` (level 1, the template
  run in node:vm).

## 2.27.0 — 05-12-2026 (forms: emails that look like the site)

Nothing to change on the sites. A site whose theme carries its own copy of
the email template keeps it; it can use the three new variables.

- **Every notification email looks like the site, with nothing to
  configure** (David, 05-12-2026: «basta algo por defecto como un recuadro,
  el logo centradito, un pie»): the site's logo centred on top, a band and
  the links in the theme's «primary» colour, and a footer with the site's
  name, the Settings footer text and the site's address
  (`includes/class-email-look.php`; the template gets `$logo_url`, `$accent`
  and `$home_url`).
- The logo goes as a PNG copy made once in `uploads/estrategia-web-forms/`:
  Outlook for Windows does not show WebP. The copy turns off
  `image_editor_output_format` for itself, or the webp module writes a .webp
  (seen on espanacoopera.com: the PNG address gave 404).
- Tests: `Email_Look::accent()` is pure, seven cases at level 1, three
  mutations seen red; forms `server` (14) and `wpml` (3) and the payments
  workbench (6) pass with the new template. The look itself was rendered on
  espanacoopera.com with its real logo before releasing. No new expensive
  test.

## 2.26.0 — 05-12-2026 (forms: the thank-you page knows whether you sent the form)

Nothing to change on the sites: a page without the new classes shows
everything, as before.

- **A thank-you page opened without sending shows something neutral**
  (David, 05-12-2026). The redirect to it carries `?af_thanks=<key>`, stored
  for 30 minutes; a block with the class `af-if-sent` is shown only with a
  valid key, one with `af-if-not-sent` only without it (forms README,
  «Configuring a form»). Any block, any form, no new block.
- Tests: `Definitions::thanks_visibility()` is pure, eight cases at level 1,
  three mutations seen red; the payments workbench checks the three ways in
  (after paying, directly, with a made-up key) and goes red without the
  render_block filter. No new expensive test.

## 2.25.0 — 05-12-2026 (forms: a thank-you page after sending)

Nothing to change on the sites: a form without the new setting shows its
message as before.

- **Any form can end on a thank-you page** instead of the message (David,
  05-12-2026: «cualquier formulario puede acabar en una página nueva de
  gracias o en un mensajito como hasta ahora»). Form › Messages › «After
  sending»: a published page of the site, in the submission's language with
  WPML. Definition format 5 (`success_page`); a format-4 snapshot of a cached
  page shows the message, as it did.
- **With a payment**, only a confirmed payment goes there; cancelled, failed
  or still confirming, the visitor comes back to the form as in 2.24.0.
- **A dossier form never goes there**: its answer is the private link.
- The page goes plain, without `?af_result` (`Rest::respond()`'s new
  `$to_form`); an unpublished page falls back to the message, not a 404.
- Tests: `Definitions::thanks_page()` is pure, six cases at level 1
  (`modules/forms/tests/pure.test.mjs`), three mutations seen red. No new
  expensive test.
- First site: espanacoopera.com, the contribution form.

## 2.24.0 — 04-12-2026 (payments module: a form that charges, with Stripe)

**What each site must do:** nothing. The module is off by default; a site
that charges turns it on, pastes Stripe's keys in Estrategia Web › Settings ›
Payments and creates the webhook endpoint the tab shows.

Born with España Coopera's contribution form. The design, agreed with David
on 04-12-2026, and its rules in the header of `modules/payments/module.php`:

- **Stripe Checkout**, Stripe's own page, reached by redirection: the card
  never touches the site. Two calls with `wp_remote_*`, no SDK.
- **The server decides the amount and the state.** The amount is recomputed
  from the definition and the values (an option «5 €», or «Otra cantidad» and
  the other field), within the form's limits. A payment becomes paid only from
  Stripe: its signed webhook, or the session read with the secret key when the
  visitor comes back. **Paid is final** (`Rules::can_move`), and only the call
  that made it paid sends the notifications (`Store::move`, one guarded UPDATE).
- **Forms** gets a «Payment» panel on the form block (gateway, amount field,
  «other amount» field, concept prefix + concept field, email field, limits),
  a fourth «Send it» choice, **«When the payment is confirmed»** (`paid`, which
  «Both» does NOT include), the markers `{{payment_amount}}`,
  `{{payment_concept}}` and `{{payment_reference}}`, two filters
  (`estrategia_web_forms_errors`, `estrategia_web_forms_redirect`) and
  `Notifier::send_event()`. Definition format 4; a format-3 snapshot is a form
  that does not charge.
- For themes: `do_action( 'estrategia_web_payment_paid', $payment )` once per
  payment, and `Payments\Store::totals( $form_id )`.
- A **fake provider** (`define( 'ESTRATEGIA_WEB_PAYMENTS_FAKE', true )` in
  wp-config.php, never on a real site) tests the whole flow without a bank.
- Out of scope: refunds, recurring payments, invoices, Stripe Connect;
  Redsys (BBVA) will be the second provider.
- **Tests: no new expensive test** (the budget stays at 58; David,
  05-12-2026: «el tope está para eso, para no superarlo»). Every decision of
  the flow is a pure function in `Rules` checked at level 1
  (`modules/payments/tests/pure.test.mjs`, 12 cases, each seen red with a
  mutation); the whole flow on a real WordPress is the workbench
  `modules/payments/tests/flow-playground.mjs`, run by hand before a pull
  request (4 of 4).

## 2.23.1 — 03-12-2026 (wp estrategia sembrar: what the first pilot found)

**What each site must do:** nothing. A site that moves to `sembrar` now asks
`--pisar` only for what was really edited in the admin (and, for a site whose
old translations' fingerprints were already broken under `cargar.mjs`, for
those; see modules/migraciones/README.md, «Moving a site»).

The first pilot (a site with WPML, 03-12-2026) did not leave the same content,
for four reasons, all fixed here, each with its level 1 case and its check in
the workbench (`tests/sembrar-playground.mjs`, 28 of 28):

- **The photo of a slug is the original of the main language, never WPML's
  copy** (`Plan::medio()`). Giving a photo to a Catalan entry makes WPML
  create a Catalan copy of the attachment with the same slug; the next
  seeding took the newest one and pointed the Spanish pages and entries at
  the copies. Now a copy (an attachment that is a translation) is never taken
  for the main language; the translated entries use WPML's copy in their
  language if there is one (else the original), so they are not rewritten on
  every seeding either. Edge case: only copies left → the newest, with a
  warning.
- **Fingerprints of the sites' old `idiomas.php`.** It fingerprints settings
  without normalising values, so `ajustes` and `portada` showed as edited
  with nobody touching them. `Huellas::casar()` accepts the stored fingerprint
  computed either way, and the group is saved back in the new form after it
  is seeded (so the old form is matched once). And an entry **without** a
  fingerprint (forms the old load left without one) is **adopted** when the
  seed would not change it, instead of a conflict; without one and
  different, it still is a conflict.
- **Term names compared decoded** (`Plan::mismo_nombre()`): WordPress stores
  «&» as «&amp;», and that was a conflict (or an «actualizar» in the
  translation) on every seeding.
- **One seeding is enough on an empty WordPress**: a content type the «tipos»
  phase creates is registered in the same run (content-types:
  `Registrar::register()` can run again and only takes what it has not
  registered yet, `Registrar::pending()`); before, «colecciones» stopped with
  «no existe el tipo».

## 2.23.0 — 03-12-2026 (wp estrategia sembrar: the seed, inside the plugin)

**Order:** after 2.22.0 (forms «Casillas», #48); this branch is rebased on it.

**What each site must do:** nothing until it moves to it; the module stays
**off**. A site that moves (the pilot first) switches `migraciones` on, has
its deploy upload `content/semilla/` outside `public_html` and run
`wp estrategia sembrar <folder>` instead of `cargar.mjs --ssh`, and turns
its own phases into `colecciones/*.json`. What changes in each of the four
seeded sites: modules/migraciones/README.md, «Moving a site».

- **`wp estrategia sembrar <folder> [--seco] [--pisar=…] [--fases=…]
  [--activar-idioma]`** in the `migraciones` module: reads a seed with the
  format of the sites' `content/semilla/` and applies it inside WordPress
  (`includes/class-sembrador.php`): content types, settings, media, the new
  generic **collections** (entries of any type with terms, photo, meta and
  order, replacing each site's own phases), forms, synced patterns, pages,
  menus, front page, cookies and the **languages** with WPML (pages, forms,
  patterns, collections, terms and menus linked by trid; tagline;
  `--activar-idioma` sets `existing_content_language_verified`). A phase
  that cannot be data can be a `fases/<name>.php` of the seed extending
  `Fase`.
- **Fingerprints** (`includes/class-huellas.php`): what was edited in the
  admin is not overwritten unless `--pisar` names it. Same keys and
  computation as the sites' `idiomas.php` (the union of its four copies,
  `semilla_huella_normalizar()` included), so a site keeps its fingerprints.
  Two changes, both found on a real WordPress with WPML: options are read
  from the table (get_option() with WPML String Translation kept the old
  blogname for the rest of the request), and settings are written on a site
  never seeded (WordPress always has a blogname).
- **WPML lookups by SQL** (posts by slug, a term's pair, a fingerprint's meta
  and terms): with WPML switched to the other language, get_posts(),
  get_term(), get_post_meta() and wp_get_object_terms() answered in it.
  Translated links are built on the stored home. Found running the real
  command, one request per command.
- **What would not change is not written** (`Plan::cambia()`): with WPML,
  saving an original re-syncs its translations (a Catalan post's featured
  image went to null and became a false CONFLICTO).
- **Patterns and menus: WPML mode 1**, not 2 as the sites' cargar.mjs asked:
  WPML's own wpml-config.xml locks them to 1, so asking for 2 was an update
  on every seeding that never held.
- **The decisions are pure** (`includes/class-plan.php`) and tested at level
  1; Sembrador only asks WordPress, calls Plan and writes. The budget of
  expensive tests is not raised (David: «el cupo está para algo»); the rule,
  with this as its case, in the header of tests/test-budget.test.mjs.
- **Photos:** design photos in the child theme (`{{tema}}`), content photos
  (the logo included) in the seed's `media/`. docs/web-nueva.md §6
  rewritten for the mechanism.
- **Tests:** `modules/migraciones/tests/sembrar.test.mjs` (level 1, 15 cases,
  each seen red) and `tests/sembrar-playground.mjs`, a workbench outside the
  battery that runs the REAL `wp estrategia sembrar` through WP-CLI in
  Playground with WPML (21 of 21; 17 of 17 without WPML). It needs
  `tests/.cache/wp-cli.phar`: how to get and check it, in the module's
  README, «WP-CLI for the workbench».

## 2.22.0 — 03-12-2026 (forms: the Checkboxes field)

**What each site must do:** nothing; a form keeps working as it is. A site
that built a multiple-choice question with loose checkboxes (La Casa de los
Smith's booking form, «Fotografía / Vídeo / Álbum artesanal / Pre /
Postwedding»; estrategiaweb.es' digital-aid form, six «quiero_…» boxes under
a paragraph) can replace them with one Checkboxes block when its form is
next touched. That changes the field names in the log and the markers
(`{{interes_fotografia}}` … become one `{{interes}}`): check the
notifications that name them.

- **New block «Checkboxes»** (`estrategia-web-forms/checkboxes`): a label
  (the question), name, required, required to save (dossier), help text,
  width and options, one per line like the dropdown's. In the page it is a
  `<fieldset>` whose `<legend>` is the question, one checkbox with its own
  `<label>` per option, help and error tied to the fieldset with
  `aria-describedby`; «required» is said to screen readers in the legend,
  and a wrong submission marks every box `aria-invalid` and focuses the
  first one (also with JavaScript: `blocks/form/view.js`).
- **Value:** the checked options in the order of the LIST, joined by «, »:
  «Fotografía, Sesión preboda». That text is what the log, the CSV,
  `{{interes}}` and `{{all_fields}}` show. An option with a comma inside
  comes back checked as one option (a no-JS return, a dossier).
- **Server validation:** only values among the options (another one is an
  error, «Please choose one of the options.»); required = at least one
  («Please choose at least one option.»).
- **Looks:** the fieldset's own border goes; the legend has the label's
  class; the options go in columns of at least
  `--estrategia-web-forms-option-width` (14em), one on a phone. New stable
  classes: `__field--checkboxes`, `__legend`, `__options`, `__option`,
  `__option-label`, `__sr-only`.
- WPML translates its label, help and options (`wpml-config.xml`), the
  options without changing their order, like the dropdown's.
- Translations: es_ES, ca, de_DE and de_DE_formal; also the three
  `content-types` «adopt» strings of #38, which were left untranslated.
- External links (#44, merged after 2.21.0): a link that already has
  `target="_blank"` also gets `noopener` and the new-tab notice.

## 2.21.0 — 29-11-2026 (Site Health: the Estrategia Web checks)

**What each site must do:** nothing. The new module is on by default and
only reports; after updating, open **Tools › Site Health** and read the
results with the «Estrategia Web» badge. Born with the Llar d'Estels audit
(25-26/11/2026): twelve findings any of our sites can have.

- **New module `site-health`** (Default: on, category Media & performance):
  adds tests to WordPress' own Site Health screen through
  `site_status_tests`. ONE FILE PER CHECK in `modules/site-health/checks/`
  (gather() reads the site, judge() decides from that data alone); the
  registry (`includes/class-registry.php`) loads them, so a future audit
  adds a check by adding a file. Results are good / recommended / critical,
  with a description and a link to the screen where it is fixed.
- **Critical:** search engines discouraged on a site that is not a staging
  (environment type, or a host name like staging*/dev/*.local or a subdomain
  of estrategiaweb.es); a legal page (legal notice, privacy policy, cookie
  policy) missing or not linked from any menu or footer.
- **Recommended:** a legal page unchanged for 12 months; pending cookies in
  the consent registry or no page with the cookie table (consent on);
  incomplete company details (legal name, tax ID, address, phone);
  locations without coordinates, Google Business profile or page; no
  social profiles (empty sameAs); no login limiting (SiteGround Security or
  another known limiter) with XML-RPC open; no page cache outside
  SiteGround; Yoast templates, timezone or date format still at their
  English factory values on a non-English site; llms.txt off or empty, and
  FAQ blocks faq-schema cannot read.
- **Async** (run by the screen through `GET estrategia-web/v1/site-health/<id>`,
  capability `view_site_health_checks`): the security headers (a loopback
  GET of the home page) and DMARC (a DNS lookup). A failed loopback or
  lookup says «could not check», never «missing».
- Tests: `modules/site-health/tests/judge.test.mjs` and
  `registry.test.mjs` (level 1). No level 2 test: the expensive-test budget
  stays at 58 (David, 29-11-2026); the screen was checked by hand on a staging.

## 2.20.0 — 29-11-2026 (locations: the page of each one in a Query, and the Google profile)

**What each site must do:** nothing to keep working. A site whose locations
definition is a COPY of the template (Content types) is offered the new
field in the Content types editor and adds it with its button; until
then it has no Google profile field. Born with the Llar d'Estels audit.

- **New binding key `estrategia_web_location_page_url`** (source
  `estrategia-web-site/location`): the URL of the page tied to the location
  — its permalink if the type has public pages; otherwise the published page
  whose blocks bind to its slug; otherwise home. The same rule as the front
  page's departments (2.16.1), moved from local-business to the site module
  (`Location_Pages`, modules/site/includes/class-location-pages.php) so it
  works with local-business switched off. For the button of each card:
  `{"url":{"source":"estrategia-web-site/location","args":{"key":"estrategia_web_location_page_url"}}}`,
  no slug. Test: site `location.test.mjs`.
- **A Query Loop of a NON-public type of content-types now lists it.**
  WordPress' Query Loop drops a post type that is not viewable
  (`"public": false`; core's `build_query_vars_from_query_block()` checks
  `is_post_type_viewable()`, WP 7.1.4) and silently lists posts instead.
  content-types puts the type back (`query_loop_block_query_vars`,
  modules/content-types/includes/class-query-loop.php) ONLY for a type it
  declared that has show_in_rest; everything else core builds (order,
  orderBy — menu_order —, perPage…) is kept. Core's or another plugin's
  private types (`wp_block`) are left alone. Llar d'Estels' three locations
  in a loop, ordered by menu_order. Test: site `location.test.mjs`.
- **New location field «Google Business profile»**
  (`estrategia_web_location_google_profile`, a URL, group «For Google»).
  When filled in with an http(s) URL, the location's LocalBusiness node gets
  `sameAs: [it]` and `hasMap: it`; nothing when empty. The company's sameAs
  (social links) does not change. Tests: `graph.test.mjs` (level 1),
  `output.test.mjs`.
- docs/web-nueva.md, section 2: FAQs are `core/accordion` with the parent's
  «FAQ (list)» style; content-type content is listed with a Query Loop and
  bindings, never by hand.

## 2.19.0 — 27-11-2026 (llms.txt without a written text)

**What each site must do:** nothing; the module ships off. A site switches
«llms.txt» on in Estrategia Web → Modules (or runs `tools/activar-llms.sh`, it
has `--seco`) once its text is reviewed, then checks `/llms.txt`.

- `llms`: a language without a saved text is served a generated draft (site
  name, description, company facts and main pages) instead of a 404; a text
  written in Settings › llms.txt still replaces it. `Default: off` (decision
  of 27-11-2026: switched on site by site, once its text is reviewed). Audit
  issue #16 (gastronomicament).

## 2.18.0 — 27-11-2026 (security headers: WPML's version out of the HTML)

**What each site must do:** nothing. The headers (HSTS, X-Frame-Options,
Referrer-Policy, Permissions-Policy) were already in the «Security headers»
module (2.17.0), which ships off: a site with WPML that shows no headers has
the module switched off; switch it on in Estrategia Web → Modules.

- **Security headers: WPML's generator tag is removed.** WPML prints
  `<meta name="generator" content="WPML ver:…">` on every page; with the
  module on, it is unhooked from wp_head on «wp». Test: `pure.test.mjs`.

## 2.17.0 — 26-11-2026 (new module: security headers)

**What each site must do:** nothing; the module ships off. A site that wants
it switches it on in Estrategia Web → Modules, and checks once with
`curl -I` on a page that the headers go out and X-Powered-By is gone.

- **New «Security headers» module (security-headers), off by default.**
  Adds HSTS (one year, no preload, only over https), X-Frame-Options
  SAMEORIGIN, nosniff, Referrer-Policy strict-origin-when-cross-origin and a
  Permissions-Policy without camera, microphone or location, each ONLY if no
  one else sends it (wp_headers at 100, case-insensitive, and what PHP has
  already queued), and removes X-Powered-By. Writes nothing. The rest of the
  hardening (login attempts, XML-RPC, folders) is left to SiteGround
  Security and caching to Speed Optimizer, which both work outside
  SiteGround. Born with the Llar d'Estels audit: its future hosting (OVH)
  sends none of these headers. A site changes the list with the
  `estrategia_web_security_headers` filter. Test: `pure.test.mjs` (level 1).

## 2.16.2 — 26-11-2026 (WordPress 7.2: attribute strings no longer go through kses alone)

**What each site must do:** update before WordPress 7.2 (8-12-2026). On 7.2
without this version, the language switcher does not open.

- **WordPress 7.2 turns on a `wp_kses()` built on the HTML API**
  (`default-filters.php`: `wp_kses_force_legacy_parser` → false). Given a bare
  string of attributes (`get_block_wrapper_attributes()`), it reads it as text
  and decodes `&quot;`: `data-wp-context="{&quot;open&quot;:false}"` came out
  as `data-wp-context="{"open":false}"`, the browser cut it and the language
  switcher lost its context. The opening tags of the language switcher,
  carousel, map, social links, WhatsApp, banner zone and forms (the `<form>`
  and every control) now go through `wp_kses()` WHOLE. Measured on 7.1.4 and
  7.2-RC3: same values, quotes, `&` and `<` included. The rule, its edge
  cases and the `<textarea>` trap (7.2 drops an unclosed one entirely) are in
  the header of [includes/class-kses.php](includes/class-kses.php).
- `Kses::DIRECTIVES` holds every directive the plugin prints, and `allowed()`
  gained `aria-describedby`, `aria-label`, `aria-labelledby`, `aria-hidden`,
  `aria-controls`, `aria-current`, `aria-expanded`, `aria-roledescription`
  for the tags it adds, and `autocomplete` for `<select>` and `<textarea>`:
  form fields lost them once they went through the list.
- Guards: `tests/kses.test.mjs` (level 1) scans every module for a directive
  missing from the list and for the old pattern; rule 4 of `reviewRules()`
  in `tools/wporg.mjs` refuses it in the zip.
- Tests: readme «Tested up to: 7.2». Checks that read attributes in a fixed
  order now read each one (7.2 sorts them), `&#8217;` and `’` count as the
  same, an unregistered admin page may answer 404 (7.2) or 403 (7.1), the
  test site pins Twenty Twenty-Five (7.2's default is «Ipsum»), the editor
  scenario waits for the editor to be ready before inserting, and
  modules-page expects cache-purge (on since 2.13.0; it was red on `main`).
  The battery passes on 7.1.4 and on 7.2-RC3.

## 2.16.1 — 25-11-2026 (local-business: a department's url when locations have no pages)

**What each site must do:** nothing.

- **local-business: the front page's departments point at a page that exists.**
  With a location type WITHOUT public pages («public»: false, Llar d'Estels),
  each department's `url` was the location's permalink (`/seus/campos/`), a
  URL that does not exist and redirected to the front page (audit,
  25-11-2026). Now it is the published page tied to the location (the one
  whose blocks bind to its slug, the link `tied_to()` already reads), and the
  home URL if there is none. With public pages, nothing changes.
  `Data::location_url()`; test «a location type without public pages» in
  `output.test.mjs` (`?ew_lb_private=1` in the test mu-plugin). Checked on
  the Llar d'Estels staging: /contacte/, /funeraria-campos/,
  /funeraria-llucmajor/.

## 2.16.0 — 25-11-2026 (consent: compact notice on phones, and a variable to lift it)

**What each site must do:** nothing. A site with a FIXED BAR at the bottom
of the screen (a «Call now» or WhatsApp bar on mobile) can set
`--estrategia-web-consent-bottom` to that bar's height in its theme, and the
notice sits above the bar instead of covering it. Goes after 2.15.0 (PR #9).

- **consent: compact on phones** (below 600 px). On a 390 px phone the
  notice took ~380 px, almost half the screen, and in Llar d'Estels it hid
  the «Call now» bar (audit, 25-11-2026). Now: closer to the edges, smaller
  title and text (the text is not cut), and the three buttons in ONE row, the
  same width (accept and reject still weigh the same), each at least 44 px
  tall. The 16 px between the text and the buttons stays. Measured in
  scenario 12 at 390×844: test «1 bis» of browser-consent-notice.test.mjs
  (max 260 px, one row, same width, 44 px).
- **consent: `--estrategia-web-consent-bottom`**, how much the notice rises
  from the bottom edge (0 if the theme does not set it). The same test checks
  that 64px lifts it 64 px.
- The block's `version` goes to 0.6.0, so the stylesheet URL changes and no
  cache keeps serving the old one.

## 2.15.0 — 25-11-2026 (content-types: «private» fields)

**What each site must do:** mark as `"private": true` (or tick «Private» in
the field's row of the constructor) every field that must not be public.
Until then, ANY field of a content type can be read by anybody at
`/wp-json/wp/v2/<type>` — that is how WordPress treats a public post's meta
with `show_in_rest`. The case that found it (Llar d'Estels, 25-11-2026): the
family's email of an obituary, the Cc of the condolences form
(`{{post_field:correu_familia}}`), was readable by anyone.

- **content-types: the `private` key of a field.** Who cannot edit the entry
  does not get it in REST (`Registrar::hide_private()`, a `rest_prepare_<type>`
  filter: the block editor's panel still reads and saves it, so
  `show_in_rest => false` was not an option), and the content-field binding
  never prints it, not even for an editor (a page can be cached and served to
  anyone). The server still reads it: `{{post_field:…}}` in a form's
  notification works as before. In the JSON Schema, the validator, the
  constructor (a checkbox per field) and `examples/llest_esquela.json`
  (`llest_correu_familia`). Level 2: `tests/register.test.mjs`, seen red.

- **external-links: documents in a new tab too.** A link to a document
  (`.pdf`, `.doc(x)`, `.odt`, `.rtf`, `.xls(x)`, `.ods`, `.ppt(x)`, `.odp`,
  `.zip`), even one of the site itself, gets the same `target="_blank"`,
  `noopener` and notice as an external link; one with `download` does not
  (it saves the file). The case: Llar d'Estels' «Carta de Serveis ↓», a PDF
  in its own uploads that took the visitor away from the page.
  `External_Links::is_document()` (pure, level 1) and its level 2 case.

- **content-types: suggestions on text fields (`"suggest": "used"`).** A
  text field, or a repeater's text subfield, offers as you type what it
  already says in the other entries of the type, most used first; anything
  else can still be typed. A `<datalist>` on the input (the browser's own
  list), in the meta box and in the block editor's panel, one per field so a
  cloned repeater row keeps it. The case: Llar d'Estels' funeral notices, 31
  places for 87 acts and 50 relationships for 159 uses, typed by hand each
  time. `Suggestions::rank()` (pure, level 1 in `tests/repeater.test.mjs`),
  the key in Schema, the JSON Schema and the validator (text only).

- **Fix, local-business: names without HTML entities.** A location's name
  went to the JSON-LD texturized and encoded («Funerària Porreres &#8211;
  Llar d&#8217;Estels») and the company's with «&#039;»: Google reads JSON-LD
  as text. Now decoded (`html_entity_decode`). Seen on Llar d'Estels' three
  funeral homes; level 2 in `tests/output.test.mjs`, seen red.

## 2.14.0 — 24-11-2026 (content-types: repeater and time fields; forms: entry markers and Cc/Bcc)

**What each site must do:** nothing. The forms migration 0003 adds a column
to the submissions table by itself on the first load (Migrations::maybe_run,
its line in `estrategia_web_forms_migrations_log`). A theme that styled a
repeater bound to a paragraph through `p` now gets a `div` (below).

- **content-types: «repeater» and «time» field types** (PR #6). A repeating
  list of rows whose subfields the field declares (text, textarea, number,
  date, time, select, url, email, tel), with `min` / `max`, `item_format`
  and `item_label`; one meta holding JSON, sanitized subfield by subfield;
  REST gives it as a list with its schema; edited in the sidebar panel and
  in the meta box; shown by the content-field binding as
  `<ul class="estrategia-web-ct-list">`. WPML: text subfields translated,
  the rest copied row by row. `time` is HH:MM, shown in the site's time
  format. Example: `examples/llest_esquela.json`. Header of
  [modules/content-types/includes/class-repeater.php](modules/content-types/includes/class-repeater.php).
- **forms: entry markers and Cc/Bcc** (PR #7). A form shown in a post
  carries that post's id signed; on submission `{{post_title}}`,
  `{{post_url}}` and `{{post_field:<key>}}` are resolved on the server
  (never a meta starting with `_` or protected), and are empty when the
  signature does not verify. Notifications get Cc and Bcc; To, Cc, Bcc and
  Reply-To are validated address by address after the markers. Migration
  0003: column `context_post_id`; a submission's detail links to its entry.
  [modules/forms/README.md](modules/forms/README.md), «Markers of the entry».
- **Fix, content-types: the meta box kept no backslash.** Saving from the
  classic meta box (classic screen and main-area box) unslashed twice, so a
  text «C:\x» was stored «C:x». Every field now goes through `wp_slash()`,
  as the repeater already did. Level 1: `tests/meta-box.test.mjs`.
- **Fix, content-types: a repeater bound to a paragraph printed
  `<p><ul>…</ul></p>`**, which the browser splits into the list and two
  empty paragraphs. The server now prints that block as a `<div>` with the
  paragraph's attributes (`Bindings::render_block()`,
  `Field_Format::list_block()`). Level 1: a case in `tests/format.test.mjs`.
- The submission detail's recipients (To, Cc, Bcc) are also escaped at the
  echo (`wp_kses`, only `<br>`): `tools/wporg.mjs check` refused PR #7's
  line (review rule 2).
- **Where it was checked:** level 1 tests only, at the time of this
  commit. Llar d'Estels (the funeral notices, the site that asked for both
  PRs) is where to try it before publishing (CONTRIBUTING, step 3).

## 2.13.0 — 23-11-2026 (cache-purge: a field changed outside the editor empties its cached page)

**What each site must do:** nothing. The module is `Default: on`, so it
comes in switched on wherever the saved module list does not know it yet; it
writes nothing and does nothing visible.

- **New `cache-purge` module** (Media & performance). When a published
  post's metadata changes and whoever changes it can edit the post (or it is
  WP-CLI or cron), at the end of the request THAT post's page is purged once
  with every installed cache plugin: SiteGround (by URL, without the trailing
  slash, which SiteGround ignores while answering «Successfully Purged»), WP
  Rocket, W3 Total Cache, WP Super Cache, LiteSpeed (by id). Then it fires
  `estrategia_web_purge_post` for any other cache. A visitor never purges
  (view counters stored as meta). Header of
  [modules/cache-purge/module.php](modules/cache-purge/module.php).
- **Checked first on the site that asked for it** (the rule in the README,
  «How a change reaches every site», written with this version):
  Gastronòmicament, 23-11-2026, the Sobrassada news (119974), whose ACF
  gallery written with WP-CLI did not show. Copied from bc2c2f7: without the
  module a field written by WP-CLI left the page `X-Proxy-Cache: HIT`; with
  it the next visit was `MISS` and then `HIT` again, and another cached
  news page (119963) stayed `HIT`. Only SiteGround has been tried for real;
  the other four adapters follow each plugin's documented function.

## 2.12.1 — 22-11-2026 (the WordPress.org review rules, on everything)

**What each site must do:** nothing.

- Merges the WordPress.org review branch (2.10.1 to 2.10.4, approved on
  20-11-2026 and published by SVN on 22-11-2026) into 2.12.0. The File field
  and dossier mode (2.11, 2.12) are brought to the same rules: every
  `$_POST`/`$_GET`/`$_FILES` inside a WordPress sanitizing function in the
  same expression, everything printed escaped at the echo.
- `node tools/wporg.mjs check` now fails before Plugin Check if any PHP
  outside `tests/` carries a `phpcs:ignore` for input sanitizing or output
  escaping (the five reviews were about exactly that).
- `Kses::allowed()` lets `<input>` keep `accept` and `multiple` (File field).

## 2.12.0 — 20-11-2026 (forms: help text on every field)

**What each site must do:** nothing. A field without help renders as before.

- **«Help text»** on every field (it was only on the File field): a line
  in small print under the field, linked with `aria-describedby`, and
  translated with WPML (`help` in wpml-config.xml). The placeholder's own
  help in the editor now says it is for an example: instructions put there
  disappear on typing and many screen readers do not read them (David,
  20-11-2026, on the grant form's IAE field). `Blocks::field_help()`.
- **«Send me the link»** (dossier forms) carries the form's classes and
  field structure: on a phone it showed a bare input, because the plugin's
  and the theme's styles hang from `.estrategia-web-forms` and
  `.estrategia-web-forms__field`, and that box had neither.

## 2.11.0 — 20-11-2026 (forms: File field and dossier mode)

**What each site must do:** nothing. Both are switched on form by form;
a form that does not use them behaves exactly as in 2.10.0. The database
migration (forms 0002: seven columns in the submissions table, all with
the default «not a dossier») runs by itself on load. A site that will use
the File field checks **Forms → Settings → Files**: it must say the folder
is outside the web; if it is in red, it defines
`ESTRATEGIA_WEB_FORMS_PRIVATE_DIR` in wp-config.php.

Born for estrategiaweb.es's grant application form (BDNS 897994, line 3.1,
open from 01-12-2026): a client has to hand over a dozen data and three
documents, and nobody has them all at once.

- **File field** (`estrategia-web-forms/file`): types (pdf, jpg, png)
  checked by the first bytes, size per file, one or several. Stored with a
  random name OUTSIDE the web root (`dirname(ABSPATH)/estrategia-web-forms-private`
  by default): on SiteGround and any nginx host a «deny» .htaccess protects
  nothing. Downloads only through the plugin (the team: capability + nonce;
  the owner of a dossier: its link). The emails say the file names, never
  attach them. [modules/forms/includes/class-files.php](modules/forms/includes/class-files.php).
- **Dossier mode** (form block → «Dossier»): «Required» means «needed to be
  complete» and only «Required to save» fields (plus the consent and the
  owner's email) are needed to save. Each save says what is missing. The
  sender gets a private link (`{{dossier_url}}`, 32 random bytes, only its
  sha256 stored) valid for 90 days from its last use, opens the form filled
  in with their files, and can ask for a new link by email («Send me the
  link», which only ever writes to the stored address). The page with the
  link is not cached, not indexed and sends no referrer.
  [modules/forms/includes/class-dossier.php](modules/forms/includes/class-dossier.php).
- **The team**, in the submission: the dossier's state and what is missing,
  its history, «Ask the client» (a note and a new link by email) and
  «Revoke link»; a «Dossier» column in the list.
- **Notifications** get «Send it: when it is sent / when a dossier is
  changed / both», and the markers `{{dossier_url}}` and `{{missing_fields}}`.
- **Retention**: a dossier counts from its last change; deleting or purging
  a submission deletes its files.
- Tests: the decisions in level 1 (pure.test.mjs: file types by bytes,
  what replaces what, which notifications, when a link opens, what is
  missing) and only what needs WordPress in level 2, inside
  server.test.mjs: the server budget stays at 58 (David, 20-11-2026: it is
  there so tests go down a level, not to be raised). The admin's «Ask the
  client» and «Revoke link» have no level 2 test. `tests/run.mjs` mounts
  `/estrategia-web-forms-private` per shard: without it each Playground
  worker had its own copy of that folder.

## 2.10.4 — 15-11-2026 (WordPress.org: the fifth review, no phpcs:ignore on input)

**What each site must do:** nothing.

- The review of 15-11-2026 did not accept handling a request value before a
  sanitizing function, not even with a `phpcs:ignore` and a reason. The four
  that were left are gone: none remains for `ValidatedSanitizedInput`.
- A code banner's save no longer lists what the filter removed (that needed
  the raw value). The screen carries a fixed note instead: the code is
  filtered when saved and when shown, and inline JavaScript with `&` or `<`
  breaks. The list stays for code stored unfiltered before 2.10.3.
- The content-type fields of the classic screen are read by
  `Registrar::posted()`, with the WordPress sanitizer of each type (an embed
  through `wp_kses()` keeping the iframe's `src`), for the save and for the
  required-fields check.
- The redirects CSV import sanitizes the upload's temporary path.

## 2.10.3 — 13-11-2026 (WordPress.org: the fourth review, input sanitized on save)

**What each site must do:** nothing. Code banners already stored keep their
code as it was until they are saved again; then it is stored filtered, the
same way it was already shown since 2.10.2.

- The review asked to sanitize on input, not only on output. The code of a
  code banner is stored through `wp_kses()` with `Kses::banner()` (meta box,
  REST and the AdRotate migration, through the meta's `sanitize_callback`).
  What the filter removed is listed once on the next screen, from a transient;
  through REST the response carries the filtered code.
- The banner meta box, the content-type fields of the classic screen and the
  redirect of the old menu pages read `$_POST`/`$_GET` one key at a time and
  sanitize each one there, instead of taking the whole array.

## 2.10.2 — 09-11-2026 (WordPress.org: the third review, code banners filtered)

**What each site must do:** nothing. The six code banners of Gastronòmicament
(09-11-2026) come out the same: none has inline JavaScript with `&` or `<`.

The review of 08-11-2026 did not accept the code of a code banner printed raw,
and asked for the banner list's `<style>` to go through the enqueue functions.

- The code of a code banner goes through `wp_kses()` with `Kses::banner()`
  (scripts, `<ins>`, iframes, linked images), and so does the whole zone at
  the `printf`: `render.php` no longer has an escaping `phpcs:ignore`. Saving
  it still needs `unfiltered_html`.
- **The trap, and what was done about it:** `wp_kses()` normalizes entities
  inside `<script>` too, so inline JavaScript with `&&` comes out as
  `&amp;&amp;` and stops running. `Kses::losses()` compares what goes in with
  what comes out, and the banner's edit screen lists what would be lost.
- The state pills of the banner list: `wp_add_inline_style( 'wp-admin', … )`
  on `admin_enqueue_scripts`, instead of an echoed `<style>`.
- New `modules/banners/tests/code.test.mjs` (level 2).

## 2.10.1 — 06-11-2026 (WordPress.org: the second review, escaping)

**What each site must do:** nothing.

The review of 05-11-2026 asked to escape what is printed at the point of
output. Of the 55 `phpcs:ignore` on escaping, 5 stay, each with its reason:
the inner blocks of the form and the carousel, `/llms.txt` (text/plain), the
redirects CSV, and the code of a code banner, which is raw on purpose and
controlled when it is saved (`unfiltered_html`; header of
`modules/banners/blocks/banner-zone/render.php`).

- New `includes/class-kses.php`: what `wp_kses()` may keep. Its header says how
  it is maintained, and `tests/kses.test.mjs` fails if a directive of the
  cookie notice is missing from it.
- In the output of icons `viewBox` comes out as `viewbox` and `/>` as ` />`,
  which is what `wp_kses()` writes. Browsers read both the same in HTML.
- `Author URI` is now the GitHub organisation: the review's checker could not
  open estrategiaweb.es.
- `tests/run.mjs`: a golden WordPress emptied by the temp cleanup is rebuilt
  instead of failing every boot.

## 2.10.0 — 03-11-2026 (WordPress.org: the name, the first review, llms.txt and German)

**What each site must do:** the plugin is now **EstrategiaWeb Toolkit**,
and on WordPress.org its folder is `estrategiaweb-toolkit/`. A site that
has it in `wp-content/plugins/estrategia-web/` keeps working as it is, but
will only get WordPress.org's updates once it is reinstalled from there
(deactivate, delete the old folder, install «EstrategiaWeb Toolkit»,
activate). Options, content, blocks, tables and the module list are not
touched by that: their names did not change. The admin menu item moves from
right under the Dashboard to right under Settings. A German site whose
visitors expect «Sie» chooses «Deutsch (Sie)» in Settings → General.

Built on its own branch from 2.3.0 (numbered 2.4.0 and 2.4.1 there) while
2.4.0–2.9.0 went into main; merged here as one version.

- Name, slug and text domain `estrategiaweb-toolkit` (the review of
  02-11-2026 found «Estrategia Web» too generic; David chose the name).
  Every gettext call, the block.json files, the language files and the
  tools. Public names (options, blocks, REST, hooks, namespace) stay: header
  of estrategia-web.php, «THE NAME».
- New module `llms` (David, 29 and 31-10-2026): /llms.txt answered on
  parse_request with `text/plain; charset=utf-8`, `X-Robots-Tag: noindex`
  and nosniff; written in Settings › llms.txt (tab order 50, after
  newsletter's 40) with a «Generate draft» button; one per WPML language,
  the default language's file linking the others. Warns when Rank Math's
  `llms-txt` module is on or a loose llms.txt is in the root.
- German: the translation made on the branch and reviewed by a native
  speaker replaces the one of 2.4.0 for the strings both had; the strings
  only main had (banners lists, newsletter, map coordinates) keep main's
  translation and are pending that review. New `de_DE_formal` («Sie»), the
  same texts except those addressing the reader; tools/i18n.mjs and the
  translations test accept locale variants.
- Review fixes: menu at position 81 (was 3); the Modules screen translates
  the module headers through includes/admin/module-strings.php, generated by
  tools/i18n.mjs with literal `_x()` (a level 1 test fails if it is stale);
  no hand-printed `<style>`/`<script>` (assets/admin.css,
  `wp_add_inline_style`, `wp_print_inline_script_tag` for the JSON-LD);
  `REQUEST_URI` through `esc_url_raw()` in redirects and llms;
  `wp_unslash()` before `sanitize_key()`; the Google Analytics terms link.

## 2.9.0 — 03-11-2026

**What each site must do:** nothing. Existing maps do not change: a pasted
`embedUrl` still wins.

- **Map**: `latitude` and `longitude` attributes, in `BINDABLE`. With no
  `embedUrl`, `blocks/map/coords.php` builds Google's keyless
  `https://www.google.com/maps?q=LAT,LNG&hl=<lang>&z=17&output=embed`, same
  two clicks; «Open in Google Maps» falls back to the coordinates when there
  is no address. Measured in a browser: `/maps/embed?q=…` (the only form the
  embed validation took) shows the world map. «0,0» and non-numbers give no
  map. Why: Gastronòmicament has 736 restaurants with coordinates and no
  embed. Test: `modules/map/tests/coords.test.mjs` (level 1).

## 2.8.0 — 02-11-2026

**What each site must do:** nothing. The lists of records get the tools the
banners list got in 2.5.0 (Juan, 02-11-2026: «ninguno de los campos tiene
filtro para ordenarlos… es tedioso encontrar uno»).

- **Content types**: each type's entries list (`edit.php?post_type=…`) has
  one dropdown per taxonomy of the type (`category` excepted: WordPress
  already prints its own). Through `Admin_List::taxonomy_filter()`, from
  `modules/content-types/includes/admin/class-list-tools.php`. No new
  sorting: no field of a type is a column today (header of that file).
- **`Admin_List::taxonomy_filter()`**: several dropdowns on one list add up
  (it used to SET `tax_query`, so only the last one filtered a taxonomy
  without query var), and a taxonomy shared by several types (`gment_cuisine`)
  shows no counts, which would be of every type.
- **Form submissions**: views «All | Failed | Some failed | Pending | All
  sent» with their count, within the chosen form (a view appears only when it
  has submissions); sorting by date and by form (an untitled form by its id);
  the form dropdown keeps the view and the order. `Submissions::query()` takes
  status, orderby and order (optional, same defaults); new
  `Submissions::count_by_status()`. The CSV export is unchanged (by form).
- **Redirects**: views «All | 301 | 302 | 410 Gone | Inactive» with their
  count (the filter by type; within the search, which keeps the view; query
  string `ew_view`, since `view` is the screen's tab). Sorting by last hit
  puts the rules that never fired last in both directions. The 404 log sorts
  by first seen too. `Store::query()` takes the view (optional); new
  `Store::view_counts()`.
- Not touched, on purpose: the content types' own list (`Types_Table`, a
  handful of rows per site) and «Forms → Forms» (one row per form, read
  only): nothing there is hard to find.
- Tests (level 2): `content-types/admin-list`, `forms/submissions-list`,
  `redirects/admin-list`.

## 2.7.0 — 02-11-2026

**What each site must do:** nothing (the module is off). To use it
(Gastronòmicament): switch on **Newsletter** in Modules, and in **Estrategia
Web › Settings › Newsletter** paste the Mailchimp API key, `inici` as the
featured category, and the two templates of
`modules/newsletter/tests/fixtures/gastronomicament-email.html` and
`-block.html` (its 2016 design, cut from the real butlletí of 04-09-2026).

- **New `newsletter` module** (Default: off, category Content): «Posts →
  Newsletter» proposes the featured category's posts and the latest (or a
  search), you choose and order them (up/down), see the email, and either
  «Copy the code» or «Create the draft in Mailchimp». **It never sends**: the
  test is sent and OPENED from Mailchimp (the 04-09-2026 rule).
- The draft is a NEW regular campaign WITHOUT template, copying audience,
  segment, sender and flags (automatic tweet included) from the last campaign
  sent; subject = the first post's title; the content goes with PUT
  /content and is checked not to be drag-and-drop (the 04-09-2026 trap). If
  a step fails, the new campaign is deleted.
- Each block: link, photo (never WebP if a JPEG/PNG is on disk, and the
  screen warns when there is only WebP), title, lead cut at 16 words with
  «…», and its label («Actualitat – Llegeix-ne més»).
- The email is built from two templates in the settings (`{{blocks}}` in the
  email; `{{link}}`, `{{image}}`, `{{title}}`, `{{excerpt}}`, `{{label}}`,
  `{{more}}` in a block), with plain defaults. Why templates and not the last
  campaign with its blocks replaced: header of
  `modules/newsletter/includes/class-settings.php`.
- New public names: option `estrategia_web_newsletter` (not in REST: it holds
  the key), routes `estrategia-web/v1/newsletter/posts`, `/preview`,
  `/draft`, filters `estrategia_web_newsletter_post_types` and
  `estrategia_web_newsletter_label`.
- Settings page: a fourth tab, **Newsletter** (order 40).
- Tests: `newsletter/pure` (level 1, including Gastronòmicament's real
  04-09-2026 butlletí rebuilt byte for byte from its templates) and
  `newsletter/newsletter` (level 2, Mailchimp faked with pre_http_request).
  **Not tested against the real Mailchimp**: the fake answers what atlas's
  `bin/mailchimp.js` gets from it; the first real draft is the proof.

## 2.6.0 — 02-11-2026

**What each site must do:** nothing. On the first load after updating, every
banner gets its stored state (one pass, option
estrategia_web_banners_state_version) and the daily net is scheduled.

- **The banner's state is stored** (David: «se calcula… esto no me gusta»):
  meta estrategia_web_banner_state, written by the new
  `modules/banners/includes/class-state.php` when a banner is saved (screen,
  quick edit, REST), by a WP-Cron event at its start and at its end, and once
  a day for all. The rule is still Rules::state(). The list's views and
  sorting, and the zone block on the server, read it. The browser still
  shows and hides by the dates (view.js), because pages are cached.
- Banners list: sort by state (showing → scheduled → expired → off), views
  and clicks (totals of the stats table).
- `Admin_List::sortable_sql()`: a column that sorts by something that is not
  one meta (a module's own table, a fixed order).
- The trap, written in class-state.php: save_post runs before REST writes the
  request's meta, so the state is also refreshed on rest_after_insert.
- Tests: admin-list.test.mjs adds the stored state (and its change through
  REST), and the three new sortings.

## 2.5.0 — 02-11-2026

**What each site must do:** nothing. The banners list looks different.

- Banners list (Juan's review of Gastronòmicament, 02-11-2026: «ninguno de
  los campos tiene filtro… está todo agrupado»): views by state with their
  count next to WordPress's («Showing (12) | Scheduled (3) | Expired (20)»;
  «Off» is WordPress's «Draft»), a zone dropdown («All zones»), the «Dates»
  column sorts by start, and the state is a coloured label.
- New: `includes/admin/class-admin-list.php` (`Admin_List`). Not a new
  list: it declares WordPress's own views, sortable columns and taxonomy
  dropdown for a module's post type, in three calls. Banners is the first;
  content types, forms and redirects come next (its header says how). The
  trap it solves: sorting by a meta with meta_key hides the posts without
  it, so old banners without dates vanished.
- Test: modules/banners/tests/admin-list.test.mjs (level 2), with the old
  banner without date fields as the edge case.

## 2.4.0 — 31-10-2026

**What each site must do:** nothing. A site with German (de_DE) now shows
the notice, the forms and the blocks in German instead of English. A site
whose default language is not English and that already has rows in the
cookie table: the strings registered before stay as English in String
Translation; re-save each row on «Estrategia Web → Cookies» (or set their
language in String Translation) and add the translations.

- **German translation (de_DE)**: languages/estrategia-web-de_DE.po and
  .l10n.php, all the strings. Sie, German quotes „…“, das Cookie; cookie
  categories Notwendig / Präferenzen / Statistik / Marketing, as the usual
  German consent tools. First site: Gastronòmicament (ca, es, en, de), which
  until now had a site-level copy of the notice strings only in
  wp-content/languages/plugins/.
- Cookie table: `Cookie_Table::register_strings()` passes the default
  language to `wpml_register_single_string`, like the forms
  (`Language::register_string`). Without it WPML assumed English: on
  Gastronòmicament (Catalan by default) the provider and purpose were
  registered as English and /en/cookie-policy showed the Catalan text, with
  no error.

## 2.3.0 — 30-10-2026

**What each site must do:** nothing, but it LOOKS different: after a
successful submission the form's fields disappear and only the message
stays, now a green box with a check. A child that wants other colours sets
`--estrategia-web-forms-success` (and `-success-background`) on
`.estrategia-web-forms`. Check it on each site's forms when it is deployed.

- Forms: David, 29-10-2026, testing estrategiaweb.es: «el aviso que aparece
  al enviar el formulario es muy discreto». `context.sent` (rendered by the
  server too, so the no-JS return looks the same) puts `.is-sent` on the
  form and `.is-success` on the message; with JS the focus moves to the
  message and it is scrolled to the middle of the screen (on a phone the
  button is often at the bottom). `role="status"` and `aria-live` stay.
- Tests: the scenarios 20-forms-js and 21-forms-no-js capture both classes,
  the hidden fields and the focus.

## 2.2.0 — 30-10-2026 (the `ew-web2026` branch joins `main`)

**What each site must do:** nothing. Both new modules are OFF by default.

- Everything in `main` since 2.0.1, which had no version of its own: the
  **`banners`** module (banners by zone and dates, with statistics and
  `wp estrategia-web banners migrate-adrotate`, for Gastronòmicament; see its
  commit and `README.md`), the WordPress.org fixes (ABSPATH guard at the top
  of every PHP, sanitised `$_GET`, Plugin URI on GitHub) and the browser test
  scenarios.
- Plus the 2.1.0 below, which only existed in the `ew-web2026` branch.
- **The trap with the number:** there are TWO «2.1.0». The one below is the
  build that runs on estrategiaweb.es since 29-10-2026; the branch `v2.1.0`
  (duplicate, language per page, required taxonomy…) is another one, not
  merged. Whoever merges `v2.1.0` gives it the next free number, not 2.1.0.

## 2.1.0 (`ew-web2026`, estrategiaweb.es only) — 29-10-2026

**What each site must do:** nothing. The new module is OFF by default; a
site that wants it switches it on in Estrategia Web › Modules.

- New module **`faq-schema`** («FAQ structured data», category SEO): the
  page's FAQ accordions (`is-style-faq`, Lavandería's child, and
  `is-style-faq-list`, the parent's 1.2.2) as one schema.org **FAQPage**,
  inside Rank Math's or Yoast's graph or as its own script; it steps aside
  if the host already has a FAQPage. Synced patterns are read. Why and what
  it is worth (Google shows the FAQ rich result only to government and
  health sites since 2023), in its `module.php`.
- Tests: `modules/faq-schema/tests/faq.test.mjs` (level 1), and the module
  in «David's list» of `tests/modules.test.mjs`.
- Branch `ew-web2026`, for estrategiaweb.es. Merged into `main` with 2.2.0.

## 2.0.1 — 28-10-2026

**What each site must do, in this order (with a backup first):**

1. **Update the plugin.** From this moment a form that still says `{{todos_los_campos}}`, `{{fecha}}`, `{{url_pagina}}` or `{{nombre_sitio}}` sends that text VERBATIM in its emails (the aliases are gone): do step 2 right after.
2. **`wp estrategia-web migrate-form-markers --dry-run`, read every notification's before → after, then `wp estrategia-web migrate-form-markers`.** A second run must say «ya». It also renames them in forms still written inside a page (sites that have not run `migrate-forms`: they are listed under «en_linea» with a reminder, not an error) and in the stored snapshots, so pages served from a cache keep sending the right values.
3. **A site still on the Armazón names (≤ 1.0.0) or on unprefixed types or metas (≤ 1.1.0 / 1.4.3) does NOT take 2.0.1**: it goes through 2.0.0 and its migrators first. Only Lavandería ever had them, and it went through all three.
4. **Lavandería's repo** still calls the removed migrators from its deployer (TODO.md, «After 2.0.1»): its `desplegar.mjs --seco` stops at `prefijo-tipos.mjs` until those steps are removed there.

Lavandería: markers dry run on a copy of the loaded test snapshot with 2.0.1 mounted (28-10-2026, after the snapshot's boot ran `migrar-2-0-0.php`): «DRY RUN: 8 notification(s) in 4 form post(s) and 0 post(s) with an inline form to change; 4 snapshot(s) to change» — Contacto and Presupuesto, es and en, each with its notice («Desde {{url_pagina}} el {{fecha}}:\n\n{{todos_los_campos}}» → «Desde {{page_url}} el {{submission_date}}:\n\n{{all_fields}}») and its acknowledgement (`{{todos_los_campos}}` → `{{all_fields}}`); no warnings.

**Why 2.0.1 and not 3.0.0**: it removes read aliases and migrators that every published site has already been through (David, 28-10-2026); nothing a migrated site stores changes name.

- **forms: the Spanish fixed markers are gone** (they were due in 2.0.0; David saw `{{todos_los_campos}}` in a notification next to the help listing `{{all_fields}}`). New migration **`wp estrategia-web migrate-form-markers [--dry-run]`** (`modules/forms/includes/class-marker-migration.php`), same conventions as 2.0.0's: every post with a notification (form posts, and inline forms too), every language, every status but trash; per notification its form, its label and each attribute before → after; the original content in the post meta `_eweb_markers_migration_backup`, the snapshots' original JSON in the option `estrategia_web_markers_migration_backup`; straight to the table, filter `estrategia_web_markers_migration_post`; idempotent («ya»). Then `Markers::ALIASES` and `with_aliases()` are removed: an old marker is now an unknown marker (left verbatim), and `{{fecha}}` reaches a field named «fecha».
- **forms: a submission's token is checked against the snapshot's KEY**, not a hash recomputed from the snapshot (`Rest::handle()`): a snapshot rewritten in place by the migration made every page cached before it answer «The form has expired» (found by the new level-2 test).
- **The old migrators and their aliases are removed** (David, 28-10-2026): `Armazon_Migration` (`migrate-armazon`), `Prefix_Migration` (`migrate-prefix`), `Meta_Prefix_Migration` (`migrate-meta-prefix`), and with them `Legacy_Names` (site and forms: the `armazon-site/…`, `armazon/consent` and `armazon-forms/…` blocks, the `armazon-site/…` bindings sources, `[armazon_company]`, `[armazon_consent_settings]`, the `armazon_site` option fallback), the theme's `armazon/carousel|map|whatsapp|language-switcher` blocks, the `armazon_whatsapp_*` options fallback, `Unprefixed_Names` (Query Loops and REST routes with `client`, `client_sector`…) and `Unprefixed_Meta` (`client_url`, `testimonial_role`, `testimonial_client`). «Forms → Forms» no longer lists `armazon-forms/form` blocks. **Kept on purpose**: the `armazon_consent` cookie fallback (it lives in visitors' browsers, where no migrator reaches; class-consent.php says when it can go) and `migrate-forms`' tolerance of `armazon-forms/form` trees. Tests removed: `site/prefix-migration`, `site/meta-migration` (level 2, ~45 s) and `site/meta-prefix` (level 1); `site/type-names` keeps only `Type_Names`.
- **One look for every plugin screen** (David: «la página de ajustes parece de otro plugin»): a shared stylesheet, `assets/admin.css`, and its pieces in `includes/admin/class-admin-ui.php`: the same header (title + one line saying what the screen is for), every section of a form in a white box with its title, the content types builder's tabs (now also in Settings and Redirects, instead of WordPress's grey `nav-tab` bar) and the save button under the boxes it saves. Applied to Company details, Settings (Cookies, Analytics, Media), Social networks, Modules, Forms (list, settings, submissions), Content types and Redirects. New strings (es_ES and ca): the header lines of Settings, Submissions, Redirects and the content type editor, «Networks», «Redirects sections».
- **Forms › Forms: each notification is a link** that opens the form with that notification selected and the block sidebar open (`Forms_List::notification_url()`, `modules/forms/assets/notification-link.js`): a recipient is fixed in two clicks.
- **redirects: the module steps aside when the SEO plugin owns the redirects** (David, 28-10-2026: the module stays). With Rank Math's Redirections module on, or Yoast SEO Premium active, it applies no rule, logs no 404, shows no screen and registers no WP-CLI command, and the Modules screen says «Redirects are managed by Rank Math» (new filter `estrategia_web_module_status`, any module can use it). Verified in each plugin's own code from wordpress.org (28-10-2026): Rank Math FREE 1.0.280 registers the module «redirections» (`includes/module/class-manager.php`; enabled modules in the option `rank_math_modules`, `Helper::is_module_active()`); Yoast FREE 28.8 has no redirects (its «Redirects» menu item is an upsell shown only while Premium is inactive, `src/integrations/admin/redirects-page-integration.php`), and Premium's Redirect manager has no off switch. Detection, sources and the trap (the SEO plugins load after ours: asked on `plugins_loaded`) in the header of `modules/redirects/includes/class-conflicts.php`. Other redirect plugins (Redirection, Safe Redirect Manager, AIOSEO Pro) still only get the two-systems warning.
- **Language switcher**: its Modules description is now «The «ES ▾» of the header: switches language to the same page, keyboard-accessible and with hreflang. Needs WPML; without it, nothing is shown.» (the module stays: WPML's own block fails keyboard opening, hreflang/lang and aria-controls, measured 27-10-2026).
- Tests: new `forms/marker-migration`, `redirects/owner` and `admin-look` (level 2); new cases in `forms/pure`, `redirects/pure` (level 1), `forms/forms-list` (level 2) and `forms/admin` (level 3); `redirects/admin` plays Redirection instead of Rank Math for the warning; `consent/consent`, `consent/consent-browser` and `modules-page` without the old aliases.

## 2.0.0 — 28-10-2026

**What each site must do, in this order (with a backup first):**

1. **Before updating a site with WPML: check `existing_content_language_verified=1`** (`wp eval 'echo get_option("icl_sitepress_settings")["existing_content_language_verified"];'`); if it is 0, set it, or /en/ will redirect to /en/home/ (1.7.0's entry; only a site that never had 1.7.0 can still have it at 0). Lavandería: done 24-10-2026.
2. **Update the plugin.** Nothing changes on the site yet: until step 4 the locations show their old texts, and until step 5 the forms inside pages keep rendering and submitting as in 1.7.0 («Forms → Forms» lists them with a notice).
3. **In its theme and content, switch every `core/post-meta` binding** to the keys `estrategia_web_location_address`, `_schedule`, `_map_url`, `_map_embed` or `_static_map` to the source `estrategia-web-site/location` (same `key`; inside a Query Loop no `slug`), and stop writing those five metas in its content load.
4. **`wp estrategia-web migrate-location-data --dry-run`, read every DIFFERENCE and «not_parsed», then `wp estrategia-web migrate-location-data`.** After it the five metas are gone and `core/post-meta` shows nothing for them.
5. **`wp estrategia-web migrate-forms --dry-run`, check what it says (the forms it will create, the posts it will change, any «THE COPIES DIFFER» warning), then `wp estrategia-web migrate-forms`.**

Lavandería: none of 3–5 done yet (the theme references are listed in its repo's task). Its forms dry run (on a copy of the loaded test snapshot, 28-10-2026): Contacto (inline in the Contacto page, es/en) and Presupuesto (in the synced pattern «Formulario de presupuesto», es/en) become four form posts, two per language, en linked to es; «4 form post(s) to create, 0 reused; 4 post(s) to change» (the two Contacto pages and the two patterns; the service pages that use the pattern are not touched), no copies, and the expected warning that WPML does not translate eweb_form yet, which the real run fixes by re-reading the config.

**Why 2.0.0**: it removes five location meta keys, a major version by the README's rule. It is what was built as 1.8.0 (location data) and 1.9.0 (forms as their own entity), never released separately and shipped together (David, 28-10-2026). The read aliases announced «until 2.0.0» (unprefixed names and metas, the Spanish email markers, `social.<network>`) are NOT removed in this version: that is still pending in TODO.md.

### Location data stored once

- **A location's data is stored ONCE** (David, 27-10-2026: duplicates drift apart — «Local 12» was in one copy and not in the other). Address: by parts only, with a street of one or two lines («Centro Comercial Maioris» / «Calle Imperial, 2, Local 12…»), «translate» in WPML. Hours: only the `hours` field. Map: ONE field, «What to search on Google Maps» (`estrategia_web_location_map_query`: a Google Business profile name or an address). Static map: only the media library image (`_static_map_id`). Lat/lon and type of business in a closed «For Google» group. The texts the page shows (address, hours), the «Open in Google Maps» link, the embed URL and the static map URL are **derived** when rendering (`modules/content-types/includes/class-location-data.php`), and offered under their old keys by `estrategia-web-site/location`.
- **The wording is a per-language format** (es, ca, en; others: en), changed per site with the filter `estrategia_web_location_formats` (README, section 2 ter). The defaults say exactly what Lavandería says today: «Abierto todos los días / De 8:00 a 23:00», «Open Monday to Saturday / 8:00am – 4:00pm», «Centro Comercial Maioris / Calle Imperial… / 07609 Llucmajor, Islas Baleares».
- **Migration `wp estrategia-web migrate-location-data [--dry-run]`** (`class-location-migration.php`): per location, address text → parts (the text's lines become the street), hours text → `hours`, link/embed → query, static path/URL → media ID, only where the new field is empty; a JSON report with before → after, the DIFFERENCES between what the page showed and what it will derive, and what it could not read (kept, and shown, until filled in by hand; the next run removes it). Backup of every removed value in the post meta `_estrategia_web_location_backup_1_8_0` and of the company text and old definitions in the option `estrategia_web_location_migration_backup`. Idempotent. It also brings the site's stored copies of the location, client and testimonial templates to 1.8.0 (fields, groups, `fields_box`, `editor` for clients; fields the site added are kept). Not run on update: an admin notice on the locations screens says it is pending. Until it runs, the old texts are what is shown (`Location_Fields`), so step 1 changes nothing.
- **Fields in the main area**: locations, testimonials and clients edit their fields in a wide meta box under the content (no sidebar panel), grouped, with «Shown on the site» under Address, Hours and Map, the media library picker for images and «Copy Monday to every day». New definition keys `fields_box` (`sidebar` | `main`) and `groups`, and a field's `group` (content-types.schema.json). **Clients now use the block editor** (`editor` added to the template); the classic screen's meta box stays for types without `editor`. WordPress 7.1 keeps meta boxes in a «Meta boxes» drawer that starts closed: on these types it is opened (two-thirds of the screen the first time). That is the user's editor preference, shared by every post type: a page with an SEO plugin's meta box will also find the drawer open. The location's featured image, labelled «Static map image» up to 1.7.0 (a second place for the static map), is now «Location photo» (the migration relabels a copy that kept the old label).
- **Company details: «Opening hours» day by day** (new key `hours` of `estrategia_web_site`, the `hours` type's JSON); `schedule` (binding, shortcode) is derived from it. Hidden, with a note, when the site has locations. On a site without locations it goes into the front page's Organization as `openingHoursSpecification`, typed `["Organization", <type of business>]` (local-business).
- local-business: `streetAddress` is the street's lines joined with «, ». Lavandería's Son Oms will say «Calle Camp Franc, 11 Nave 14, Polígono Son Oms» (its page text) instead of «…11, Nave 14, …» (accepted by David, 28-10-2026).
- **The «Content types» builder in two screens, after ACF's field groups** (David, 27-10-2026: one huge scroll with every type and field open). A WordPress list table of types (fields, status, entries; row actions Edit, Deactivate/Activate, Export JSON, Delete; «Add new», «Add from template» — a menu of the templates — and «Import JSON» by the title) and one edit screen per type (`admin.php?page=estrategia-web-content-types&type=<name>`; `&new=1`, `&new=1&import=1`): the settings in tabs (General, URLs & languages, Taxonomies, Advanced — with the JSON box) and the fields as collapsed rows (label, name, type) that open on click and reorder by dragging their handle or with Alt + arrows / Move buttons, announced to screen readers. New controls: position in the menu, where the fields are edited (`fields_box`), field groups (`groups`) and each field's group. Same storage, REST route, capability and nonce. Saving stays on the edit screen. A link to a type that no longer exists goes to the list with a notice (the old screen had only `?page=…`, which is now the list).
- The textarea sanitizer normalizes `\r\n` to `\n` (a browser's textarea).
- Tests: `content-types/location-data` and `content-types/constructor-model` (level 1), `content-types/location-migration`, `content-types/location-box` and `content-types/constructor-screens` (level 2), `content-types/constructor-editor` rewritten for the new screens (level 3); new cases in `constructor-pure`, `local-business/graph` (level 1) and `local-business/output` (level 2); the location tests of `site/` and `local-business/` moved to the new fields.

### Forms as their own entity

- **forms: a form is its own entity** (David, 27-10-2026, after Formello). New post type **`eweb_form`** («Formulario»; not public, REST base `eweb-forms`, page capabilities), edited with the block editor using the SAME blocks: its content is one `estrategia-web-forms/form` block (put by the template, locked) with the fields, the button and the notifications inside. The form-level settings stay in that block's side panel (name in the log, identifier, messages): same attributes, same snapshot, same hash. The post title is only the admin name. `modules/forms/includes/class-form-post-type.php`.
- **New block «Formulario» (`estrategia-web-forms/form-ref`)**, the way pages show a form: it picks a form post from a list (with a preview and an «Edit this form» link) and renders it server side EXACTLY as the inline tree — same markup, token, honeypot, rate limit, REST submission and no-JS POST — because the form post's blocks are rendered as its inner blocks (as core's synced pattern does), so a synced pattern's per-page preselection (`{"servicio":{"defaultOption":2}}`) still reaches the dropdown. With WPML it renders the current language's form post (the original if there is none), whatever language the stored id is. A NEW block and not the old `form` block evolved: the old one is the form post's root, and inline trees on sites that have not migrated keep rendering with it. The old `form` block leaves the inserter (it still edits where it is).
- **Forms → Forms is the list of form posts**: «Add form», Edit link, notifications and recipients as before, and **«Used in»**: the posts with a reference to it (or, with WPML, to any of its translations) and, for a synced pattern, the pages that use it. Inline forms still listed, after, with a notice to migrate. Submissions unchanged (grouped by identifier).
- **Migration `wp estrategia-web migrate-forms [--dry-run] [--ids=…]`** (`modules/forms/includes/class-form-migration.php`): every inline form tree (any post type but revisions; publish, draft, pending, future, private) becomes a form post per identifier AND language — never unified across identifiers; the same identifier copied in two posts of a language is ONE form post, reported, with whether the copies were identical —, linked as WPML translations by identifier (it asks WPML to re-read its config first, so `eweb_form` is translatable), and the tree is replaced byte for byte by the reference block. The original content is kept in the post meta `_eweb_forms_migration_backup`; straight to the table, filter `estrategia_web_forms_migration_post` for sites that keep fingerprints of their content (same contract as the prefix migration). Idempotent: the second run says «ya». Submissions stay associated by identifier.
- **WPML**: `wpml-config.xml` declares `<custom-type translate="1">eweb_form</custom-type>`; `modules/site/tests/wpml-config.test.mjs` knows it is the forms module's, not a content-types definition.
- Tests: `forms/form-migration-plan` (level 1), `forms/form-ref`, `forms/form-migration` and `forms/form-migration-wpml` (level 2, the last one with real WPML); `forms/admin` (level 3) checks the reference block is registered and offered, the old Form block is not, and a new form post comes with the locked Form block and no reference block allowed inside. Full suite 28-10-2026: 3331 s (level 1 16 s, level 2 1488 s, WPML 674 s, level 3 1059 s), green but for `forms/admin`'s old block list, updated and re-run green.

### The test battery: from 55 minutes to ~6

- **Measured** (28-10-2026, same machine): 3467 s before; the same battery after, 329-424 s depending on what else the machine is running (it is CPU-bound). Target ≤ 300 s (David): not reached yet; see the README, «Tests».
- **Why it was slow**: every request to the test WordPress costs ~1,1 s whatever it does (WordPress and the SQLite drop-in before any plugin: ~800 ms, measured with `/ping?timing`), and every file ran after the previous one against one WordPress.
- **tests/run.mjs**: levels 2 and 3 run in 5 + 1 (WPML) WordPresses at once, each booting while level 1 runs and starting its files when ready, dealt by their last measured time (`tests/.timings.json`); the first line of a level 2/3 file must say «NOT LEVEL 1/2 BECAUSE:» or nothing runs; each file has a time limit (60 s level 2, 75 s level 3) and an exception is a `// TIEMPO:` line in the test.
- **The tests**: every module's tests cut by about two thirds of their requests (one setup request per file, one page/editor per file, screens without JavaScript read as HTML at level 2, decisions moved to level 1); merged files: map (6 → 2), whatsapp (2 → 1), carousel (10 → 2), site (17 → 12), consent cookies split in two. Fixed isolation bugs found on the way: a reused WordPress kept the constructor's 301s; forms-list and hours-editor depended on WordPress downloading core's Spanish pack by itself; a file that left the modules list short broke the next file's reset/setup; the first editor load opens the welcome guide; two parallel uploads raced to create the month's folder.
- **map: one line break per `<br>`.** The location source derives the address as «line`<br>`\nline»; the map block turned the `<br>` into a line break and kept the `\n`, so every break doubled (blank lines in the address box, «, ,» in the static map's `alt`). Found in the dry run on Lavandería's production data before publishing (28-10-2026). The conversion moved to `modules/map/blocks/map/text.php`, with a level-1 test (`modules/map/tests/text.test.mjs`, seen red with the old pattern).

## 1.7.0 — 24-10-2026

**Before updating a site with WPML: check `existing_content_language_verified=1`** (`wp eval 'echo get_option("icl_sitepress_settings")["existing_content_language_verified"];'`); **if it is 0, set it (or /en/ will redirect to /en/home/).** Lavandería: done 24-10-2026.

**Nothing else to change on the sites.** No option, key or table changes besides that: the rest is a reorganisation of the admin. The old admin URLs keep working (`estrategia-web-cookies` and `estrategia-web-google` redirect to their new tab; Company details, Modules and Submissions keep their URLs). Whoever uses the dashboard will find things in new places (below); Lavandería's notes that say «Ajustes › Datos de la empresa» or «Estrategia Web › Módulos» still point to the right screens.

- **Module `wpml-front-page` removed** (David, 24-10-2026). It papered over a WPML setup without its step 1: WPML only hooks its public filters (`pre_option_page_on_front` among them) when BOTH `setup_complete` and `existing_content_language_verified` are set, and Lavandería's content seed called `finish_installation()` (only the first), so `/en/` redirected to `/en/home/`. Fixed at the root (Lavandería's seed sets the flag, commit dc57f2f; production set and checked 24-10-2026: 26 pages ES/EN 200, `/en/` serves the English front page without the module). A saved `estrategia_web_modules` still naming it is harmless (unknown slugs are ignored; level 1 test). Its filter is gone with it: a theme or test that still filters it does nothing.
- **One «Estrategia Web» menu** (David, 24-10-2026), at position 3 (where «Company details» was), opening on Company details. Submenu: Company details, Content types, Social networks, **Settings**, Redirects, Modules (last). The old top-level «Estrategia Web» item at position 81 is gone. The top-level item's slug is Company details' (`estrategia-web-site`), so that URL and the Modules one (`estrategia-web`) did not change; `Modules_Page::MENU` now equals that parent, so a child theme hanging a page on it still lands in the menu. `includes/admin/class-menu.php`.
- **Company details: only Company and Contact** (plus local-business's «Type of business», which is company data). Out: the «Social networks» and «Content types» sections (they were links; their pages are in the menu) and «Media».
- **New page «Estrategia Web › Settings»** with tabs: **Cookies** (the consent module's screen, as it was), **Analytics** (Google tags, formerly «Estrategia Web → Google», and Matomo, formerly on Company details; one form, one Save), **Media** (SVG uploads, formerly on Company details, and the uploads module's three settings, **formerly in WordPress's Settings → Media**). A tab shows only if its module is on; with no tab, no page. Modules add their tabs and sections through a registry (`Settings_Page::add_tab()` / `add_section()` on `estrategia_web_settings_tabs`, `includes/admin/class-settings-page.php`): the page knows no module.
- **Same storage, three screens**: `allow_svg` and `matomo_*` stay keys of `estrategia_web_site`; each screen sends only its keys and `Settings::sanitize()` merges, so saving one does not wipe the other's (tested both ways). The uploads option `estrategia_web_uploads` leaves WordPress's «media» settings group for its own: in that group, saving WordPress's Media screen without its fields would have reset it to the defaults (tested).
- **Modules screen grouped by category**, with a new module header `Category:` (Content, Contact, Privacy & analytics, SEO, Languages, Media & performance; none → «Other»), categories in a fixed order and modules alphabetical inside, in the reader's language. Translated with the context «module category» (`tools/i18n.mjs` extracts it).
- **`site` (Company data) is core**: new header `Core: yes`, always loaded, not on the Modules screen. A saved `estrategia_web_modules` without `site` (every site after its next save of the Modules screen) still loads it, and what requires it (social, matomo, local-business).
- **forms: new first item «Forms → Forms»**: every form on the site (any post type, synced patterns included, publish/draft/pending/future/private, not revisions) with its name and identifier in the log, where it is (and, for a synced pattern, the pages that use it), its notifications with their recipients as written, and an Edit link; with WPML, one row per form in the default language with the languages it is also in. Read with `Definitions::build()`, the same parser as the submissions. The «Forms» sidebar item now opens this list (WordPress opens a top-level item on its first submenu); Submissions keeps its URL.
- **Cookie detector: logged-in users are never recorded** (Lavandería production, 24-10-2026: an administrator's `wp-settings-*` and `wp-wpml_current_admin_language_*` landed as pending). The page of a logged-in user carries no detector configuration (and `view.js` also checks the `logged-in` body class), and `/cookies/seen` answers 202 without recording when the request carries a valid logged-in cookie. `view.js` now sends with `credentials: 'same-origin'` (was `omit`) so the server can see it; the server validates the cookie itself because `is_user_logged_in()` is always false in a REST request without a nonce. Safe with page caches: they never serve a page rendered for a logged-in user to anyone. Pending rows already recorded that way are deleted by hand on the Cookies tab.
- Tests: `admin-pure` (level 1), `modules` (level 1: core modules, categories, grouping), `menu`, `settings-page`, `forms/forms-list` and a new case in `consent/cookies` (level 2). `tests/lib.mjs` has `adminSession()`: a wp-admin cookie session without a browser, for level 2 tests of plain HTML screens.

## 1.6.1 — 24-10-2026

- **forms: the notifications are signed with the site name** («Lavandería Mallorca <wordpress@lavanderiamallorca.com>») instead of WordPress's «WordPress». The address does not change (WordPress's default, already covered by the host's SPF), and an SMTP plugin's `wp_mail_from` / `wp_mail_from_name` still win. Nothing to change on the sites.
- **Prefix migration: one false warning less.** Its dry run listed the option `estrategia_web_content_types_site_types` («names client, testimonial, location»): that is content-types' already-migrated mark and it holds template keys, not post types.

## 1.6.0 — 22-10-2026

- **New module `local-business`** (Default: on; David, 22-10-2026): schema.org JSON-LD — the Organization on the front page (with the locations as departments) and a LocalBusiness on each location's page and on pages tied to one by an `estrategia-web-site/location` binding (address by parts, hours, geo, page url, image, parentOrganization), per WPML language. Merged into Rank Math's (`rank_math/json_ld`) or Yoast's (`wpseo_schema_graph`) graph without duplicating their Organization; steps aside where their local SEO already publishes a LocalBusiness; its own script otherwise. Type of business: Company details (option `estrategia_web_local_business_type`, 68 LocalBusiness subtypes) and per location. Filter `estrategia_web_local_business_graph`. No ratings: Google does not accept self-serving reviews.
- **content-types: new field type `hours`** (opening hours per weekday, several ranges, stored as JSON text; editor panel with time inputs, one line per day on the classic screen; the `content-field` binding shows «Mon–Sat: 8:00–16:00»).
- **content-types: the location template has new fields** (street, postal code, locality, region, country, hours, latitude, longitude, business type). Sites that copied it earlier are OFFERED them in Content types («Add the new fields of the template»); nothing is added by itself.

## 1.5.0 — 17-10-2026

- **content-types: the constructor** (David, 17-10-2026: «una definición de tipo es dato»). Definitions are data of each site (private post type `eweb_content_type`, one per type, with revisions), made in «Estrategia Web → Content types» (names and URL per language, supports, taxonomies, fields) with JSON export/import; REST `estrategia-web/v1/content-types` (administrators). Templates: clients, testimonials, locations, projects, portfolio, added with one click and then editable. Field types `rating`, `embed`, `local_image`. Protections: the internal name is fixed once there are entries, removed fields keep their data, URL changes create 301s per language (redirects module, or a warning), a type with entries can only be switched off.
- **The site module no longer registers clients, testimonials, locations, projects and portfolio**: they are content-types templates with the same names. On update, each site's types are stored once with the URLs it serves today (`Site_Types`); `enabled_types` and `rewrite_slugs` still switch them. `Meta_Panel` and their `wpml-config.xml` entries are removed (content-types declares them). content-types is now **Default: on**. JSON files in the theme are a read-only second source; a definition in the database with the same name wins.
- **content-types: «required» is enforced on the classic screen** (types without «editor»): publishing with a required field empty saves a draft and says which fields are missing; on an already published item the emptied field keeps its previous value.
- **content-types: «slug» may be an object locale → slug**, like the labels. The site language's slug is registered; with WPML + String Translation the others become WPML slug translations («URL slug: <type>», «URL <taxonomy> tax slug»), written only when they change. Slugs are validated (ASCII lowercase, digits, -, /) and two types or taxonomies cannot share a slug in the same language. Checked with real WPML in Lavandería.
- **WPML: every block text a visitor reads is translated with the page** (`wpml-config.xml`, `<gutenberg-blocks>`): the WhatsApp button's message and label; the map's place name, address, hours, image alt text and Google Maps URLs (as links, so a translation can switch the map's language); the carousel's name; the cookie settings link text; and the form's title (the default subject of its emails). Level 1 test `tests/wpml-blocks.test.mjs`: every string attribute of every block.json is declared or excluded with its reason.
- **Fixed: forms settings texts with WPML** (default success/error message, email footer) were registered in String Translation without a language and WPML took them as English, so /en/ always showed the original. They are now registered in the site's default language. A site that saved them before must delete those strings in String Translation (domain estrategia-web-forms) and save the settings again (Lavandería: none, checked 17-10-2026).
- Forms tested with real WPML for the first time: validation, success message, acknowledgement (subject, body, labels, footer), log language and the dropdown's preselected option on a translated page.
- **The three unprefixed metas get the prefix** (David, 17-10-2026: «los prefijos son obligatorios para WordPress»): `client_url` → `estrategia_web_client_url`, `testimonial_role` → `estrategia_web_testimonial_role`, `testimonial_client` → `estrategia_web_testimonial_client` (registration, the editor panel, `Meta_Panel::WPML_*` and `wpml-config.xml`). **On a site published before, run the migrator after uploading the plugin**: `wp estrategia-web migrate-meta-prefix --dry-run` (then without `--dry-run`), or Lavandería's `despliegue/prefijo-tipos.mjs`, which runs it in the same pass as the types one. It renames `wp_postmeta` of clients and testimonials and the `core/post-meta` bindings of the content; idempotent; a post with both keys keeps the new one and is warned about. Until 2.0.0 the old keys are read aliases (`Unprefixed_Meta`). Tests: `site/meta-prefix` (level 1) and `site/meta-migration` (level 2).
- **Tests: the browser tests of the carousel, map and WhatsApp blocks moved from the parent theme repo to their modules** (`modules/<block>/tests/`), with their seed in `modules/<block>/tests/wp/` and a shared harness in `tests/browser.mjs` (`blockSite`: reset, only the block modules, the module's seed). They run in Playground's default theme. The theme's editor test was split into carousel-editor, map-editor and whatsapp-editor.
- **Map: the details box over a static map is now at most 42 % INCLUDING its padding** (`box-sizing: border-box`). With content-box it could reach the marker in a theme with larger text (seen in Twenty Twenty-Five when the tests moved).
- **Cookies: third-party services the plugin itself loads now declare their known cookies.** The map (once a map with a Google embed has been rendered), Google tags (GA4 / Ads) and Matomo in hybrid mode declare their service with the new `estrategia_web_cookie_services` filter; the cookies of each service (catalogue in `modules/consent/includes/class-cookie-services.php`, taken from Google's and Matomo's own documentation, source and date in comments) appear on Estrategia Web → Cookies as pending «Declared by the plugin» proposals and, once confirmed, in the policy table. Existing rows are never overwritten; pending rows of a service no longer declared are removed. New option `estrategia_web_map_google_seen`.
- **Google tags: the form conversion also counts a submission sent WITHOUT JavaScript.** The page that comes back (`?af_result=…`) fires `estrategia-web:form-sent` with `detail.returned`, once per submission; the conversion waits until Advertising is granted on that page and is never sent without it.

## 1.4.3 — 16-10-2026

- **Carousel: the infinite loop works with any number of cards in a multi-row grid.** A short last row (e.g. 23 clients in rows of 12) used to stop the rotation and the loop rewound from the last column to the first; now each card is placed in its grid cell and the gap travels with its column (option (a), David, 16-10-2026). No clones, nothing new in the accessibility tree. Test: parent theme `tests/carousel-any-count.test.mjs`.
- **content-types: types and taxonomies default to display-as-translated** (David, 16-10-2026), like the site module's types: a list of restaurants or recipes does not go empty in a language until every item is translated. Written as `translate="1" display-as-translated="1"`, the form WPML's XSD accepts.
- **Catalan translation (ca)**: languages/estrategia-web-ca.po and .l10n.php, all 727 strings. Buttons in the imperative (Softcatalà), the site speaks to the visitor as «tu». URL slugs in Catalan: clients, sector, opinions, seus, projectes, categoria-projecte, portafolis, categoria-portafolis. A Catalan-by-default site (Gastronòmicament) registers these from the start; changing one later changes its URLs. Doubtful wording, pending David's review: docs/translations/ca-review.md.
- `tools/i18n.mjs new <locale>` starts a language (header and Plural-Forms from the PLURALS table).
- **Fixed: the default email templates were served untranslated** on a site deployed from a Windows checkout. The compiled translations keep multi-line strings with literal line breaks; checked out as CRLF they stopped matching their msgid. `.gitattributes` now forces LF, like the parent theme's.
- Tests: translations (level 1: every .po complete, no fuzzy, placeholders kept, ASCII slugs, compiled) and catalan (level 2: what the visitor reads on a Catalan site, and the Catalan slugs whatever the request's language). The WPML double knows «ca» and takes `&wpml-default=<code>`.
- **WPML: `wpml-config.xml` declares the site module's types** (eweb_client, eweb_testimonial, eweb_location, eweb_project, eweb_portfolio) **and taxonomies as display-as-translated** (`translate="1" display-as-translated="1"`; `"2"` fails WPML's XSD and drops the whole file's admin texts). WPML locks the setting on its screen. Same values Lavandería had set by hand.
- **WPML String Translation offers the company details** `registry`, `whatsapp_message`, `address` and `schedule` (`estrategia_web_site`) and the WhatsApp module's `estrategia_web_whatsapp_message`. `Settings::WPML_TRANSLATE` / `WPML_SAME`, `Content_Types::WPML_MODES`.
- Test `site/wpml-config` (level 1): the XML against the code.
- **content-types: Block Bindings source `estrategia-web/content-field`.** It shows a declared field formatted by its type, where `core/post-meta` shows the stored value: select → the option's label in the request's language; image → URL (`size`), alt or ID; relation → the related post's title, permalink or ID, in its WPML translation (`link` for an `<a>`); boolean → translated Yes/No or the definition's new `true_label` / `false_label` (`""` shows nothing); date → the site's date format (`format`); number → `number_format_i18n` with the stored decimals (`decimals`); url / email / tel → as they are, as a link with `link`, and as `mailto:` / `tel:` in `url` / `href`. The editor shows the formatted value and lists the fields of the type in context.

## 1.4.2 — 16-10-2026

- **carousel: desktop preload of the LCP slide (`preloadSlides` attribute, `estrategia_web_carousel_preload` filter).** PageSpeed on Lavandería's desktop (16-10-2026): «LCP request discovery — fetchpriority=high should be applied». On desktop the hero's LCP is slide 2, and only slide 1 has `fetchpriority="high"` (0.7.9, for mobile, where only one slide is visible). Slides 2…n now get a `<link rel="preload" as="image" fetchpriority="high" media="(min-width: 782px)">` in the `<head>` with exactly their `<img>`'s srcset and sizes (the landscape one, not the mobile crop), so the `<img>` reuses it. Only for a hero carousel (WordPress gave its first image priority) and only for slides that load eagerly. Printed in `wp_head`: block themes render the template before it; in a classic theme nothing is preloaded. **Does nothing until asked for** (default 0): Lavandería asks for 2 from its theme. Measured with Lighthouse 13.5 on local Lavandería: desktop insight from failed to passed, slide 2 downloaded once (51 KB, High, first request); mobile, the same three crops as before and none of the preload's files. Test: the theme's `tests/carousel-preload.test.mjs` (level 3).
- **Every front-end view.js is served minified** (PageSpeed: «Minify JavaScript», 2 KiB on consent's view.js): consent 13.1 → 4.5 KB, form 4.3 → 1.7, language-switcher 0.8 → 0.6, map 2.5 → 0.9 (the carousel already was). `tools/minify.mjs` now takes each `view.min.asset.php`'s dependencies from the imports of its view.js (no hand list) and refuses relative imports; `tests/minified.test.mjs` (level 1) also fails if a block.json serves an unminified script. The hand-written `view.asset.php` files are gone (the form had none: it now declares `@wordpress/interactivity`). Nothing to change on the sites.

## 1.4.1 — 15-10-2026

- **wpml-front-page: fixed, REST requests no longer get `page_on_front` translated.** `boot()` checked `REST_REQUEST`, which does not exist yet at `plugins_loaded`, so the filter was added on REST requests too and the option came back as an int (`109`) instead of the stored string (`"109"`). Measured on Lavandería (15-10-2026): its content load fingerprints the front-page options over REST, the fingerprint changed between two loads and the second one took its own front page for an edit made in the dashboard. The REST check now runs when the option is read (`wp_is_serving_rest_request()`), and a value that is not translated goes back untouched, type included. Nothing to change on the sites. Test: `modules/wpml-front-page/tests/front-page-pure.test.mjs` (level 1).

## 1.4.0 — 15-10-2026

- **Fixed: the plugin's texts now follow the language of the request with WPML, even when WordPress' locale (WPLANG) disagrees.** Measured in Lavandería production (15-10-2026): WPLANG empty and WPML in Spanish → every plugin text in English on the Spanish site (cookie notice «Accept all», maps «Show map»). The file is chosen by WPML's current language, loaded under both the locale WordPress looks up now and that language's, and reloaded on `wpml_language_has_switched` (WPML String Translation moves the locale later without `change_locale`).
- **Fixed: URL slugs (`_x( …, 'URL slug' )`) are always in the SITE language** (WPML default language, or `get_locale()`), never the request's. Before, /en/ registered `locations` while the stored rules said `sedes`, and every English location permalink was a 404. Per-language slugs are WPML's slug translation.
- content-types: labels use `Plugin::locale()`.
- Test: `tests/wplang.test.mjs` (level 2) with a WPML double in the test mu-plugin (`?wpml-double=<code>`).

- **forms: fixed email markers in English** (David, 15-10-2026): `{{all_fields}}`, `{{submission_date}}`, `{{page_url}}`, `{{site_name}}`. The old Spanish names (`{{todos_los_campos}}`, `{{fecha}}`, `{{url_pagina}}`, `{{nombre_sitio}}`) keep working as deprecated aliases until 2.0.0, so saved forms (Lavandería) need no change; the editor only offers the new ones. `{{submission_date}}` and not `{{date}}`: a fixed marker shadows a field with the same name, and "date" is a likely field name. Field markers (`{{name}}`, `{{email}}`…) do not change.
- **content-types: example prefix `gment_`** (was `gmct_`): `examples/gment_restaurant.json`. 0 plugins on WordPress.org use it.

## 1.3.0 — 15-10-2026

- **Code in English** (Armazón row 8, 15-10-2026): comments, tests, tool output and the plugin header. Checked token by token that no logic changed.
- **New module `content-types`** (off by default): each site declares its own content types, taxonomies and simple fields in JSON files of its repository (`<child theme>/content-types/*.json` or a folder added with `estrategia_web_content_types_dirs`). Generates the post types, taxonomies and typed, sanitized post meta (show_in_rest, labelled for Block Bindings / `core/post-meta`), the «<Singular> details» panel in the block editor (meta box on the classic screen), a 400 on publish when a required field is empty, the WPML configuration through `wpml_config_array` plus the copy of «copy» fields on REST saves, and a rewrite flush only when the definitions change. Field types: text, textarea, number, url, email, tel, image, date, select, relation, boolean (no repeaters or groups). Validated by `content-types.schema.json` and the PHP validator; invalid files are not registered and are listed in «Estrategia Web → Content types» (read-only).

## 1.2.0 — 15-10-2026

### Types and taxonomies with the `eweb_` prefix (15-10-2026) — proposed version 1.2.0

**Requires running a migrator on every site that already has clients,
testimonials or locations**, right after uploading the plugin (Lavandería:
`desplegar.mjs` does it, once). Without it, the site cannot find its types.

- **`site`: types and taxonomies are registered with a prefix**:
  `client` → `eweb_client`, `client_sector` → `eweb_client_sector`, and so on
  for all eight (table in the README, «Prefixed types»). WordPress.org
  requires it and `estrategia_web_` does not fit in the 20 characters of a
  type. `eweb_` was David's decision: no WordPress.org plugin uses it
  (`ew_`, 13; `ewp_`, 9). The prefix lives only in `Type_Names::PREFIX`
  (modules/site/includes/class-type-names.php).
- **Rebuilds the URL rules when migrating**: the dry run showed that if they
  were deleted and a request to /en/ rebuilt them, /sedes/ returned 404.
  **Unchanged**: the public URLs, the `estrategia_web_site` option (still
  keyed by the unprefixed keys), the `estrategia_web_site_rewrite_slug` filter
  (it receives the key), the meta, the blocks and the tables. The REST routes
  become `/wp/v2/eweb_client`….
- **Aliases until 2.0.0** (`Unprefixed_Names`): Query Loops and `post-terms`
  saved with the old name render the new one; `/wp/v2/client…` answers like
  `/wp/v2/eweb_client…` if nobody else owns that route. In the editor, no.
- **Migrator** `Prefix_Migration` (`wp estrategia-web migrate-prefix
  [--dry-run]`): wp_posts, terms, block content, templates, menus, WPML,
  Rank Math and screen preferences; idempotent; filter
  `estrategia_web_prefix_migration_post` for anyone who stores fingerprints.
- **`estrategia_web_type_name( 'client' )`**: the registered name, for the
  themes' patterns.
- **Table of public names** in the README («The contract», section 0) and
  a guide to setting up a new site: [docs/web-nueva.md](docs/web-nueva.md).
- **Version**: the «Versions» rule says renaming a type is MAJOR. 1.2.0 is
  proposed because the alias and the migrator keep the existing sites
  working (today only Lavandería); what breaks without warning is a theme's
  code asking for `get_posts( 'client' )`, and there is none. David
  decides.

### Social networks: the fixed fields leave «Company details» (15-10-2026)

Does not require changes to the sites or the deployer: the migration runs on
its own on the first request and deletes nothing.

- **`site`: the six fixed social network fields** (`social.facebook`,
  `social.instagram`, …) **no longer appear in «Company details»**; in their
  place, a link to **Estrategia Web → Social networks**. The `social` object
  of `estrategia_web_site` is still accepted over REST and stays stored.
  **Deprecated: removed in 2.0.0.**
- **`social`: idempotent migration** (`Links::migrate`, on `init`): if the
  `estrategia_web_social_links` list has never been saved and some fixed
  field has a value, they are copied to the list once, in their order and
  with their icon. With no values, it writes nothing. With the list already
  saved (even empty), it does not run again.
- **`social.<network>` alias until 2.0.0**: `Company::value()`, the Block
  Bindings source and `[estrategia_web_company]` return the link of the first
  network in the list with that icon (chosen or guessed from the link). With
  the `social` module off, the old stored value.
- **The `estrategia-web/social-links` block no longer uses the fixed fields
  as a fallback**: it renders only the list. The «Social networks» screen
  loses the «Not saved yet» notice.

### Migrator to the single plugin (14-10-2026)

- `includes/class-armazon-migration.php`: step 7 leaves ONLY
  `estrategia-web/estrategia-web.php` active (armazon-site, armazon-forms and
  the two from 1.0.0 go away); plan B for the tables uses the migration in
  `modules/forms/`; a second pass after plan B no longer warns about
  «duplicate» tables if the new one has the same rows. WP-CLI command:
  `wp estrategia-web migrate-armazon`. Rehearsed locally with Lavandería's
  production versions (0.7.9 / 0.5.4 / 0.2.2) and WPML.

### Branch modulo/contenido (14-10-2026)

Does not require changes to the sites: everything is additive; nothing is
renamed or deleted.

- **New module `social`** (Default: on, needs `site`): free, ordered list of
  social networks in **Estrategia Web → Social networks** (option
  `estrategia_web_social_links`: name, link, icon from a collection of
  17 —Simple Icons, CC0; Bootstrap Icons, MIT— or an SVG from the media
  library, sanitized when rendered) and block `estrategia-web/social-links`
  (icons only or icon and name, three sizes, text colour). The networks in
  «Company details» are migrated to the list (see above, 15-10-2026). With
  WPML, name and link as admin texts (untested with WPML).
- **`site`: the client's «Business type»**
  (`estrategia_web_client_business_type`), translatable, bindable with
  core/post-meta.
- **`site`: where the location, client and testimonial fields are edited**:
  panel in the editor sidebar (location, testimonial) and meta box on the
  classic screen (client). Open on entry.
- **`site`: WPML** (`wpml-config.xml`, `<custom-fields>`): the location's
  phone, email, links and map, the client's website and image fit, and the
  testimonial's author, rating and client are COPIED to translations;
  address, opening hours, business type and job title are TRANSLATED. The
  copy is requested from WPML (`wpml_sync_custom_field`) every time one of
  those fields changes in the ORIGINAL: WPML only copies on `save_post` what
  changed earlier in the same request, and the block editor saves the meta
  over REST afterwards, so without this the translation kept the old phone
  number (measured with WPML 5.1 on local Lavandería).
- **`site`: the location's map embed** accepts pasting the whole `<iframe>`
  (its `src` is stored), as the map block already did.
- Tests: `tests/run.mjs` accepts `AS_PORT` (a port other than 9404).
- **Module `redirects`** (Default: off): editable 301/302/410 redirects in
  **Estrategia Web → Redirects**, with hit counter and last visit, CSV
  import/export (Lavandería's, 83 rules, goes in whole), loop and duplicate
  validation, optional 404 log (path only, no IP) with «Create redirect», a
  warning if Rank Math or another redirect system is active, and
  `wp estrategia-web redirects import|list|export`. It only looks at its
  table on 404s (0 queries on a page that exists). New tables
  `{prefix}estrategia_web_redirects` and `…_404`; options
  `estrategia_web_redirects_settings` and `…_db_version`. **Changes nothing
  on the sites**: it ships off. How it is maintained, in
  `modules/redirects/module.php`.
- Tests: `EW_PORT` chooses the Playground port of `tests/run.mjs`
  (9404 by default).
### Cookies with a detector, Google and Matomo separate (branch modulo/cookies)

**Requires changes to the sites: no.** Whoever already answered the notice
does not see it again (same slugs, same revision) and Matomo keeps measuring
the same way.

- **Cookie notice, AEPD categories**: necessary, **preferences**
  (new, `preferences`), analytics and advertising, plus maps. The usual slugs
  (`statistics`, `marketing`) stay and are LABELLED «Analytics» and
  «Advertising» (previously «Statistics» and «Marketing»); the aliases
  `analytics`, `advertising` and `ads` are accepted in PHP and JS. When
  shown, preferences goes first and advertising before maps (does not touch
  the revision).
- **Reopen the panel from any link**: `#estrategia-web-consent`, the class
  `estrategia-web-consent-open` or `data-estrategia-web-consent-open`
  (for the footer menu), in addition to the block, the shortcode and
  `.open()`.
- **Cookie register with a detector** (module `consent`): on ACCEPT, the
  browser sends the NAMES of its cookies (never values) to
  `POST /wp-json/estrategia-web/v1/cookies/seen`, at most when its list
  changes or every 7 days; no nonce (page cache) and with rate limits per IP
  (without storing it) and per hour. Screen **Estrategia Web → Cookies**:
  pending ones with a proposal (own database + an extract of the **Open
  Cookie Database**, Apache 2.0, `modules/consent/data/`, regenerable with
  `tools/open-cookie-database.mjs`), confirm/change/ignore, add third-party
  ones by hand, wildcards (`_ga_*`) and extra categories for the notice.
  `wp-wpml_current_language` is classed as necessary (WPML, 1 day).
- **Cookie table for the policy**: block `estrategia-web/cookie-table`
  and shortcode `[estrategia_web_cookie_table]`, only what is confirmed, by
  category; fixed texts via `.po`, the administrator's via WPML String
  Translation (context `estrategia-web-cookies`).
- **New module `google-tags`** (Default: off, Requires: consent): GA4, Google
  Ads (+ form submission conversion) and Tag Manager with **Consent Mode
  v2** (`default` denied before anything else, `update` on choosing). Basic
  mode by default: nothing from Google until Analytics or Advertising is
  accepted; optional advanced mode. Screen **Estrategia Web → Google**.
- **Matomo is its own module** (`matomo`, Default: on, Requires: site),
  without migrating the option (`estrategia_web_site`, keys `matomo_*`). New
  hook `estrategia_web_site_settings_sections` in «Company details».
- **forms** fires `estrategia-web:form-sent` on a successful JS submission
  (used by the Google Ads conversion).
- Tests: `EW_PORT` chooses the port of the test WordPress.
- **Module `uploads`** (Default: on): replaces Lavandería's uploads
  MU-plugin. Upload limit 20 MB, downscaling threshold 2560 px and deleting
  the original after downscaling, configurable in Settings → Media (option
  `estrategia_web_uploads`). **When publishing it on Lavandería, the deployer
  deletes `wp-content/mu-plugins/estrategia-web-subidas.php`** (both at once
  do not break anything, but they do the same thing twice).
- **Module `comments-off`** (Default: off): removes comments entirely
  (closed, menu, widget, admin bar, front-end blocks, feeds), without writing
  anything to the database. On Lavandería it is switched on by hand.
- **Module `featured-images`** (Default: on): a featured image with a fixed
  width in px gets `sizes` of that width (also inside the carousel, which
  now respects a fixed sizes); new size `estrategia-web-small` (200 px,
  uncropped); and `alt=""` when the alt repeats the title that the Query
  card renders next to it (never if the image is a link). **On the server,
  once: `wp media regenerate --only-missing --yes`**, so that what is
  already uploaded gets the small size.
- **Map: «Open in Google Maps» with an accessible name per location**
  (`aria-label` «Open in Google Maps: <location> (opens in a new tab)»):
  two maps on one page no longer have two identical links to different
  destinations (Lighthouse).
- **Carousel: crop for mobile** (attributes `mobileRatio` and
  `mobileImageSizes`, or the filter `estrategia_web_carousel_mobile_crop`):
  below 782 px each photo goes in a `<picture>` with a crop in the shape of
  the box, centred on its object-position, generated the first time and
  stored as an attachment size. Local Lavandería, home page on mobile: the
  LCP photo goes from 92.5 KB (1536×1024) to 38.7 KB (720×895). **Does
  nothing until asked for**: Lavandería asks for it from its theme (see
  TODO).
- **Carousel: view.min.js** (24.8 → 7.7 KB) generated with
  `node tools/minify.mjs` (pinned esbuild via npx); `tests/minified.test.mjs`
  fails if view.js changes and is not regenerated. And the ResizeObserver no
  longer measures twice on startup (one forced reflow less).

## 1.1.0 — 14-10-2026

**One theme + one plugin** (David's decision, 14-10-2026). **Requires
changes to the sites**: the plugin changes folder and replaces two. What to
do on a site coming from 1.0.0 or from Armazón: deactivate
`estrategia-web-site` and `estrategia-web-forms` (or `armazon-site` and
`armazon-forms`), upload this one to `plugins/estrategia-web/` and activate
it, and the parent theme to 1.1.0 at the same time (Lavandería's migrator
will do it; it is the only site).

- **A single plugin, «Estrategia Web»** (`estrategia-web/estrategia-web.php`),
  with what used to be the Estrategia Web Site plugin, the Estrategia Web
  Forms plugin (archived repo) and the carousel, map, WhatsApp and language
  switcher blocks, which the theme used to register (WordPress.org does not
  allow a theme to register blocks).
- **Switchable modules** in **Estrategia Web → Modules**: `site`, `consent`,
  `webp`, `external-links`, `wpml-front-page`, `forms`, `carousel`, `map`,
  `whatsapp`, `language-switcher`. **All on by default**: a site that
  updates does not change. A module that is off loads nothing and deletes
  nothing. New options: `estrategia_web_modules` (the ones on) and
  `estrategia_web_modules_known` (the ones that existed when saving; see the
  edge case in `includes/class-modules.php`).
- **A new module is a folder** `modules/<slug>/` with a header `module.php`:
  it is discovered on its own, with no central list. How, in the header of
  `includes/class-modules.php`.
- **Public names unchanged**: blocks `estrategia-web/…`,
  `estrategia-web-site/…` and `estrategia-web-forms/…`, options and meta
  `estrategia_web_…`, tables, REST routes, filters, shortcodes and
  `armazon…` aliases. The `armazon/carousel`… aliases that the theme
  provided are now provided by the core, only for the blocks whose module is
  on.
- **A single text domain: `estrategia-web`** (previously
  `estrategia-web-site` and `estrategia-web-forms`). The editor translations
  no longer go in JSON with the md5 of the path: the core passes them inline
  to `wp.i18n`, for all the plugin's blocks.
- **Carousel functions in a namespace**:
  the theme's `estrategia_web_carousel_images_*()` become
  `EstrategiaWeb\Carousel\images_*()`. The filters
  (`estrategia_web_carousel_eager_slides`, `…_image_sizes`) do not change.
  No child theme called them.
- **Hooks for the modules**: `estrategia_web_activate`,
  `estrategia_web_deactivate` and `estrategia_web_modules_loaded`.
- **Tests per module** in `modules/<slug>/tests/`, with a single runner and
  a single test WordPress (port 9404). New:
  `tests/modules.test.mjs` (level 1) and `tests/modules-page.test.mjs`
  (level 2).
- **The migrator** (`includes/class-armazon-migration.php`) does not change
  in this version: its step 7 still activates the two plugins from 1.0.0.
  Adapting it is the next part (see TODO.md).

## 1.0.0 — 07-10-2026

**MAJOR: name change. Requires changes to the sites:** run the migrator
(below) and update the parent theme to Estrategia Web 1.0.0 at the same
time.

- **«Armazón Site» becomes «Estrategia Web Site»**: folder and file
  `estrategia-web-site/estrategia-web-site.php`, text domain, namespace
  `EstrategiaWeb\Site`, functions, constants, filters, option, meta, bindings
  sources, block, cookie, JS API, event, shortcodes, handles and classes
  (table in the README, «Names: from «Armazón Site» to «Estrategia Web Site»
  (1.0.0)»). Author, Plugin URI and Author URI: Estrategia Web,
  https://estrategiaweb.es/.
- **Prefixed meta**: those of the types (`location_…`, `client_image_fit`,
  `testimonial_…`) become `estrategia_web_…`, also as keys of the
  `core/post-meta` bindings and of the `…/location` source.
- **«Powered by Estrategia Web» OFF by default** (WordPress.org guideline
  10); it is switched on with `add_filter(
  'estrategia_web_site_consent_powered_by', '__return_true' )`.
- **Consent cookie**: `estrategia_web_consent`, same format and revision.
  The old one is read if the new one is missing and the browser moves it to
  the new one: nobody sees the notice again because of the change.
- **Aliases** for the old names until 2.0.0
  (`includes/class-legacy-names.php`); it replaces the `armazon/consent`
  alias that existed since 0.5.0.
- **The migrator** (`includes/class-armazon-migration.php`, WP-CLI command
  `estrategia-web-site migrate-armazon [--dry-run]`): content, meta,
  options, form tables, WPML strings, active theme and plugins. Tested
  locally on a site loaded with the old names.
- README: «If you change provider».

## 0.5.4 — 06-10-2026

Patch: does not require changes to any site. Changes the weight of the WebP
files generated from the moment it is active.

- **WebP at quality 75** (`includes/class-webp.php`, `Webp::quality`):
  WordPress's `wp_editor_set_quality` filter, only when the format being
  saved is `image/webp` (JPEG and PNG that remain so, untouched). WordPress
  uses 82 for everything. Why: Lavandería's PageSpeed (mobile, 06-10-2026)
  reported ~371 KB under «improve image delivery», partly due to
  compression. Setting: `armazon_site_webp_quality` (0 or less, WordPress's
  value; capped at 100).
- **The trap:** what is already uploaded stays at 82 until regenerated, and
  regenerating plainly has the 0.5.1 trap. On Lavandería it is done by the
  «webp» step of `despliegue/desplegar.mjs` (marks `_lm_webp_calidad` per
  attachment).
- Test: `tests/pure.test.mjs` (level 1), with a fake `apply_filters` in
  `tests/php/pure.php`. There is no level 2 test that checks the real
  weight: the quality that reaches the editor is what WordPress's filter
  says, and that is what is tested.

## 0.5.3 — 06-10-2026

Patch: does not require changes to any site. Only acts with WPML.

- **The translated front page** (`includes/class-wpml-front-page.php`): on
  the public side, `page_on_front` and `page_for_posts` are translated into
  the request's language with `wpml_object_id`. On Lavandería, with WPML
  5.0.2 on the server, /en/ redirected to /en/home/ because WordPress still
  saw the Spanish front page; locally WPML did do it. It is switched off
  with `armazon_site_wpml_front_page`. The trap: it cannot be checked via
  WP-CLI (WPML does not load its public side); you have to request /en/.

## 0.5.2 — 06-10-2026

Patch: does not require changes to any site. Changes how links to another
domain open on every site that updates.

- **External links in a new tab** (`includes/class-external-links.php`):
  every front-end `<a href>` to another host gets `target="_blank"`,
  `noopener` added to `rel` (without removing what it had) and an
  `aria-label` ending in «(opens in a new tab)». A single filter over the
  whole page (`wp_template_enhancement_output_buffer`, WP 6.9+) with
  `WP_HTML_Tag_Processor`. Internal: the same host, with or without `www.`,
  and its subdomains. Relative links, anchors, `mailto:`, `tel:`, `sms:`,
  `javascript:` and those that already have a `target` are left alone (the
  «Powered by» is not duplicated). It is switched off with `add_filter(
  'armazon_site_external_links', '__return_false' )`. David asked for it
  because of «Hablar con un asesor» (talk to an advisor, wa.me) on
  Lavandería's /hosteleria/.
  **Edge case:** the client's old website on another domain counts as
  external.
- **Tests:** `node tests/run.mjs <name>` runs level 1 and, of the rest,
  only that test (Armazón row 7, «Cuándo corre la batería», "when the suite runs").

## 0.5.1 — 06-10-2026

Patch: does not require changes to any site. **But WebP needs a separate
step for what is already uploaded** (below, the trap).

- **WebP** (`includes/class-webp.php`): uploaded JPEG and PNG files are
  saved as WebP, including the main file (the `.jpg` stays as
  `original_image`). Only if the server can write WebP. It is switched off
  with `add_filter( 'armazon_site_webp', '__return_false' )`.
  **The trap:** what is already uploaded does not change on its own, and
  when regenerating (`wp media regenerate`) the URLs stored in the content
  do not change: the main `.jpg` keeps working but **without `srcset`**
  (worse than before) and that of an intermediate size breaks. After
  regenerating, write the media library's current URL back into the
  content.
- **Cookie notice, focus order:** it is rendered at the start of the `body`
  (`wp_body_open`), so when open it is the first thing reached by tabbing
  (WCAG 2.4.3; previously, about 30-35 tab presses). No focus trap; Escape
  still does not close it the first time.
- **Cookie notice, the text no longer sticks to the buttons:** the margins
  of the title, the text and the «Powered by» use two classes. With one they
  tied with `:root :where(p) { margin: 0 }` from the theme's `theme.json`,
  which loads later and won (0.6 px on Lavandería). Gap from text to
  buttons: 24 px.
- Notice: the link in the text, underlined (WCAG 1.4.1); the «Powered by»
  with a 24 px target (2.5.8); and `view-transition-name: armazon-consent`
  without animation, so it does not jump during the parent theme 0.7.5
  transitions.
- Tests: `tests/webp.test.mjs` (level 2, new) and two more in
  `tests/consent-browser.test.mjs` (level 3). Seen failing before the fix:
  the sizes came out as `.jpg`, the first Tab went to «Skip to content» and
  the gap was 0.6 px.

## 0.5.0 — 05-10-2026

Minor for the plugin (additive only), but **it goes together with parent
theme 0.7.0**, which stops shipping the cookie notice: on each site both are
uploaded at the same time. With this plugin and the old parent, the plugin
steps aside and the parent's notice shows as before.

- **Cookie notice**, brought over from the parent theme with the same
  contract: the same `armazon_consent` cookie and the same revision
  (whoever already chose does not see the notice again), the
  `armazon_consent_categories` filter, the `armazon_consent_*` functions,
  `window.armazonConsent` (`categories`, `has`, `get`, `open`, `grant`), the
  `armazon:consent` event, the `armazon/consent` store, the
  `<script type="text/plain" data-armazon-consent>` tags, the
  `[armazon_consent_settings]` shortcode and the WP Consent API. Why: it is
  functionality, not presentation; a site that changes theme cannot be left
  without a notice, and Matomo already depended on it.
- Link block **`armazon-site/consent`**; the old name `armazon/consent` is
  registered as a hidden alias, so what is already saved still renders the
  link.
- Neutral base styles in the plugin, which read the theme's tokens.
- **«Powered by Estrategia Web»** at the foot of the notice: a link to
  https://estrategiaweb.es/ in a new tab, `rel="noopener"`, without
  `nofollow`. It is changed or removed with the
  `armazon_site_consent_powered_by` filter.
- Hybrid Matomo: its header no longer talks about the «parent theme's
  notice». With any theme there is a notice and, therefore, consent.
- **Fix** (found while testing Matomo with the real notice): if the notice
  hydrated after `window.load`, Matomo did not learn about an expired choice
  and kept its cookies (1 in 3 loads). The notice now fires
  `armazon:consent-ready` once on startup (with `accepted: null` if there is
  no choice) and Matomo listens for it.
- `tools/i18n.mjs` also extracts `blocks/` (PHP and `block.json`).
- Tests: `tests/consent.test.mjs` (level 2) and
  `tests/consent-browser.test.mjs` (level 3); `tests/matomo-browser.test.mjs`
  uses the REAL notice instead of simulating the event. The
  `consent-setup` test route acts as the theme (categories, «Powered by»,
  deferred script).

## 0.4.0 — 03-10-2026

Minor: additive only. No site has to change anything.

- Legal details: `registry` key in the `armazon_site` option (the company
  registry entry as the legal notice writes it, free text), on the screen,
  in REST (merged and sanitized), in the `armazon-site/company` source and
  in `Company::value()`. Company name, tax ID and registered address were
  already there (`legal_name`, `tax_id`, `address`).
- Shortcode `[armazon_company key="…"]`: a company detail inside a sentence
  (the legal notice), escaped and on one line (address and opening hours
  joined with «, »). A binding replaces the whole paragraph.
- Locations: fields `location_static_map` (URL of the static map image,
  only from the site itself: theme path, site path or same domain) and
  `location_static_map_id` (image attachment), for `staticMapUrl` of the
  parent theme's `armazon/map` with core/post-meta in a Query Loop. Also in
  the `armazon-site/location` source.
- Tests: `tests/legal.test.mjs` and `tests/static-map.test.mjs` (level 2).

## 0.3.0 — 03-10-2026

Minor: additive only. No site has to change anything; without Matomo
configured, nothing is printed.

- Matomo: keys `matomo_url`, `matomo_site_id` and `matomo_mode`
  (`cookieless` by default, or `hybrid`) in the `armazon_site` option, and
  its «Statistics (Matomo)» section on the screen. The tracking code goes in
  the `<head>`; nothing is tracked in the admin, previews or for anyone who
  can edit (filter `armazon_site_matomo_track`).
- Hybrid mode: no cookies until the visitor accepts «statistics» in the
  parent theme's notice (`rememberCookieConsentGiven`; on withdrawal,
  `forgetCookieConsentGiven`). It declares the category with
  `armazon_consent_categories`. Its legality is not verified (CNIL).
- Tests: `tests/matomo.test.mjs` (level 2) and
  `tests/matomo-browser.test.mjs` (level 3, with the real matomo.js in
  `tests/fixtures/`).

## 0.2.0 — 02-10-2026

Minor: additive only. No site has to change anything.

- Source `armazon-site/company`: derived key `phone_secondary_href`
  (`tel:` of the secondary phone).
- New source `armazon-site/location`: the details of ONE location, by slug
  (`{"slug":"maioris","key":"location_phone"}`) from any page or from the
  context of a Query Loop (`{"key":…}`). Keys `title`, the `location_*`
  fields and the derived `location_phone_href` and `location_email_href`.
  Also in the editor.
- Clients that are a logo: field `client_image_fit` (`cover` by default or
  `contain`) and class `has-image-fit-contain` on the post (post_class) when
  it is `contain`. No CSS: the theme renders it.
- Public slugs per site: key `rewrite_slugs` in the `armazon_site` option
  (object type-or-taxonomy → slug, `sanitize_title`, empty = the usual one,
  merged by key). It is applied before the `armazon_site_rewrite_slug`
  filter, which still has the last word, and on change the URL rules are
  rebuilt. A site that moved `/clientes/` with the filter from its theme can
  move it to the option (not mandatory: the filter keeps working the same).

## 0.1.0 — 02-10-2026

First version.

- Company details: `armazon_site` option with its own screen, Settings API
  and REST schema; it is saved by merging and invalid data does not
  overwrite what was there.
- Block Bindings source `armazon-site/company` (front end and editor), with
  the derived `phone_href`, `email_href` and `whatsapp_href`.
- Switchable types `client`, `testimonial`, `location`, `project`,
  `portfolio`, with taxonomies `client_sector`, `project_category`,
  `portfolio_category` and their meta fields. Deactivating does not delete
  content.
- SVG upload for administrators, sanitized by allowlist, with dimensions.
- es_ES translation (`.po` and `.l10n.php`).
