<?php
namespace EstrategiaWeb\ContentTypes;

// Before the header (2.14.0): after it, Plugin Check (tools/wporg.mjs check) reported the guard missing.
defined( 'ABSPATH' ) || exit;

/**
 * THE FIELDS IN THE EDITOR: a panel «<Singular> details» in the document
 * sidebar of the block editor, with one control per field of the type. The
 * generalized copy of modules/site's «Location details» panel
 * (class-meta-panel.php, where the why is told): same approach, but the
 * fields come from the JSON definitions instead of a PHP list.
 *
 * assets/fields-panel.js is a classic script, NO BUILD STEP, like the rest
 * of the plugin. It reads and writes the post's `meta` with core/editor and
 * saves with the post's Save button, through /wp/v2/<type> — same sanitizer
 * and permission (edit_post) as any other way in. Nothing is saved here for
 * the block editor: PHP only tells the script which fields there are.
 *
 * BOUNDARY CASE, with a name: a type WITHOUT «editor» in supports. WordPress
 * gives it the CLASSIC screen, where the panel does not exist. For it, the
 * same fields go into a meta box (render_meta_box / save_meta_box) with a
 * nonce, edit_post and the same sanitizer (update_post_meta goes through
 * register_post_meta). Same as modules/site's client. «required» there:
 * Registrar::check_required_classic() (a draft with a notice; a published
 * post keeps the previous value).
 *
 * With WPML, in a TRANSLATION the «copy» fields are locked with the note
 * «changed in the original language»: WPML would overwrite them.
 *
 * THE MAIN-AREA META BOX (2.0.0, David: «una página vacía y todos los datos
 * en el panel estrecho»): a definition with «fields_box: main» gets the
 * meta box in the BLOCK editor too, under the content, and NO sidebar panel
 * (uses_box()). The fields go in the definition's «groups» (<details>, a
 * «collapsed» one closed) and other code adds under a group with the filter
 * estrategia_web_content_types_box_preview (the location's «Shown on the
 * site»). assets/fields-box.js adds the media library picker and «Copy
 * Monday to every day»; without it the box still works. The block editor
 * posts a legacy meta box AFTER the post's REST save, to post.php with this
 * nonce: save_meta_box() is the same for both screens.
 * - Boundary case, with a name: «required» on a main-box type is the
 *   classic check (Registrar), because REST would refuse a publish whose
 *   field is filled in right there in the box.
 * - A REPEATER (24-11-2026, class-repeater.php): the panel edits the list
 *   REST gives; the box posts estrategia_web_ct[key][row][subfield] plus a
 *   hidden estrategia_web_ct[key] = "" so that removing every row is a
 *   change too (render_repeater()). Its save goes through wp_slash(): the
 *   JSON's backslashes would be lost to update_post_meta()'s unslash. Every
 *   other field too (2.14.0): before, a text «C:\x» was stored «C:x». In a
 *   WPML translation the rows are locked (config(), «lockRows») and the
 *   save merges the posted texts into the stored rows.
 * - The trap: a <textarea> sends «\r\n»; the textarea sanitizer normalizes
 *   it (Registrar::sanitizer()), or the location's street would not compare
 *   line by line (tests/location-box.test.mjs saw it).
 */

final class Fields_Panel {

	public const HANDLE = 'estrategia-web-content-types-panel';

