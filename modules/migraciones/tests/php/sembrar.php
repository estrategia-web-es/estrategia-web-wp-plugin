<?php
/**
 * Called by sembrar.test.mjs with the machine's PHP (no WordPress). The
 * decisions of «wp estrategia sembrar» (includes/class-plan.php and the
 * fingerprint rule of class-huellas.php), the translation pairs, the media
 * slug and reading the test seed. Prints what happened as JSON.
 */
define( 'ABSPATH', __DIR__ . '/' );
function wp_json_encode( $v, $flags = 0 ) {
	return json_encode( $v, $flags );
}
function esc_html( $s ) { // 2.28.1: the exception messages go through esc_html() (WordPress.org's Plugin Check).
	return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
}

$inc = dirname( __DIR__, 2 ) . '/includes';
foreach ( array( 'semilla', 'traduccion', 'huellas', 'plan' ) as $part ) {
	require "{$inc}/class-{$part}.php";
}
use EstrategiaWeb\Migraciones\Huellas;
use EstrategiaWeb\Migraciones\Plan;
use EstrategiaWeb\Migraciones\Semilla;
use EstrategiaWeb\Migraciones\Traduccion;

$out = array();
$try = static function ( callable $f ) {
	try {
		return array( 'ok', $f() );
	} catch ( Throwable $e ) {
		return array( 'error', $e->getMessage() );
	}
};

// Translations.
$html = "<!-- wp:paragraph -->\n<p>Barcos</p>\n<!-- /wp:paragraph -->\n<!-- wp:image -->\n<figure><img src=\"/Barcos/x.jpg\" alt=\"Un barco\"/></figure>\n<!-- /wp:image -->\n<!-- wp:estrategia-web/form-field {\"label\":\"Nombre\",\"options\":\"Uno\\nDos\"} /-->\n<p>Email</p>";
$out['segmentos'] = Traduccion::segmentos( $html );
$tabla            = array( 'textos' => array( array( 'Barcos', 'Boats' ), array( 'Un barco', 'A boat' ), array( 'Nombre', 'Name' ), array( 'Uno', 'One' ), array( 'Dos', 'Two' ) ), 'iguales' => array( 'Email' ) );
$out['traducido'] = $try( static fn() => Traduccion::traducir( $html, $tabla, 't' ) );
$out['no_casa']   = $try( static fn() => Traduccion::traducir( $html, array( 'textos' => array_merge( $tabla['textos'], array( array( 'Clientes', 'Clients' ) ) ), 'iguales' => array( 'Email' ) ), 'paginas/x.json' ) );
$out['olvidado']  = $try( static fn() => Traduccion::traducir( $html, array( 'textos' => $tabla['textos'] ), 'paginas/x.json' ) );

// The media slug, the same as mediaSlug() of the sites' decidir.mjs.
$out['slugs'] = array_map( array( Semilla::class, 'media_slug' ), array( 'marca/favicon.png', 'marca/favicon.svg', 'fotos/Año Nuevo.JPG', 'clientes\\Hotel Cort.webp' ) );

// The fingerprint decision: [ stored, current, key, --pisar, local ].
$cases = array(
	'igual'              => array( 'a', 'a', 'inicio', array(), false ),
	'editada'            => array( 'a', 'b', 'inicio', array(), false ),
	'editada_pisar'      => array( 'a', 'b', 'inicio', array( 'inicio' ), false ),
	'editada_pisar_otra' => array( 'a', 'b', 'inicio', array( 'otra' ), false ),
	'sin_huella'         => array( '', 'b', 'inicio', array(), false ),
	'sin_huella_local'   => array( '', 'b', 'inicio', array(), true ),
	'editada_local'      => array( 'a', 'b', 'inicio', array(), true ),
);
foreach ( $cases as $name => $c ) {
	$out['decidir'][ $name ] = Huellas::decidir( ...$c )[0];
}
$out['normalizar'] = Huellas::normalizar( array( 40, '40', true, array( 1.5 ) ) );

// Create, update or leave in the trash.
$out['accion'] = array( Plan::accion( true, false ), Plan::accion( true, true ), Plan::accion( false, true ), Plan::accion( false, false ) );

