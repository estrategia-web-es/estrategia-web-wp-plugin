<?php
/**
 * A form's definition: which fields it has and which notifications it sends.
 *
 * THE PLUGIN'S SECURITY POINT. The configuration lives in the blocks
 * (post_content), and the visitor's browser does NOT receive it: when the
 * form is rendered, the server extracts the fields and notifications from
 * the blocks, stores them here with their hash and puts only that hash in
 * the HTML. When a submission arrives, the server loads the definition by
 * the hash and validates and notifies with it. The visitor cannot add
 * fields, drop a required one or change a recipient: they can only point to
 * a definition the server rendered.
 *
 * Why a snapshot and not re-reading the page when the submission arrives: a
 * form can be in a page, a synced pattern, a template part or a theme file.
 * The snapshot works in all those places without knowing where it is, and
 * validates against what the visitor SAW.
 *
 * How to maintain:
 * - A new attribute of a field block that affects validation or the email
 *   goes into field_from_block(), or the server will never know about it.
 * - Changing the definition format means changing FORMAT: old snapshots
 *   still serve cached pages, so load() must keep understanding the
 *   previous ones.
 * - Edge case: two copies of the same pattern on two pages share a formId.
 *   This is on purpose: the log groups them as «the same form». If they
 *   must be counted separately, change their identifier in the editor.
 * - The trap: snapshots are not purged. A cached page keeps pointing to its
 *   own even if the form has been edited since, and deleting it would break
 *   that submission. They are a few KB per form version.
 */

namespace EstrategiaWeb\Forms;

defined( 'ABSPATH' ) || exit;

final class Definitions {

	/**
	 * 2 (2.11.0): adds dossier and dossier_days to the form, required_to_save
	 * to every field, types / max_bytes / multiple to file fields and «when»
	 * to notifications. All are read with their default (?? …) wherever they
	 * are used, so a format-1 snapshot of a cached page still works: it is a
	 * plain form, as it was.
	 * 3 (2.14.0, 24-11-2026): «cc» and «bcc» on notifications, read with
	 * ?? '' (Notifier): a format-2 snapshot simply has no copies.
	 * 4 (payments module, 04-12-2026): «payment» on the form (payment_settings())
	 * and «paid» as a «when». Read with ?? array() (payments/includes/class-payments.php):
	 * a format-3 snapshot is a form that does not charge, as it was.
	 * 5 (2.25.0, 05-12-2026): «success_page», the page the visitor goes to after
	 * sending instead of the message (thanks_page()). Read with ?? 0: a format-4
	 * snapshot shows the message, as it did.
	 */
	public const FORMAT = 5;

	public const FIELD_BLOCKS = array(
		'estrategia-web-forms/text'     => 'text',
		'estrategia-web-forms/email'    => 'email',
		'estrategia-web-forms/tel'      => 'tel',
		'estrategia-web-forms/textarea' => 'textarea',
		'estrategia-web-forms/select'   => 'select',
		'estrategia-web-forms/checkbox' => 'checkbox',
		'estrategia-web-forms/file'     => 'file', // 2.11.0.
		// 2.22.0: several options of one question. A new TYPE value, not a new format: an older
		// snapshot simply has none, so FORMAT stays.
		'estrategia-web-forms/checkboxes' => 'checkboxes',
	);

	/**
	 * When a notification goes out (2.11.0). Only dossier forms have «updated»: a plain form is only ever created.
	 * «paid» (payments module): when the payment the submission asked for is confirmed, maybe minutes later.
	 */
	public const WHEN = array( 'created', 'updated', 'always', 'paid' );

	/** The events «always» goes with: every SAVE of the submission. Not «paid», which is not a save. */
	public const SAVE_EVENTS = array( 'created', 'updated' );

	/**
	 * The notifications that go out for an event: «created» or, only in a
	 * dossier, «updated», or «paid». «always» goes with created and updated,
	 * NOT with paid (the edge case: an «always» notice to the team must not
	 * arrive twice for one contribution); a notification without «when» (a
	 * format-1 snapshot) is «created». PURE (level 1).
	 */
	public static function for_event( array $notifications, string $event ): array {
		$also = in_array( $event, self::SAVE_EVENTS, true ) ? array( $event, 'always' ) : array( $event );
		return array_values( array_filter( $notifications, static fn( $n ) => in_array( $n['when'] ?? 'created', $also, true ) ) );
	}

