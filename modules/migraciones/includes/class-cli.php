<?php
namespace EstrategiaWeb\Migraciones;

defined( 'ABSPATH' ) || exit;

/**
 * Manage the child theme's content migrations.
 */
final class Cli {

	/**
	 * Lists applied and pending migrations.
	 *
	 * ## EXAMPLES
	 *
	 *     wp estrategia estado
	 *
	 * @param array $args  Unused.
	 * @param array $assoc Unused.
	 */
	public function estado( $args, $assoc ) {
		$files = Runner::files();
		$done  = Runner::done();
		$rows  = array();
		foreach ( $files as $name => $path ) {
			$d      = $done[ $name ] ?? null;
			$rows[] = array(
				'migracion' => $name,
				'estado'    => $d ? ( 'ok' === $d['resultado'] ? 'aplicada' : ( 'aviso' === $d['resultado'] ? 'AVISO' : 'FALLIDA' ) ) : 'pendiente',
				'fecha'     => $d['fecha'] ?? '',
				'detalle'   => $d['detalle'] ?? '',
			);
		}
		\WP_CLI\Utils\format_items( 'table', $rows, array( 'migracion', 'estado', 'fecha', 'detalle' ) );
	}

	/**
	 * Applies the pending migrations, in order, stopping at the first failure (exit code 1, so the deploy goes red). Safe to repeat: what is applied is not applied again.
	 *
	 * ## OPTIONS
	 *
	 * [--seco]
	 * : Only lists what would be applied.
	 *
	 * ## EXAMPLES
	 *
	 *     wp estrategia migrar --seco
	 *
	 * @param array $args  Unused.
	 * @param array $assoc Flags.
	 */
	public function migrar( $args, $assoc ) {
		$dry = ! empty( $assoc['seco'] );
		$res = Runner::run( $dry );
		foreach ( $res['applied'] as $name ) {
			\WP_CLI::log( ( $dry ? 'Se aplicaría: ' : 'Aplicada: ' ) . $name );
		}
		if ( 'locked' === $res['status'] ) {
			\WP_CLI::error( 'Otra ejecución tiene el bloqueo (caduca a los 5 minutos).' );
		}
		if ( 'error' === $res['status'] ) {
			\WP_CLI::error( sprintf( 'Falló %s: %s', $res['failed'], $res['detail'] ) );
		}
		\WP_CLI::success( $dry ? 'Fin del ensayo.' : 'Hecho.' );
	}

	/**
	 * Applies a seed (the site's starting content, in files) to this WordPress: creates what is missing and updates what nobody edited in the admin since the last seeding. Safe to repeat. Exits with an error if anything fails, so the deploy goes red.
	 *
	 * ## OPTIONS
	 *
	 * <carpeta>
	 * : The seed folder (empresa.json, paginas.json, paginas/, media/…). Its photos are CONTENT: they go to the media library.
	 *
	 * [--seco]
	 * : Only reads and says what it would do. Writes nothing.
	 *
	 * [--pisar=<lista>]
	 * : Comma list of what to overwrite even if it was edited in the admin: slugs (inicio), settings groups (ajustes, redes, negocio, portada), cookies, a taxonomy key (client_sector) or a translated page (ca/inici).
	 *
	 * [--fases=<lista>]
	 * : Only these phases, comma separated (tipos, ajustes, medios, colecciones, formularios, bloques, paginas, menus, portada, cookies, idiomas, and the seed's own fases/*.php).
	 *
	 * [--activar-idioma]
	 * : At the end of «idiomas», finishes WPML's wizard and sets the step-1 mark (existing_content_language_verified): without it the other languages are loaded but not visible.
	 *
	 * ## EXAMPLES
	 *
	 *     wp estrategia sembrar ~/contenido/semilla --seco
	 *     wp estrategia sembrar ~/contenido/semilla --pisar=inicio,portada
	 *
	 * @param array $args  The folder.
	 * @param array $assoc Flags.
	 */
	public function sembrar( $args, $assoc ) {
		$opts = array(
			'seco'           => ! empty( $assoc['seco'] ),
			'pisar'          => array_filter( array_map( 'trim', explode( ',', (string) ( $assoc['pisar'] ?? '' ) ) ) ),
			'fases'          => isset( $assoc['fases'] ) ? array_filter( array_map( 'trim', explode( ',', (string) $assoc['fases'] ) ) ) : null,
			'activar_idioma' => ! empty( $assoc['activar-idioma'] ),
		);
		try {
			$res = ( new Sembrador( (string) $args[0], $opts, static fn( $line ) => \WP_CLI::log( $line ) ) )->run();
		} catch ( \Throwable $e ) {
			\WP_CLI::error( $e->getMessage() );
		}
		$r = $res['resumen'];
		\WP_CLI::log( sprintf( "\n%d creados, %d actualizados, %d ya estaban%s", $r['crear'], $r['actualizar'], $r['igual'], $opts['seco'] ? ' (en seco: nada escrito)' : '' ) );
		if ( $res['conflictos'] ) {
			\WP_CLI::log( sprintf( "\nNO SE HA PISADO (%d), lo editado en el panel manda:", count( $res['conflictos'] ) ) );
			foreach ( $res['conflictos'] as $c ) {
				\WP_CLI::log( '  CONFLICTO ' . $c );
			}
		}
		\WP_CLI::success( $opts['seco'] ? 'Fin del ensayo.' : 'Sembrado.' );
	}
}