// The plugin keys → registered names, only inside the four blocks' JSON.
$out['nombres'] = Plan::a_nombres( '<!-- wp:query {"query":{"postType":"portfolio","taxQuery":{"portfolio_category":[12]}}} --><p>Nuestra location en Palma</p><!-- /wp:query --><!-- wp:navigation-link {"type":"client_sector","id":3} /--><!-- wp:paragraph {"postType":"portfolio"} -->' );
$out['tipo']    = array( Plan::tipo( 'location' ), Plan::tipo( 'page' ) );
$out['json']    = array( Plan::same_json( array( 'a' => 1, 'b' => array( 1, 2 ) ), array( 'b' => array( 1, 2 ), 'a' => 1 ) ), Plan::same_json( array( 'b' => array( 1, 2 ) ), array( 'b' => array( 2, 1 ) ) ) );

// Markers.
$cols = array(
	'historias' => array( 'tipo' => 'portfolio', 'taxonomias' => array( 'portfolio_category' => array( 'marcador' => 'categoria-portfolio', 'terminos' => array( array( 'slug' => 'mallorca', 'nombre' => 'Mallorca' ) ) ) ) ),
);
$ctx = array(
	'tema'    => 'http://x/tema',
	'media'   => array( 'marca/logo.png' => array( 7, 'http://x/logo.png' ), 'fotos/nueva.jpg' => array( 0, '' ) ),
	'pages'   => array( 'inicio' => array( 'id' => 3, 'link' => 'http://x/' ) ),
	'blocks'  => array( 'banda' => 9 ),
	'forms'   => array( 'contacto' => 11 ),
	'terms'   => array( 'eweb_portfolio_category' => array( 'mallorca' => array( 'id' => 5, 'link' => 'http://x/c/mallorca/' ) ) ),
	'markers' => Plan::marcadores( $cols ),
	'seco'    => false,
);
$buscar          = static fn( $tax, $slug ) => 'category' === $tax && 'avisos' === $slug ? 42 : 0;
$out['marcas']   = Plan::rellenar( '{{tema}}/a.svg {{media:marca/logo.png}} {{media-id:marca/logo.png}} {{pagina:inicio}} {{bloque:banda}} {{formulario:contacto}} {{categoria-portfolio:mallorca}} {{termino:portfolio_category/mallorca}} {{termino:category/avisos}} {{nombre}}', 'p', array_merge( $ctx, array( 'terms' => array( 'eweb_portfolio_category' => $ctx['terms']['eweb_portfolio_category'], 'portfolio_category' => $ctx['terms']['eweb_portfolio_category'] ) ) ), $buscar );
$out['marca_mala']  = $try( static fn() => Plan::rellenar( '{{pagina:nope}}', 'paginas/x.html', $ctx ) );
$out['medio_falta'] = array( $try( static fn() => Plan::rellenar( '{{media:fotos/nueva.jpg}}', 'paginas/x.html', $ctx ) ), $try( static fn() => Plan::rellenar( '{{media-id:fotos/nueva.jpg}}', 'paginas/x.html', $ctx ) ) );
$seco               = array_merge( $ctx, array( 'seco' => true, 'media' => array( 'fotos/nueva.jpg' => array( 0, '(seco:fotos/nueva.jpg)' ) ) ) );
$out['marcas_seco'] = $try( static fn() => Plan::rellenar( '{{media:fotos/nueva.jpg}} {{media-id:fotos/nueva.jpg}} {{termino:category/nada}}', 'p', $seco ) );

// A collection element.
$r                 = array(
	'texto' => static fn( $rel ) => "<p>{$rel} {{categoria-portfolio:mallorca}}</p>",
	'medio' => static fn( $rel, $where ) => 'historias/a.jpg' === $rel ? 21 : 99,
	'padre' => static fn( $tipo, $slug ) => 'eweb_portfolio' === $tipo && 'madre' === $slug ? 30 : 0,
	'autor' => static fn( $login ) => 'laura' === $login ? 2 : 0,
);
$e                 = array( 'slug' => 'maria-toni', 'titulo' => 'María & Toni', 'contenido_fichero' => 'historias/maria.html', 'extracto' => 'Sóller', 'imagen' => 'historias/a.jpg', 'meta' => array( 'k' => 'v' ), 'terminos' => array( 'portfolio_category' => array( 'mallorca', 'nada' ) ), 'comentarios' => false, 'destacada' => true, 'autor' => 'laura', 'padre' => 'madre' );
$out['elemento']   = Plan::datos_elemento( $cols['historias'], $e, 2, 'c', $ctx, $r );
$out['sin_imagen'] = Plan::datos_elemento( $cols['historias'], array( 'slug' => 'x', 'imagen' => '', 'orden' => 9 ), 0, 'c', $ctx, $r );
$out['pagina']     = Plan::datos_pagina( array( 'slug' => 'a', 'titulo' => 'A', 'plantilla' => 'portada', 'descripcion' => 'D' ), 4, '<p>x</p>', 3 );

