# Module `migraciones`: seeding and migrating content

Two WP-CLI commands, both run only by the deploy (never on a visit), and the
module is `Default: off` because it **writes content**:

| Command | When | What it does |
|---|---|---|
| `wp estrategia sembrar <folder>` | when a site **starts**, and whenever the local WordPress is rebuilt | applies a **seed** (the starting content in files): creates what is missing and updates what nobody touched in the admin |
| `wp estrategia migrar` | **afterwards**, on every deploy | applies once each dated migration of the child theme's `migraciones/` |
| `wp estrategia estado` | when needed | lists applied and pending migrations |

Why each decision, the trap of the fingerprints and how it is maintained are
in the header of [module.php](module.php). Here: the **seed format** and
**what each site changes** to move to `sembrar`.

## `wp estrategia sembrar`

    wp estrategia sembrar <folder> [--seco] [--pisar=<list>] [--fases=<list>] [--activar-idioma]

- `--seco`: only reads and says what it would do. Writes nothing (not even the lock).
- `--pisar=inicio,portada,ca/inici`: writes those even if edited in the admin.
  A slug, a settings group (`ajustes`, `redes`, `negocio`, `portada`),
  `cookies`, a taxonomy key (`client_sector`: rename its terms) or a
  translated page (`<language>/<translated slug>`).
- `--fases=paginas,menus`: only those phases, in their order.
- `--activar-idioma`: at the end of «idiomas», finishes WPML's wizard and sets
  the step-1 mark (`existing_content_language_verified` = 1). Without it the
  languages are seeded but **invisible** (docs/web-nueva.md §5).

It exits with an error (and the deploy goes red) if anything fails. A
CONFLICTO is not an error: they are listed at the end. Idempotent: running it
twice duplicates nothing.

## The seed

It is the format of the sites' `content/semilla/` today, the same one:

| File | Phase | What it is |
|---|---|---|
| `empresa.json` | ajustes, portada | **required**. `sitio` (nombre, lema, logo, icono), `estrategia_web_site` (keys starting with `_` are notes), `negocio_local.tipo`, `redes.lista` |
| `paginas.json` + `paginas/<slug>.html` | paginas, portada | **required**. `portada`, `blog`, `privacidad`, `entradas_por_pagina` and `paginas` (`slug`, `titulo`, `plantilla`, `descripcion` → excerpt, `padre`) |
| `tipos-contenido/<name>.json` | tipos | definitions for the content-types module (the file is named as its `name`) |
| `media/**` + `media/alt.json` | medios | the **content** photos (see «Photos»); `alt.json`: path → alt text |
| `colecciones/<name>.json` | colecciones | entries of any type with their terms (below) |
| `formularios/<formId>.html` | formularios | `eweb_form` entries, slug = formId |
| `bloques/<slug>.html` | bloques | synced patterns |
| `menus.json` | menus | `wp_navigation` by slug; items `pagina`, `url`, `termino`/`categoria` (+ `taxonomia`), `clase`, `hijos` |
| `cookies.json` | cookies | cookies CONFIRMED in Estrategia Web › Cookies |
| `<language>/` (`ca/`, `en/`…) | idiomas | the translation: see «Languages» |
| `wpml.json` | idiomas | optional: `tipos` and `taxonomias` → WPML mode, over the built-in ones |
| `fases/<name>.php` | its own | a phase in code, only if it cannot be said as data (below) |

A `.html` of `formularios/` or `bloques/` may start with
`<!-- semilla: titulo="…" -->`.

### Collections: each site's own phases, as data

What used to be one phase per site (sedes, historias, clientes, opiniones,
portfolio, entradas) is one file:

```json
{
  "tipo": "portfolio",
  "taxonomias": {
    "portfolio_category": {
      "marcador": "categoria-portfolio",
      "terminos": [ { "slug": "mallorca", "nombre": "Mallorca", "padre": "" } ]
    }
  },
  "elementos": [
    {
      "slug": "maria-toni",
      "titulo": "María & Toni",
      "contenido": "<!-- wp:paragraph -->…",  "contenido_fichero": "historias/maria-toni.html",
      "extracto": "Sóller, Mallorca",
      "estado": "publish", "orden": 1, "fecha": "2026-05-01 10:00:00", "plantilla": "…", "padre": "slug",
      "imagen": "historias/maria-toni.jpg",
      "meta": { "estrategia_web_location_phone": "971…" },
      "terminos": { "portfolio_category": [ "mallorca" ] },
      "autor": "login", "comentarios": false, "destacada": true
    }
  ]
}
```

- `tipo` and the taxonomy keys as **plugin keys** (`portfolio`,
  `client_sector`): they become the registered name (`eweb_portfolio`). A type
  that is not the plugin's (`post`, `category`) goes as is.
- Everything is optional but `slug`. Default `orden`: its position (1, 2…).
  `imagen: ""` REMOVES the featured image. `meta` values go as they are: if
  the plugin expects JSON text (a location's hours), write it as text.
- `marcador`: the name of an own marker, `{{categoria-portfolio:mallorca}}` →
  the term's id. Without it, `{{termino:portfolio_category/mallorca}}` works.

### Markers in the `.html`

`{{tema}}` (the child theme's URL: **design** photos), `{{media:path}}` and
`{{media-id:path}}` (an attachment of `media/`: **content** photos),
`{{pagina:slug}}`, `{{bloque:slug}}`, `{{formulario:id}}`,
`{{termino:taxonomy/slug}}` and the `marcador` ones. One that cannot be
resolved stops the seeding. The `{{nombre}}`, `{{email}}` of the forms'
notices are not ours and stay.

### Languages

One folder per language with its `paginas.json` (`origen`, `slug`, `titulo`,
`descripcion`; `sin_traducir`), and the pair tables: `paginas/<slug>.json`,
`formularios/<id>.json`, `bloques/<slug>.json` (`textos`, `iguales`; the rule
is in [includes/class-traduccion.php](includes/class-traduccion.php)),
`menus.json` (the same items, their text), `colecciones/<name>.json`
(`terminos.<taxonomy>.<slug>` → name; `elementos.<slug>` → `titulo`,
`extracto`, `meta`, `contenido` or `textos`/`iguales` pairs; `sin_traducir`)
and `empresa.json` (`sitio.lema`). Everything is LINKED to its original in
WPML by pair (trid), not by slug.

A translated page is refreshed like any other entry, by its fingerprint: a
change in `<lang>/` arrives on the next seeding, and one edited in the admin
is a CONFLICTO that only `--pisar=<language>/<slug>` overwrites. It is
written with its **translated parent** and the **template its original has
stored**, and linked as `/<lang>/<translated ancestors>/<slug>/`
(`Plan::datos_pagina_traducida`, `Plan::ruta_traducida`). Why (tabellium.com,
19-12-2026): before, an existing translation was skipped unless
`--pisar=<language>/<slug>` named it, so no text change ever reached the
site; and it was written with parent 0, so WPML copied the original's parent
and template onto it after its fingerprint was saved — every translation of a
child page read «edited in the admin» with nobody touching it, and every link
to it answered 301. Edge case: a page whose parent is in `sin_traducir`
hangs from the language root (there is no translation to hang from). The
trap: the template is read from the original's ROW, not with
`get_post_meta()` (WPML answers in the current language), and a template the
seed does not name (the front page's) still counts, because WPML copies it.

### Photos: where each one goes

David's criterion: **design** photos (what templates and patterns use:
drawings, textures) live INSIDE the child theme, reached with `{{tema}}`;
**content** photos (what ends up in the media library: pages, collections,
the logo) do NOT go in the theme: they travel in the seed's `media/`, a
content package apart. The test: should the client be able to change it from
the admin? → content. Edge case: **the logo is content** (`site_logo`, changed
in Appearance), and so is the big photo of a front page.

### A phase in code: `fases/<name>.php`

Only if it cannot be said as data. It returns an object that extends
[`Fase`](includes/class-fase.php), runs after the phase `despues()` names, and
writes through the Sembrador's helpers (`guardar`, `termino`,
`guardar_opciones`, `rellenar`, `medio_id`), which are what respects
`--seco`, `--pisar` and the fingerprints.

## Moving a site from `cargar.mjs` to `sembrar`

Common to the four: switch the `migraciones` module on; in the deploy, upload
`content/semilla/` OUTSIDE `public_html` and call
`wp estrategia sembrar <that folder>` instead of `cargar.mjs --ssh`; the
options `--solo`, `--pagina` and `--formulario` become `--fases`; and once the
pilot is fine, delete `cargar.mjs`, `decidir.mjs`, `tipos.mjs`, `idiomas.mjs`,
`idiomas.php`, `puente.php` and their tests. The fingerprints already stored
keep working: same keys, and the computation is NOT always the same, so the
plugin bridges the two differences the first pilot found (2.23.1,
[includes/class-huellas.php](includes/class-huellas.php)): a settings
fingerprint made without normalising (an `idiomas.php` without
`semilla_huella_normalizar()`) counts as untouched and is rewritten in the
new form after seeding; and an entry the old load left WITHOUT a fingerprint
is adopted (no conflict, its fingerprint saved) if the seed would leave it as
it is, and is a conflict only if it would change it. What neither bridges: a
fingerprint that was already broken under `cargar.mjs` (it did not match
there either) is a conflict here too: `--pisar` it once. **Keep the slugs** the old phases
made (Lavandería's clients: `slug` or the name slugified; its testimonials:
`opinion-<author>`), or the seed creates new entries next to the old ones. The
site's local test WordPress, which seeds today with `cargar.mjs` over REST,
needs WP-CLI inside Playground: the way
[tests/sembrar-playground.mjs](tests/sembrar-playground.mjs) runs it (a
runPHP step per command, with `$_SERVER['argv']` set). Not Playground's own
«wp-cli» step: with WPML it dies (see «Tests»).

| Site | What changes |
|---|---|
| **lacasadelossmith-web** | `historias.json` → `colecciones/historias.json` (type `portfolio`, taxonomy `portfolio_category`, `extracto` = the place, `imagen`); `ca/historias.json` → `ca/colecciones/historias.json` (`terminos.portfolio_category`, `elementos.<slug>.extracto`). Its `idiomas.php` lacks `semilla_huella_normalizar()`: since 2.23.1 that is no conflict (above). The pilot (03-12-2026, before 2.23.1) asked `--pisar` in 16 places: `ajustes`, `portada`, `portfolio_category` («&» in a term name), the two forms (no fingerprint) and 11 Catalan translations (its collection's ten elements and one menu). With 2.23.1 the first seeding should ask only for those 11, whose fingerprints were already broken under `cargar.mjs` — and for the forms only if their stored content differs from the seed's. Expected, not yet measured on the site |
| **lavanderia-mallorca** | `clientes.json` → `colecciones/clientes.json` (`client` + `client_sector` with `"marcador": "sector"`, metas `estrategia_web_client_image_fit` and `_business_type`) and `colecciones/opiniones.json` (`testimonial`, the text as `contenido`, author and rating metas); `sedes.json` → `colecciones/sedes.json` (the keys of `CAMPOS_SEDE` as `meta`, the hours as JSON text, `"imagen": ""`); `en/` → the same tables and `en/colecciones/*`. Each client photo's alt (= its name) moves to `media/alt.json` |
| **estrategiaweb-es** | testimonios, sedes, portfolio (`"marcador": "categoria-portfolio"`), blog categories and posts → `colecciones/` (posts: type `post`, `contenido_fichero`, `fecha`, `autor`, `destacada`, `comentarios: false`). No languages |
| **llardestels-web** | `sedes.json` → `colecciones/sedes.json`. No languages |

## Tests

**The rule (David, 03-12-2026: «el cupo está para algo»): the budget of
expensive tests is not raised; an expensive test is moved down a level, and
the code is refactored if that is what it takes.** It is written in the
header of [tests/test-budget.test.mjs](../../tests/test-budget.test.mjs)
(«OVER THE BUDGET…», with this module as its second case). So the decisions
of `sembrar` live in the pure [`Plan`](includes/class-plan.php) and
[`Sembrador`](includes/class-sembrador.php) only asks WordPress, calls Plan
and writes.

- [tests/sembrar.test.mjs](tests/sembrar.test.mjs) (**level 1**, in the
  battery): create/update/trash, fingerprints, «would it change?», every
  marker, a collection element, menu items, WPML's modes, cookies, the plan
  of a language; translation pairs, media slug, reading a seed, and that
  nothing seeds on a visit. Each case seen red with a mutation.
- [tests/sembrar-playground.mjs](tests/sembrar-playground.mjs) (**workbench**,
  not in the battery, ~2-3 min): the REAL command, `wp estrategia sembrar`,
  run by WP-CLI inside one Playground with WPML, on the minimal seed
  [tests/semilla/](tests/semilla/) (es + ca): `--seco` on an empty site
  writes nothing; seeding with `--activar-idioma` (ONE run on the empty site:
  the seed's own content type, `tipos-contenido/eweb_portfolio.json`, serves
  its collection in the same run); then the pilot's cases (2.23.1): WPML's
  Catalan copy of a photo given to the Catalan entries (made by the step:
  the workbench's WPML does not copy media), a form without a fingerprint
  equal to the seed, the settings fingerprints in the old form and a term
  with «&» — the next seeding has no conflict, the Spanish side keeps the
  original photo and the Catalan side its copy; again, and a third time all
  «igual»; an edit in the admin that is not overwritten; `--seco --pisar`
  writes nothing; `--pisar` with `--fases`; an unknown phase is an error.
  `EW_WPML_DIR=none` for without WPML. Run it before a pull request that
  touches `sembrar`, and say the result there. Playground ends with exit 1
  on purpose: the last step (the unknown phase) is an `exit(1)` and stops
  the blueprint; the checks are what count.

### WP-CLI for the workbench: `wp-cli.phar`

It is not in git and nothing downloads it on its own. **Without it the
command cannot be tried locally** — and an agent may be denied the download
(it happened on 03-12-2026: running a phar fetched from the network was
refused, and the command went unchecked until a person fetched it). So a
person gets it, once per machine:

1. Download the official build:
   `https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar`
2. Check it against its published hash, the same URL plus `.sha512`
   (`sha512sum wp-cli.phar` must print that value). Do not use one that does
   not match.
3. Leave it in `tests/.cache/wp-cli.phar` (ignored by git, next to the
   Playground CLI), or anywhere and point `EW_WP_CLI_PHAR` at it.

Measured on 03-12-2026: WP-CLI 3.0.1. Without the phar the workbench says
where to get it and stops.

The traps of running WP-CLI in Playground, all found with this:

- **Playground's own «wp-cli» step dies with WPML.** It runs WP-CLI inside a
  request where `$_SERVER['argv']` is `''`, and WPML reads it when it sees
  WP-CLI (`Plugins::stopPluginActivation`): `TypeError` in `in_array()`. The
  workbench sets `$_SERVER['argv']` itself.
- **One Playground per command does not work**: with WordPress kept on disk
  between boots, WPML's trid allocator could not take its lock on the mounted
  SQLite, and after ten boots there was no database connection. And a PHP
  process inside Playground cannot start another one (`passthru('php …')`
  gives 1 and no output). Hence one boot, one request per command.
- Every boot has another port, so links written into the content change
  between boots: another reason for one boot.