	public static function boot(): void {
		add_action( 'enqueue_block_editor_assets', array( self::class, 'enqueue' ) );
		add_action( 'add_meta_boxes', array( self::class, 'add_meta_box' ) );
		add_action( 'save_post', array( self::class, 'save_meta_box' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_box' ) );
		// So that wp.i18n gets this script's translations (includes/class-blocks.php).
		add_filter( 'estrategia_web_editor_script_handles', static fn( $handles ) => array_merge( (array) $handles, array( self::HANDLE ) ) );
	}

	/** The choices of a rating field: the same here (classic screen) and in fields-panel.js (it gets them in config). */
	public static function rating_options(): array {
		return array( 0 => __( 'No rating', 'estrategiaweb-toolkit' ), 1 => '★ (1)', 2 => '★★ (2)', 3 => '★★★ (3)', 4 => '★★★★ (4)', 5 => '★★★★★ (5)' );
	}

	/** @return string[] The seven day names of an «hours» field, Monday first, in the editor's language. */
	public static function day_names(): array {
		global $wp_locale;
		$out = array();
		foreach ( array( 1, 2, 3, 4, 5, 6, 0 ) as $n ) {
			$out[] = $wp_locale ? (string) $wp_locale->get_weekday( $n ) : array( 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday' )[ $n ];
		}
		return $out;
	}

	/** What assets/fields-panel.js receives for a type, or null if it is not one of ours or has no fields. */
	public static function config( string $type, int $post_id = 0 ): ?array {
		$def = Loader::type( $type );
		if ( ! $def || ! $def['fields'] || ! in_array( $type, Registrar::registered(), true ) ) {
			return null;
		}
		$locale = determine_locale();
		$locked = Wpml::is_translation( $type, $post_id );
		$fields = array();
		foreach ( $def['fields'] as $field ) {
			$copy = 'copy' === $field['wpml'];
			// A repeater in a translation (class-repeater.php, WPML): its texts are translated here, its rows and the rest come from the original.
			$rows_locked = $locked && 'translate' === $field['wpml'] && 'repeater' === $field['type'] && Repeater::is_mixed( $field );
			$subs        = array();
			foreach ( $field['fields'] as $sub ) {
				$subs[] = array(
					'key'      => $sub['name'],
					'kind'     => $sub['type'],
					'label'    => Schema::text( $sub['label'], $locale ),
					'required' => $sub['required'],
					'disabled' => $rows_locked && ! in_array( $sub['type'], Repeater::TRANSLATED, true ),
					'options'  => array_map( static fn( $o ) => array( 'value' => $o['value'], 'label' => Schema::text( $o['label'], $locale ) ), $sub['options'] ),
					// 2.15.0: what this subfield already says in the type's other entries (class-suggestions.php).
					'suggest'  => 'used' === ( $sub['suggest'] ?? '' ) ? Suggestions::values( $type, $field['name'], $sub['name'] ) : null,
					'list'     => 'used' === ( $sub['suggest'] ?? '' ) ? Suggestions::list_id( $field['name'], $sub['name'] ) : '',
				);
			}
			$fields[] = array(
				'key'       => $field['name'],
				'kind'      => $field['type'],
				'label'     => Schema::text( $field['label'], $locale ),
				'help'      => $locked && $copy ? __( 'Changed in the original language: it is copied to the translations.', 'estrategiaweb-toolkit' ) : Schema::text( $field['help'], $locale ),
				'required'  => $field['required'],
				'suggest'   => 'used' === ( $field['suggest'] ?? '' ) ? Suggestions::values( $type, $field['name'] ) : null,
				'list'      => 'used' === ( $field['suggest'] ?? '' ) ? Suggestions::list_id( $field['name'] ) : '',
				'disabled'  => $locked && $copy,
				'integer'   => 'integer' === $field['meta_type'],
				'min'       => $field['min'],
				'max'       => $field['max'],
				'options'   => 'rating' === $field['type']
					? array_map( static fn( $v, $l ) => array( 'value' => (string) $v, 'label' => $l ), array_keys( self::rating_options() ), self::rating_options() )
					: array_map( static fn( $o ) => array( 'value' => $o['value'], 'label' => Schema::text( $o['label'], $locale ) ), $field['options'] ),
				'postTypes' => $field['post_type'],
				'default'   => $field['default'],
				'storage'   => $field['storage'], // date: the classic box shows Y-m-d whatever is stored (render_fields()).
				'group'     => $field['group'],
				// repeater: its subfields, what a row is called («Acte»: «Acte 1»), and whether rows can be added, removed or moved here.
				'fields'    => $subs,
				'itemLabel' => null !== $field['item_label'] ? Schema::text( $field['item_label'], $locale ) : '',
				'lockRows'  => $rows_locked,
			);
			if ( $rows_locked ) {
				$fields[ count( $fields ) - 1 ]['help'] = __( 'The rows and the values that are not text come from the original language; translate the texts here.', 'estrategiaweb-toolkit' );
			}
		}
		return array(
			'postType' => $type,
			'box'      => self::uses_box( $type, $def ),
			'groups'   => array_map( static fn( $g ) => array( 'key' => $g['key'], 'label' => Schema::text( $g['label'], $locale ), 'collapsed' => $g['collapsed'] ), $def['groups'] ),
			/* translators: %s: singular name of a content type, e.g. Restaurant */
			'title'    => isset( $def['labels']['details'] ) ? Schema::text( $def['labels']['details'], $locale ) : sprintf( __( '%s details', 'estrategiaweb-toolkit' ), Schema::text( $def['labels']['singular'], $locale ) ),
			'fields'   => $fields,
			'days'     => self::day_names(),
			'note'     => Wpml::active() && ! $locked && Wpml::copy_keys( $def ) ? __( 'Fields that are the same in every language are copied to the translations when you save; the others are translated in each language.', 'estrategiaweb-toolkit' ) : '',
		);
	}

	public static function enqueue(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'post' !== $screen->base ) {
			return; // Only the editor of a post; not the site editor or widgets.
		}
		$post   = get_post();
		$config = self::config( (string) $screen->post_type, $post ? (int) $post->ID : 0 );
		if ( $config && $config['box'] ) {
			// «fields_box: main»: the fields are in the meta box, not in the sidebar (one place to edit them).
			// THE TRAP (seen in site/tests/meta-panel-editor.test.mjs, 27-10-2026): WordPress 7.1 puts the
			// meta boxes in a «Meta boxes» drawer at the bottom of the editor, CLOSED until the person opens
			// it — the page looked as empty as before. It is opened here, two-thirds of the screen high the
			// first time. Both are the user's editor preferences (core/edit-post metaBoxesMainIsOpen and
			// metaBoxesMainOpenHeight), shared by every post type: a page with an SEO plugin's meta box
			// also finds the drawer open after this. A height the person chose is kept.
			wp_add_inline_script(
				'wp-edit-post',
				'wp.domReady(function(){var p=wp.data.select("core/preferences"),d=wp.data.dispatch("core/preferences");'
				. 'if(!p.get("core/edit-post","metaBoxesMainIsOpen")){d.set("core/edit-post","metaBoxesMainIsOpen",true);}'
				. 'if(!p.get("core/edit-post","metaBoxesMainOpenHeight")){d.set("core/edit-post","metaBoxesMainOpenHeight",Math.round(window.innerHeight*0.66));}});'
			);
			return;
		}
		if ( ! $config ) {
			return;
		}
		wp_enqueue_script(
			self::HANDLE,
			ESTRATEGIA_WEB_CONTENT_TYPES_URL . 'assets/fields-panel.js',
			array( 'wp-plugins', 'wp-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-core-data', 'wp-block-editor', 'wp-i18n', 'wp-a11y' ),
			ESTRATEGIA_WEB_VERSION,
			false
		);
		wp_add_inline_script( self::HANDLE, 'window.estrategiaWebContentTypesPanel = ' . wp_json_encode( $config ) . ';', 'before' );
	}

	/**
	 * The meta box instead of the sidebar panel: a type WITHOUT «editor»
	 * (WordPress gives it the classic screen: the only place there is) or
	 * one whose definition says «fields_box: main» (2.0.0).
	 */
	public static function uses_box( string $type, ?array $def = null ): bool {
		$def = $def ?? Loader::type( $type );
		return ! use_block_editor_for_post_type( $type ) || ( $def && 'main' === ( $def['fields_box'] ?? 'sidebar' ) );
	}

	/** The meta box (see the header and uses_box()). */
	public static function add_meta_box( string $type ): void {
		$post   = get_post();
		$config = self::config( $type, $post ? (int) $post->ID : 0 );
		if ( $config && $config['box'] ) {
			add_meta_box( 'estrategia-web-content-types', $config['title'], array( self::class, 'render_meta_box' ), $type, 'normal', 'high', array( 'config' => $config ) );
		}
	}

	/** The meta box's script and style: the media library picker and «Copy Monday to every day». */
	public static function enqueue_box( string $hook ): void {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$screen = get_current_screen();
		$config = $screen ? self::config( (string) $screen->post_type ) : null;
		if ( ! $config || ! $config['box'] ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'estrategia-web-ct-box', ESTRATEGIA_WEB_CONTENT_TYPES_URL . 'assets/fields-box.css', array(), ESTRATEGIA_WEB_VERSION );
		wp_enqueue_script( 'estrategia-web-ct-box', ESTRATEGIA_WEB_CONTENT_TYPES_URL . 'assets/fields-box.js', array(), ESTRATEGIA_WEB_VERSION, true );
		// Its texts from PHP (like the constructor's Page::strings()): an admin script gets no inline wp.i18n here.
		wp_add_inline_script(
			'estrategia-web-ct-box',
			'window.estrategiaWebCtBox = ' . wp_json_encode(
				array(
					'choose'  => __( 'Choose image', 'estrategiaweb-toolkit' ),
					'replace' => __( 'Replace image', 'estrategiaweb-toolkit' ),
					'remove'  => __( 'Remove', 'estrategiaweb-toolkit' ),
					'copy'    => __( 'Copy Monday to every day', 'estrategiaweb-toolkit' ),
					'copied'  => __( 'Monday’s hours copied to every day.', 'estrategiaweb-toolkit' ),
				) + self::repeater_strings()
			) . ';',
			'before'
		);
	}

	/**
	 * The repeater's buttons and announcements in the meta box
	 * (assets/fields-box.js). assets/fields-panel.js has the same texts
	 * through wp.i18n: change both. «repeater row» is a context of its own
	 * because the Catalan is not the constructor's «Treu» / «Mou amunt»
	 * (David, 24-11-2026: Afegeix, Elimina, Puja, Baixa).
	 */
	private static function repeater_strings(): array {
		return array(
			'add'        => _x( 'Add', 'repeater row', 'estrategiaweb-toolkit' ),
			/* translators: %s: what a row of a list is called, e.g. Act */
			'addItem'    => _x( 'Add %s', 'repeater row', 'estrategiaweb-toolkit' ),
			// Not «remove»: that key is the image picker's (enqueue_box()), and the first one wins in the + of arrays.
			'rowRemove'  => _x( 'Remove', 'repeater row', 'estrategiaweb-toolkit' ),
			'up'         => _x( 'Move up', 'repeater row', 'estrategiaweb-toolkit' ),
			'down'       => _x( 'Move down', 'repeater row', 'estrategiaweb-toolkit' ),
			/* translators: %s: a row of a list, e.g. Act 2. Start with the words of the button «Remove» (its visible text must be in its name). */
			'removeRow'  => _x( 'Remove %s', 'repeater row', 'estrategiaweb-toolkit' ),
			/* translators: %s: a row of a list, e.g. Act 2. Start with the words of the button «Move up» (its visible text must be in its name). */
			'upRow'      => _x( 'Move up %s', 'repeater row', 'estrategiaweb-toolkit' ),
			/* translators: %s: a row of a list, e.g. Act 2. Start with the words of the button «Move down» (its visible text must be in its name). */
			'downRow'    => _x( 'Move down %s', 'repeater row', 'estrategiaweb-toolkit' ),
			/* translators: %d: the number of a row of a list */
			'row'        => __( 'Row %d', 'estrategiaweb-toolkit' ),
			/* translators: %s: a row of a list, e.g. Act 3 */
			'added'      => _x( '%s added.', 'repeater row', 'estrategiaweb-toolkit' ),
			'removed'    => _x( 'Row removed.', 'repeater row', 'estrategiaweb-toolkit' ),
			/* translators: %s: the row's name at its new position, e.g. Act 1 */
			'moved'      => _x( 'Moved: it is now %s.', 'repeater row', 'estrategiaweb-toolkit' ),
			'none'       => __( '— None —', 'estrategiaweb-toolkit' ),
		);
	}

	/**
	 * The meta box: the fields with no group first, then each of the
	 * definition's «groups» in order, as a <details> (closed if the group is
	 * «collapsed»). Under a group, what other code adds with the filter
	 * estrategia_web_content_types_box_preview (the location's «Shown on the
	 * site»: Location_Fields::preview()).
	 *
	 * @param array $box add_meta_box() with args.config.
	 */
	public static function render_meta_box( \WP_Post $post, array $box ): void {
		$config = $box['args']['config'];
		wp_nonce_field( 'estrategia_web_ct_' . $post->ID, 'estrategia_web_ct_nonce' );
		echo '<div class="estrategia-web-ct-box">';
		if ( $config['note'] ) {
			echo '<p>' . esc_html( $config['note'] ) . '</p>';
		}
		$known  = array_column( $config['groups'], 'key' );
		$by     = array( '' => array() );
		foreach ( $config['fields'] as $field ) {
			$by[ in_array( $field['group'], $known, true ) ? $field['group'] : '' ][] = $field;
		}
		if ( $by[''] ) {
			echo '<div class="estrategia-web-ct-fields">';
			self::render_fields( $post, $config, $by[''] );
			echo '</div>';
		}
		foreach ( $config['groups'] as $group ) {
			if ( empty( $by[ $group['key'] ] ) ) {
				continue;
			}
			printf( '<details class="estrategia-web-ct-group" data-group="%s"%s><summary>%s</summary><div class="estrategia-web-ct-fields">', esc_attr( $group['key'] ), $group['collapsed'] ? '' : ' open', esc_html( $group['label'] ) );
			self::render_fields( $post, $config, $by[ $group['key'] ] );
			echo '</div>';
			/**
			 * HTML added under a group of the fields meta box (already escaped by whoever adds it).
			 *
			 * @param string   $html  What other callbacks added.
			 * @param string   $group The group's key.
			 * @param \WP_Post $post  The post being edited.
			 */
			echo wp_kses_post( apply_filters( 'estrategia_web_content_types_box_preview', '', $group['key'], $post ) );
			echo '</details>';
		}
		echo '</div>';
	}

	/** One control per field (the classic markup the meta box has always had, one <div> each). */
	private static function render_fields( \WP_Post $post, array $config, array $fields ): void {
		foreach ( $fields as $field ) {
			$id    = 'estrategia-web-ct-' . $field['key'];
			$name  = 'estrategia_web_ct[' . $field['key'] . ']';
			$value = get_post_meta( $post->ID, $field['key'], true );
			if ( 'date' === $field['kind'] ) {
				$value = Schema::date_iso( $value ); // Stored as 20261126 or 2026-11-26: the date input wants the second.
			} elseif ( 'gallery' === $field['kind'] ) {
				$value = implode( ', ', Gallery::ids( $value ) ); // A text field with the IDs, in order (class-gallery.php).
			}
			$attrs = ( $field['disabled'] ? ' disabled' : '' ) . ( $field['required'] ? ' aria-required="true"' : '' );
			$label = $field['label'] . ( $field['required'] ? ' *' : '' );
			$wide  = in_array( $field['kind'], array( 'textarea', 'embed', 'hours', 'image', 'repeater', 'gallery' ), true ) ? ' estrategia-web-ct-field--wide' : '';
			echo '<div class="estrategia-web-ct-field estrategia-web-ct-field--' . esc_attr( $field['kind'] . $wide ) . '" data-meta-key="' . esc_attr( $field['key'] ) . '">';
			if ( ! in_array( $field['kind'], array( 'hours', 'repeater' ), true ) ) {
				echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
			}
			switch ( $field['kind'] ) {
				case 'repeater':
					self::render_repeater( $field, $label, $value, $attrs );
					break;
				case 'textarea':
				case 'embed':
					printf( '<textarea class="large-text" rows="3" id="%s" name="%s"%s>%s</textarea>', esc_attr( $id ), esc_attr( $name ), wp_kses_data( $attrs ), esc_textarea( (string) $value ) );
					break;
				case 'select':
				case 'relation':
				case 'rating':
					printf( '<select id="%s" name="%s"%s>', esc_attr( $id ), esc_attr( $name ), wp_kses_data( $attrs ) );
					foreach ( self::options( $field ) as $v => $text ) {
						printf( '<option value="%s"%s>%s</option>', esc_attr( (string) $v ), selected( (string) $value, (string) $v, false ), esc_html( $text ) );
					}
					echo '</select>';
					break;
				case 'boolean':
					// The hidden 0 first: an unticked box sends nothing.
					printf( '<input type="hidden" name="%s" value="0"><input type="checkbox" id="%s" name="%s" value="1"%s%s>', esc_attr( $name ), esc_attr( $id ), esc_attr( $name ), checked( (bool) $value, true, false ), wp_kses_data( $attrs ) );
					break;
				case 'hours':
					// One line per day: «08:00-14:00, 16:00-20:00»; empty = closed. fields-box.js adds «Copy Monday to every day».
					echo '<fieldset class="estrategia-web-ct-hours"><legend>' . esc_html( $label ) . '</legend>';
					foreach ( Hours::DAYS as $i => $day ) {
						$day_id = $id . '-' . $day;
						printf(
							'<p class="estrategia-web-ct-day"><label for="%1$s">%2$s</label> <input type="text" class="regular-text" id="%1$s" name="%3$s[%4$s]" value="%5$s" placeholder="09:00-14:00, 16:00-20:00" data-day="%4$s"%6$s></p>',
							esc_attr( $day_id ),
							esc_html( $config['days'][ $i ] ?? $day ),
							esc_attr( $name ),
							esc_attr( $day ),
							esc_attr( Hours::to_line( $value, $day ) ),
							wp_kses_data( $attrs )
						);
					}
					echo '</fieldset>';
					break;
				case 'image':
					// The attachment number (Media › the image › its ID). fields-box.js turns it into a
					// «Choose image» button with the picture (the media library); without JavaScript, the number.
					$src = (int) $value > 0 ? (string) wp_get_attachment_image_url( (int) $value, 'medium' ) : '';
					printf(
						'<span class="estrategia-web-ct-image" data-src="%s"><input type="number" min="0" class="small-text" id="%s" name="%s" value="%d"%s></span>',
						esc_url( $src ),
						esc_attr( $id ),
						esc_attr( $name ),
						(int) $value,
						wp_kses_data( $attrs )
					);
					break;
				case 'gallery':
					// The IDs of the images, in order, separated by commas (Media › an image › its ID); the block editor's panel has the picker.
					printf( '<input type="text" class="large-text" id="%s" name="%s" value="%s" placeholder="120026, 120030"%s>', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ), wp_kses_data( $attrs ) );
					break;
				default:
					$html_type = array( 'url' => 'url', 'email' => 'email', 'tel' => 'tel', 'date' => 'date', 'time' => 'time', 'number' => 'number' )[ $field['kind'] ] ?? 'text';
					$range     = 'number' === $field['kind'] ? ( null !== $field['min'] ? ' min="' . esc_attr( (string) $field['min'] ) . '"' : '' ) . ( null !== $field['max'] ? ' max="' . esc_attr( (string) $field['max'] ) . '"' : '' ) . ( $field['integer'] ? ' step="1"' : ' step="any"' ) : '';
					$list      = null !== ( $field['suggest'] ?? null ) ? Suggestions::list_id( $field['key'] ) : '';
					printf( '<input type="%s" class="regular-text" id="%s" name="%s" value="%s"%s%s%s>', esc_attr( $html_type ), esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ), wp_kses_data( $range ), wp_kses_data( $attrs ), $list ? ' list="' . esc_attr( $list ) . '" autocomplete="off"' : '' );
					if ( $list ) {
						echo wp_kses( Suggestions::datalist( $list, $field['suggest'] ), \EstrategiaWeb\Kses::allowed() );
					}
			}
			if ( '' !== $field['help'] ) {
				echo '<p class="description">' . esc_html( $field['help'] ) . '</p>';
			}
			echo '</div>';
		}
	}