// Menu items.
$taxs           = Plan::taxonomias( $cols );
$pages          = array( 'inicio' => array( 'id' => 3, 'link' => 'http://x/' ), 'aviso' => array( 'id' => 8, 'link' => 'http://x/aviso/', 'castellana' => true ) );
$out['menu']    = array(
	Plan::item_menu( 'm', array( 'texto' => 'Inicio', 'pagina' => 'inicio' ), $pages, $ctx['terms'], $taxs, false ),
	Plan::item_menu( 'm', array( 'texto' => 'Mallorca', 'categoria' => 'mallorca' ), $pages, $ctx['terms'], $taxs, false ),
	Plan::item_menu( 'm', array( 'texto' => 'Reserva "ya"', 'url' => 'https://x/r', 'clase' => 'ew-nav-cta' ), $pages, $ctx['terms'], $taxs, false ),
	Plan::item_menu( 'm', array( 'texto' => 'Avís', 'pagina' => 'aviso' ), $pages, $ctx['terms'], $taxs, false ),
	Plan::item_menu( 'm', array( 'texto' => 'Más', 'hijos' => array( array( 'texto' => 'Inicio', 'pagina' => 'inicio' ) ) ), $pages, $ctx['terms'], $taxs, false ),
	Plan::item_menu( 'm', array( 'texto' => 'X', 'pagina' => 'nueva' ), $pages, $ctx['terms'], $taxs, true ),
);
$out['menu_mal'] = array(
	$try( static fn() => Plan::item_menu( 'm', array( 'texto' => 'X', 'pagina' => 'nueva' ), $pages, array(), $taxs, false ) ),
	$try( static fn() => Plan::item_menu( 'm', array( 'texto' => 'X', 'categoria' => 'a' ), $pages, array(), array( 'a', 'b' ), false ) ),
);

// WPML's modes.
$out['modos'] = Plan::modos_wpml( $cols, array( 'tipos' => array( 'wp_navigation' => 2 ) ), array( 'tipos' => array( 'page' => 1, 'wp_block' => 2, 'eweb_portfolio' => 2 ), 'taxonomias' => array() ) );

// Cookies.
$c              = array( 'nombre' => '_ga', 'proveedor' => 'Google', 'categoria' => 'analytics', 'finalidad' => 'F', 'duracion' => '2 años' );
$same           = array( 'provider' => 'Google', 'category' => 'analytics', 'purpose' => 'F', 'duration' => '2 años', 'status' => 'confirmed' );
$out['cookies'] = array(
	Plan::cookie( $c, $same, false )[0],
	Plan::cookie( $c, array_merge( $same, array( 'purpose' => 'otra' ) ), false )[0],
	Plan::cookie( $c, array_merge( $same, array( 'purpose' => 'otra' ) ), true )[0],
	Plan::cookie( $c, array_merge( $same, array( 'status' => 'pending' ) ), false )[0],
	Plan::cookie( $c, null, false )[0],
);

// The plan of a language.
$lp                = array( 'paginas' => array( array( 'origen' => 'inicio', 'slug' => 'inici', 'titulo' => 'Inici' ) ) );
$out['traducida']  = array( Plan::pagina_traducida( 'inicio', $lp, 'ca' )['slug'], $try( static fn() => Plan::pagina_traducida( 'servicios', $lp, 'ca' ) )[1] );
$out['enlaces']    = array( Plan::enlace_traducido( 'http://x/', 'ca', true, 'inici' ), Plan::enlace_traducido( 'http://x', 'ca', false, 'serveis' ), Plan::enlace_traducido( 'http://x', 'ca', false, 'disseny', 'serveis/web' ) );

