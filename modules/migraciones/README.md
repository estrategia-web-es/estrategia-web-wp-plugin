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
WPML by pair (trid), not by slug. A translated page that already exists is
not touched (it is translated in WPML) unless `--pisar=<language>/<slug>`.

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
keep working: same keys, same computation. **Keep the slugs** the old phases
made (Lavandería's clients: `slug` or the name slugified; its testimonials:
`opinion-<author>`), or the seed creates new entries next to the old ones. The
site's local test WordPress, which seeds today with `cargar.mjs` over REST,
needs WP-CLI inside Playground (`"extraLibraries": ["wp-cli"]` in the
blueprint) or to call `Sembrador` the way
[tests/sembrar-playground.mjs](tests/sembrar-playground.mjs) does.

| Site | What changes |
|---|---|
| **lacasadelossmith-web** | `historias.json` → `colecciones/historias.json` (type `portfolio`, taxonomy `portfolio_category`, `extracto` = the place, `imagen`); `ca/historias.json` → `ca/colecciones/historias.json` (`terminos.portfolio_category`, `elementos.<slug>.extracto`). Its `idiomas.php` lacks `semilla_huella_normalizar()`: the first seeding gives ONE false conflict on `portada` → `--pisar=portada` once |
| **lavanderia-mallorca** | `clientes.json` → `colecciones/clientes.json` (`client` + `client_sector` with `"marcador": "sector"`, metas `estrategia_web_client_image_fit` and `_business_type`) and `colecciones/opiniones.json` (`testimonial`, the text as `contenido`, author and rating metas); `sedes.json` → `colecciones/sedes.json` (the keys of `CAMPOS_SEDE` as `meta`, the hours as JSON text, `"imagen": ""`); `en/` → the same tables and `en/colecciones/*`. Each client photo's alt (= its name) moves to `media/alt.json` |
| **estrategiaweb-es** | testimonios, sedes, portfolio (`"marcador": "categoria-portfolio"`), blog categories and posts → `colecciones/` (posts: type `post`, `contenido_fichero`, `fecha`, `autor`, `destacada`, `comentarios: false`). No languages |
| **llardestels-web** | `sedes.json` → `colecciones/sedes.json`. No languages |

## Tests

- [tests/sembrar.test.mjs](tests/sembrar.test.mjs) (level 1): translation
  pairs, media slug, the fingerprint decision, type names in the markup,
  reading a seed, and that nothing seeds on a visit.
- [tests/sembrar-playground.mjs](tests/sembrar-playground.mjs) (workbench,
  ~1 min): the whole story with the minimal seed [tests/semilla/](tests/semilla/)
  (es + ca) on a real WordPress with WPML: a dry run that writes nothing,
  seeding, again with no changes, an edit in the admin that is not
  overwritten, a dry run with `--pisar` that writes nothing, and `--pisar`.
  Not level 2 because the budget of expensive tests only goes down without
  David's OK.