	/**
	 * The thank-you page a stored submission goes to, or 0 for «the message on
	 * the form's own page», as until 2.25.0 (David, 05-12-2026: «cualquier
	 * formulario puede acabar en una página nueva de gracias o en un mensajito
	 * como hasta ahora»). PURE (level 1).
	 *
	 * Edge case, by name: a DOSSIER form never goes there. Its answer is the
	 * private link to come back (the $target it brings), and a thank-you page
	 * would hide it. A form that takes a payment goes there only once the
	 * payment is confirmed (payments' back_to_form() asks with $target ''); on
	 * sending it goes to the payment page, which the payments filter decides.
	 *
	 * @param string $target '' or where the submission already goes (the dossier's link).
	 */
	public static function thanks_page( array $definition, string $target ): int {
		if ( '' !== $target || ! empty( $definition['dossier'] ) ) {
			return 0;
		}
		return max( 0, (int) ( $definition['success_page'] ?? 0 ) );
	}

	/** 2.26.0: the classes that show a block only right after sending, or only without having sent. */
	public const CLASS_IF_SENT = 'af-if-sent';
	public const CLASS_IF_NOT  = 'af-if-not-sent';

	/**
	 * Whether a block with these classes is shown: true / false when it has
	 * one of the two classes, null when it has neither (not ours to decide).
	 * PURE (level 1). David, 05-12-2026: someone who opens /gracias/ without
	 * having sent anything must not read «we have received your payment».
	 *
	 * How to use it: in the editor, Advanced › Additional CSS classes of any
	 * block (usually a Group): af-if-sent for what only someone who has just
	 * sent the form may read (Blocks::sent(): the key of the thank-you
	 * redirect, 30 minutes), af-if-not-sent for the neutral version.
	 * Edge case, by name: a block with BOTH classes is never shown; it is a
	 * mistake, and hiding it makes it visible to whoever checks the page.
	 */
	public static function thanks_visibility( string $class_name, bool $sent ): ?bool {
		$classes = preg_split( '/\s+/', trim( $class_name ) ) ?: array();
		$if_sent = in_array( self::CLASS_IF_SENT, $classes, true );
		$if_not  = in_array( self::CLASS_IF_NOT, $classes, true );
		if ( ! $if_sent && ! $if_not ) {
			return null;
		}
		return $if_sent && $if_not ? false : ( $if_sent ? $sent : ! $sent );
	}

	/** @var array<string, bool> Hashes already stored in this request. */
	private static array $stored = array();

	/**
	 * Builds the definition from the already parsed form block.
	 *
	 * @param array<string, mixed> $attributes Attributes of the form block.
	 * @param array<int, array>    $inner      parsed_block['innerBlocks'].
	 */
	public static function build( array $attributes, array $inner ): array {
		$fields        = array();
		$notifications = array();
		self::collect( $inner, $fields, $notifications );

		return array(
			'format'          => self::FORMAT,
			'form_id'         => self::clean_id( (string) ( $attributes['formId'] ?? '' ) ),
			'title'           => sanitize_text_field( (string) ( $attributes['title'] ?? '' ) ),
			'post_id'         => (int) get_queried_object_id(),
			'lang'            => Language::current(),
			'success_message' => sanitize_textarea_field( (string) ( $attributes['successMessage'] ?? '' ) ),
			'success_page'    => max( 0, (int) ( $attributes['successPage'] ?? 0 ) ),
			'error_message'   => sanitize_textarea_field( (string) ( $attributes['errorMessage'] ?? '' ) ),
			'dossier'         => ! empty( $attributes['dossier'] ),
			'dossier_days'    => min( Dossier::MAX_DAYS, max( 1, (int) ( $attributes['dossierDays'] ?? Dossier::DEFAULT_DAYS ) ) ),
			'fields'          => array_values( $fields ),
			'notifications'   => $notifications,
			'payment'         => self::payment_settings( $attributes ),
		);
	}

	/**
	 * The form's payment settings (format 4), as the form block keeps them.
	 * Only the shape is checked here; what they MEAN (a provider that exists,
	 * an amount within limits) is the payments module's business, which is
	 * the only one that reads them. With the module off they are inert: the
	 * form only sends.
	 */
	public static function payment_settings( array $attributes ): array {
		$text = static fn( string $key ): string => sanitize_text_field( (string) ( $attributes[ $key ] ?? '' ) );
		return array(
			'enabled'        => ! empty( $attributes['payment'] ),
			'provider'       => self::clean_id( $text( 'paymentProvider' ) ),
			'amount_field'   => self::clean_id( $text( 'paymentAmountField' ) ),
			'other_field'    => self::clean_id( $text( 'paymentOtherField' ) ),
			'concept_prefix' => $text( 'paymentConceptPrefix' ),
			'concept_field'  => self::clean_id( $text( 'paymentConceptField' ) ),
			'email_field'    => self::clean_id( $text( 'paymentEmailField' ) ),
			'currency'       => strtoupper( (string) preg_replace( '/[^a-z]/i', '', $text( 'paymentCurrency' ) ) ) ?: 'EUR',
			'min'            => max( 0, (float) ( $attributes['paymentMin'] ?? 1 ) ),
			'max'            => max( 0, (float) ( $attributes['paymentMax'] ?? 10000 ) ),
		);
	}

