( function ( blocks, element, blockEditor, components, serverSideRender, i18n ) {
	var el = element.createElement;
	var __ = i18n.__;
	var MediaUpload = blockEditor.MediaUpload;
	var MediaUploadCheck = blockEditor.MediaUploadCheck;
	var InspectorControls = blockEditor.InspectorControls;
	var useBlockProps = blockEditor.useBlockProps;
	var PanelBody = components.PanelBody;
	var Button = components.Button;
	var ToggleControl = components.ToggleControl;
	var Placeholder = components.Placeholder;
	var ServerSideRender = serverSideRender.ServerSideRender || serverSideRender.default || serverSideRender;

	// Store Media Library IDs so a changed URL or a removed file is resolved at render time.
	function AttachmentPicker( props ) {
		var multiple = !! props.multiple;
		var ids = multiple ? props.value : ( props.value ? [ props.value ] : [] );
		var files = window.wp.data.useSelect( function ( select ) {
			return ids.map( function ( id ) {
				var media = select( 'core' ).getMedia( id );
				return media && media.source_url ? media.source_url.split( '/' ).pop() : '#' + id;
			} ).join( ', ' );
		}, [ ids.join( ',' ) ] );
		return el( MediaUploadCheck, {}, el( MediaUpload, {
			value: props.value, multiple: multiple, allowedTypes: props.types,
			onSelect: function ( media ) {
				props.onChange( multiple ? media.map( function ( item ) { return item.id; } ) : media.id );
			},
			render: function ( dialog ) {
				return el( 'div', { style: { marginBottom: '14px' } },
					el( Button, { variant: 'secondary', onClick: dialog.open }, props.selectLabel ),
					files && el( 'p', {}, files ),
					files && el( Button, { variant: 'link', onClick: function () { props.onChange( multiple ? [] : 0 ); } }, props.removeLabel )
				);
			}
		} ) );
	}

	blocks.registerBlockType( 'iofxmlresults/results', {
		title: __( 'IOF XML Results', 'iofxmlresults' ),
		icon: 'list-view',
		category: 'widgets',
		attributes: {
			layout: { type: 'string', default: 'classic' },
			courseOrder: { type: 'string', default: 'auto' },
			classOrders: { type: 'string', default: '' },
			courseDataId: { type: 'number', default: 0 },
			courseAttachmentId: { type: 'number', default: 0 },
			courseFileUrl: { type: 'string', default: '' },
			courseFileName: { type: 'string', default: '' },
			showAdditional: { type: 'boolean', default: true },
			courseType: { type: 'string', default: 'auto' },
			classTypes: { type: 'string', default: '' },
			idealOrders: { type: 'string', default: '' },
			classDiagrams: { type: 'string', default: '' },
			publicationId: { type: 'number', default: 0 },
			presentation: { type: 'string', default: 'auto' },
			radioPublicationId: { type: 'number', default: 0 },
			radioPublicationName: { type: 'string', default: '' },
			printableId: { type: 'number', default: 0 },
			pdfId: { type: 'number', default: 0 },
			csvId: { type: 'number', default: 0 },
			diagramIds: { type: 'array', default: [] },
			attachmentId: {
				type: 'number',
				default: 0
			},
			fileUrl: {
				type: 'string',
				default: ''
			},
			fileName: {
				type: 'string',
				default: ''
			},
			showResults: {
				type: 'boolean',
				default: true
			},
			showSplits: {
				type: 'boolean',
				default: true
			}
		},
		edit: function ( props ) {
			var attributes = props.attributes;
			var blockProps = useBlockProps();

			var emptyFiles = { courseDataId: 0, courseType: 'auto', classTypes: '', idealOrders: '', classDiagrams: '', publicationId: 0, radioPublicationId: 0, radioPublicationName: '', printableId: 0, pdfId: 0, csvId: 0, diagramIds: [] };
			var courseId = attributes.courseAttachmentId || attributes.courseDataId;
			function onSelectCourse( id ) {
				props.setAttributes( { courseDataId: 0, courseAttachmentId: id, courseFileUrl: '', courseFileName: '' } );
			}

			var radio = [ 'radio', 'classic', 'foxoring', 'sprint' ].indexOf( attributes.presentation ) !== -1;
			function onSelectMedia( media ) {
				var replaceFirst = ( attributes.attachmentId || attributes.fileUrl ) && media.id !== attributes.attachmentId;
				props.setAttributes( Object.assign( {}, replaceFirst ? emptyFiles : {}, {
					attachmentId: media.id || 0,
					fileUrl: media.url || '',
					fileName: media.filename || media.title || ''
				} ) );
			}

			function onClearMedia() {
				props.setAttributes( Object.assign( {}, emptyFiles, {
					courseAttachmentId: 0,
					courseFileUrl: '',
					courseFileName: '',
					attachmentId: 0,
					fileUrl: '',
					fileName: ''
				} ) );
			}

			function picker( key, types, selectLabel, removeLabel, multiple ) {
				var legacyId = key === 'publicationId' ? attributes.radioPublicationId : 0;
				return el( AttachmentPicker, { value: attributes[ key ] || legacyId, types: types, selectLabel: selectLabel,
					removeLabel: removeLabel, multiple: multiple, onChange: function ( value ) {
						var change = {};
						change[ key ] = value;
						// Keep auto-detection on older embeds when replacing the attachment that enabled it.
						if ( key === 'publicationId' && legacyId ) { change.radioPublicationId = value; }
						props.setAttributes( change );
					} } );
			}

			var inspector = el(
				InspectorControls,
				{},
				el(
					PanelBody,
					{ title: __( 'XML Sources & Display', 'iofxmlresults' ), initialOpen: true },
					el(
						MediaUploadCheck,
						{},
						el( MediaUpload, {
							onSelect: onSelectMedia,
							allowedTypes: [ 'application/xml', 'text/xml', 'xml' ],
							value: attributes.attachmentId,
							render: function ( obj ) {
								return el(
									'div',
									{ style: { marginBottom: '12px' } },
									el(
										Button,
										{
											variant: 'secondary',
											onClick: obj.open
										},
										attributes.attachmentId
											? __( 'Change XML File 1', 'iofxmlresults' )
											: __( 'Select XML File 1 (ResultList or CourseData)', 'iofxmlresults' )
									),
									attributes.fileName
										? el( 'p', { style: { marginTop: '6px', fontSize: '12px' } }, attributes.fileName )
										: null,
									attributes.attachmentId
										? el(
											Button,
											{
												variant: 'link',
												isDestructive: true,
												onClick: onClearMedia
											},
											__( 'Remove file', 'iofxmlresults' )
										)
										: null
								);
							}
						} )
					),
					el( components.SelectControl, {
						label: __( 'Results layout', 'iofxmlresults' ), value: attributes.layout,
						options: [
							{ label: __( 'Classic tables', 'iofxmlresults' ), value: 'classic' },
							{ label: __( 'Searchable results', 'iofxmlresults' ), value: 'modern' }
						],
						onChange: function ( layout ) { props.setAttributes( { layout: layout } ); }
					} ),
					el( components.SelectControl, {
						label: __( 'Results presentation', 'iofxmlresults' ), value: attributes.presentation,
						options: [
							{ value: 'auto', label: __( 'Use results layout', 'iofxmlresults' ) },
							{ value: 'radio', label: __( 'Radio-O — detect discipline', 'iofxmlresults' ) },
							{ value: 'classic', label: __( 'Radio-O Classic', 'iofxmlresults' ) },
							{ value: 'foxoring', label: __( 'Radio-O Foxoring', 'iofxmlresults' ) },
							{ value: 'sprint', label: __( 'Radio-O Sprint', 'iofxmlresults' ) },
							{ value: 'score', label: __( 'Score-O', 'iofxmlresults' ) },
							{ value: 'fixed', label: __( 'Fixed order — use XML results', 'iofxmlresults' ) }
						],
						onChange: function ( presentation ) { props.setAttributes( { presentation: presentation } ); }
					} ),
					attributes.layout === 'modern' && el( components.SelectControl, {
						label: __( 'Course order', 'iofxmlresults' ), value: attributes.courseOrder,
						options: [
							{ label: __( 'Detect order from XML', 'iofxmlresults' ), value: 'auto' },
							{ label: __( 'Fixed order', 'iofxmlresults' ), value: 'fixed' },
							{ label: __( 'Competitor-selected order', 'iofxmlresults' ), value: 'any' }
						],
						onChange: function ( courseOrder ) { props.setAttributes( { courseOrder: courseOrder } ); }
					} ),
					attributes.layout === 'modern' && el( components.TextControl, {
						label: __( 'Class order overrides', 'iofxmlresults' ), value: attributes.classOrders,
						help: __( 'Number classes in XML order, starting at 1. Example: 2=any, 3=fixed', 'iofxmlresults' ),
						onChange: function ( classOrders ) { props.setAttributes( { classOrders: classOrders } ); }
					} ),
					el( ToggleControl, {
						label: __( 'Show Results Tables', 'iofxmlresults' ),
						checked: attributes.showResults,
						onChange: function ( val ) {
							props.setAttributes( { showResults: val } );
						}
					} ),
					el( ToggleControl, {
						label: __( 'Show Split Times Tables', 'iofxmlresults' ),
						checked: attributes.showSplits,
						onChange: function ( val ) {
							props.setAttributes( { showSplits: val } );
						}
					} ),
					el( ToggleControl, {
						label: __( 'Show Additional Punches', 'iofxmlresults' ),
						checked: attributes.showAdditional,
						onChange: function ( showAdditional ) { props.setAttributes( { showAdditional: showAdditional } ); }
					} )
				),
				el( PanelBody, { title: __( 'Course diagrams', 'iofxmlresults' ), initialOpen: false },
					el( AttachmentPicker, {
						value: courseId, types: [ 'application/xml', 'text/xml' ],
						selectLabel: __( 'Select CourseData XML', 'iofxmlresults' ),
						removeLabel: __( 'Remove CourseData XML', 'iofxmlresults' ),
						onChange: onSelectCourse
					} ),
					el( 'p', {}, __( 'Select the optional second XML file here. The ResultList and CourseData files can be selected in either order.', 'iofxmlresults' ) ),
					!! ( courseId || attributes.courseFileUrl ) && el( components.SelectControl, {
						label: __( 'Diagram course type', 'iofxmlresults' ), value: attributes.courseType,
						options: [
							{ value: 'auto', label: __( 'Detect from course data', 'iofxmlresults' ) },
							{ value: 'radio', label: __( 'Radio orienteering', 'iofxmlresults' ) },
							{ value: 'regular', label: __( 'Regular orienteering', 'iofxmlresults' ) },
							{ value: 'score', label: __( 'Score-O', 'iofxmlresults' ) }
						],
						onChange: function ( value ) { props.setAttributes( { courseType: value } ); }
					} ),
					!! ( courseId || attributes.courseFileUrl ) && el( components.TextControl, {
						label: __( 'Class diagram type overrides', 'iofxmlresults' ), value: attributes.classTypes,
						help: __( 'Number classes in results XML order, for example 1=radio, 3=score.', 'iofxmlresults' ),
						onChange: function ( value ) { props.setAttributes( { classTypes: value } ); }
					} ),
					!! ( courseId || attributes.courseFileUrl ) && el( components.TextControl, {
						label: __( 'Organizer’s ideal radio orders', 'iofxmlresults' ), value: attributes.idealOrders,
						help: __( 'Enter every intermediate control ID in visit order, including the beacon. For example 1=42 41 B, 2=41 B.', 'iofxmlresults' ),
						onChange: function ( value ) { props.setAttributes( { idealOrders: value } ); }
					} ),
					!! ( courseId || attributes.courseFileUrl ) && el( components.TextControl, {
						label: __( 'Supplied diagram image IDs by class', 'iofxmlresults' ), value: attributes.classDiagrams,
						help: __( 'For example 2=456 uses Media Library image 456 for the second class.', 'iofxmlresults' ),
						onChange: function ( value ) { props.setAttributes( { classDiagrams: value } ); }
					} )
				),
				( attributes.layout === 'modern' || radio || attributes.radioPublicationId ) && el( PanelBody, { title: __( 'Radio-Oracle publication and event files', 'iofxmlresults' ), initialOpen: true },
					el( 'p', {}, __( 'Choose files for the same event as the XML. A matching public results JSON supplies the published standings and splits.', 'iofxmlresults' ) ),
					picker( 'publicationId', [ 'application/json' ], __( 'Select public results JSON', 'iofxmlresults' ), __( 'Remove public results JSON', 'iofxmlresults' ) ),
					picker( 'printableId', [ 'text/html' ], __( 'Select printable HTML', 'iofxmlresults' ), __( 'Remove printable HTML', 'iofxmlresults' ) ),
					picker( 'pdfId', [ 'application/pdf' ], __( 'Select split results PDF', 'iofxmlresults' ), __( 'Remove split results PDF', 'iofxmlresults' ) ),
					picker( 'csvId', [ 'text/csv' ], __( 'Select split results CSV', 'iofxmlresults' ), __( 'Remove split results CSV', 'iofxmlresults' ) ),
					picker( 'diagramIds', [ 'image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/avif', 'image/svg+xml' ], __( 'Select course diagrams', 'iofxmlresults' ), __( 'Remove course diagrams', 'iofxmlresults' ), true )
				)
			);

			var content;
			if ( ! attributes.attachmentId && ! attributes.fileUrl && ! attributes.courseAttachmentId && ! attributes.courseFileUrl ) {
				content = el(
					Placeholder,
					{
						icon: 'list-view',
						label: __( 'IOF XML Results', 'iofxmlresults' ),
						instructions: __( 'Select an IOF XML 3.0 ResultList file, with an optional CourseData file.', 'iofxmlresults' )
					},
					el(
						MediaUploadCheck,
						{},
						el( MediaUpload, {
							onSelect: onSelectMedia,
							allowedTypes: [ 'application/xml', 'text/xml', 'xml' ],
							value: attributes.attachmentId,
							render: function ( obj ) {
								return el(
									Button,
									{ variant: 'primary', onClick: obj.open },
									__( 'Select XML File', 'iofxmlresults' )
								);
							}
						} )
					)
				);
			} else {
				content = el( ServerSideRender, {
					block: 'iofxmlresults/results',
					attributes: attributes
				} );
			}

			return el( 'div', blockProps, inspector, content );
		},
		save: function () {
			return null;
		}
	} );
}(
	window.wp.blocks,
	window.wp.element,
	window.wp.blockEditor,
	window.wp.components,
	window.wp.serverSideRender,
	window.wp.i18n
) );