// Translations that hang and refresh like their original (19-12-2026).
// 1. The translated ancestors of a page; the chain stops at an untranslated one.
$pgs          = array( array( 'slug' => 'servicios' ), array( 'slug' => 'web', 'padre' => 'servicios' ), array( 'slug' => 'diseno', 'padre' => 'web' ) );
$lpr          = array( 'paginas' => array( array( 'origen' => 'servicios', 'slug' => 'serveis' ), array( 'origen' => 'web', 'slug' => 'web-ca' ), array( 'origen' => 'diseno', 'slug' => 'disseny' ) ) );
$out['rutas'] = array(
	Plan::ruta_traducida( 'servicios', $pgs, $lpr, 'ca' ),
	Plan::ruta_traducida( 'web', $pgs, $lpr, 'ca' ),
	Plan::ruta_traducida( 'diseno', $pgs, $lpr, 'ca' ),
	Plan::ruta_traducida( 'diseno', $pgs, array_merge( $lpr, array( 'sin_traducir' => array( 'web' ) ) ), 'ca' ),
);
// 2. Its data: translated title, the translated parent, the ORIGINAL's stored template (else the seed's).
$pt                      = array( 'slug' => 'web', 'titulo' => 'Web', 'plantilla' => 'page-full', 'padre' => 'servicios' );
$tt                      = array( 'slug' => 'web-ca', 'titulo' => 'Web CA', 'descripcion' => 'D' );
$out['pagina_traducida'] = array( Plan::datos_pagina_traducida( $pt, $tt, 2, '<p>y</p>', 9, 'default' ), Plan::datos_pagina_traducida( $pt, $tt, 2, '<p>y</p>', 0, '' )['page_template'] );
// 3. The gate: an untouched translation passes with no --pisar; one edited in the admin is a CONFLICTO, unless --pisar=<lang>/<slug>.
$out['pisar_idioma']       = Plan::pisar_idioma( array( 'ca/inici', 'en/home', 'otra' ), 'ca' );
$out['decidir_traduccion'] = array(
	Huellas::decidir( 'a', 'a', 'web-ca', Plan::pisar_idioma( array(), 'ca' ), false )[0],
	Huellas::decidir( 'a', 'b', 'web-ca', Plan::pisar_idioma( array(), 'ca' ), false )[0],
	Huellas::decidir( 'a', 'b', 'web-ca', Plan::pisar_idioma( array( 'en/web-ca' ), 'ca' ), false )[0],
	Huellas::decidir( 'a', 'b', 'web-ca', Plan::pisar_idioma( array( 'ca/web-ca' ), 'ca' ), false )[0],
);
$menu              = array( 'slug' => 'primary', 'elementos' => array( array( 'pagina' => 'inicio' ), array( 'categoria' => 'a' ) ) );
$out['menu_igual'] = array(
	$try( static fn() => Plan::menu_igual( $menu, array( 'elementos' => array( array( 'pagina' => 'inicio', 'texto' => 'Inici' ), array( 'categoria' => 'a' ) ) ), 'ca' ) )[0],
	$try( static fn() => Plan::menu_igual( $menu, array( 'elementos' => array( array( 'pagina' => 'otra' ), array( 'categoria' => 'a' ) ) ), 'ca' ) )[1],
	$try( static fn() => Plan::menu_igual( $menu, null, 'ca' ) )[0],
);
$out['traducido_elemento'] = Plan::elemento_traducido(
	array( 'slug' => 'b', 'titulo' => 'Bienvenida', 'contenido' => '<p>Hola</p>', 'meta' => array( 'a' => 1, 'b' => 2 ), 'padre' => 'x' ),
	array( 'titulo' => 'Benvinguda', 'textos' => array( array( 'Hola', 'Bon dia' ) ), 'meta' => array( 'b' => 3 ) ),
	'<p>Hola</p>',
	'ca/colecciones/n.json b'
);