	public static function hash( array $definition ): string {
		return md5( (string) wp_json_encode( $definition ) );
	}

	/** Stores the snapshot if it does not exist and returns its hash. */
	public static function store( array $definition ): string {
		$hash = self::hash( $definition );
		if ( isset( self::$stored[ $hash ] ) ) {
			return $hash;
		}
		global $wpdb;
		$table  = Migrations::definitions_table();
		$exists = $wpdb->get_var( $wpdb->prepare( "SELECT hash FROM $table WHERE hash = %s", $hash ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $exists ) {
			$wpdb->insert(
				$table,
				array(
					'hash'       => $hash,
					'form_id'    => $definition['form_id'],
					'form_title' => $definition['title'],
					'post_id'    => $definition['post_id'],
					'lang'       => $definition['lang'],
					'definition' => wp_json_encode( $definition ),
					'created_at' => current_time( 'mysql', true ),
				)
			);
		}
		self::$stored[ $hash ] = true;
		return $hash;
	}

	public static function load( string $hash ): ?array {
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $hash ) ) {
			return null;
		}
		global $wpdb;
		$table = Migrations::definitions_table();
		$json  = $wpdb->get_var( $wpdb->prepare( "SELECT definition FROM $table WHERE hash = %s", $hash ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$def   = $json ? json_decode( (string) $json, true ) : null;
		return is_array( $def ) ? $def : null;
	}

	/** Identifiers: lowercase letters, digits, hyphen and underscore. */
	public static function clean_id( string $value ): string {
		return substr( (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( $value ) ), 0, 64 );
	}

	/**
	 * Walks the inner blocks, also inside groups and columns: the form is
	 * laid out like any other block.
	 */
	private static function collect( array $blocks, array &$fields, array &$notifications ): void {
		$registry = \WP_Block_Type_Registry::get_instance();
		foreach ( $blocks as $block ) {
			$name = (string) ( $block['blockName'] ?? '' );
			$type = $registry->get_registered( $name );
			$atts = $type ? $type->prepare_attributes_for_render( (array) ( $block['attrs'] ?? array() ) ) : (array) ( $block['attrs'] ?? array() );

			if ( isset( self::FIELD_BLOCKS[ $name ] ) ) {
				$field = self::field_from_block( self::FIELD_BLOCKS[ $name ], $atts );
				if ( '' !== $field['name'] && ! isset( $fields[ $field['name'] ] ) ) {
					$fields[ $field['name'] ] = $field;
				}
			} elseif ( 'estrategia-web-forms/notification' === $name ) {
				$notifications[] = array(
					'label'    => sanitize_text_field( (string) ( $atts['label'] ?? '' ) ),
					'to'       => sanitize_text_field( (string) ( $atts['to'] ?? '' ) ),
					'reply_to' => sanitize_text_field( (string) ( $atts['replyTo'] ?? '' ) ),
					'cc'       => sanitize_text_field( (string) ( $atts['cc'] ?? '' ) ),
					'bcc'      => sanitize_text_field( (string) ( $atts['bcc'] ?? '' ) ),
					'subject'  => sanitize_text_field( (string) ( $atts['subject'] ?? '' ) ),
					'body'     => sanitize_textarea_field( (string) ( $atts['body'] ?? '' ) ),
					'when'     => in_array( $atts['when'] ?? '', self::WHEN, true ) ? (string) $atts['when'] : 'created',
				);
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				self::collect( $block['innerBlocks'], $fields, $notifications );
			}
		}
	}

	private static function field_from_block( string $type, array $atts ): array {
		$consent = 'checkbox' === $type && ! empty( $atts['consent'] );
		$field   = array(
			'type'             => $type,
			'name'             => self::clean_id( (string) ( $atts['name'] ?? '' ) ),
			'label'            => wp_strip_all_tags( Blocks::field_label( $type, $atts ) ),
			'required'         => $consent || ! empty( $atts['required'] ),
			'options'          => in_array( $type, array( 'select', 'checkboxes' ), true ) ? Blocks::options( (string) ( $atts['options'] ?? '' ) ) : array(),
			'consent'          => $consent,
			'required_to_save' => ! empty( $atts['requiredToSave'] ), // Only means something in a dossier form.
		);
		if ( 'file' === $type ) {
			$field['types']     = Files::accepted( (string) ( $atts['accept'] ?? '' ) );
			$field['max_bytes'] = max( 1, (int) ( $atts['maxMb'] ?? Files::DEFAULT_MAX_MB ) ) * MB_IN_BYTES;
			$field['multiple']  = ! empty( $atts['multiple'] );
		}
		return $field;
	}
}
