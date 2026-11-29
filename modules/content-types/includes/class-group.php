<?php
namespace EstrategiaWeb\ContentTypes;

defined( 'ABSPATH' ) || exit;

/**
 * THE «group» FIELD TYPE (29-11-2026, issue #36): a set of subfields shown
 * together, stored as ACF Pro's «group» field stores them, without migrating
 * the data (gastronomicament.cat: «home_date» in restaurants, recipes and
 * food, 619 entries).
 *
 * THE STORED VALUE, ACF's: NO meta for the group itself, ONE META PER
 * SUBFIELD named «<group>_<subfield>», each holding the subfield's value on
 * its own:
 *
 *     home_date_home_begin_date = 20261126
 *     home_date_home_end_date   = 20261210
 *
 * (ACF also keeps «_home_date» = «field_xxxx», its internal reference: not
 * needed, not written, not deleted.)
 *
 * HOW IT WORKS, the decision: a group is NOT a field the registrar knows. When
 * the definition is normalized (Schema::normalize()), expand() turns each
 * group into ordinary fields, one per subfield, whose name is the meta key
 * («home_date_home_begin_date»). From there everything the module does for a
 * field — register_post_meta with its sanitizer and REST, the editor panel,
 * the meta box, «required», WPML, the content-field binding (the field a
 * template binds is «home_date_home_begin_date») — works without a line that
 * knows about groups. What the group adds is the NAME and the order in the
 * definition, and a «parent» key in the normalized field (the group's name)
 * for whoever wants to show them together.
 *
 *   - The subfields are those of a repeater's rows (Repeater::SUBFIELD_TYPES):
 *     text, textarea, number, date, time, select,
 *     url, email, tel; with their label, required and options.
 *   - A DATE subfield may declare «storage»: "Ymd" stores 20261126 (ACF's
 *     format; what the data already has), "Y-m-d" (the default) 2026-11-26.
 *     Editors, REST and the binding always see Y-m-d: Schema::date_iso() and
 *     date_store() convert, and a date stored in either shape is read.
 *     The same «storage» is a key of a plain «date» field.
 *   - «existing»: true on the group says its meta keys are data already there:
 *     the prefix rule does not apply to the group's NAME (the keys «<group>_…»
 *     are what ACF named them). The reserved prefixes (eweb_, estrategia_web_…)
 *     still apply. The same key on a plain field (a gallery named «gallery»).
 *   - A group has no default and cannot be required itself (require its
 *     subfields). Its name and its subfields' names share the 64 characters
 *     of a meta key: «<group>_<subfield>» longer than that is refused.
 *
 * WPML: each expanded field takes the group's «wpml» (a date copies, text
 * translates, like any field of that type).
 *
 * Pure PHP: tests/group.test.mjs (tests/php/group.php).
 *
 * How to maintain: a new subfield type for the group is in
 * Repeater::SUBFIELD_TYPES (a group takes the same ones); a new key of a
 * subfield is carried by expand(). The names of the expanded fields are the
 * meta keys of 619 entries: changing «<group>_<subfield>» orphans them.
 */
final class Group {

	/**
	 * The ordinary fields a raw group stands for, in order.
	 *
	 * @param array $group A RAW field of type «group» (name, label, fields, wpml, group, existing).
	 * @return array[] Raw fields, ready for Schema::normalize_field().
	 */
	public static function expand( array $group ): array {
		$out = array();
		foreach ( $group['fields'] ?? array() as $sub ) {
			$field = array(
				'name'     => $group['name'] . '_' . $sub['name'],
				'type'     => $sub['type'],
				'label'    => $sub['label'],
				'required' => (bool) ( $sub['required'] ?? false ),
				'parent'   => $group['name'],
			);
			foreach ( array( 'options', 'storage', 'suggest' ) as $key ) {
				if ( isset( $sub[ $key ] ) ) {
					$field[ $key ] = $sub[ $key ];
				}
			}
			foreach ( array( 'wpml', 'group', 'private' ) as $key ) { // The group's, for each of its subfields.
				if ( isset( $group[ $key ] ) ) {
					$field[ $key ] = $group[ $key ];
				}
			}
			$out[] = $field;
		}
		return $out;
	}
}
