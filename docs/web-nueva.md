# Setting up a new site with Estrategia Web

The guide for building a client site with the two shared pieces —the
**parent theme** `estrategia-web` and the **plugin** `estrategia-web`— plus
its own **child theme**. Written on 15-10-2026 from what exists in
Lavandería Mallorca, the only site built this way so far: **the proof that
this scales is that the next site comes out of following this guide without
asking anyone**. Wherever today you have to ask someone, it says **GAP**.

**The real case it is tested against: rebuilding https://gastronomicament.cat**
(Grup Gastronòmicament, since 2006). What is known as of 15-10-2026, from
reading the home page and from David: a gastronomy magazine for the Balearic
Islands, **in Catalan** with Spanish, English and German (probably WPML); it
is **WordPress** (confirmed) on **Raiola Networks** with cPanel, **no SSH**,
several GB (mostly photos); menu Restaurants, Receptes, Alimentació (with a
search box), Vinícola, Actualitat (Fires i rutes, Concursos i premis, Cursos
i tallers, Reportatges i novetats…; about 133 pages of articles) and
Contacte; newsletter («Subscriu-m'hi»), search, comments on articles and
social networks (Facebook, X, Instagram, email); **no branches or
addresses**. Each section says what applies to this site with
«**Gastronòmicament:**». What it needs and we do not have yet, with a
proposal for each item, is in section 8.

The three pieces and what each one carries:

| Piece | Repo | What it carries | What it does NOT carry |
|---|---|---|---|
| Parent theme `estrategia-web` | `armazon-wp-padre` | templates, parts, generic patterns, base `theme.json` | no blocks (since its 1.1.0), no data |
| Plugin EstrategiaWeb Toolkit (folder `estrategiaweb-toolkit`, section 1) | `armazon-wp-sitio` (this one) | everything that is stored or does something: company data, types, blocks, forms, cookies, analytics, redirects, uploads… in **modules** | design |
| Child theme `<client>` | the site's repo | the brand: tokens, section styles, patterns with their look, parts | content (not a single phone number or client name: checked by `theme-has-no-content.test.mjs` in Lavandería) |

---

## 1. What is installed and in what order

1. **WordPress 7.1+**, PHP 8.1+, in the site's MAIN language (Settings ›
   General): Spanish in Lavandería; **Catalan** in Gastronòmicament (see
   8.4: today the plugin only ships `es_ES`).
