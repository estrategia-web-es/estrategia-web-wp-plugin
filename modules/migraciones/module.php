<?php
namespace EstrategiaWeb\Migraciones;

defined( 'ABSPATH' ) || exit;

/**
 * Module Name: Content migrations
 * Description: Runs the content migrations the site's child theme ships in its migraciones/ folder, once each, only from WP-CLI (the deploy runs it); the dashboard warns of pending ones.
 * Default: off
 * Requires:
 * Category: Content
 *
 * Why (David, 26-11-2026): deploying a site becomes copying its child theme
 * (PHP, JS, CSS and migrations); the content changes by itself on update. It
 * lives in the plugin and not in the parent theme because WordPress.org's
 * rules do not let a theme create or change content («plugin territory»).
 * Pattern taken from deliciousbrains/wp-migrations (GPL-2.0+); here without
 * Composer.
 *
 * A MIGRATION is a PHP file in migraciones/ of the ACTIVE theme (the child),
 * named with its date: 2026-11-26-testimonio-luis-de-la-serna.php. They are
 * applied in name order. The file RETURNS an object that extends
 * Migracion (see includes/class-migracion.php, with the helpers: post by
 * slug, media with alt text, meta, menu order):
 *
 *     return new class extends \EstrategiaWeb\Migraciones\Migracion {
 *         public function aplicar(): string { ... return 'what it did'; }
 *         public function deshacer(): string { ... }   // optional
 *     };
 *
 * A migration ENDS BY CHECKING ITS EFFECT, it does not report it: finish with
 * $this->exigir( $condition, 'what was expected' ), which throws if the goal
 * was not met. Safety net: a returned detail containing «AVISO» is stored as
 * result «aviso», the run fails (deploy red) and it is NOT marked as applied.
 *
 * Each one is applied ONCE: it is written in the option
 * estrategia_web_migraciones (date, result, what it did). If one fails
 * (exception or false), it stops there and the rest do not run; a failed one
 * is tried again next time (it is not «applied»).
 *
 * When (decision by David, 27-11-2026): ONLY the deploy runs them. aplicar.sh,
 * right after copying the child theme, runs
 *
 *     wp estrategia migrar [--seco]
 *     wp estrategia estado
 *
 * If a migration fails the command exits with an error and the deploy goes
 * red. NEVER on a visit: nothing on init or any request hook, so a migration
 * does not run half-way with traffic and no visitor can trigger one. The
 * command can be repeated with no effect: what is applied is not applied again.
 *
 * If the plugin is deployed but the command was not run, administrators see a
 * notice on the dashboard (admin_notices) listing the pending ones. It only
 * warns; it does not run anything.
 *
 * A lock (add_option is atomic) stops two simultaneous runs from applying the
 * same migration twice; it expires after 5 minutes.
 *
 * Log: every run leaves a line in the PHP error log and fires the action
 * estrategia_web_migracion( $name, $result, $detail ). (There is no shared
 * log screen in the plugin yet.)
 *
 * Why Default: off: it WRITES content. A site switches it on when its child
 * theme starts shipping migrations, or when it is seeded.
 *
 * SEMBRAR (David, 03-12-2026): the same module, a second command. «sembrar»
 * STARTS a site; «migrar» CHANGES it afterwards.
 *
 *     wp estrategia sembrar <folder> [--seco] [--pisar=a,b] [--fases=a,b] [--activar-idioma]
 *
 * reads a SEED — the site's starting content in files: empresa.json,
 * paginas.json + paginas/*.html, menus.json, bloques/, formularios/,
 * colecciones/, tipos-contenido/, cookies.json, media/ and one folder per
 * extra language (ca/, en/) — and applies it inside WordPress, idempotently.
 * It replaces each site's content/semilla/cargar.mjs + idiomas.php +
 * puente.php (REST from outside, or an SSH bridge): the same seed format, the
 * same fingerprints, run where the data is. The format, phase by phase, and
 * what each site changes to move to it: README.md of this module.
 *
 * PHOTOS, David's criterion: DESIGN photos (what templates and patterns use:
 * drawings, textures, the decoration) live INSIDE the child theme and are
 * reached with {{tema}}; CONTENT photos (what ends up in the media library:
 * pages, collections, the logo) do NOT go in the theme: they travel in the
 * seed's media/, a content package apart, and sembrar reads them from the
 * folder it is given. The test: should the client be able to change it from
 * the admin? → content. Edge case with a name: the LOGO is content (site_logo,
 * changed in Appearance), and so is the big photo of a front page.
 *
 * How to maintain:
 * - Who: Juan, or whoever changes how a seed is applied. When: when a site
 *   needs something the seed cannot say. FIRST as data (a field of
 *   colecciones/, a key of paginas.json); only if it cannot be said as data,
 *   a fases/<name>.php in THAT site's seed (includes/class-fase.php). Code
 *   that two sites need comes here, never copied between seeds.
 * - THE TRAP OF THE FINGERPRINTS (includes/class-huellas.php): what was edited
 *   in the admin after a seeding is NOT overwritten (CONFLICTO); --pisar=<slug,
 *   group, cookies, ca/<slug>> overwrites it. The fingerprint is computed on
 *   what is STORED and read from the table: get_option() with WPML String
 *   Translation answered the old blogname for the rest of the request, and the
 *   next seeding saw an edit nobody made (Playground, 03-12-2026). Keys and
 *   computation are those of the sites' idiomas.php: a site moving from
 *   cargar.mjs keeps its fingerprints. Settings on a site NEVER seeded (no
 *   semilla_huellas option) are written: WordPress always has a blogname.
 * - WPML: lookups go by SQL, not get_posts()/get_term()/get_post_meta(): with
 *   WPML switched to the other language they answer in it (03-12-2026, five
 *   bugs found that way, two only with the real WP-CLI, one request per
 *   command). Translated links are built on the STORED home. --activar-idioma
 *   sets existing_content_language_verified (web-nueva.md §5).
 * - DECISIONS GO TO PLAN (includes/class-plan.php, pure): Sembrador only asks
 *   WordPress, calls Plan and writes. The budget of expensive tests is not
 *   raised (tests/test-budget.test.mjs): a rule that could only be checked by
 *   seeding a WordPress is moved to Plan and tested at level 1.
 * - Tests: tests/pure.test.mjs and tests/sembrar.test.mjs (level 1), and
 *   tests/sembrar-playground.mjs (the REAL command through WP-CLI in
 *   Playground with WPML; a workbench script, not in the battery: run it
 *   before a pull request that touches sembrar and say the result there).
 */

require_once __DIR__ . '/includes/class-migracion.php';
require_once __DIR__ . '/includes/class-runner.php';

add_action( 'admin_notices', array( Runner::class, 'notice' ) );
add_action(
	'plugins_loaded',
	static function () {
		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( '\WP_CLI' ) ) {
			foreach ( array( 'semilla', 'traduccion', 'huellas', 'plan', 'wpml', 'fase', 'sembrador', 'cli' ) as $part ) {
				require_once __DIR__ . "/includes/class-{$part}.php";
			}
			\WP_CLI::add_command( 'estrategia', Cli::class );
		}
	},
	0
);
