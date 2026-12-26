<?php
namespace EstrategiaWeb\Despliegue;

defined( 'ABSPATH' ) || exit;

/**
 * Module Name: Deploy over REST
 * Description: Lets an authorised user apply releases to the site through WordPress's REST API (database backup, theme or plugin zip with automatic roll-back, content migrations, cache purge), for hostings with no SSH.
 * Default: off
 * Requires:
 * Category: Content
 *
 * Why (David, 2-12-2026, issue #43): Tafona applies releases by SSH and WP-CLI
 * (aplicar.sh), and some hostings only give FTP or the WordPress dashboard (the
 * first one is on a hosting with SFTP only). With this module any site that
 * has the plugin can be deployed with just a WordPress login (an application
 * password; WordPress demands https for them). WordPress core's REST is not
 * enough: /wp/v2/plugins only installs from WordPress.org and there is no route
 * for themes. Tafona's side (aplicar.sh over REST) is tafona#34, not here.
 *
 * Routes (namespace estrategia-web/v1/despliegue/), all authenticated:
 *
 *   GET  estado    capability estrategia_web_leer. WordPress and PHP versions, PHP
 *                  limits, active theme, plugins, migrations state, saved
 *                  dumps, and which folders have a «.ant».
 *   POST copia     estrategia_web_desplegar. Database dump in PHP, in chunks:
 *                  while the answer says completa:false, repeat the call with
 *                  the same «id». The last 5 are kept. Returns id, bytes, sha256.
 *   POST paquete   multipart: zip (file), tipo (tema|plugin), slug, sha256,
 *                  release (optional, for the log). Rejected if the hash does
 *                  not match or any path of the zip leaves «<slug>/». It is
 *                  unzipped as <slug>.nou, the current one becomes <slug>.ant
 *                  (the previous .ant is deleted) and .nou becomes the current. A zip
 *                  above post_max_size or upload_max_filesize gets a 413 that
 *                  says so (compare with the limits of «estado»).
 *   POST migrar    seco=true|false. The same runner as `wp estrategia migrar`.
 *   POST deshacer  tipo, slug. Puts «.ant» back (and the current becomes .ant).
 *   POST purgar    The caches there are (SiteGround, LiteSpeed, WP Rocket,
 *                  W3TC, WP Super Cache), the object cache and PHP's opcache.
 *
 * Users: the module creates two roles with ONLY the new capabilities:
 * tafona-lectura (estrategia_web_leer) and tafona-despliegue (that one plus
 * estrategia_web_desplegar). The client's administrator has neither, on purpose.
 * One operation at a time (lock; 409 if another is running) and every one is
 * logged: who, when, release and hash (option estrategia_web_despliegue_registro
 * and the PHP error log).
 *
 * THE AUTOMATIC ROLL-BACK (what must not fail): right after the swap the same
 * request visits the front page and /wp-json/; if one answers 5xx, it puts .ant
 * back at once and returns the failure. It works because the process doing the
 * deploy still has the OLD code in memory, so it also works when what is being
 * deployed is THIS plugin. THE TRAP: after the swap this code cannot load any
 * class or file that is not already loaded (it would read the new one, or not
 * find it). That is why every file is required right below, before anything
 * runs, and why includes/class-paquete.php says what it may and may not do
 * after the swap. If you add a file to the module, require it HERE.
 * A visit that cannot even connect (a host that does not resolve its own name)
 * proves nothing: it is reported as AVISO and there is no roll-back.
 *
 * Dumps: outside the web root if the folder above WordPress is writable and not
 * inside DOCUMENT_ROOT (WordPress in a subfolder); if not, in wp-content/ with a
 * random name. Either way with an .htaccess that denies it and an index.php.
 * nginx ignores .htaccess: there only the random name protects it (estado says
 * «fuera_de_raiz»).
 *
 * WordPress.org: the module SHIPS in the package published there (decided
 * 26-12-2026): its first use is a site that gets the plugin from there. Rule 8
 * forbids installing code that does not come from WordPress.org, except
 * «management services that interact with and push software down to a site»,
 * like MainWP Child and ManageWP Worker, published there; we believe this module
 * falls in that exception, but it is not guaranteed. If the review objects:
 * uncomment the last line of .gitattributes (`/modules/despliegue
 * export-ignore`); the sites that need the module then deploy from git.
 *
 * Why Default: off: it writes code and the database. The routes exist only
 * where it is switched on.
 *
 * Messages are Spanish and not translated: they are for Tafona (a program), not
 * for a visitor or an editor.
 *
 * How to maintain: Juan. Test: tests/pure.test.mjs (level 1). Real test (issue
 * #43): on a staging, with curl and an application password only, no SSH.
 */

require_once dirname( __DIR__ ) . '/migraciones/includes/class-migracion.php';
require_once dirname( __DIR__ ) . '/migraciones/includes/class-runner.php';
require_once __DIR__ . '/includes/class-registro.php';
require_once __DIR__ . '/includes/class-purga.php';
require_once __DIR__ . '/includes/class-copia.php';
require_once __DIR__ . '/includes/class-paquete.php';
require_once __DIR__ . '/includes/class-api.php';

Api::hook();
