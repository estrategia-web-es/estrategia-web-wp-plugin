/**
 * The block editor side: each block's edit() and its sidebar panel.
 *
 * NO BUILD STEP, on purpose (see README, «Why the editor is not
 * compiled»): no JSX, no @wordpress/scripts, no node_modules. It is written
 * with h() = wp.element.createElement and reads from the wp.* globals the
 * editor already loads; the dependencies are declared in Blocks::register().
 *
 * It is not an ES module (import/export) but a classic script: the block
 * editor registers its blocks with classic scripts that run BEFORE it
 * starts, and a module is deferred. The public side is a module
 * (blocks/form/view.js), because the Interactivity API is served that way.
 *
 * The metadata (attributes, icon, title) comes from block.json via PHP;
 * only edit and save are added here.
 *
 * How to maintain:
 * - A new attribute: block.json + its control here + Definitions (if it
 *   affects the submission) + wpml-config.xml (if it is a text someone reads).
 * - A new marker in the emails: Markers (constant), Notifier::marker_values()
 *   and the FIXED_MARKERS list here, so that the editor help does not lie.
 *   The rules (aliases, a field named like a marker) are in class-markers.php.
 * - The trap: texts go with __( '…', 'estrategia-web' ) and are translated
 *   with the JSON in languages/ (tools/i18n.mjs). If you change this file,
 *   that JSON still applies: its name carries the md5 of the PATH, not of
 *   the content.
 */