	/**
	 * A repeater in the meta box (class-repeater.php): a fieldset per row with
	 * its subfields, named estrategia_web_ct[key][<row>][<subfield>], and ONE
	 * EMPTY ROW at the end, so that without JavaScript a row can still be
	 * added (one per save; an empty row is not stored). assets/fields-box.js
	 * adds the Add / Remove / Move up / Move down buttons and drops that spare
	 * row. The row number in the name is only an identity: PHP keeps the
	 * order of the form, so moving a row moves the inputs and nothing else.
	 *
	 * @param array $field  config()'s field.
	 * @param mixed $stored What is stored (the JSON text).
	 */
	private static function render_repeater( array $field, string $label, $stored, string $attrs ): void {
		$def   = array( 'fields' => array_map( static fn( $s ) => array( 'name' => $s['key'], 'type' => $s['kind'], 'options' => $s['options'] ), $field['fields'] ), 'max' => null );
		$rows  = Repeater::rows( $stored, $def );
		$spare = ! $field['disabled'] && ! $field['lockRows'] && ( null === $field['max'] || count( $rows ) < (int) $field['max'] );
		printf(
			'<fieldset class="estrategia-web-ct-repeater" id="%s" data-item-label="%s" data-min="%s" data-max="%s"%s><legend>%s</legend>',
			esc_attr( 'estrategia-web-ct-' . $field['key'] ),
			esc_attr( $field['itemLabel'] ),
			esc_attr( null === $field['min'] ? '' : (string) $field['min'] ),
			esc_attr( null === $field['max'] ? '' : (string) $field['max'] ),
			$field['disabled'] || $field['lockRows'] ? ' data-locked=""' : '',
			esc_html( $label )
		);
		// Sent even when every row was removed (then it is the list: "", nothing stored); a row's inputs replace it (PHP: the array wins).
		printf( '<input type="hidden" name="%s" value="">', esc_attr( 'estrategia_web_ct[' . $field['key'] . ']' ) );
		echo '<div class="estrategia-web-ct-rows">';
		foreach ( $spare ? array_merge( $rows, array( array() ) ) : $rows as $i => $row ) {
			self::render_row( $field, $i, $row, $attrs, $spare && $i === count( $rows ) );
		}
		echo '</div>';
		// One datalist per suggesting subfield, outside the rows: a row added by JavaScript is a clone and keeps «list».
		foreach ( $field['fields'] as $sub ) {
			if ( null !== ( $sub['suggest'] ?? null ) ) {
				echo wp_kses( Suggestions::datalist( Suggestions::list_id( $field['key'], $sub['key'] ), $sub['suggest'] ), \EstrategiaWeb\Kses::allowed() );
			}
		}
		echo '</fieldset>';
	}