// Would writing change it? (Not writing what is equal: with WPML, saving an original re-syncs its translations.)
$actual        = array( 'post_name' => 'b', 'post_title' => 'T', 'post_status' => 'publish', 'menu_order' => 1, 'page_template' => '', 'meta' => array( 'k' => '7', 'l' => serialize( array( 1 ) ) ), 'thumbnail' => 4, 'terms' => array( 'category' => array( 3, 2 ) ), 'sticky' => false );
$same          = array( 'post_title' => 'T', 'post_status' => 'publish', 'menu_order' => '1', 'page_template' => 'default', 'meta' => array( 'k' => 7, 'l' => array( 1 ) ), 'thumbnail' => 4, 'terms' => array( 'category' => array( 2, 3 ) ), 'sticky' => false );
$out['cambia'] = array(
	Plan::cambia( $actual, $same, 'b' ),
	Plan::cambia( $actual, array_merge( $same, array( 'post_title' => 'U' ) ), 'b' ),
	Plan::cambia( $actual, array_merge( $same, array( 'meta' => array( 'nueva' => 'x' ) ) ), 'b' ),
	Plan::cambia( $actual, array_merge( $same, array( 'terms' => array( 'category' => array( 2 ) ) ) ), 'b' ),
	Plan::cambia( $actual, array_merge( $same, array( 'thumbnail' => 0 ) ), 'b' ),
	Plan::cambia( $actual, $same, 'otro-slug' ),
	Plan::cambia( $actual, array_merge( $same, array( 'post_content' => 'x' ) ), 'b' ),
);

// The pilot of lacasadelossmith-web (03-12-2026), one case per failure.
// 1. The attachment of a slug: the original of the main language, never WPML's copy.
$orig         = array( 'id' => 10, 'url' => 'u10', 'idioma' => 'es', 'origen' => '' );
$copia        = array( 'id' => 12, 'url' => 'u12', 'idioma' => 'ca', 'origen' => 'es' );
$suelto       = array( 'id' => 5, 'url' => 'u5', 'idioma' => '', 'origen' => '' );
$resubido     = array( 'id' => 14, 'url' => 'u14', 'idioma' => 'es', 'origen' => '' );
$out['medio'] = array(
	Plan::medio( array( $orig, $copia ), 'es' ),
	Plan::medio( array( $copia, $orig ), 'es' )[0],
	Plan::medio( array( $suelto ), 'es' )[0],
	Plan::medio( array( $orig, $copia, $resubido ), 'es' )[0],
	Plan::medio( array( $copia ), 'es' )[0],
	'' !== Plan::medio( array( $copia ), 'es' )[1],
	'' !== Plan::medio( array( $orig, $resubido ), 'es' )[1],
	Plan::medio( array(), 'es' )[0],
);
// 2a. A settings fingerprint saved the old way (idiomas.php, not normalised) still matches.
$valores      = array( 'Web', 'Lema', array( 'allow_svg' => true, 'n' => 3 ), false );
$vieja        = Huellas::de_valores( $valores, false );
$nueva        = Huellas::de_valores( $valores );
$out['casar'] = array( $vieja !== $nueva, Huellas::casar( $vieja, $valores ) === $vieja, Huellas::casar( $nueva, $valores ) === $nueva, Huellas::casar( 'otra', $valores ) === $nueva, Huellas::casar( '', $valores ) === $nueva );
// 2b. No fingerprint: adopted if the seed would not change it; a conflict if it would.
$out['adoptar'] = array(
	Huellas::decidir( '', 'b', 'contacto', array(), false, false )[0],
	Huellas::decidir( '', 'b', 'contacto', array(), false, true )[0],
	Huellas::decidir( 'a', 'b', 'contacto', array(), false, false )[0],
);
// 3. A term name as WordPress stores it (entities) against the seed's.
$out['nombre'] = array( Plan::mismo_nombre( 'Pre &amp; Post', 'Pre & Post' ), Plan::mismo_nombre( 'L&#039;Alqueria', "L'Alqueria" ), Plan::mismo_nombre( 'Pre &amp; Post', 'Pre and Post' ) );
// 4. A type created in this run is registered in this run: only those not registered yet.
require dirname( __DIR__, 3 ) . '/content-types/includes/class-registrar.php';
$out['pendientes'] = array_keys( \EstrategiaWeb\ContentTypes\Registrar::pending( array( 'eweb_a' => array(), 'eweb_b' => array() ), array( 'eweb_a', 'eweb_a_category' ) ) );

// The test seed, read.
$s                 = new Semilla( dirname( __DIR__ ) . '/semilla' );
$out['semilla']    = array( $s->languages(), $s->media_files(), $s->files( 'paginas', '.html' ), $s->json( 'paginas.json' )['portada'] );
$out['no_semilla'] = $try( static fn() => new Semilla( __DIR__ ) );
$out['cabecera']   = Semilla::header( "<!-- semilla: titulo=\"Reserva\" -->\n<p>x</p>", 'f' );

echo json_encode( $out, JSON_UNESCAPED_UNICODE );
