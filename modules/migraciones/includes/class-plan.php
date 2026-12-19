<?php
namespace EstrategiaWeb\Migraciones;

defined( 'ABSPATH' ) || exit;

/**
 * THE DECISIONS OF «wp estrategia sembrar», without WordPress. Sembrador asks
 * WordPress (what exists, its id, its fingerprint) and hands the answers to
 * these functions, which decide what to write: create, update, leave in the
 * trash or skip; the {{…}} markers; a collection element as post fields; a
 * menu item's markup; WPML's modes; the plan of a language (which page pairs
 * with which, its link, the translated element). No database, no hooks.
 *
 * Why apart (David, 03-12-2026): «el cupo está para algo». The budget of
 * expensive tests is not raised (tests/test-budget.test.mjs, «OVER THE
 * BUDGET…»): what was only testable on a WordPress is moved down to level 1
 * by taking it out to pure functions, and Sembrador is left as thin as it
 * can be. Tested by tests/sembrar.test.mjs (level 1, the machine's PHP).
 *
 * How to maintain:
 * - Who: whoever changes HOW a seed is applied. A new decision («if X, do
 *   not write») goes here with its case in tests/php/sembrar.php, in the same
 *   commit; Sembrador only asks, prints and writes.
 * - Criterion: what can be decided with data already fetched goes here. What
 *   needs to ask WordPress is a callable the caller passes (a term by slug,
 *   a parent page, an author), so the test passes a fake.
 * - The trap: nothing here may call WordPress (get_*, wp_*, $wpdb). The test
 *   runs without WordPress and would die on it; wp_json_encode() is the one
 *   allowed, and only because the test defines it.
 */
final class Plan {

	/** The plugin's keys (Type_Names::KEYS when the site module is there). */
	const KEYS = array( 'client', 'client_sector', 'testimonial', 'location', 'project', 'project_category', 'portfolio', 'portfolio_category' );

	/** A plugin key («portfolio») → its registered name («eweb_portfolio»); anything else, as is. */
	public static function tipo( string $key ): string {
		if ( class_exists( '\EstrategiaWeb\Site\Type_Names' ) ) {
			return \EstrategiaWeb\Site\Type_Names::name( $key );
		}
		return in_array( $key, self::KEYS, true ) ? 'eweb_' . $key : $key;
	}

	/**
	 * The plugin keys → registered names inside the JSON of the query,
	 * post-terms, navigation-link and navigation-submenu blocks (aNombres() of
	 * the sites' tipos.mjs). Only there: «location» in a page's text is not
	 * touched. Applied AFTER the markers, when a taxQuery is real JSON.
	 */
	public static function a_nombres( string $html ): string {
		$keys = self::KEYS;
		usort( $keys, static fn( $a, $b ) => strlen( $b ) <=> strlen( $a ) );
		$names = implode( '|', $keys );
		$attrs = array(
			'query'              => array( 'postType' ),
			'post-terms'         => array( 'term' ),
			'navigation-link'    => array( 'type' ),
			'navigation-submenu' => array( 'type' ),
		);
		return (string) preg_replace_callback(
			'/<!--\s+wp:(?:core\/)?(query|post-terms|navigation-link|navigation-submenu)\s+(\{.*?\})\s+(\/?)-->/s',
			static function ( $m ) use ( $names, $attrs ) {
				$json = $m[2];
				foreach ( $attrs[ $m[1] ] as $attr ) {
					$json = preg_replace_callback( '/("' . $attr . '"\s*:\s*")(' . $names . ')"/', static fn( $x ) => $x[1] . self::tipo( $x[2] ) . '"', $json );
				}
				if ( 'query' === $m[1] ) {
					$json = preg_replace_callback(
						'/("taxQuery"\s*:\s*\{)(.*?)(\}\s*[,}])/s',
						static fn( $x ) => $x[1] . preg_replace_callback( '/"(' . $names . ')"(\s*:\s*\[)/', static fn( $y ) => '"' . self::tipo( $y[1] ) . '"' . $y[2], $x[2] ) . $x[3],
						$json
					);
				}
				return str_replace( $m[2], $json, $m[0] );
			},
			$html
		);
	}