	/** One row of a repeater (see render_repeater()). $spare: the empty row at the end. */
	private static function render_row( array $field, int $i, array $row, string $attrs, bool $spare ): void {
		$base  = 'estrategia-web-ct-' . $field['key'] . '-' . $i;
		$title = '' !== $field['itemLabel']
			? $field['itemLabel'] . ' ' . ( $i + 1 ) // «Acte 1»: the definition's own word, already in the editor's language.
			/* translators: %d: the number of a row of a list */
			: sprintf( __( 'Row %d', 'estrategiaweb-toolkit' ), $i + 1 );
		printf( '<fieldset class="estrategia-web-ct-row" data-row="%d"%s><legend>%s</legend>', (int) $i, $spare ? ' data-spare=""' : '', esc_html( $title ) );
		foreach ( $field['fields'] as $sub ) {
			$id    = $base . '-' . $sub['key'];
			$name  = 'estrategia_web_ct[' . $field['key'] . '][' . $i . '][' . $sub['key'] . ']';
			$value = (string) ( $row[ $sub['key'] ] ?? '' );
			$sub_a = ( $field['disabled'] || $sub['disabled'] ? ' disabled' : '' ) . ( $sub['required'] ? ' aria-required="true"' : '' );
			echo '<p class="estrategia-web-ct-sub estrategia-web-ct-sub--' . esc_attr( $sub['kind'] ) . '" data-sub="' . esc_attr( $sub['key'] ) . '">';
			echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $sub['label'] . ( $sub['required'] ? ' *' : '' ) ) . '</label> ';
			if ( 'textarea' === $sub['kind'] ) {
				printf( '<textarea rows="2" class="large-text" id="%s" name="%s"%s>%s</textarea>', esc_attr( $id ), esc_attr( $name ), wp_kses_data( $sub_a ), esc_textarea( $value ) );
			} elseif ( 'select' === $sub['kind'] ) {
				printf( '<select id="%s" name="%s"%s><option value="">%s</option>', esc_attr( $id ), esc_attr( $name ), wp_kses_data( $sub_a ), esc_html__( '— None —', 'estrategiaweb-toolkit' ) );
				foreach ( $sub['options'] as $option ) {
					printf( '<option value="%s"%s>%s</option>', esc_attr( $option['value'] ), selected( $value, $option['value'], false ), esc_html( $option['label'] ) );
				}
				echo '</select>';
			} else {
				$type = array( 'number' => 'number', 'date' => 'date', 'time' => 'time', 'url' => 'url', 'email' => 'email', 'tel' => 'tel' )[ $sub['kind'] ] ?? 'text';
				$list = null !== ( $sub['suggest'] ?? null ) ? Suggestions::list_id( $field['key'], $sub['key'] ) : '';
				printf( '<input type="%s" class="regular-text" id="%s" name="%s" value="%s"%s%s%s>', esc_attr( $type ), esc_attr( $id ), esc_attr( $name ), esc_attr( $value ), 'number' === $type ? ' step="any"' : '', wp_kses_data( $sub_a ), $list ? ' list="' . esc_attr( $list ) . '" autocomplete="off"' : '' );
			}
			echo '</p>';
		}
		echo '</fieldset>';
	}

	/** Saves the meta box. The sanitizer is register_post_meta's (update_post_meta → sanitize_meta). */
	public static function save_meta_box( int $post_id, \WP_Post $post ): void {
		$nonce = isset( $_POST['estrategia_web_ct_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['estrategia_web_ct_nonce'] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'estrategia_web_ct_' . $post_id ) || wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$config = self::config( $post->post_type, $post_id );
		// One field at a time, read sanitized by Registrar::posted() and validated by Registrar::sanitizer().
		// The trap: both take the field as defined (type, meta_type, options…), not config()'s copy for the screen.
		$defs = array_column( Loader::type( $post->post_type )['fields'] ?? array(), null, 'name' );
		foreach ( $config ? $config['fields'] : array() as $field ) {
			$key   = $field['key'];
			$value = isset( $defs[ $key ] ) && ! $field['disabled'] && ! isset( Registrar::kept()[ $key ] ) ? Registrar::posted( $defs[ $key ], $post_id ) : null;
			if ( null === $value ) {
				continue; // Locked (WPML), not sent, or a required one emptied on a published post (Registrar::check_required_classic()): left alone.
			}
			if ( 'repeater' === $field['kind'] ) {
				// A translation's locked rows (config()): its disabled inputs are not posted, so the rows and the
				// copied subfields are the stored ones and only the texts come from the form.
				$value = $field['lockRows'] ? Repeater::merge_translation( get_post_meta( $post_id, $key, true ), $value, $defs[ $key ] ) : Registrar::sanitizer( $defs[ $key ] )( $value );
				// The trap (class-repeater.php): update_post_meta() unslashes, and JSON has backslashes («\"», «\n»).
				update_post_meta( $post_id, $key, wp_slash( $value ) );
				continue;
			}
			if ( is_array( $value ) ) {
				// One line per day (render_meta_box) → day → ranges; the sanitizer makes it the stored JSON.
				$value = array_map( static fn( $line ) => Hours::from_line( (string) $line ), array_intersect_key( $value, array_flip( Hours::DAYS ) ) );
			}
			$value = Registrar::sanitizer( $defs[ $key ] )( $value );
			// The same trap, every type (2.14.0): posted() already unslashed, and update_post_meta() unslashes again,
			// so «C:\x» was stored as «C:x». wp_slash() leaves numbers and booleans alone (tests/meta-box.test.mjs).
			update_post_meta( $post_id, $field['key'], wp_slash( $value ) );
		}
	}

	/** Options of a select or a relation on the classic screen (the same as fields-panel.js). */
	private static function options( array $field ): array {
		if ( 'rating' === $field['kind'] ) {
			return self::rating_options();
		}
		if ( 'select' === $field['kind'] ) {
			// «None» only when it can be stored: with a default, '' becomes the default.
			$out = $field['required'] || '' !== $field['default'] ? array() : array( '' => __( '— None —', 'estrategiaweb-toolkit' ) );
			foreach ( $field['options'] as $option ) {
				$out[ $option['value'] ] = $option['label'];
			}
			return $out;
		}
		$out = array( 0 => __( '— None —', 'estrategiaweb-toolkit' ) );
		foreach ( get_posts( array( 'post_type' => $field['postTypes'], 'post_status' => array( 'publish', 'draft', 'private' ), 'numberposts' => 200, 'orderby' => 'title', 'order' => 'ASC' ) ) as $related ) {
			$out[ $related->ID ] = $related->post_title;
		}
		return $out;
	}
}
