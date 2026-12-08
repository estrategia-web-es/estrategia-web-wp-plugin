<?php
namespace EstrategiaWeb\ContentTypes;

defined( 'ABSPATH' ) || exit;

/**
 * Module Name: Content types
 * Description: Build your own content types, taxonomies and fields from the panel (or start from a template: clients, testimonials, locations, projects, portfolio), with the editor panel, Block Bindings and WPML generated.
 * Default: on
 * Requires:
 * Category: Content
 *
 * THE CONSTRUCTOR (17-10-2026, David: «la idea del constructor es poder
 * crear tus propios tipos… para mí es dato: un JSON en content»). Each
 * definition is DATA of its site: a JSON stored in the database
 * (includes/class-store.php), made and edited in «Estrategia Web → Content
 * types» (includes/admin/class-page.php + assets/constructor.js) through the
 * REST route estrategia-web/v1/content-types (includes/class-rest.php, which
 * validates and protects what is published: includes/class-changes.php).
 * A site's repo keeps them in content/ as JSON, like its pages and settings:
 * its content load puts them into a new or local site through that route,
 * and its «download the content» script brings them back. In production the
 * database rules: a load never overwrites a definition edited in the panel.
 *
 * TEMPLATES (includes/class-templates.php, templates/*.json): the five types
 * modules/site used to register in PHP, as definitions with the same names.
 * «Add testimonials» copies one into the database. A site that had them
 * registered by modules/site gets them stored ONCE, with the URLs it serves
 * today, and «enabled_types» still switches them: includes/class-site-types.php.
 *
 * DEFAULT: ON since that move (17-10-2026, decided by David): the types of
 * every corporate site live here now. With no definitions it registers
 * nothing; what a site sees is the «Content types» screen.
 *
 * JSON FILES, the first way (15-10-2026), stay as a READ-ONLY second
 * source: <child theme>/content-types/*.json and any folder added with the
 * filter estrategia_web_content_types_dirs. Why they stay, and what wins when
 * a name is in both: class-loader.php. First site with files:
 * a client site (restaurant, recipe, product, winery).
 *
 * THE SCHEMA, in short (the full list: content-types.schema.json, which is
 * also what the code editor uses for autocomplete — put
 * "$schema": "<path to it>" at the top of each file):
 *
 *   one definition = one post type
 *   template       set when copied from a template (the names it ships keep
 *                  the plugin's prefixes; Schema::validate())
 *   prefix         the site's own, «xxx_», checked with
 *                  `node tools/buscar-colisiones.mjs '[\x27\x22]xxx_'`.
 *                  eweb_, estrategia_web_, ew_ and wp_ are refused.
 *   name           the post type, starts with prefix, ≤ 20 characters
 *   slug           a string or locale → string ({"ca": "restaurants",
 *                  "es": "restaurantes"}); ASCII lowercase, digits, - and /;
 *                  never the same as another type's or taxonomy's in the
 *                  same language. Registered: the SITE language's. With
 *                  WPML + String Translation, the rest become WPML slug
 *                  translations (class-wpml.php, sync_slugs()).
 *   labels         {singular, plural} required; details (panel title),
 *                  featured_image, set_featured_image optional
 *   description, icon, supports, public,
 *   has_archive, show_in_rest, hierarchical, menu_position,
 *   wpml           translate | display-as-translated | ignore
 *   taxonomies[]   an object (declared here; name ≤ 32) or the name of one
 *                  declared in another file (or category / post_tag)
 *   fields_box     sidebar (default) | main: where the fields are edited
 *                  (2.0.0; class-fields-panel.php)
 *   groups[]       {key, label, collapsed}: the sections of the main box
 *   fields[]       name (the meta key, with prefix), type, label, help,
 *                  required, default, wpml (copy | translate | ignore), group,
 *                  options (select), post_type (relation), min/max/integer (number),
 *                  true_label/false_label (boolean: what the binding shows; "" = nothing),
 *                  fields/min/max/item_format/item_label (repeater: its subfields,
 *                  how many rows, a row as the binding shows it, a row's name)
 *   Field types: text, textarea, number, url, email, tel, image (attachment
 *   ID), date (YYYY-MM-DD), select, relation (ID of a post of a given type),
 *   boolean, rating (0–5, stars), embed (a map embed; the whole <iframe>
 *   may be pasted), local_image (an image of this site by theme path, site
 *   path or same-host URL), hours (opening hours per day of the week, JSON
 *   text: includes/class-hours.php), time (HH:MM), repeater (a list of rows,
 *   each with its subfields — text, textarea, number, date, time, select,
 *   url, email, tel —, JSON text, a list in REST: includes/class-repeater.php,
 *   example examples/demo_esquela.json). Labels, help and option labels are a string or an object
 *   locale → string ({"ca": "…", "es": "…", "en": "…"}).
 *   The REPEATER (24-11-2026, for a client site's obituary notices: the acts
 *   of each one) is ONE level: no repeater, image or relation inside a row.
 *   The boundary, with a name: a recipe's ingredients still go as blocks in
 *   the content — a repeater is for rows of DATA a template shows the same
 *   way every time (an act's day, time and place), not for text a person
 *   lays out. Example: examples/demo_restaurant.json.
 *   gallery and group (issue #36) READ AND WRITE what ACF Pro stored,
 *   without migrating it. gallery: several images in order, an array of ID
 *   strings in ONE meta (includes/class-gallery.php). group: subfields shown
 *   together, each in its own meta «<group>_<subfield>»
 *   (includes/class-group.php); a date subfield or field may say
 *   "storage": "Ymd" (20261126). Data that already exists under its own name
 *   is declared with "adopt": true (see ADOPT).
 *   NOT supported yet: ACF's repeater layout (a count in the meta, one meta
 *   per row and subfield): the repeater stores ONE meta with JSON
 *   (class-repeater.php says what supporting it would take).
 *
 * ADOPT (2.22.0, issue #35): the prefix rule exists so a new name never
 * collides. It gets in the way of a site whose types, taxonomies and meta
 * ALREADY exist without prefix and cannot be renamed (URLs, thousands of
 * entries, WPML, Yoast). A type, a taxonomy or a field may say "adopt": true
 * and then keeps its exact name: the module registers it as is and touches no
 * data. It is per element, so everything new in the same file keeps the
 * prefix (the definition still has its «prefix»). Rules: a type or taxonomy
 * that adopts must give its «slug» (the URL it has today, so no address
 * changes; a taxonomy may also move to a new slug, e.g. with hyphens, and the
 * site redirects the old one); an adopted meta key may start with «_»
 * (_wp_geo_latitude); the reserved prefixes (eweb_, wp_…) stay refused;
 * collisions are still checked: a name another active plugin already
 * registers is not registered again (Registrar: post_type_exists /
 * taxonomy_exists), and two files cannot declare the same name
 * (Schema::check_all). Case: a client site leaves ACF Pro — restaurant,
 * recepta, alimentacio, vinicola, its taxonomies (localitat, especialitat…)
 * and the meta its theme reads directly (direccio, telefon, web, horari…).
 * Not for new sites: there, use the prefix.
 *
 * WHAT A DEFINITION GENERATES (class-registrar.php): register_post_type and
 * register_taxonomy; one register_post_meta per field (show_in_rest, typed,
 * sanitized, labelled — so it is listed in the Block Bindings UI and works
 * with core/post-meta in templates); the «<Singular> details» panel in the
 * block editor (class-fields-panel.php, a meta box on the classic screen);
 * the WPML config, through WPML's filter, plus the copy on save
 * (class-wpml.php) and the slug of each language as a WPML slug translation;
 * «required»: a 400 on publish in the block editor, and on the classic
 * screen a draft with a notice (or, if already published, the previous
 * value kept: Registrar::check_required_classic()); and a rewrite flush only
 * when the definitions or the site language change (hash).
 *
 * SHOWING A FIELD (16-10-2026): core/post-meta shows what is STORED — a
 * select's value («€€»), an image or a relation as an ID, a boolean as 1.
 * The Block Bindings source `estrategia-web/content-field` (class-bindings.php)
 * shows it formatted by its type: the option's label in the request's
 * language, the image's URL / alt, the related post's title or link (its WPML
 * translation), Yes/No or the definition's texts, the date and the number in
 * the site's format, mailto:/tel: links. The rules, type by type:
 * class-field-format.php. Use it instead of core/post-meta for anything but
 * plain text.
 *
 * A LOCATION'S DATA, STORED ONCE (2.0.0): the location template keeps each
 * datum in one field and the texts the page shows are derived —
 * class-location-data.php (the rules, pure), class-location-fields.php
 * (WordPress: which post, which language, the old meta until a site
 * migrates), class-location-migration.php (wp estrategia-web
 * migrate-location-data). Schema::RETIRED_FIELDS keeps a site's old copy
 * of the template valid until then.
 *
 * Tests: modules/content-types/tests/ — level 1: schema.test.mjs (validator,
 * name limits, PHP ↔ JSON Schema drift), wpml.test.mjs (the WPML config and
 * the copy on save and the slug translations, with a WPML double), format.test.mjs (the content-field
 * rules per type); level 2: register.test.mjs (registration, REST,
 * sanitizers, required, URLs, binding, admin screen), bindings.test.mjs
 * (content-field rendered in Queries); level 3: editor-panel.test.mjs (the
 * panel saves), bindings-editor.test.mjs (content-field in the editor),
 * classic-required.test.mjs («required» on the classic screen). The test site reads the
 * definitions in tests/fixtures/ (its mu-plugin, tests/wp/).
 * The constructor (17-10-2026): level 1 constructor-pure.test.mjs (the
 * templates validate, the template rules, Changes) and, since 2.0.0,
 * constructor-model.test.mjs (assets/constructor-model.js, what the screen
 * writes into a definition); level 2 constructor.test.mjs (the REST route,
 * registration from the database, templates, protections, redirects,
 * export/import) and constructor-screens.test.mjs (the list table, list →
 * edit → save with the page's nonce, the stale ?type= redirect); level 3
 * constructor-editor.test.mjs (create «Restaurantes» with three fields in
 * the edit screen — tabs, collapsed rows, keyboard and drag reordering, a
 * field group — and its type and panel appear).
 * The repeater and time (24-11-2026): level 1 repeater.test.mjs (what is
 * stored, incomplete, the translation's merge, a row's format, the REST
 * schema), and its lines in schema, format, wpml and constructor-model; the
 * REST list in register.test.mjs and the meta box's form in
 * classic-required.test.mjs (level 2, demo_winery's «visits»); the sidebar
 * panel and the box's buttons in the browser scenario 16-ct-editor-panel.
 * 2.0.0: level 1 location-data.test.mjs (the derived texts and the
 * migration's parsers, with a client site's strings); level 2
 * location-migration.test.mjs (a 1.7.0 site migrated) and
 * location-box.test.mjs (the main-area meta box and its save).
 *
 * THE SCREENS (2.0.0, after ACF's field groups): a LIST of types (a
 * WP_List_Table, includes/admin/class-types-table.php) and one EDIT screen
 * per type, ?page=estrategia-web-content-types&type=<name>, with the
 * settings in tabs and the fields as collapsed rows. The URLs and why:
 * includes/admin/class-page.php. And each type's ENTRIES list (2.8.0): a
 * dropdown per taxonomy, includes/admin/class-list-tools.php (level 2
 * admin-list.test.mjs).
 *
 * =========================================================================
 * HOW TO MAINTAIN
 * =========================================================================
 *
 * - Who and when: whoever needs a field type or a key the schema does not
 *   have. A site that needs a TYPE does not touch this module: it makes it
 *   in the panel (and its repo gets the JSON in content/ when its content is
 *   brought down).
 *
 * - A key a person should set from the panel also needs its control in
 *   assets/constructor.js and its text in Page::strings() (a key without a
 *   control is kept, and editable in the panel's JSON box). Its place: a
 *   type's key in the tab a person would look in (General: names and
 *   address; URLs & languages: the other languages and WPML; Taxonomies;
 *   Advanced: the rest — fields_box and groups live there), a field's key in
 *   the field's row (fieldBody(); «group» is a select fed by «groups»).
 *   Boundary case, with a name: menu_position had no control until 2.0.0
 *   and was kept through the JSON box all along — that is the fallback, not
 *   a bug.
 *
 * - A NEW FIELD TYPE is seven places, in the same commit, and the level 1 test
 *   fails if the first two disagree:
 *     1. Schema::FIELD_TYPES (and its rules in check_type_rules(), and its
 *        meta type and WPML default in normalize_field());
 *     2. content-types.schema.json (the enum and, if it has its own keys,
 *        an if/then like select's);
 *     3. Registrar::sanitizer();
 *     4. assets/fields-panel.js, a case in Field();
 *     5. Fields_Panel::render_meta_box() (classic screen);
 *     6. Wpml::config() if it stores IDs (post-ids, like image and relation);
 *     7. how it is SHOWN: Field_Format::format() and its editor copy in
 *        assets/bindings.js, with its line in tests/format.test.mjs. Without
 *        it, the content-field binding shows "" for that type.
 *   A new KEY is 1, 2 and wherever it is used (true_label/false_label:
 *   Schema, the JSON Schema, Field_Format and Bindings::editor_field()).
 *   A new SUBFIELD type of the repeater: the list in the header of
 *   includes/class-repeater.php (its own list of places, same commit).
 *   The repeater also has a place the others do not: Registrar::missing()
 *   asks Repeater::incomplete() even when the field is not «required» (a
 *   row without a required subfield stops a publish).
 *
 * - THE CONTENT-FIELD BINDING, who and when: whoever changes how a type is
 *   shown changes Field_Format and assets/bindings.js together (the level 3
 *   test compares the editor with the site). Boundary case, with a name: a
 *   number never filled in shows «0» and a select never saved shows its
 *   default's label — they are values, not «empty». The trap: core escapes a
 *   value that goes into an HTML ATTRIBUTE (core/image's alt) and only
 *   kses-filters one that goes into the HTML (a paragraph): escaping both
 *   gave «&amp;quot;» in an alt. Bindings::is_html() decides per attribute.
 *
 * - BOUNDARY CASE, with a name: a relation to a type of ANOTHER file, or to
 *   one registered by other code (eweb_client). It is allowed — the target
 *   only has to exist when the sanitizer runs — and if it does not exist at
 *   init 98 the screen says so: the field would store only 0.
 *
 * - THE TRAPS:
 *   · WordPress cuts a post type at 20 characters WITHOUT an error (and a
 *     taxonomy at 32): «demo_restaurant_bar» (20) fits; «demo_restaurant_menu»
 *     (21) would register a different name from the one in the file. The
 *     validator refuses it instead. The prefix counts: every letter it has
 *     is one less for the name.
 *   · A file with ONE error is not registered at all. Never half a type:
 *     a type without its required field, or with a field typed differently,
 *     would write data that the fixed file then reads wrong.
 *   · The example prefix: the obvious short abbreviation of a client's
 *     name (as «gmt_» was) is taken: buscar-colisiones found it in 2,804 plugins (WordPress's own
 *     'gmt_offset' option and friends). «demo_» (David, 15-10-2026): 0.
 *     A prefix that is a client's initials also had 0 but did not read as a neutral example.
 *     Check before choosing.
 *   · WPML does not read the config until an admin screen of its list opens
 *     (class-wpml.php): on a fresh test site, open /wp-admin/plugins.php
 *     before measuring a «copy». And with WPML's setup not completed, WPML
 *     does not even load wpml_sync_custom_field: nothing is copied, and it
 *     looks like this module failing (measured, class-wpml.php).
 *   · SLUGS PER LANGUAGE: the registered slug is ALWAYS the site language's,
 *     never the request's (Plugin::url_slug() says why: the rewrite rules
 *     are stored once). The other languages live in WPML, not in the rules:
 *     WPML rewrites permalinks and rules on the fly from its «URL slug: …»
 *     strings. A file that changes the default-language slug changes the
 *     original of that string, and WPML then marks every translation
 *     «needs update» — and stops using them — until sync_slugs() writes
 *     them again (it does, in the same request: the hash changed). A
 *     language the file does not name is left to WPML's screen. Without
 *     String Translation every language uses the registered slug.
 *     The real-WPML check: tests/slugs-wpml.test.mjs (since 25-10-2026, the plugin's WPML WordPress).
 *   · A definition saved from the panel is registered from the NEXT request
 *     (types register at init 5, REST runs later): «Saved. The changes are
 *     visible from the next page you open» says so on purpose.
 */