( function ( wp ) {
	const { registerBlockType } = wp.blocks;
	const { InnerBlocks, InspectorControls, PlainText, useBlockProps, useInnerBlocksProps } = wp.blockEditor;
	const { PanelBody, TextControl, TextareaControl, ToggleControl, SelectControl } = wp.components;
	const { createElement: h, useEffect } = wp.element;
	const { useSelect } = wp.data;
	const { __ } = wp.i18n;

	// The fixed markers (class-markers.php). The old Spanish names were
	// renamed in saved forms by «migrate-form-markers» (2.0.1).
	// The entry markers (2.14.0): the entry the form is shown in, signed into the form and read on the
	// server; «<key>» is a field of the entry's type (class-markers.php, post_field_key()).
	const FIXED_MARKERS = [ 'all_fields', 'submission_date', 'page_url', 'site_name', 'dossier_url', 'missing_fields', 'post_title', 'post_url', 'post_field:<key>' ];
	// Payments module: filled only in a «When the payment is confirmed» notification (Markers::PAYMENT_*).
	const PAYMENT_MARKERS = [ 'payment_amount', 'payment_concept', 'payment_reference' ];

	const randomId = ( prefix ) => prefix + '-' + Math.random().toString( 36 ).slice( 2, 8 );

	const slug = ( text ) =>
		String( text || '' )
			.toLowerCase()
			.normalize( 'NFD' )
			.replace( /[̀-ͯ]/g, '' )
			.replace( /[^a-z0-9]+/g, '_' )
			.replace( /^_+|_+$/g, '' )
			.slice( 0, 40 );

	/* ------------------------------------------------------------------ */
	/* Form                                                                */
	/* ------------------------------------------------------------------ */

	const TEMPLATE = [
		[ 'estrategia-web-forms/text', { label: __( 'Name', 'estrategiaweb-toolkit' ), name: 'name', required: true, width: 'half' } ],
		[ 'estrategia-web-forms/email', { label: __( 'Email', 'estrategiaweb-toolkit' ), name: 'email', required: true, width: 'half' } ],
		[ 'estrategia-web-forms/textarea', { label: __( 'Message', 'estrategiaweb-toolkit' ), name: 'message', required: true } ],
		[ 'estrategia-web-forms/checkbox', { name: 'privacy', consent: true } ],
		[ 'estrategia-web-forms/submit', {} ],
		[
			'estrategia-web-forms/notification',
			{
				label: __( 'Notice to the site', 'estrategiaweb-toolkit' ),
				replyTo: '{{email}}',
				/* translators: {{name}} is a marker: do not translate it. */
				subject: __( 'New message from {{name}}', 'estrategiaweb-toolkit' ),
				/* translators: what goes between {{ }} are markers: do not translate them. */
				body: __( 'New message sent from {{page_url}} on {{submission_date}}:\n\n{{all_fields}}', 'estrategiaweb-toolkit' ),
			},
		],
		[
			'estrategia-web-forms/notification',
			{
				label: __( 'Acknowledgement to the sender', 'estrategiaweb-toolkit' ),
				to: '{{email}}',
				subject: __( 'We have received your message', 'estrategiaweb-toolkit' ),
				/* translators: what goes between {{ }} are markers: do not translate them. */
				body: __( 'Hello {{name}},\n\nThank you for writing to us. We have received your message and will reply soon.\n\n{{all_fields}}\n\n{{site_name}}', 'estrategiaweb-toolkit' ),
			},
		],
	];

	registerBlockType( 'estrategia-web-forms/form', {
		edit( { attributes, setAttributes, clientId } ) {
			useEffect( () => {
				if ( ! attributes.formId ) {
					setAttributes( { formId: randomId( 'form' ) } );
				}
			}, [] );
			// Payments module: it publishes its providers here only while it is on (payments/includes/class-editor.php).
			const payments = window.estrategiaWebPayments || null;
			const fieldNames = useSelect( ( select ) => ( payments ? collectNames( select( 'core/block-editor' ).getBlocks( clientId ), [] ) : [] ), [ clientId, !! payments ] );
			// 2.25.0: the thank-you page (Definitions::thanks_page()). Published pages only: a draft would give the visitor a 404.
			const pages = useSelect( ( select ) => select( 'core' ).getEntityRecords( 'postType', 'page', { per_page: 100, status: 'publish', orderby: 'title', order: 'asc', _fields: 'id,title' } ) || [], [] );
			const pageOptions = [ { value: '0', label: __( 'Show the success message on the same page', 'estrategiaweb-toolkit' ) } ]
				.concat( pages.map( ( p ) => ( { value: String( p.id ), label: ( p.title && p.title.rendered ) || '#' + p.id } ) ) )
				.concat( attributes.successPage && ! pages.some( ( p ) => p.id === attributes.successPage ) ? [ { value: String( attributes.successPage ), label: '#' + attributes.successPage + ' ' + __( '(not published: the message is shown)', 'estrategiaweb-toolkit' ) } ] : [] );
			const fieldSelect = ( key, label, help, optional ) =>
				h( SelectControl, {
					key,
					label,
					help,
					value: attributes[ key ] || '',
					options: [ { value: '', label: optional ? __( '— None —', 'estrategiaweb-toolkit' ) : __( '— Choose a field —', 'estrategiaweb-toolkit' ) } ].concat( fieldNames.map( ( n ) => ( { value: n, label: n } ) ) ),
					onChange: ( value ) => setAttributes( { [ key ]: value } ),
					__nextHasNoMarginBottom: true,
				} );
			const paymentPanel = payments
				? h(
						PanelBody,
						{ key: 'payment', title: __( 'Payment', 'estrategiaweb-toolkit' ), initialOpen: !! attributes.payment },
						h( ToggleControl, {
							label: __( 'This form takes a payment', 'estrategiaweb-toolkit' ),
							help: __( 'After sending, the visitor goes to the payment page and comes back. The submission is stored first; the notifications set to «When the payment is confirmed» go out only once it is paid.', 'estrategiaweb-toolkit' ),
							checked: !! attributes.payment,
							onChange: ( payment ) => setAttributes( { payment } ),
							__nextHasNoMarginBottom: true,
						} ),
						attributes.payment
							? [
									h( SelectControl, {
										key: 'provider',
										label: __( 'Payment gateway', 'estrategiaweb-toolkit' ),
										value: attributes.paymentProvider || 'stripe',
										options: payments.providers,
										onChange: ( paymentProvider ) => setAttributes( { paymentProvider } ),
										__nextHasNoMarginBottom: true,
									} ),
									fieldSelect( 'paymentAmountField', __( 'Amount field', 'estrategiaweb-toolkit' ), __( 'A select whose options carry the amount («5 €»), or a text field with the number.', 'estrategiaweb-toolkit' ) ),
									fieldSelect( 'paymentOtherField', __( '«Other amount» field', 'estrategiaweb-toolkit' ), __( 'Read when the chosen option has no number in it («Other amount»).', 'estrategiaweb-toolkit' ), true ),
									h( TextControl, {
										key: 'prefix',
										label: __( 'Concept prefix', 'estrategiaweb-toolkit' ),
										help: __( 'The concept the bank shows is this prefix followed by the concept field: «Contribution» + «Ana Pérez».', 'estrategiaweb-toolkit' ),
										value: attributes.paymentConceptPrefix,
										onChange: ( paymentConceptPrefix ) => setAttributes( { paymentConceptPrefix } ),
										__nextHasNoMarginBottom: true,
									} ),
									fieldSelect( 'paymentConceptField', __( 'Concept field', 'estrategiaweb-toolkit' ), '', true ),
									fieldSelect( 'paymentEmailField', __( 'Email field', 'estrategiaweb-toolkit' ), __( 'Filled in on the payment page, where the receipt goes.', 'estrategiaweb-toolkit' ), true ),
									h( TextControl, {
										key: 'min',
										type: 'number',
										min: 0,
										label: __( 'Minimum amount', 'estrategiaweb-toolkit' ),
										value: String( attributes.paymentMin ?? 1 ),
										onChange: ( v ) => setAttributes( { paymentMin: Math.max( 0, parseFloat( v ) || 0 ) } ),
										__nextHasNoMarginBottom: true,
									} ),
									h( TextControl, {
										key: 'max',
										type: 'number',
										min: 0,
										label: __( 'Maximum amount', 'estrategiaweb-toolkit' ),
										value: String( attributes.paymentMax ?? 10000 ),
										onChange: ( v ) => setAttributes( { paymentMax: Math.max( 0, parseFloat( v ) || 0 ) } ),
										__nextHasNoMarginBottom: true,
									} ),
							  ]
							: null
				  )
				: null;
			const blockProps = useBlockProps( { className: 'estrategia-web-forms estrategia-web-forms--editor' } );
			const innerBlocksProps = useInnerBlocksProps( blockProps, { template: TEMPLATE } );

			return [
				h(
					InspectorControls,
					{ key: 'inspector' },
					h(
						PanelBody,
						{ title: __( 'Form', 'estrategiaweb-toolkit' ) },
						h( TextControl, {
							label: __( 'Name in the submissions log', 'estrategiaweb-toolkit' ),
							value: attributes.title,
							onChange: ( title ) => setAttributes( { title } ),
							__nextHasNoMarginBottom: true,
						} ),
						h( TextControl, {
							label: __( 'Form identifier', 'estrategiaweb-toolkit' ),
							help: __( 'Groups the submissions of this form in the log, in every language. Change it only if two copies of the form must be counted apart.', 'estrategiaweb-toolkit' ),
							value: attributes.formId,
							onChange: ( formId ) => setAttributes( { formId: slug( formId ).replace( /_/g, '-' ) } ),
							__nextHasNoMarginBottom: true,
						} )
					),
					// 2.11.0: dossier mode. Rules in includes/class-dossier.php.
					h(
						PanelBody,
						{ title: __( 'Dossier', 'estrategiaweb-toolkit' ), initialOpen: !! attributes.dossier },
						h( ToggleControl, {
							label: __( 'Dossier mode', 'estrategiaweb-toolkit' ),
							help: __( 'The sender gets a private link to come back, see what they sent and complete it. «Required» fields can be left for later; only the ones marked «Required to save» are needed to save. Put {{dossier_url}} in the acknowledgement.', 'estrategiaweb-toolkit' ),
							checked: !! attributes.dossier,
							onChange: ( dossier ) => setAttributes( { dossier } ),
							__nextHasNoMarginBottom: true,
						} ),
						attributes.dossier
							? h( TextControl, {
									type: 'number',
									min: 1,
									max: 365,
									label: __( 'Link valid for (days)', 'estrategiaweb-toolkit' ),
									help: __( 'Counted from the last time the link is sent or used.', 'estrategiaweb-toolkit' ),
									value: String( attributes.dossierDays || 90 ),
									onChange: ( v ) => setAttributes( { dossierDays: Math.min( 365, Math.max( 1, parseInt( v, 10 ) || 90 ) ) } ),
									__nextHasNoMarginBottom: true,
							  } )
							: null
					),
					paymentPanel,
					h(
						PanelBody,
						{ title: __( 'Messages', 'estrategiaweb-toolkit' ), initialOpen: false },
						h( SelectControl, {
							label: __( 'After sending', 'estrategiaweb-toolkit' ),
							help: __( 'A thank-you page instead of the message. With a payment, only a confirmed payment goes there; a cancelled one comes back to the form. A dossier form always shows its link.', 'estrategiaweb-toolkit' ),
							value: String( attributes.successPage || 0 ),
							options: pageOptions,
							onChange: ( v ) => setAttributes( { successPage: parseInt( v, 10 ) || 0 } ),
							__nextHasNoMarginBottom: true,
						} ),
						h( TextareaControl, {
							label: __( 'Success message', 'estrategiaweb-toolkit' ),
							help: __( 'Empty: the default message from Forms → Settings.', 'estrategiaweb-toolkit' ),
							value: attributes.successMessage,
							onChange: ( successMessage ) => setAttributes( { successMessage } ),
							__nextHasNoMarginBottom: true,
						} ),
						h( TextareaControl, {
							label: __( 'Error message', 'estrategiaweb-toolkit' ),
							help: __( 'Empty: the default message from Forms → Settings.', 'estrategiaweb-toolkit' ),
							value: attributes.errorMessage,
							onChange: ( errorMessage ) => setAttributes( { errorMessage } ),
							__nextHasNoMarginBottom: true,
						} )
					)
				),
				h( 'div', { key: 'blocks', ...innerBlocksProps } ),
			];
		},
		save() {
			return h( InnerBlocks.Content );
		},
	} );

	/* ------------------------------------------------------------------ */
	/* Fields                                                              */
	/* ------------------------------------------------------------------ */

	function fieldInspector( type, attributes, setAttributes, inDossier ) {
		const controls = [
			h( TextControl, {
				key: 'label',
				label: __( 'Label', 'estrategiaweb-toolkit' ),
				help:
					type === 'checkbox' && attributes.consent
						? __( 'The text between braces becomes the link to the privacy policy. Empty: the default text.', 'estrategiaweb-toolkit' )
						: undefined,
				value: attributes.label,
				onChange: ( label ) => setAttributes( { label } ),
				__nextHasNoMarginBottom: true,
			} ),
			h( TextControl, {
				key: 'name',
				label: __( 'Name (key)', 'estrategiaweb-toolkit' ),
				help: __( 'Used in the email markers, e.g. {{name}}, and in the log. Lowercase letters, numbers, - and _.', 'estrategiaweb-toolkit' ),
				value: attributes.name,
				onChange: ( name ) => setAttributes( { name: slug( name ) } ),
				__nextHasNoMarginBottom: true,
			} ),
		];
		if ( ! ( type === 'checkbox' && attributes.consent ) ) {
			controls.push(
				h( ToggleControl, {
					key: 'required',
					label: __( 'Required', 'estrategiaweb-toolkit' ),
					checked: !! attributes.required,
					onChange: ( required ) => setAttributes( { required } ),
					__nextHasNoMarginBottom: true,
				} )
			);
			// 2.11.0: in a dossier form «Required» is «needed to be complete»; this one is «needed to save».
			if ( inDossier ) {
				controls.push(
					h( ToggleControl, {
						key: 'requiredToSave',
						label: __( 'Required to save', 'estrategiaweb-toolkit' ),
						help: __( 'Without it the dossier cannot even be saved half-way. Keep it for the contact details; the first email field marked like this receives the link.', 'estrategiaweb-toolkit' ),
						checked: !! attributes.requiredToSave,
						onChange: ( requiredToSave ) => setAttributes( { requiredToSave } ),
						__nextHasNoMarginBottom: true,
					} )
				);
			}
		}
		if ( type === 'file' ) {
			controls.push(
				h( TextControl, {
					key: 'accept',
					label: __( 'Accepted types', 'estrategiaweb-toolkit' ),
					help: __( 'Any of pdf, jpg, png, separated by commas. Checked by the content of the file, not by its name.', 'estrategiaweb-toolkit' ),
					value: attributes.accept,
					onChange: ( accept ) => setAttributes( { accept } ),
					__nextHasNoMarginBottom: true,
				} ),
				h( TextControl, {
					key: 'maxMb',
					type: 'number',
					min: 1,
					label: __( 'Maximum size per file (MB)', 'estrategiaweb-toolkit' ),
					help: __( 'It cannot be more than the server accepts: see Forms → Settings.', 'estrategiaweb-toolkit' ),
					value: String( attributes.maxMb || 10 ),
					onChange: ( v ) => setAttributes( { maxMb: Math.max( 1, parseInt( v, 10 ) || 10 ) } ),
					__nextHasNoMarginBottom: true,
				} ),
				h( ToggleControl, {
					key: 'multiple',
					label: __( 'Several files', 'estrategiaweb-toolkit' ),
					checked: !! attributes.multiple,
					onChange: ( multiple ) => setAttributes( { multiple } ),
					__nextHasNoMarginBottom: true,
				} ),
			);
		}
		// 2.11.0: every field. Instructions go here; the placeholder is only for an example.
		controls.push(
			h( TextControl, {
				key: 'help',
				label: __( 'Help text', 'estrategiaweb-toolkit' ),
				help:
					type === 'file'
						? __( 'Under the field. Empty: the accepted types and the maximum size.', 'estrategiaweb-toolkit' )
						: __( 'Under the field, in small print: instructions, where to find the data. Leave the placeholder for an example.', 'estrategiaweb-toolkit' ),
				value: attributes.help,
				onChange: ( help ) => setAttributes( { help } ),
				__nextHasNoMarginBottom: true,
			} )
		);
		// 2.22.0: Checkboxes has its options and nothing else (no placeholder, no autocomplete).
		if ( type === 'checkboxes' ) {
			controls.push(
				h( TextareaControl, {
					key: 'options',
					label: __( 'Options', 'estrategiaweb-toolkit' ),
					help: __( 'One per line. The visitor can check several; «Required» means at least one.', 'estrategiaweb-toolkit' ),
					value: attributes.options,
					onChange: ( options ) => setAttributes( { options } ),
					__nextHasNoMarginBottom: true,
				} )
			);
		}
		if ( type !== 'checkbox' && type !== 'file' && type !== 'checkboxes' ) {
			controls.push(
				h( TextControl, {
					key: 'placeholder',
					label: type === 'select' ? __( 'First option (empty value)', 'estrategiaweb-toolkit' ) : __( 'Placeholder', 'estrategiaweb-toolkit' ),
					help: type === 'select' ? undefined : __( 'An example of what goes here. It disappears when typing: instructions go in «Help text».', 'estrategiaweb-toolkit' ),
					value: attributes.placeholder,
					onChange: ( placeholder ) => setAttributes( { placeholder } ),
					__nextHasNoMarginBottom: true,
				} ),
				// 0.2.2: autocomplete (WCAG 1.3.5). Rules in Blocks::autocomplete().
				h( TextControl, {
					key: 'autocomplete',
					label: __( 'Autocomplete', 'estrategiaweb-toolkit' ),
					help: __( 'What the browser may fill in: name, organization, email, tel, street-address… Empty: email and phone fields still get email and tel.', 'estrategiaweb-toolkit' ),
					value: attributes.autocomplete,
					onChange: ( autocomplete ) => setAttributes( { autocomplete } ),
					__nextHasNoMarginBottom: true,
				} )
			);
		}
		if ( type === 'select' ) {
			controls.push(
				h( TextareaControl, {
					key: 'options',
					label: __( 'Options', 'estrategiaweb-toolkit' ),
					help: __( 'One per line.', 'estrategiaweb-toolkit' ),
					value: attributes.options,
					onChange: ( options ) => setAttributes( { options, defaultOption: followOption( attributes.options, options, attributes.defaultOption ) } ),
					__nextHasNoMarginBottom: true,
				} ),
				h( SelectControl, {
					key: 'defaultOption',
					label: __( 'Preselected option', 'estrategiaweb-toolkit' ),
					help: __( 'In a synced pattern, set it per page in the pattern block instead. A link can also choose it with ?af_ followed by the field name.', 'estrategiaweb-toolkit' ),
					value: String( attributes.defaultOption || 0 ),
					options: [ { value: '0', label: __( 'None', 'estrategiaweb-toolkit' ) } ].concat(
						optionList( attributes.options ).map( ( o, i ) => ( { value: String( i + 1 ), label: o } ) )
					),
					onChange: ( v ) => setAttributes( { defaultOption: parseInt( v, 10 ) || 0 } ),
					__nextHasNoMarginBottom: true,
				} )
			);
		}
		if ( type === 'checkbox' ) {
			controls.push(
				h( ToggleControl, {
					key: 'consent',
					label: __( 'Privacy consent', 'estrategiaweb-toolkit' ),
					help: __( 'Always required, and links to the privacy policy.', 'estrategiaweb-toolkit' ),
					checked: !! attributes.consent,
					onChange: ( consent ) => setAttributes( { consent } ),
					__nextHasNoMarginBottom: true,
				} )
			);
			if ( attributes.consent ) {
				controls.push(
					h( TextControl, {
						key: 'privacyUrl',
						label: __( 'Privacy policy URL', 'estrategiaweb-toolkit' ),
						help: __( 'Empty: the privacy policy page set in Settings → Privacy (translated, with WPML).', 'estrategiaweb-toolkit' ),
						value: attributes.privacyUrl,
						onChange: ( privacyUrl ) => setAttributes( { privacyUrl } ),
						__nextHasNoMarginBottom: true,
					} )
				);
			}
		}
		controls.push(
			h( SelectControl, {
				key: 'width',
				label: __( 'Width', 'estrategiaweb-toolkit' ),
				value: attributes.width,
				options: [
					{ value: 'full', label: __( 'Full', 'estrategiaweb-toolkit' ) },
					{ value: 'half', label: __( 'Half', 'estrategiaweb-toolkit' ) },
				],
				onChange: ( width ) => setAttributes( { width } ),
				__nextHasNoMarginBottom: true,
			} )
		);
		return h( InspectorControls, { key: 'inspector' }, h( PanelBody, { title: __( 'Field', 'estrategiaweb-toolkit' ) }, controls ) );
	}

	/** The options as PHP sees them (Blocks::options): no empty or repeated ones. */
	function optionList( raw ) {
		return [ ...new Set( String( raw || '' ).split( '\n' ).map( ( o ) => o.trim() ).filter( Boolean ) ) ];
	}

	/**
	 * The preselection is stored as a POSITION (because of WPML, see
	 * includes/class-preselect.php), so when the options are edited it is
	 * relocated by its TEXT: if «Restaurantes» moves from 2nd to 3rd, the
	 * preselection goes with it; if it disappears, it falls back to «none»
	 * instead of landing on whatever option takes its place.
	 */
	function followOption( oldRaw, newRaw, position ) {
		const chosen = optionList( oldRaw )[ ( position || 0 ) - 1 ];
		return chosen === undefined ? 0 : optionList( newRaw ).indexOf( chosen ) + 1;
	}

	function fieldPreview( type, attributes ) {
		const options = optionList( attributes.options );
		switch ( type ) {
			case 'textarea':
				return h( 'textarea', { rows: 4, placeholder: attributes.placeholder, readOnly: true, tabIndex: -1 } );
			case 'select':
				return h(
					'select',
					{ tabIndex: -1, value: String( attributes.defaultOption || 0 ), onChange: () => {} },
					[ attributes.placeholder || __( 'Choose an option', 'estrategiaweb-toolkit' ) ].concat( options ).map( ( o, i ) => h( 'option', { key: i, value: String( i ) }, o ) )
				);
			case 'checkbox':
				return null;
			case 'checkboxes':
				return h(
					'div',
					{ className: 'estrategia-web-forms__options' },
					( options.length ? options : [ __( 'Write the options in the side panel, one per line.', 'estrategiaweb-toolkit' ) ] ).map( ( o, i ) =>
						h( 'div', { key: i, className: 'estrategia-web-forms__option' }, options.length ? h( 'input', { type: 'checkbox', readOnly: true, tabIndex: -1 } ) : null, h( 'span', null, o ) )
					)
				);
			case 'file':
				return h( 'input', { type: 'file', disabled: true, tabIndex: -1 } );
			default:
				return h( 'input', { type, placeholder: attributes.placeholder, readOnly: true, tabIndex: -1 } );
		}
	}

	function fieldEdit( type ) {
		return function Edit( { attributes, setAttributes, context } ) {
			useEffect( () => {
				if ( ! attributes.name ) {
					setAttributes( { name: slug( attributes.label ) || randomId( type ).replace( /-/g, '_' ) } );
				}
			}, [] );
			const blockProps = useBlockProps( {
				className: `estrategia-web-forms__field estrategia-web-forms__field--${ type } estrategia-web-forms__field--${ attributes.width || 'full' }`,
			} );
			const required = attributes.required || ( type === 'checkbox' && attributes.consent );
			const defaultLabel =
				type === 'checkbox' && attributes.consent
					? __( 'I have read and accept the {privacy policy}.', 'estrategiaweb-toolkit' )
					: __( 'Label', 'estrategiaweb-toolkit' );

			const label = h(
				'div',
				{ className: 'estrategia-web-forms__label', key: 'label' },
				h( PlainText, {
					value: attributes.label,
					placeholder: defaultLabel,
					onChange: ( value ) => setAttributes( { label: value } ),
					'aria-label': __( 'Label', 'estrategiaweb-toolkit' ),
				} ),
				required ? h( 'span', { className: 'estrategia-web-forms__required', 'aria-hidden': true }, ' *' ) : null
			);
			const key = h( 'span', { className: 'estrategia-web-forms-editor__key', key: 'key' }, '{{' + ( attributes.name || '…' ) + '}}' );

			const body =
				type === 'checkbox'
					? [ h( 'div', { className: 'estrategia-web-forms-editor__check', key: 'check' }, h( 'input', { type: 'checkbox', readOnly: true, tabIndex: -1 } ), label ), key ]
					: [ label, h( 'div', { key: 'control' }, fieldPreview( type, attributes ) ), key ];

			const inDossier = !! ( context && context[ 'estrategia-web-forms/dossier' ] );
			return [ fieldInspector( type, attributes, setAttributes, inDossier ), h( 'div', { key: 'field', ...blockProps }, body ) ];
		};
	}

	[ 'text', 'email', 'tel', 'textarea', 'select', 'checkbox', 'checkboxes', 'file' ].forEach( ( type ) => {
		registerBlockType( 'estrategia-web-forms/' + type, {
			edit: fieldEdit( type ),
			save: () => null,
		} );
	} );

	/* ------------------------------------------------------------------ */
	/* Button                                                              */
	/* ------------------------------------------------------------------ */

	registerBlockType( 'estrategia-web-forms/submit', {
		edit( { attributes, setAttributes } ) {
			const blockProps = useBlockProps( { className: 'estrategia-web-forms__field estrategia-web-forms__field--submit wp-block-button' } );
			return h(
				'div',
				blockProps,
				h(
					'div',
					{ className: 'wp-block-button__link wp-element-button' },
					h( PlainText, {
						value: attributes.text,
						placeholder: __( 'Send', 'estrategiaweb-toolkit' ),
						onChange: ( text ) => setAttributes( { text } ),
						'aria-label': __( 'Button text', 'estrategiaweb-toolkit' ),
					} )
				)
			);
		},
		save: () => null,
	} );

	/* ------------------------------------------------------------------ */
	/* Email notifications                                                 */
	/* ------------------------------------------------------------------ */

	function collectNames( blocks, out ) {
		blocks.forEach( ( block ) => {
			if ( /^estrategia-web-forms\/(text|email|tel|textarea|select|checkbox)$/.test( block.name ) && block.attributes.name ) {
				out.push( block.attributes.name );
			}
			collectNames( block.innerBlocks || [], out );
		} );
		return out;
	}

	registerBlockType( 'estrategia-web-forms/notification', {
		edit( { attributes, setAttributes, clientId } ) {
			const { fieldNames, paying } = useSelect(
				( select ) => {
					const editor = select( 'core/block-editor' );
					const forms = editor.getBlockParentsByBlockName( clientId, 'estrategia-web-forms/form' );
					if ( ! forms.length ) {
						return { fieldNames: [], paying: false };
					}
					const form = forms[ forms.length - 1 ];
					return { fieldNames: collectNames( editor.getBlocks( form ), [] ), paying: !! editor.getBlockAttributes( form )?.payment };
				},
				[ clientId ]
			);
			// The payment markers only mean something in a form that charges, and only «when paid».
			const markers = fieldNames.concat( FIXED_MARKERS, paying ? PAYMENT_MARKERS : [] ).map( ( m ) => '{{' + m + '}}' ).join( '  ' );
			const blockProps = useBlockProps( { className: 'estrategia-web-forms-notification' } );
			const text = ( key, label, help ) =>
				h( TextControl, {
					key,
					label,
					help,
					value: attributes[ key ],
					onChange: ( value ) => setAttributes( { [ key ]: value } ),
					__nextHasNoMarginBottom: true,
				} );

			return [
				h(
					InspectorControls,
					{ key: 'inspector' },
					h(
						PanelBody,
						{ title: __( 'Email notification', 'estrategiaweb-toolkit' ) },
						text( 'label', __( 'Name of this notification', 'estrategiaweb-toolkit' ) ),
						text( 'to', __( 'To', 'estrategiaweb-toolkit' ), __( 'Addresses separated by commas, or a marker such as {{email}}. Empty: the site administrator email.', 'estrategiaweb-toolkit' ) ),
						text( 'replyTo', __( 'Reply to', 'estrategiaweb-toolkit' ), __( 'An address or a marker such as {{email}}. Optional.', 'estrategiaweb-toolkit' ) ),
						text( 'cc', __( 'Cc', 'estrategiaweb-toolkit' ), __( 'Copy: addresses separated by commas, or a marker such as {{post_field:<key>}} (a field of the entry the form is shown in). Optional.', 'estrategiaweb-toolkit' ) ),
						text( 'bcc', __( 'Bcc', 'estrategiaweb-toolkit' ), __( 'Blind copy: like Cc, but the other recipients do not see it. Optional.', 'estrategiaweb-toolkit' ) ),
						text( 'subject', __( 'Subject', 'estrategiaweb-toolkit' ) ),
						// 2.11.0: only a dossier form is ever «updated».
						h( SelectControl, {
							key: 'when',
							label: __( 'Send it', 'estrategiaweb-toolkit' ),
							help: __( 'In a dossier form, also when the sender comes back and saves changes.', 'estrategiaweb-toolkit' ),
							value: attributes.when || 'created',
							options: [
								{ value: 'created', label: __( 'When it is sent', 'estrategiaweb-toolkit' ) },
								{ value: 'updated', label: __( 'When a dossier is changed', 'estrategiaweb-toolkit' ) },
								{ value: 'always', label: __( 'Both', 'estrategiaweb-toolkit' ) },
								// Payments module: shown in a form that charges, or kept visible if it was already chosen.
								...( paying || 'paid' === attributes.when ? [ { value: 'paid', label: __( 'When the payment is confirmed', 'estrategiaweb-toolkit' ) } ] : [] ),
							],
							onChange: ( when ) => setAttributes( { when } ),
							__nextHasNoMarginBottom: true,
						} ),
						h( TextareaControl, {
							key: 'body',
							label: __( 'Message', 'estrategiaweb-toolkit' ),
							help: __( 'Available markers:', 'estrategiaweb-toolkit' ) + ' ' + markers,
							rows: 10,
							value: attributes.body,
							onChange: ( body ) => setAttributes( { body } ),
							__nextHasNoMarginBottom: true,
						} )
					)
				),
				h(
					'div',
					{ key: 'card', ...blockProps },
					h( 'strong', null, '✉ ' + ( attributes.label || __( 'Email notification', 'estrategiaweb-toolkit' ) ) ),
					h( 'span', null, __( 'To', 'estrategiaweb-toolkit' ) + ': ' + ( attributes.to || __( 'site administrator', 'estrategiaweb-toolkit' ) ) ),
					h( 'span', null, __( 'Subject', 'estrategiaweb-toolkit' ) + ': ' + ( attributes.subject || '—' ) ),
					h( 'em', null, __( 'Not shown to visitors. Edit it in the side panel.', 'estrategiaweb-toolkit' ) )
				),
			];
		},
		save: () => null,
	} );

	/* ------------------------------------------------------------------ */
	/* Form reference (2.0.0)                                              */
	/* ------------------------------------------------------------------ */

	// A page shows a form post (eweb_form) with this block: a picker, the
	// form as the site will render it (server side, disabled) and a link to
	// edit it. The form itself is edited in its own post, never here. Rules
	// and the render: includes/class-form-post-type.php and
	// Blocks::render_form_ref().
	const { Disabled, Placeholder, Spinner, ExternalLink } = wp.components;
	const ServerSideRender = wp.serverSideRender;
	const { addQueryArgs } = wp.url;

	registerBlockType( 'estrategia-web-forms/form-ref', {
		edit( { attributes, setAttributes } ) {
			const forms = useSelect(
				( select ) =>
					select( 'core' ).getEntityRecords( 'postType', 'eweb_form', {
						per_page: -1,
						status: 'publish,draft,pending,future,private',
						orderby: 'title',
						order: 'asc',
						_fields: 'id,title,status',
					} ),
				[]
			);
			const blockProps = useBlockProps();
			const titleOf = ( f ) => ( f.title && f.title.rendered ) || '#' + f.id;
			const options = [ { value: '0', label: __( 'Choose a form', 'estrategiaweb-toolkit' ) } ].concat(
				( forms || [] ).map( ( f ) => ( {
					value: String( f.id ),
					label: titleOf( f ) + ( f.status !== 'publish' ? ' (' + __( 'not published', 'estrategiaweb-toolkit' ) + ')' : '' ),
				} ) )
			);
			const picker = h( SelectControl, {
				key: 'picker',
				label: __( 'Form', 'estrategiaweb-toolkit' ),
				value: String( attributes.ref || 0 ),
				options,
				onChange: ( v ) => setAttributes( { ref: parseInt( v, 10 ) || 0 } ),
				__nextHasNoMarginBottom: true,
			} );
			const editLink = attributes.ref
				? h( ExternalLink, { key: 'edit', href: addQueryArgs( 'post.php', { post: attributes.ref, action: 'edit' } ) }, __( 'Edit this form', 'estrategiaweb-toolkit' ) )
				: null;
			const newLink = h( ExternalLink, { key: 'new', href: addQueryArgs( 'post-new.php', { post_type: 'eweb_form' } ) }, __( 'Add form', 'estrategiaweb-toolkit' ) );

			if ( ! attributes.ref ) {
				return h(
					'div',
					blockProps,
					h(
						Placeholder,
						{
							icon: 'feedback',
							label: __( 'Form', 'estrategiaweb-toolkit' ),
							instructions: __( 'Choose which of the site\'s forms to show here. Forms are created and edited in Forms → Forms.', 'estrategiaweb-toolkit' ),
						},
						forms === null ? h( Spinner ) : picker,
						h( 'p', { style: { width: '100%' } }, newLink )
					)
				);
			}
			return h(
				'div',
				blockProps,
				h(
					InspectorControls,
					{ key: 'inspector' },
					h( PanelBody, { title: __( 'Form', 'estrategiaweb-toolkit' ) }, picker, h( 'p', { key: 'links' }, editLink, ' · ', newLink ) )
				),
				h( Disabled, { key: 'preview' }, h( ServerSideRender, { block: 'estrategia-web-forms/form-ref', attributes: { ref: attributes.ref } } ) )
			);
		},
		save: () => null,
	} );
} )( window.wp );