2. **Our plugin, EstrategiaWeb Toolkit**, in the folder
   **`wp-content/plugins/estrategiaweb-toolkit/`** —its WordPress.org slug—
   even though its main file is still `estrategia-web.php` (without
   `tests/`, `modules/*/tests/` or `tools/`), and activate it. It goes before
   the theme: the parent renders blocks that the plugin registers
   (`estrategia-web/map`, `/carousel`…).
   - **Never in `plugins/estrategia-web/`**, the folder of before the
     WordPress.org approval (20-11-2026): there WordPress.org and MainWP do
     not see it, and next to `estrategiaweb-toolkit/` it is the same plugin
     twice, which can bring the site down. The fleet moved on 23-11-2026 by
     hand on the servers, and this guide and the deployers were not changed:
     España Coopera (30-11-2026) was copied from them and carried the old
     folder until 07-12-2026. An old folder is moved aside with `mv`, never
     deleted from WordPress (its `uninstall.php` wipes the plugin's data).
   - **The deployer ships `main` of this repo, after Plugin Check** (David,
     07-12-2026: «sí, que es más rápido, pero haciendo el plugin check»): its
     battery runs `node tools/wporg.mjs check` (red = stop), «subida» stops
     if `plugins/estrategia-web/` exists, and a `--volver` never brings it
     back. Copy that from `espana-coopera/tools/desplegar.mjs` (header of
     `PLUGIN`, tested in its `tests/deploy-plan.test.mjs`) or
     `estrategiaweb-es/tools/desplegar.mjs`. Afterwards MainWP updates it
     from WordPress.org like any other plugin.
   - The parent theme has the same story pending: WordPress.org may approve
     it as `estrategiaweb-base` (ticket 301412). Until then its folder is
     `estrategia-web`; when it is approved, the same move, by the same rules.
3. **The `estrategia-web` parent theme** (folder `wp-content/themes/estrategia-web/`,
   without `blocks/` if it still has it, without `tests/`). It is not
   activated on its own.
4. **The child theme** (folder `wp-content/themes/<client>/`), and THIS is
   the one activated. If there was already a theme with the same folder,
   see the `switch_theme` trap in the header of
   `lavanderia-mallorca/despliegue/desplegar.mjs`.
5. **The third-party plugins**, from wordpress.org (table below).

### The plugin stack of every site (David, 01-12-2026)

«Tiene que quedar claro y documentado»: these and nothing else, unless the
site's README says why.

| Piece | What | Installed by | Why this one |
|---|---|---|---|
| Parent theme | `estrategia-web` (armazon-wp-padre) | the deployer | the shared design system |
| Child theme | `<client>` (the site's repo, `theme/`) | the deployer | the brand |
| Our plugin | EstrategiaWeb Toolkit, folder `estrategiaweb-toolkit` (this repo) | the deployer (main, after Plugin Check), then MainWP from WordPress.org | everything stored or done: company data, forms, cookies, schema, security headers… in modules (step 2 above: never the old folder `estrategia-web`) |
| Optimiser | **Speed Optimizer** (`sg-cachepress`) | SiteGround, or the deployer | page and browser cache, works outside SiteGround too; our plugin does not cache |
| Security | **Security Optimizer** (`sg-security`) | SiteGround, or the deployer | login attempts, XML-RPC, hardening. The browser headers it does not send are our `security-headers` module (on in every site of ours: issue #40) |
| SEO | **Rank Math** (`seo-by-rank-math`), free | the deployer | descriptions, titles, sitemap, from the site's `content/semilla/seo.json` (estrategiaweb-es and espana-coopera: `tools/seo-rankmath.php`). Our `local-business` module joins its graph. **Yoast** (`wordpress-seo`) only on a site that already had it (Llar d'Estels, Gastronòmicament): never both |
| Maintenance | **MainWP Child** (`mainwp-child`) | BY HAND, from our MainWP dashboard | updates and backups from one panel. Never left active and unconnected: until it is connected, any MainWP dashboard can claim it. Installed and connected in one sitting |
| Multilingual | **WPML** (+ String Translation) | by hand, only if the site is bilingual | paid licence per site; section 5 |

**Removed:** `sg-ai-studio` (SiteGround installs it; we do not use it:
David, 01-12-2026, «ai studio fuera»). The same deployer step deactivates
and deletes it (espana-coopera: `QUITAR`).
A site's deployer keeps this list in code (espana-coopera:
`TERCEROS` in `tools/desplegar.mjs`, step «terceros», which installs and
activates the automatic ones and prints the status of all).

**How it is maintained:** a plugin enters this table only if EVERY new site
needs it, with its why; one only one site needs goes in that site's README.
The edge case is Yoast: it stays where it was, it is not migrated for the
sake of it. The trap: MainWP Child automated by a deployer — it would be
active and claimable from the first deploy.

On a live site the deployer does this (section 6); by hand only on the first
install or on a server without SSH.

## 2. The child theme: how it is created

Copy the structure of Lavandería's (`lavanderia-mallorca/theme/`) and strip
out the brand. The **generic** part (copied as is, changing the prefix):

    style.css            header (Template: estrategia-web) and only base rules
    functions.php        only hooks; prefix <client>_ on every function
    inc/*.php            pattern helpers (one per concern; loaded with glob)
    templates/           front-page, page, page-full, page-hero (the parent's already work)
    parts/               header, footer, navigation-overlay
    languages/           its .po/.l10n.php
    (and at the root of the site's repo, outside the theme: tools/juntar-css.mjs,
    which joins assets/css/*.css into assets/css/dist/: the site loads one sheet)

The **brand** part (made anew for each client):

    theme.json           colours, fonts, radii, shadows, spacing
    styles/block/*.json  one style per section TYPE (not per page)
    assets/css/*.css     the CSS theme.json cannot express, named after the style
    assets/fonts, deco, iconos
    patterns/*.php       sections with their look and neutral sample text

Rules already written down and not repeated here:
`lavanderia-mallorca/theme/README.md` (what goes in the theme and what does
not; stylesheet names; patterns). The ones that matter for the plugin:

- **The plugin's types in a pattern**, always by their registered name,
  asked from the plugin, never hard-coded:
  `"postType":"<?php echo esc_attr( function_exists( 'estrategia_web_type_name' ) ? estrategia_web_type_name( 'client' ) : 'client' ); ?>"`.
- **Company data** goes through Block Bindings
  (`estrategia-web-site/company`, `estrategia-web-site/location`) or through
  `[estrategia_web_company key="…"]`; never written into the theme.
- **The cookie notice categories** the site needs (`maps` if there are
  maps) are declared by the child with the `estrategia_web_consent_categories`
  filter (see `lavanderia-mallorca/theme/functions.php`).
- **FAQs are `core/accordion` with the parent theme's «FAQ (list)» style**
  (`is-style-faq-list`). A child theme never makes its own FAQ format
  (26-11-2026, Llar d'Estels audit: its FAQs were `core/details` inside a
  group, which `modules/faq-schema` cannot read, so no FAQ schema).
- **Anything that lives in a content type** (locations, testimonials…) **is
  listed with a Query Loop and bindings**, never written by hand in pages
  (26-11-2026, Llar d'Estels audit: its three locations were hard-coded in
  four places, and a new location page left links pointing to the old one).
  The card's button goes to the location's page with
  `{"url":{"source":"estrategia-web-site/location","args":{"key":"estrategia_web_location_page_url"}}}`.
  A non-public type (`"public": false`) works too since 2.18.0: core's
  Query Loop drops a type that is not viewable and lists posts (WP 7.1.4,
  `build_query_vars_from_query_block()`), and content-types puts back the
  types it declares (`class-query-loop.php`). Order the loop by
  `menu_order` (the «Order» of each entry), not by title.

**GAP — there is no child theme template.** Today you copy Lavandería and
delete its own stuff by hand; there is no empty `armazon-wp-hijo` with the
structure. Proposal (not done): extract from Lavandería a template repo with
the generic part above and `tools/juntar-css.mjs`, like
`armazon-template-tool` for tools (Armazón, row 23: the generator lives in
the template repo).

## 3. Which modules to turn on

In **Estrategia Web › Modules**. By default the ones Lavandería uses come
switched on; turning a module off does not delete anything it stored.

| Case | Modules |
|---|---|
| Every site | `site` (company data and types), `consent` (cookie notice), `webp`, `uploads`, `external-links`, `featured-images` |
| With a contact or quote form | `forms` |
| With branches and a map | `site` (type `location`) + `map` |
| With a carousel home page | `carousel` |
| With WhatsApp | `whatsapp` |
| With social networks in the footer | `social` |
| Bilingual with WPML | `language-switcher` (and WPML's step 1 done: section 5) |
| Cookieless analytics (Matomo) | `matomo` |
| Google Analytics, Ads or Tag Manager | `google-tags` (off by default; needs `consent`) |
| Site replacing another one (old URLs) | `redirects` (off by default; if Rank Math already handles redirects, only one of the two) |
| No comments | `comments-off` (off by default) |

The full list and what each one does: [README](../README.md#modules),
«Modules».

**Gastronòmicament:** `site` (company data; **none** of our types: it has
no clients or branches; its types are different ones, 8.1), `consent`,
`webp`, `uploads` (and its 2560 px resize and WebP matter for the import,
8.2), `external-links`, `featured-images`, `forms` (Contacte), `social`,
`language-switcher` (four languages, 8.4), `redirects`
**on** (the old URLs, 8.2), `matomo` or `google-tags` depending on what it
measures with today. `comments-off` **off**: it has comments (8.5). No `map`
or `whatsapp` until they are asked for.

## 4. What is configured in the admin

In this order (later steps use earlier ones):

1. **Estrategia Web › Company details** (the menu opens on it): trade name
   and legal name, tax ID (CIF), company registry entry, phone numbers,
   email, address, opening hours, map, WhatsApp, type of business. **Which
   content types the site uses** (clients, testimonials, branches, projects,
   portfolio): **Estrategia Web › Content types**. SVG yes/no: **Settings ›
   Media**; Matomo (URL, site id, mode): **Settings › Analytics** (1.7.0). If the site has a `/clientes/` **page** and the clients
   type, the type's archive would override it: set a different slug in
   `rewrite_slugs` (README,
   [«3. Content types»](../README.md#3-content-types)).
2. **Branches** (if the site has them): one per branch, with phone, email,
   address, opening hours, Google Maps link and *embed*, and the static map
   image («Branch data» panel in the editor).
3. **Clients and testimonials**: title, photo or logo (and «Logo» in the
   image setting if it is one), sector; the testimonial with author and
   rating.
4. **Estrategia Web › Social networks**: the list (name, link, icon).
5. **Estrategia Web › Settings › Cookies**: review what the detector finds and add
   what it cannot see (third-party ones inside an iframe). The policy table
   comes from the `estrategia-web/cookie-table` block.
6. **Estrategia Web › Settings › Analytics** (Google part if `google-tags`): GA4, Ads, Tag Manager.
7. **Forms › Settings**: sender and recipients; **Forms › Forms** lists every form and where it is.
8. **Estrategia Web › Settings › Media › Image uploads** (1.7.0; before, WordPress's Settings › Media): maximum size, pixel threshold and
   whether the original is deleted.
9. **Estrategia Web › Redirects** (if `redirects`): import the CSV of the
   old URLs.
10. **Rank Math**: titles and sitemap per type (they show up as
    `eweb_client`…).

**GAP — the data comes from the client.** There is no onboarding form for
the client to fill in: today David asks for it by email. Minimum list to
ask for: the fields in step 1, branches, logo in vector format (or it gets
vectorised, telling them: it redraws the brand), photos, legal texts (legal
notice, privacy, cookies) and whether there will be English.

**GAP — the legal texts.** Lavandería has them in its seed; there is no
shared template with the blanks marked.

## 5. WPML: yes or no

- **No** (monolingual): it is not installed; the `language-switcher`
  module does nothing without it.
- **With WPML, its step 1 must be done** (`existing_content_language_verified`
  = 1 in `icl_sitepress_settings`), or WPML does not translate the front
  page: `/en/` redirects to `/en/home/`. WPML only hooks its public filters
  (`pre_option_page_on_front` among them) when BOTH `setup_complete` and
  `existing_content_language_verified` are set, and `finish_installation()`
  sets only the first (Lavandería's content seed did exactly that until
  24-10-2026). Check it with
  `wp eval 'echo get_option("icl_sitepress_settings")["existing_content_language_verified"];'`
  (it must print 1). Up to 1.6.1 the plugin's `wpml-front-page` module
  papered over it; it was removed in 1.7.0.
- **Yes**: default language Spanish, second language by directory
  (`/en/`). The types `eweb_location`, `eweb_client`, `eweb_testimonial` and
  the taxonomy `eweb_client_sector` translatable «showing the original if
  missing» (mode 2); pages, translatable (mode 1). Which branch fields are
  copied and which are translated is defined in the plugin's
  `wpml-config.xml`. **The trap** (measured in Lavandería): WPML does not
  read the `wpml-config.xml` of a plugin activated without its hooks until
  one of its screens is opened; the deployer forces it
  (`WPML_Config::load_config_run`).
- **The WPML licence is Estrategia Web's** (David, 03-12-2026): a company
  account on wpml.org with **unlimited sites**, so a client site never buys
  its own. Each site is registered with its own **site key**, generated in
  that account (Account › Sites › Add new site, the site's exact URL) and
  pasted in the site's WPML › Plugins › Register. The account login lives
  in 1Password, vault «Estrategia Web», item «WPML - cuenta de empresa».
  The plugin files come from a site that already has them (Lavandería's
  server, read only: see `lavanderia-mallorca/tests/server.mjs`).
  **Who and when:** whoever puts WPML on a new site registers it in the same
  session, staging subdomains included (the key is per URL: when the site
  moves to its final domain, a new key for that URL). **Trap:** an
  unregistered WPML works, so nobody notices; it only stops getting updates
  and its admin keeps a banner. Check it before calling a site done (tested
  on Lavandería, 03-12-2026):
  `wp eval 'echo WP_Installer::instance()->get_site_key("wpml") ? "registered" : "NOT registered";'`

## 6. The seed and content loading

The **seed** is the starting content in files (`content/semilla/` in the
site's repo): pages in block HTML, collections (branches, clients, stories,
posts…), menus, company data, the content photos, and one folder per extra
language. In production the content belongs to the client: the seed is for
**bootstrapping** and for the local WordPress, not for syncing.

**Since 2.23.0 (03-12-2026) the plugin applies it**, inside WordPress, with
the `migraciones` module:

    wp estrategia sembrar <seed folder> [--seco] [--pisar=a,b] [--fases=a,b] [--activar-idioma]

Idempotent, with **fingerprints**: what was edited in the admin after a
seeding is not overwritten (CONFLICTO) unless `--pisar` names it; `--seco`
says what it would do and writes nothing; it exits with an error if
anything fails, so the deploy goes red. Never on a visit: WP-CLI only, like
`wp estrategia migrar`. **Same module, two commands: `sembrar` starts the
site; `migrar` (the child theme's dated migrations) changes it afterwards.**

The deploy uploads `content/semilla/` **outside `public_html`** (it is a
content package, not part of the theme) and runs `sembrar` on it; then
`migrar`. The seed format, phase by phase, the collections that replace
each site's own phases, the languages with WPML, and what each existing site
changes to move to it: [modules/migraciones/README.md](../modules/migraciones/README.md).

**Photos, David's criterion.** DESIGN photos (what templates and patterns
use: drawings, textures) go inside the **child theme** (`{{tema}}`). CONTENT
photos (what ends up in the media library: pages, collections, the logo) go
in the seed's `media/`, never in the theme. The test: should the client be
able to change it from the admin? → content. Edge case: **the logo is
content** (`site_logo`), and so is a front page's big photo.

What it replaces: each site's `content/semilla/cargar.mjs` (REST from
outside, or an SSH bridge with `puente.php`), `idiomas.php`, `decidir.mjs`,
`tipos.mjs` and `idiomas.mjs`, four diverging copies where a fix in one had
to be carried to the others by hand. That was the «armazon-wp-carga»
proposal of this section; it went into the plugin instead of a shared repo
because the plugin is already on every site and runs where the data is.
Until a site moves (piloto first), its `cargar.mjs` keeps working: the
fingerprints are the same keys and the same computation, so it can move
without a false conflict (the one exception, in the module's README).

What is still per site: `despliegue/desplegar.mjs` (constants at the top),
`bajar-contenido.mjs` (download and «un-fill» the markers) and the
migrators with `--destino`/`--wp-path`.

**GAP — no seed template.** The pages of a new site are written or
designed from scratch (in Lavandería they came from the design kit); there
is no minimal seed (home, contact, legal pages) to start from. The test
seed of the module (`modules/migraciones/tests/semilla/`) shows the shape,
not a starting text.

## 7. Checklist before going live

- [ ] Plugin, parent and child at the `main` versions, packaged from HEAD
      (not from the working tree); the plugin in `estrategiaweb-toolkit/`,
      with `node tools/wporg.mjs check` green, and no `plugins/estrategia-web/`
      on the server (section 1, step 2).
- [ ] The site in MainWP, and MainWP sees our plugin (it lists it with its
      version). If it does not, the folder is wrong.
- [ ] Backup of the database and of `wp-content` (the deployer does it; by
      hand, before anything else).
- [ ] **Dry-run migrators read**: the Armazón one (old sites only) and the
      type prefix one (`--seco`), with no unexplained warnings.
- [ ] Modules: the ones from section 3, and none extra.
- [ ] Company data complete; types ticked; slugs that do not override
      pages.
- [ ] Cookie notice: categories declared (`maps` if there are maps), no
      third-party content before accepting (the deployer measures it with
      Playwright), policy table with every cookie.
- [ ] Legal pages linked in the footer and in the notice.
- [ ] Accessibility **measured**: `node E:/Repositories/atlas/bin/kit-accesibilidad.mjs <url> --contraste`
      (zero failures is not «compliant»: say it that way).
- [ ] Images in WebP and none broken (`comprobar-imagenes.mjs`).
- [ ] With WPML: `/en/` responds, the language switcher shows up, the
      «copy» fields of the branches reach the translation.
- [ ] Rank Math: sitemap with the visible types; titles per type.
- [ ] Forms: a test submission reaches the recipient.
- [ ] Full test suite of the plugin, the parent and the child green.
- [ ] David's OK, verbatim, for `desplegar.mjs --ok "<phrase>"`.

## 8. What Gastronòmicament needs and we do not have yet

Five gaps, each with a **proposal** (not done: it is decided and done when
the time comes). The criterion for deciding where each thing goes is the
Armazón one: if the next site would do it the same way without knowing what
it is about, it belongs in the plugin; if not, it belongs in the site.

### 8.1 Site-specific content types (restaurant, recipe, product, winery)

Ours (clients, testimonials, branches…) belong to any corporate site; a
«restaurant» with its cuisine and its price belongs to this site.
**Proposal: a site-specific plugin** (`gastronomicament-tipos`, in the
site's repo, next to the child theme), **not the child theme** (what is
stored cannot disappear when the theme changes: README, first section)
**nor the shared plugin** (the next site would not do it the same way). And
so it is not reinvented every time, the shared plugin gives it **the
mould**:

- Declare a type with the same shape as `Content_Types::definitions()`
  (labels, translatable slug, supports, taxonomy, METAS with their
  sanitising) through a filter, e.g. `estrategia_web_content_types`, and let
  the shared plugin do the rest: registering, `rewrite_slugs`, the fields
  panel (`Meta_Panel`), the WPML copy of the «copy» fields and its test.
- **The site's own prefix** in its names (`gm_restaurant`, metas
  `gastronomicament_…`): `eweb_` is only for the shared plugin's types.
- Integration, same as ours: Query loops by `"postType"`, fields through
  `core/post-meta`, its own `wpml-config.xml` at the root of THAT plugin
  (WPML reads it from every active plugin), and the rules in this guide
  (fingerprints, seed) do not change.
- **GAP**: the mould filter does not exist; today a site-specific type is
  registered by hand with `register_post_type` and has no fields panel or
  WPML copy.

### 8.2 IMPORTING what already exists (thousands of posts, media, old URLs)

The seed and `cargar.mjs` are for **creating** a site from files; here a
live site has to be **brought over**. **Default procedure for hosting
without SSH** (which is Raiola's case):

1. **Database**: backup through cPanel (Backup › database) or phpMyAdmin
   (Export). It is imported LOCALLY and it is the MAIN route: it keeps what
   the REST API does not provide, above all the **WPML translation
   relationships** (`icl_translations`), the settings and the metas that are
   not in REST.
2. **Photos** (`wp-content/uploads`, several GB): over **FTP with an
   incremental mirror** (`lftp -e "mirror --only-newer --parallel=4 …"`),
   with a cPanel FTP account **restricted to `wp-content/uploads`**. **Not a
   single zip**: with GB it breaks off, and it cannot be resumed.
3. The old site **keeps publishing** while it is rebuilt: on switchover
   day, a **final resync** of only what is new (another `mirror
   --only-newer` and the new database posts, by date).
4. On import, the `uploads` module (2560 px and WebP) **reduces the
   weight**: **measure before and after** (GB of `uploads`, average weight
   per photo) and write it down, since it is an argument for the client.
5. **Old URLs → `redirects`**: if they change (permalink structure,
   categories), export old and new ones and import the CSV in
   Estrategia Web › Redirects (`wp estrategia-web redirects import`).
6. The **REST API** (with an application password of a read-only user,
   kept outside the repo) is left for **live checking**: how many posts and
   media there are today, which custom types and taxonomies are registered,
   and whether it returns language and translations. **The trap**: core
   REST does NOT include the WPML relationships; depending on the WPML
   version and configuration they are exposed or not. That is why it is not
   the import route.

**First thing once you have access**: whether the plan has SSH (if it does,
`wp db export` and `rsync` replace steps 1 and 2), the WPML version, whether
REST returns `lang`/translations, the custom types and taxonomies registered
(by a plugin or by the theme: 8.1), and the number of posts and media
items. **GAP**: there is no importer; the proposal is a script in the site's
repo, idempotent and with `--seco`, that goes from the local copy to the new
structure (custom types, blocks) and writes the redirects CSV.

### 8.3 Newsletter («Subscriu-m'hi»)

**We have nothing.** Proposal: do **not** store subscribers in WordPress
(personal data, unsubscribes, sending: it is a whole service); a **form from
the `forms` module** that sends the sign-up to a newsletter service (Brevo,
Mailchimp, MailerLite…) through its API, with the checkbox consent and the
service's own double opt-in. It fits as one more `forms` action («on submit,
subscribe to list X»). **GAP**: which service it uses today, how many
subscribers it has and whether they are migrated (the data belongs to it
and its readers: that is the client's call under its GDPR).

### 8.4 Four languages and Catalan as the main one

- **WPML with four languages** (ca, es, en, de): only tested with two.
  What has to be checked: the switcher (`language-switcher`) with four, the
  translated home page (WPML itself, with step 1 done: section 5), the loader (`cargar.mjs` has
  English hard-coded: `LANG = 'en'`) and translated slugs (the /en/ trap:
  URL rules are rebuilt with the request's language; README).
- **Catalan as the main language**: the strings of the plugin, the parent
  and the child exist in `es_ES`; **`ca` is missing**. Proposal: `ca.po` in
  all three with `tools/i18n.mjs` (merges and compiles), in the **informal
  (tu) imperative** for buttons (David's rule for Catalan interfaces), and
  reviewed against David's vocabulary before going live.
- Type and page slugs are translated with gettext: on a live site, **pin
  them** (`rewrite_slugs`) before changing or adding languages.
- **GAP**: who translates into German and who reviews the Catalan.

### 8.5 Comments

Lavandería turns them off (`comments-off`). Here there are comments on
articles: the module is left **off** and the site uses WordPress comments.
Proposal: prior moderation (Settings › Discussion), no links, with the
privacy notice in the form. The parent theme's `single.html` has the
comments block since its 1.2.0 (branch `ew-web2026`, 28-10-2026, made for
estrategiaweb.es, the first site with a blog: also cards in the listings,
author, reading time and related posts); with `comments-off` on it renders
nothing. **GAP**: how much spam it gets today and whether
it uses anything (Akismet or other) — checked with the database copy (8.2).

## How to maintain this guide

- **Who and when**: whoever sets up a site. Every step they had to ask
  about is written here in the same commit, and a **GAP** that gets closed
  is removed (with the commit that closes it).
- **Criterion**: what goes in is what would be done the same way on the
  next site without knowing what it is about (Armazón: «the structure
  travels, the content does not»). What belongs to a specific site goes in
  that site's repo.
- **Boundary case, by name**: the type slugs (`/clientes/`). They belong to
  the plugin and are pinned per site in `rewrite_slugs`; NOT in the child
  theme.
- **The trap**: this guide was written with ONE site built. Whatever it
  calls «generic» is a hypothesis until the second one; if something here
  did not hold, it is fixed here, not only in the new site.
