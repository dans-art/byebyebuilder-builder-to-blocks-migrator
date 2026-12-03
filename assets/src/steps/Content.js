/**
 * Step 3: which content to scan.
 */
import {
	BaseControl,
	CheckboxControl,
	SelectControl,
	TextControl,
	__experimentalHStack as HStack,
	__experimentalVStack as VStack,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import StepCard from '../components/StepCard.js';

const toggle = ( list, value, checked ) =>
	checked ? [ ...list, value ] : list.filter( ( item ) => item !== value );

function Checkboxes( { id, label, options, selected, onChange } ) {
	return (
		<BaseControl __nextHasNoMarginBottom id={ id } label={ label }>
			<VStack spacing={ 2 }>
				{ options.map( ( option ) => (
					<CheckboxControl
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

export default function Content( {
	status,
	selection,
	setSelection,
	onBack,
	onNext,
} ) {
	const update = ( key ) => ( value ) =>
		setSelection( { ...selection, [ key ]: value } );
	const builders = Object.entries( status.builders || {} )
		.filter( ( [ , builder ] ) => builder.installed )
		.map( ( [ id, builder ] ) => ( { value: id, label: builder.label } ) );
	const hasTypes = selection.post_type.length > 0;
	const hasStatuses = selection.status.length > 0;
	return (
		<StepCard
			number={ 3 }
			title={ __( 'Select content', 'byebyebuilder' ) }
			onBack={ onBack }
			onNext={ onNext }
			nextDisabled={ ! hasTypes || ! hasStatuses }
		>
			<p>
				{ __(
					'Choose what to scan. You pick the individual posts to convert from the scan report in the next step.',
					'byebyebuilder'
				) }
			</p>
			<Checkboxes
				id="byebyebuilder-post-types"
				label={ __( 'Post types', 'byebyebuilder' ) }
				options={ status.post_types }
				selected={ selection.post_type }
				onChange={ update( 'post_type' ) }
			/>
			<Checkboxes
				id="byebyebuilder-statuses"
				label={ __( 'Statuses', 'byebyebuilder' ) }
				options={ status.post_statuses }
				selected={ selection.status }
				onChange={ update( 'status' ) }
			/>
			<SelectControl
				__nextHasNoMarginBottom
				__next40pxDefaultSize
				label={ __( 'Builder', 'byebyebuilder' ) }
				value={ selection.builder }
				options={ [
					{ value: '', label: __( 'All builders', 'byebyebuilder' ) },
					...builders,
				] }
				onChange={ update( 'builder' ) }
			/>
			<HStack spacing={ 4 } alignment="top">
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					type="date"
					label={ __( 'Published from', 'byebyebuilder' ) }
					value={ selection.date_after }
					onChange={ update( 'date_after' ) }
				/>
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					type="date"
					label={ __( 'Published until', 'byebyebuilder' ) }
					value={ selection.date_before }
					onChange={ update( 'date_before' ) }
				/>
			</HStack>
		</StepCard>
	);
}