	private static function sort_keys( $v ) {
		if ( ! is_array( $v ) ) {
			return $v;
		}
		if ( array_keys( $v ) !== range( 0, count( $v ) - 1 ) ) {
			ksort( $v );
		}
		return array_map( array( self::class, 'sort_keys' ), $v );
	}

	/** Same JSON whatever the key order (lists keep theirs). */
	public static function same_json( array $a, array $b ): bool {
		return json_encode( self::sort_keys( $a ) ) === json_encode( self::sort_keys( $b ) );
	}

	/**
	 * Create, update or leave alone, from what the lookups found:
	 * 'actualizar' it exists (the fingerprint may still skip it), 'papelera'
	 * it is only in the trash (NOT recreated nor restored), 'crear' neither.
	 */
	public static function accion( bool $existe, bool $en_papelera ): string {
		return $existe ? 'actualizar' : ( $en_papelera ? 'papelera' : 'crear' );
	}

	/**
	 * The attachment of a media slug among every one with that slug. $todos:
	 * [ id, url, idioma (WPML language, '' if it has no row), origen (its
	 * source language, '' if it is not a translation) ], in any order.
	 *
	 * The ORIGINAL of the main language, never a copy: with WPML, giving a
	 * photo to a Catalan entry makes a Catalan COPY of the attachment with the
	 * same slug, and taking the newest one (as before 2.23.1) pointed the
	 * Spanish pages and stories at the copies (a client site's repo,
	 * 03-12-2026). Without a language row (uploaded before WPML, or no WPML)
	 * it counts as original. Two originals (uploaded twice): the newest, with
	 * a warning. Edge case: only copies left (the original deleted by hand):
	 * the newest copy, with a warning — uploading it again would get another
	 * slug (WordPress makes it unique) and be uploaded again on every seeding.
	 *
	 * @return array{0:?array,1:string} [ [id, url] or null, warning or '' ]
	 */
	public static function medio( array $todos, string $defecto ): array {
		if ( ! $todos ) {
			return array( null, '' );
		}
		usort( $todos, static fn( $a, $b ) => (int) $a['id'] <=> (int) $b['id'] );
		$originales = array_values( array_filter( $todos, static fn( $m ) => '' === (string) ( $m['origen'] ?? '' ) && in_array( (string) ( $m['idioma'] ?? '' ), array( '', $defecto ), true ) ) );
		$pick       = $originales ? end( $originales ) : end( $todos );
		$aviso      = '';
		if ( ! $originales ) {
			$aviso = count( $todos ) . " medio(s) con ese slug y ninguno es el original en «{$defecto}» (solo copias de traducción): se usa #{$pick['id']}";
		} elseif ( count( $originales ) > 1 ) {
			$aviso = count( $originales ) . " medios originales con ese slug: se usa el último, #{$pick['id']}";
		}
		return array( array( (int) $pick['id'], (string) $pick['url'] ), $aviso );
	}

