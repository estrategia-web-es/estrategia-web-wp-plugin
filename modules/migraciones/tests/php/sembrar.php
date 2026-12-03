<?php
/**
 * Called by sembrar.test.mjs with the machine's PHP (no WordPress). The pure
 * rules of «wp estrategia sembrar»: the translation pairs, the media slug,
 * the fingerprint decision, the type names in block markup, reading the test
 * seed. Prints what happened as JSON.
 */
define( 'ABSPATH', __DIR__ . '/' );
function wp_json_encode( $v, $flags = 0 ) {
	return json_encode( $v, $flags );
}

$inc = dirname( __DIR__, 2 ) . '/includes';
foreach ( array( 'semilla', 'traduccion', 'huellas', 'fase', 'sembrador' ) as $part ) {
	require "{$inc}/class-{$part}.php";
}
use EstrategiaWeb\Migraciones\Huellas;
use EstrategiaWeb\Migraciones\Semilla;
use EstrategiaWeb\Migraciones\Sembrador;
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

// The plugin keys → registered names, only inside the four blocks' JSON.
$out['nombres'] = Sembrador::a_nombres( '<!-- wp:query {"query":{"postType":"portfolio","taxQuery":{"portfolio_category":[12]}}} --><p>Nuestra location en Palma</p><!-- /wp:query --><!-- wp:navigation-link {"type":"client_sector","id":3} /--><!-- wp:paragraph {"postType":"portfolio"} -->' );
$out['tipo']    = array( Sembrador::tipo( 'location' ), Sembrador::tipo( 'page' ) );
$out['json']    = array( Sembrador::same_json( array( 'a' => 1, 'b' => array( 1, 2 ) ), array( 'b' => array( 1, 2 ), 'a' => 1 ) ), Sembrador::same_json( array( 'b' => array( 1, 2 ) ), array( 'b' => array( 2, 1 ) ) ) );

// The test seed, read.
$s                = new Semilla( dirname( __DIR__ ) . '/semilla' );
$out['semilla']   = array( $s->languages(), $s->media_files(), $s->files( 'paginas', '.html' ), $s->json( 'paginas.json' )['portada'] );
$out['no_semilla'] = $try( static fn() => new Semilla( __DIR__ ) );
$out['cabecera']  = Semilla::header( "<!-- semilla: titulo=\"Reserva\" -->\n<p>x</p>", 'f' );

echo json_encode( $out, JSON_UNESCAPED_UNICODE );
