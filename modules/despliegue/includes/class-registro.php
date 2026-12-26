<?php
namespace EstrategiaWeb\Despliegue;

defined( 'ABSPATH' ) || exit;

/**
 * The lock (one operation at a time) and the log (who, when, release, hash)
 * of the despliegue module. The what and why: modules/despliegue/module.php.
 */
final class Registro {

	const OPT_LOCK = 'estrategia_web_despliegue_lock';
	const OPT_LOG  = 'estrategia_web_despliegue_registro';
	const LOCK_TTL = 600;
	const LOG_MAX  = 200;

	/**
	 * Atomic lock: add_option fails if the row exists. One older than
	 * LOCK_TTL was left by a dead request and is replaced.
	 */
	public static function bloquear(): bool {
		if ( add_option( self::OPT_LOCK, time(), '', false ) ) {
			return true;
		}
		if ( time() - (int) get_option( self::OPT_LOCK ) > self::LOCK_TTL ) {
			delete_option( self::OPT_LOCK );
			return add_option( self::OPT_LOCK, time(), '', false );
		}
		return false;
	}

	public static function liberar(): void {
		delete_option( self::OPT_LOCK );
	}

	/**
	 * Writes one line: who, when, operation, release and hash, and the result.
	 */
	public static function anotar( string $operacion, string $resultado, string $release = '', string $hash = '', string $detalle = '' ): void {
		$user  = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
		$linea = array(
			'quien'     => ( $user && $user->exists() ) ? (string) $user->user_login : '(nadie)',
			'cuando'    => gmdate( 'Y-m-d H:i:s' ),
			'operacion' => $operacion,
			'resultado' => $resultado,
			'release'   => $release,
			'hash'      => $hash,
			'detalle'   => $detalle,
		);
		$log   = (array) get_option( self::OPT_LOG, array() );
		$log[] = $linea;
		update_option( self::OPT_LOG, array_slice( $log, -self::LOG_MAX ), false );
		error_log( 'estrategia-web despliegue: ' . wp_json_encode( $linea ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}

	/**
	 * @return array<int,array<string,string>>
	 */
	public static function lineas(): array {
		return (array) get_option( self::OPT_LOG, array() );
	}
}
