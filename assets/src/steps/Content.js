/**
 * Content filters on top of the preview page: post types, statuses, dates and builder.
 */
import {
	BaseControl,
	CheckboxControl,
	RadioControl,
	TextControl,
	__experimentalHStack as HStack,
	__experimentalVStack as VStack,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

const toggle = ( list, value, checked ) =>
	checked ? [ ...list, value ] : list.filter( ( item ) => item !== value );

function Checkboxes( { id, label, options, selected, onChange } ) {
	return (
		<BaseControl __nextHasNoMarginBottom id={ id } label={ label }>
			<VStack spacing={ 2 }>
				{ options.map( ( option ) => (
					<CheckboxControl
						id={ `${ id }-${ option.value }` }
						__nextHasNoMarginBottom
						key={ option.value }
						label={ option.label }
						checked={ selected.includes( option.value ) }
						onChange={ ( checked ) =>
							onChange(
								toggle( selected, option.value, checked )
							)
						}
					/>
				) ) }
			</VStack>
		</BaseControl>
	);
}

/**
 * Builder to preselect: the first active one, else the first installed one.
 *
 * @param {Object} status Status payload.
 * @return {string} Builder ID.
 */
export const defaultBuilder = ( status ) => {
	const entries = Object.entries( status.builders || {} );
	const active = entries.find( ( [ , builder ] ) => builder.active );
	const installed = entries.find( ( [ , builder ] ) => builder.installed );
	return ( active || installed || [ '' ] )[ 0 ];
};

/**
 * Whether the filters select anything (with an installed builder).
 *
 * @param {Object} selection Selection.
 * @param {Object} status    Status payload.
 * @return {boolean} Valid.
 */
export const hasSelection = ( selection, status ) => {
	const builder = ( status.builders || {} )[ selection.builder ];
	const hasBuilder = Boolean( builder ) && builder.installed;
	const hasTypes = selection.post_type.length > 0;
	const hasStatuses = selection.status.length > 0;
	return hasBuilder && hasTypes && hasStatuses;
};

export default function Content( { status, selection, setSelection } ) {
	const update = ( key ) => ( value ) =>
		setSelection( { ...selection, [ key ]: value } );
	const builders = Object.entries( status.builders || {} ).map(
		( [ id, builder ] ) => ( {
			value: id,
			label: builder.label,
			description: builder.installed
				? sprintf(
						/* translators: %s: version. */
						__(
							'Version %s installed',
							'byebyebuilder-builder-to-blocks-migrator'
						),
						builder.version
					)
				: __(
						'Not installed',
						'byebyebuilder-builder-to-blocks-migrator'
					),
			disabled: ! builder.installed,
		} )
	);
	return (
		<VStack spacing={ 6 }>
			<HStack spacing={ 8 } alignment="top" justify="flex-start" wrap>
				<Checkboxes
					id="byebyebuilder-post-types"
					label={ __(
						'Post types',
						'byebyebuilder-builder-to-blocks-migrator'
					) }
					options={ status.post_types }
					selected={ selection.post_type }
					onChange={ update( 'post_type' ) }
				/>
				<Checkboxes
					id="byebyebuilder-statuses"
					label={ __(
						'Statuses',
						'byebyebuilder-builder-to-blocks-migrator'
					) }
					options={ status.post_statuses }
					selected={ selection.status }
					onChange={ update( 'status' ) }
				/>
			</HStack>
			<HStack spacing={ 4 } alignment="top" justify="flex-start">
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					type="date"
					label={ __(
						'Published from',
						'byebyebuilder-builder-to-blocks-migrator'
					) }
					value={ selection.date_after }
					onChange={ update( 'date_after' ) }
				/>
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					type="date"
					label={ __(
						'Published until',
						'byebyebuilder-builder-to-blocks-migrator'
					) }
					value={ selection.date_before }
					onChange={ update( 'date_before' ) }
				/>
			</HStack>
			<RadioControl
				label={ __(
					'Builder to convert',
					'byebyebuilder-builder-to-blocks-migrator'
				) }
				selected={ selection.builder }
				options={ builders }
				onChange={ ( value ) => {
					const isInstalled = Boolean(
						( status.builders || {} )[ value ]?.installed
					);
					if ( isInstalled ) {
						update( 'builder' )( value );
					}
				} }
			/>
		</VStack>
	);
}