define( 'ESTRATEGIA_WEB_CONTENT_TYPES_DIR', __DIR__ . '/' );
define( 'ESTRATEGIA_WEB_CONTENT_TYPES_URL', plugin_dir_url( __FILE__ ) );

require_once __DIR__ . '/includes/class-hours.php';
require_once __DIR__ . '/includes/class-repeater.php';
require_once __DIR__ . '/includes/class-schema.php';
require_once __DIR__ . '/includes/class-sanitize.php';
require_once __DIR__ . '/includes/class-store.php';
require_once __DIR__ . '/includes/class-templates.php';
require_once __DIR__ . '/includes/class-loader.php';
require_once __DIR__ . '/includes/class-changes.php';
require_once __DIR__ . '/includes/class-registrar.php';
require_once __DIR__ . '/includes/class-wpml.php';
require_once __DIR__ . '/includes/class-suggestions.php';
require_once __DIR__ . '/includes/class-fields-panel.php';
require_once __DIR__ . '/includes/class-field-format.php';
require_once __DIR__ . '/includes/class-bindings.php';
require_once __DIR__ . '/includes/class-rest.php';
require_once __DIR__ . '/includes/class-site-types.php';
require_once __DIR__ . '/includes/class-location-data.php';
require_once __DIR__ . '/includes/class-location-fields.php';
require_once __DIR__ . '/includes/class-location-migration.php';
require_once __DIR__ . '/includes/class-query-loop.php';

Store::boot();
Location_Fields::boot();
Location_Migration::boot(); // Only the admin notice: the migration itself runs from WP-CLI (its header).
Registrar::boot();
Wpml::boot();
Fields_Panel::boot();
Bindings::boot();
Rest::boot();
Query_Loop::boot(); // 2.18.0: a Query Loop of a non-public type of ours lists it (header of the class).
Site_Types::boot(); // modules/site's old types → definitions, once; «enabled_types» still switches them.

// Another theme, other folders: read again and let the hash decide the flush.
add_action( 'after_switch_theme', array( Loader::class, 'forget' ) );

if ( is_admin() ) {
	require_once __DIR__ . '/includes/admin/class-page.php'; // It loads class-types-table.php (WP_List_Table) only on its own screen.
	Page::boot();
	require_once __DIR__ . '/includes/admin/class-list-tools.php'; // 2.8.0: each type's entries list, a dropdown per taxonomy.
	List_Tools::boot();
}
