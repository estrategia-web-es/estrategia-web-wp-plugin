<?php
/**
 * Called by modules/consent/tests/recipients-pure.test.mjs with the machine's
 * PHP (no WordPress): the pure methods of Recipient_Registry, written as
 * JSON. The assertions are in the .mjs.
 */

define( 'ABSPATH', __DIR__ . '/' );
require_once dirname( __DIR__, 2 ) . '/includes/class-recipient-registry.php';

use EstrategiaWeb\Site\Recipient_Registry as R;

$declared = R::clean_declared(
	array(
		array( 'id' => 'g', 'name' => 'Google', 'domains' => array( 'google.com', 'https://no.example/x' ) ),
		array( 'id' => 'g', 'name' => 'Google again', 'location' => 'US', 'domains' => array( 'gstatic.com' ) ),
		array( 'id' => 'nameless' ),
		array( 'name' => 'No id' ),
		'junk',
	)
);
$dates    = array( 'first_seen' => 1, 'last_seen' => 1 );
$compared = R::compare( $declared, array( 'www.google.com' => $dates, 'notgoogle.com' => $dates ) );
$full     = array();
for ( $i = 0; $i < R::MAX_HOSTS; $i++ ) {
	$full[ "h$i.example.org" ] = $dates;
}
$capped = R::merge_seen( $full, array( 'new.example.org', 'h0.example.org' ), 'site.com', 9 );

echo json_encode(
	array(
		'clean'      => array_map( array( R::class, 'clean_host' ), array( 'Fonts.Gstatic.COM.', 'xn--caf-dma.es', 'https://a.com', 'a.com/path', 'a.com:443', '192.168.1.1', '[::1]', 'localhost', '', str_repeat( 'a.', 130 ) . 'com' ) ),
		'own'        => array(
			R::is_own( 'www.site.com', 'site.com' ),
			R::is_own( 'cdn.site.com', 'www.site.com' ),
			R::is_own( 'othersite.com', 'site.com' ),
			R::is_own( 'a.com', '' ),
		),
		'covers'     => array( R::covers( 'google.com', 'google.com' ), R::covers( 'google.com', 'maps.google.com' ), R::covers( 'google.com', 'notgoogle.com' ) ),
		'declared'   => $declared,
		'measured'   => array_keys( $compared['entries']['g']['measured'] ),
		'undeclared' => array_keys( $compared['undeclared'] ),
		'merged'     => array_keys( R::merge_seen( array(), array( 'a.com', 'www.site.com', '1.2.3.4', 'a.com' ), 'site.com', 5 ) ),
		'cap'        => array( count( $capped ), isset( $capped['new.example.org'] ), $capped['h0.example.org']['last_seen'] ),
	)
);
