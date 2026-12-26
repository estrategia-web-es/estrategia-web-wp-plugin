<?php
/**
 * For pure.php: stand-ins for the two classes of the plugin that estado() asks.
 */

namespace EstrategiaWeb\Migraciones {
	final class Runner {
		public static function done(): array {
			return array();
		}
		public static function pending_names(): array {
			return array( '2026-01-una' );
		}
	}
}

namespace EstrategiaWeb {
	final class Modules {
		/** @var string[] */
		public static $activos = array();
		public static function is_active( string $slug ): bool {
			return in_array( $slug, self::$activos, true );
		}
	}
}