	/**
	 * A term's name as WordPress STORES it against the seed's: WordPress keeps
	 * «Pre & Post» as «Pre &amp; Post» (sanitize_term_field), and
	 * compared raw it was a conflict (or an «actualizar» in Catalan) on every
	 * seeding (a client site's repo, 03-12-2026). Compared decoded.
	 */
	public static function mismo_nombre( string $guardado, string $semilla ): bool {
		$d = static fn( string $s ) => html_entity_decode( $s, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return $d( $guardado ) === $d( $semilla );
	}

	/** Every registered taxonomy the collections declare. */
	public static function taxonomias( array $colecciones ): array {
		$all = array();
		foreach ( $colecciones as $c ) {
			foreach ( array_keys( (array) ( $c['taxonomias'] ?? array() ) ) as $k ) {
				$all[ self::tipo( (string) $k ) ] = true;
			}
		}
		return array_keys( $all );
	}

	/** Own markers of the collections' taxonomies: name => registered taxonomy. */
	public static function marcadores( array $colecciones ): array {
		$out = array();
		foreach ( $colecciones as $c ) {
			foreach ( (array) ( $c['taxonomias'] ?? array() ) as $tax => $def ) {
				if ( ! empty( $def['marcador'] ) ) {
					$out[ (string) $def['marcador'] ] = self::tipo( (string) $tax );
				}
			}
		}
		return $out;
	}

	/**
	 * Replaces the {{…}} markers; fails on one it cannot resolve. $ctx:
	 * tema (URL), media (rel => [id, url]), pages (slug => [id, link]), blocks
	 * and forms (slug => id), terms (taxonomy => slug => [id, link]), markers
	 * (name => taxonomy), seco. In --seco what does not exist yet resolves to
	 * a placeholder (id 0); otherwise it is an error. $buscar_termino(tax,
	 * slug): id or 0, for a term the context does not have.
	 *   {{tema}}  {{media:ruta}}  {{media-id:ruta}}  {{pagina:slug}}  {{bloque:slug}}
	 *   {{formulario:id}}  {{termino:taxonomia/slug}}  {{<marcador>:slug}}
	 * Only these: the {{nombre}}, {{email}} of the forms' notices stay.
	 */
	public static function rellenar( string $html, string $where, array $ctx, ?callable $buscar_termino = null ): string {
		$seco  = ! empty( $ctx['seco'] );
		$kinds = array_merge( array( 'tema', 'media-id', 'media', 'pagina', 'bloque', 'formulario', 'termino' ), array_keys( (array) ( $ctx['markers'] ?? array() ) ) );
		usort( $kinds, static fn( $a, $b ) => strlen( $b ) <=> strlen( $a ) );
		$out = preg_replace_callback(
			'/\{\{(' . implode( '|', array_map( 'preg_quote', $kinds ) ) . ')(?::([^}]+))?\}\}/',
			static function ( $m ) use ( $ctx, $where, $seco, $buscar_termino ) {
				$kind  = $m[1];
				$key   = $m[2] ?? '';
				$value = null;
				if ( 'tema' === $kind ) {
					$value = $ctx['tema'] ?? null;
				} elseif ( 'media' === $kind || 'media-id' === $kind ) {
					$media = $ctx['media'][ $key ] ?? null;
					$value = $media && ( $media[0] || $seco ) ? ( 'media' === $kind ? $media[1] : $media[0] ) : null;
				} elseif ( 'pagina' === $kind ) {
					$value = $ctx['pages'][ $key ]['link'] ?? null;
				} elseif ( 'bloque' === $kind ) {
					$value = $ctx['blocks'][ $key ] ?? null;
				} elseif ( 'formulario' === $kind ) {
					$value = $ctx['forms'][ $key ] ?? null;
				} else {
					list( $tax, $slug ) = 'termino' === $kind ? array_pad( explode( '/', $key, 2 ), 2, '' ) : array( $ctx['markers'][ $kind ], $key );
					$value              = (int) ( $ctx['terms'][ $tax ][ $slug ]['id'] ?? 0 );
					$value              = $value ? $value : ( $buscar_termino ? (int) $buscar_termino( $tax, $slug ) : 0 );
					$value              = $value || $seco ? $value : null;
				}
				if ( null === $value || ( '' === $value && ! $seco ) ) {
					throw new \RuntimeException( esc_html( "{$where}: no sé resolver {$m[0]}" ) );
				}
				return (string) $value;
			},
			$html
		);
		return self::a_nombres( (string) $out );
	}

	/**
	 * One element of a collection → Sembrador::guardar()'s fields. $r: the
	 * callables that ask WordPress or the seed — texto(rel), medio(rel,
	 * where), padre(type, slug), autor(login) — each returning a string or an
	 * id (0 if not found).
	 */
	public static function datos_elemento( array $c, array $e, int $i, string $where, array $ctx, array $r, ?callable $buscar_termino = null ): array {
		$d = array(
			'post_title'  => (string) ( $e['titulo'] ?? $e['slug'] ),
			'post_status' => (string) ( $e['estado'] ?? 'publish' ),
			'menu_order'  => (int) ( $e['orden'] ?? $i + 1 ),
		);
		if ( isset( $e['contenido_fichero'] ) ) {
			$d['post_content'] = self::rellenar( $r['texto']( (string) $e['contenido_fichero'] ), $where, $ctx, $buscar_termino );
		} elseif ( isset( $e['contenido'] ) ) {
			$d['post_content'] = self::rellenar( (string) $e['contenido'], $where, $ctx, $buscar_termino );
		}
		foreach ( array( 'extracto' => 'post_excerpt', 'fecha' => 'post_date', 'plantilla' => 'page_template' ) as $from => $to ) {
			if ( isset( $e[ $from ] ) ) {
				$d[ $to ] = (string) $e[ $from ];
			}
		}
		if ( array_key_exists( 'imagen', $e ) ) {
			$d['thumbnail'] = '' === (string) $e['imagen'] ? 0 : (int) $r['medio']( (string) $e['imagen'], $where );
		}
		if ( isset( $e['meta'] ) ) {
			$d['meta'] = (array) $e['meta'];
		}
		if ( isset( $e['comentarios'] ) ) {
			$d['comment_status'] = $e['comentarios'] ? 'open' : 'closed';
			$d['ping_status']    = $d['comment_status'];
		}
		if ( isset( $e['destacada'] ) ) {
			$d['sticky'] = (bool) $e['destacada'];
		}
		if ( ! empty( $e['autor'] ) ) {
			$author = (int) $r['autor']( (string) $e['autor'] );
			if ( $author ) {
				$d['post_author'] = $author;
			}
		}
		if ( ! empty( $e['padre'] ) ) {
			$d['post_parent'] = (int) $r['padre']( self::tipo( (string) $c['tipo'] ), (string) $e['padre'] );
		}
		foreach ( (array) ( $e['terminos'] ?? array() ) as $key => $slugs ) {
			$tax                = self::tipo( (string) $key );
			$d['terms'][ $tax ] = array_values( array_filter( array_map( static fn( $s ) => (int) ( $ctx['terms'][ $tax ][ $s ]['id'] ?? 0 ), (array) $slugs ) ) );
		}
		return $d;
	}

	/**
	 * Would writing $datos (guardar()'s fields) change the entry that has
	 * $actual (read from the tables: post fields, «meta» key => value as
	 * stored, «thumbnail», «terms» taxonomy => ids, «sticky», «page_template»)?
	 * Only what $datos says is compared; a different slug is a change too.
	 * What WordPress rewrites on save (kses, block serialisation) compares as
	 * different and is written: that is safe, only not saved.
	 */
	public static function cambia( array $actual, array $datos, string $slug = '' ): bool {
		if ( '' !== $slug && $slug !== (string) ( $actual['post_name'] ?? '' ) ) {
			return true;
		}
		foreach ( $datos as $k => $v ) {
			if ( 'meta' === $k ) {
				foreach ( (array) $v as $mk => $mv ) {
					$have = $actual['meta'][ $mk ] ?? null;
					$want = is_scalar( $mv ) || null === $mv ? (string) $mv : serialize( $mv ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- how WordPress stores it.
					if ( null === $have || (string) $have !== $want ) {
						return true;
					}
				}
			} elseif ( 'terms' === $k ) {
				foreach ( (array) $v as $tax => $ids ) {
					$a = array_map( 'intval', (array) ( $actual['terms'][ $tax ] ?? array() ) );
					$b = array_map( 'intval', (array) $ids );
					sort( $a );
					sort( $b );
					if ( $a !== $b ) {
						return true;
					}
				}
			} elseif ( 'thumbnail' === $k ) {
				if ( (int) ( $actual['thumbnail'] ?? 0 ) !== (int) $v ) {
					return true;
				}
			} elseif ( 'sticky' === $k ) {
				if ( (bool) ( $actual['sticky'] ?? false ) !== (bool) $v ) {
					return true;
				}
			} elseif ( 'page_template' === $k ) {
				$have = (string) ( $actual['page_template'] ?? '' );
				if ( ( '' === $have ? 'default' : $have ) !== ( '' === (string) $v ? 'default' : (string) $v ) ) {
					return true;
				}
			} elseif ( ! array_key_exists( $k, $actual ) || (string) $actual[ $k ] !== (string) $v ) {
				return true;
			}
		}
		return false;
	}

	/** A page of paginas.json → its fields ($parent: the parent page's id, 0 if none). */
	public static function datos_pagina( array $p, int $i, string $html, int $parent ): array {
		$d = array(
			'post_title'   => (string) $p['titulo'],
			'post_status'  => 'publish',
			'post_parent'  => $parent,
			'menu_order'   => $i,
			'post_content' => $html,
		);
		if ( isset( $p['plantilla'] ) ) {
			$d['page_template'] = (string) $p['plantilla'];
		}
		if ( isset( $p['descripcion'] ) ) {
			$d['post_excerpt'] = (string) $p['descripcion'];
		}
		return $d;
	}

	private static function attr( string $text ): string {
		return substr( (string) json_encode( $text, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), 1, -1 );
	}

	/**
	 * One menu item: a page («pagina»), a term («termino» + «taxonomia», or
	 * «categoria» when the collections declare ONE taxonomy), a link («url»);
	 * «clase» optional, «hijos» for a submenu. A term goes with its id and
	 * "kind":"taxonomy" (WordPress then marks it active on its archive). A
	 * page marked «castellana» (no translation: sin_traducir) is a plain link.
	 */
	public static function item_menu( string $menu, array $item, array $pages, array $terms, array $taxonomias, bool $seco ): string {
		$cls = empty( $item['clase'] ) ? '' : ',"className":"' . self::attr( (string) $item['clase'] ) . '"';
		$txt = self::attr( (string) ( $item['texto'] ?? '' ) );
		if ( isset( $item['termino'] ) || isset( $item['categoria'] ) ) {
			$slug = (string) ( $item['termino'] ?? $item['categoria'] );
			if ( ! empty( $item['taxonomia'] ) ) {
				$tax = self::tipo( (string) $item['taxonomia'] );
			} elseif ( 1 === count( $taxonomias ) ) {
				$tax = $taxonomias[0];
			} else {
				throw new \RuntimeException( esc_html( "menú {$menu}: «{$slug}» necesita «taxonomia» (las colecciones declaran " . count( $taxonomias ) . ')' ) );
			}
			$t = $terms[ $tax ][ $slug ] ?? null;
			if ( empty( $t['id'] ) ) {
				if ( $seco ) {
					return "<!-- (seco) término {$slug} aún sin crear -->";
				}
				throw new \RuntimeException( esc_html( "menú {$menu}: no existe el término {$tax}/{$slug}" ) );
			}
			return '<!-- wp:navigation-link {"label":"' . $txt . '","type":"' . $tax . '","id":' . (int) $t['id'] . ',"kind":"taxonomy","url":"' . self::attr( (string) $t['link'] ) . '"' . $cls . '} /-->';
		}
		$url   = (string) ( $item['url'] ?? '' );
		$extra = '"kind":"custom"';
		if ( isset( $item['pagina'] ) ) {
			$page = $pages[ $item['pagina'] ] ?? null;
			if ( ! $page ) {
				if ( $seco ) {
					return "<!-- (seco) página {$item['pagina']} aún sin crear -->";
				}
				throw new \RuntimeException( esc_html( "menú {$menu}: no existe la página {$item['pagina']}" ) );
			}
			$url   = (string) $page['link'];
			$extra = empty( $page['castellana'] ) ? '"type":"page","id":' . (int) $page['id'] . ',"kind":"post-type"' : '"kind":"custom"';
		}
		if ( ! empty( $item['hijos'] ) ) {
			$inner = implode( "\n", array_map( static fn( $h ) => self::item_menu( $menu, $h, $pages, $terms, $taxonomias, $seco ), (array) $item['hijos'] ) );
			return '<!-- wp:navigation-submenu {"label":"' . $txt . '"' . ( $url ? ',"url":"' . self::attr( $url ) . '",' . $extra : '' ) . $cls . "} -->\n{$inner}\n<!-- /wp:navigation-submenu -->";
		}
		return '<!-- wp:navigation-link {"label":"' . $txt . '",' . $extra . ',"url":"' . self::attr( $url ) . '"' . $cls . '} /-->';
	}

	/**
	 * Which types WPML should translate: pages, patterns, menus and forms 1,
	 * each collection 2 with its taxonomies, then the seed's wpml.json. And
	 * what differs from $status (Wpml::estado()). Patterns and menus are 1 and
	 * not 2 (the sites' cargar.mjs asked for 2): WPML's own wpml-config.xml
	 * LOCKS wp_block and wp_navigation to 1 and puts them back on the next
	 * request, so asking for 2 was an «actualizar» on every seeding that never
	 * held (WP-CLI in Playground, 03-12-2026).
	 *
	 * @return array{0:array,1:string[]} [ wanted {tipos, taxonomias}, pending changes ]
	 */
	public static function modos_wpml( array $colecciones, array $propios, array $status ): array {
		$want = array(
			'tipos'      => array( 'page' => 1, 'wp_block' => 1, 'wp_navigation' => 1, 'eweb_form' => 1 ),
			'taxonomias' => array(),
		);
		foreach ( $colecciones as $c ) {
			$want['tipos'][ self::tipo( (string) $c['tipo'] ) ] = 2;
		}
		foreach ( self::taxonomias( $colecciones ) as $tax ) {
			$want['taxonomias'][ $tax ] = 2;
		}
		foreach ( array( 'tipos', 'taxonomias' ) as $g ) {
			foreach ( (array) ( $propios[ $g ] ?? array() ) as $k => $v ) {
				$want[ $g ][ self::tipo( (string) $k ) ] = (int) $v;
			}
		}
		$pending = array();
		foreach ( $want as $g => $modes ) {
			foreach ( $modes as $name => $mode ) {
				if ( (int) ( $status[ $g ][ $name ] ?? -1 ) !== $mode ) {
					$pending[] = "{$name} " . ( $status[ $g ][ $name ] ?? '—' ) . " → {$mode}";
				}
			}
		}
		return array( $want, $pending );
	}

	/**
	 * A cookie of cookies.json against what the consent module has:
	 * 'igual', 'conflicto' (confirmed with other data in the admin, no
	 * --pisar=cookies), 'crear' or 'actualizar'; and the record to write.
	 *
	 * @return array{0:string,1:array}
	 */
	public static function cookie( array $c, ?array $have, bool $pisar ): array {
		$want = array( 'provider' => $c['proveedor'] ?? '', 'category' => $c['categoria'] ?? '', 'purpose' => $c['finalidad'] ?? '', 'duration' => $c['duracion'] ?? '', 'status' => 'confirmed' );
		if ( $have && array_reduce( array_keys( $want ), static fn( $ok, $k ) => $ok && (string) ( $have[ $k ] ?? '' ) === (string) $want[ $k ], true ) ) {
			return array( 'igual', $want );
		}
		if ( 'confirmed' === ( $have['status'] ?? '' ) && ! $pisar ) {
			return array( 'conflicto', $want );
		}
		return array( $have ? 'actualizar' : 'crear', $want );
	}

	/** The line of <lang>/paginas.json whose «origen» is $slug; an error if it has none. */
	public static function pagina_traducida( string $slug, array $lp, string $lang ): array {
		foreach ( (array) ( $lp['paginas'] ?? array() ) as $p ) {
			if ( ( $p['origen'] ?? '' ) === $slug ) {
				return $p;
			}
		}
		throw new \RuntimeException( esc_html( "idiomas: la página «{$slug}» no tiene pareja en {$lang}/paginas.json (ni está en «sin_traducir»)" ) );
	}

	/**
	 * The translated page's link: the front page is /<lang>/; the rest
	 * /<lang>/<ruta>/<slug>/, where $ruta is ruta_traducida() (its translated
	 * ancestors). Without the ancestors the link pointed at /<lang>/<slug>/,
	 * which WordPress answers with a 301 once the page has its parent
	 * (tabellium.com, 19-12-2026: every link to a competitor page).
	 */
	public static function enlace_traducido( string $home, string $lang, bool $es_portada, string $slug, string $ruta = '' ): string {
		return rtrim( $home, '/' ) . "/{$lang}/" . ( $es_portada ? '' : ( '' === $ruta ? '' : "{$ruta}/" ) . "{$slug}/" );
	}

	/**
	 * The translated slugs of a page's ancestors in <lang>, outermost first,
	 * joined by «/» ('' for a top-level page). The chain stops at an ancestor
	 * left untranslated («sin_traducir»): its page has no translation to hang
	 * from, so the translated child is top-level from there (parent 0).
	 *
	 * @param array $paginas the «paginas» of paginas.json (slug, padre).
	 */
	public static function ruta_traducida( string $slug, array $paginas, array $lp, string $lang ): string {
		$by   = array_column( $paginas, null, 'slug' );
		$sin  = (array) ( $lp['sin_traducir'] ?? array() );
		$ruta = array();
		$seen = array( $slug => true );
		for ( $p = (string) ( $by[ $slug ]['padre'] ?? '' ); '' !== $p && ! isset( $seen[ $p ] ) && ! in_array( $p, $sin, true ); $p = (string) ( $by[ $p ]['padre'] ?? '' ) ) {
			$seen[ $p ] = true;
			array_unshift( $ruta, (string) self::pagina_traducida( $p, $lp, $lang )['slug'] );
		}
		return implode( '/', $ruta );
	}

	/**
	 * The data of a translated page: datos_pagina() with its translated title
	 * and description, the TRANSLATED parent ($parent: the id of the parent's
	 * translation, 0 if none) and the template the ORIGINAL has stored
	 * ($plantilla_original, '' if it has none: then the seed's «plantilla»).
	 * Why (tabellium.com, 19-12-2026): written with parent 0 and the seed's
	 * template, WPML copied the original's parent and template onto the
	 * translation AFTER its fingerprint was saved, so every translation with a
	 * parent (and the front page, whose original had a template the seed did
	 * not name) read «edited in the admin» with nobody touching it. With both
	 * already equal to the original's, WPML's copy changes nothing.
	 */
	public static function datos_pagina_traducida( array $p, array $t, int $i, string $html, int $parent, string $plantilla_original ): array {
		$d = self::datos_pagina( array_merge( $p, array( 'titulo' => $t['titulo'], 'descripcion' => $t['descripcion'] ?? null ) ), $i, $html, $parent );
		if ( '' !== $plantilla_original ) {
			$d['page_template'] = $plantilla_original;
		}
		return $d;
	}

	/**
	 * --pisar while seeding <lang>: «<lang>/<slug>» also names <slug>, the key
	 * the fingerprint gate (Huellas::decidir) uses for the translated entry, so
	 * --pisar=ca/inici overwrites a Catalan page edited in the admin. Nothing
	 * else is needed to refresh an UNTOUCHED translation: the gate lets it
	 * through by its fingerprint.
	 */
	public static function pisar_idioma( array $pisar, string $lang ): array {
		$out = $pisar;
		foreach ( $pisar as $k ) {
			if ( 0 === strpos( (string) $k, "{$lang}/" ) ) {
				$out[] = substr( (string) $k, strlen( $lang ) + 1 );
			}
		}
		return array_values( array_unique( $out ) );
	}

	/** The translated menu has the same items as the original (page, URL and term in each place), or an error. */
	public static function menu_igual( array $menu, ?array $t, string $lang ): void {
		$same = $t && count( (array) $t['elementos'] ) === count( (array) $menu['elementos'] );
		foreach ( $same ? array_values( (array) $t['elementos'] ) : array() as $k => $it ) {
			$o    = $menu['elementos'][ $k ];
			$same = $same && ( $it['pagina'] ?? null ) === ( $o['pagina'] ?? null ) && ( $it['url'] ?? null ) === ( $o['url'] ?? null ) && ( $it['categoria'] ?? $it['termino'] ?? null ) === ( $o['categoria'] ?? $o['termino'] ?? null );
		}
		if ( ! $same ) {
			throw new \RuntimeException( esc_html( "idiomas: el menú «{$menu['slug']}» de {$lang}/menus.json no tiene los mismos elementos que el original" ) );
		}
	}

	/**
	 * A collection element in another language: the original with what the
	 * language's file overrides (titulo, extracto, contenido, meta merged) or
	 * its content translated with pairs (textos/iguales); no parent. $raw: the
	 * original content as written (before markers).
	 */
	public static function elemento_traducido( array $e, array $over, string $raw, string $where ): array {
		$merged = array_merge( $e, array_intersect_key( $over, array_flip( array( 'titulo', 'extracto', 'contenido' ) ) ) );
		if ( isset( $over['textos'] ) ) {
			$merged['contenido'] = Traduccion::traducir( $raw, $over, $where );
		}
		if ( isset( $over['contenido'] ) || isset( $over['textos'] ) ) {
			unset( $merged['contenido_fichero'] );
		}
		if ( isset( $over['meta'] ) ) {
			$merged['meta'] = array_merge( (array) ( $e['meta'] ?? array() ), (array) $over['meta'] );
		}
		unset( $merged['padre'] );
		return $merged;
	}
}
