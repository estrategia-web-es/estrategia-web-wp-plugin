<?php
namespace EstrategiaWeb\Migraciones;

defined( 'ABSPATH' ) || exit;

/**
 * A phase a SEED brings as code, for what cannot be said with data
 * (colecciones/*.json). The file is <seed>/fases/<name>.php and RETURNS an
 * object that extends this class, like a migration:
 *
 *     return new class extends \EstrategiaWeb\Migraciones\Fase {
 *         public function despues(): string { return 'paginas'; }
 *         public function aplicar( \EstrategiaWeb\Migraciones\Sembrador $s ): void {
 *             $s->guardar( 'post', 'hola', array( 'post_title' => 'Hola' ), 'entrada hola' );
 *         }
 *     };
 *
 * It runs after the built-in phase despues() names (default «colecciones»),
 * it is named in --fases by its file name, and it has to write through the
 * Sembrador's helpers (guardar, termino, guardar_opciones, rellenar,
 * medio_id): they are what respects --seco, --pisar and the fingerprints. A
 * phase that writes with wp_insert_post() directly writes in --seco too and
 * overwrites what was edited in the admin.
 */
abstract class Fase {

	/** After which built-in phase it runs. */
	public function despues(): string {
		return 'colecciones';
	}

	abstract public function aplicar( Sembrador $s ): void;
}
