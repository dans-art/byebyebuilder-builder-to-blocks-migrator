/**
 * Step 1: environment check and backup confirmation.
 */
import { CheckboxControl, Notice } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import StepCard from '../components/StepCard.js';
import Table from '../components/Table.js';

const yesNo = ( value ) =>
	value ? __( 'Yes', 'byebyebuilder' ) : __( 'No', 'byebyebuilder' );

const BUILDER_FIELDS = [
	{
		id: 'label',
		label: __( 'Builder', 'byebyebuilder' ),
		enableHiding: false,
	},
	{
		id: 'installed',
		label: __( 'Installed', 'byebyebuilder' ),
		getValue: ( { item } ) => yesNo( item.installed ),
	},
	{
		id: 'active',
		label: __( 'Active', 'byebyebuilder' ),
		getValue: ( { item } ) => yesNo( item.active ),
	},
	{
		id: 'version',
		label: __( 'Version', 'byebyebuilder' ),
		getValue: ( { item } ) => item.version || '–',
	},
	{
		id: 'supported',
		label: __( 'Supported', 'byebyebuilder' ),
		getValue: ( { item } ) => {
			if ( item.supported === null || item.supported === undefined ) {
				return '–';
			}
			return yesNo( item.supported );
		},
	},
];

const CAPABILITY_FIELDS = [
	{
		id: 'name',
		label: __( 'Capability', 'byebyebuilder' ),
		enableHiding: false,
		enableGlobalSearch: true,
	},
	{
		id: 'kind',
		label: __( 'Kind', 'byebyebuilder' ),
		elements: [
			{ value: 'block', label: __( 'Block', 'byebyebuilder' ) },
			{ value: 'feature', label: __( 'Feature', 'byebyebuilder' ) },
		],
		filterBy: { operators: [ 'isAny' ] },
	},
	{ id: 'since', label: __( 'Since WordPress', 'byebyebuilder' ) },
	{
		id: 'available',
		label: __( 'Available', 'byebyebuilder' ),
		getValue: ( { item } ) => yesNo( item.available ),
		elements: [
			{
				value: __( 'Yes', 'byebyebuilder' ),
				label: __( 'Yes', 'byebyebuilder' ),
			},
			{
				value: __( 'No', 'byebyebuilder' ),
				label: __( 'No', 'byebyebuilder' ),
			},
		],
		filterBy: { operators: [ 'isAny' ] },
	},
];

export default function Environment( { status, backup, setBackup, onNext } ) {
	const builders = Object.entries( status.builders || {} ).map(
		( [ id, builder ] ) => ( { id, ...builder } )
	);
	const hasActiveBuilder = builders.some( ( builder ) => builder.active );
	const hasMultilingual = status.multilingual.length > 0;
	return (
		<StepCard
			number={ 1 }
			title={ __( 'Environment check', 'byebyebuilder' ) }
			onNext={ onNext }
			nextDisabled={ ! backup }
		>
			<p>
				{ sprintf(
					/* translators: 1: WordPress version, 2: block markup version, 3: PHP version. */
					__(
						'WordPress %1$s (block markup for %2$s) · PHP %3$s',
						'byebyebuilder'
					),
					status.wordpress,
					status.target_version,
					status.php
				) }
			</p>
			{ ! hasActiveBuilder && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'No page builder is active. Elements that need the builder to render cannot be converted until it is active again.',
						'byebyebuilder'
					) }
				</Notice>
			) }
			{ ! status.unfiltered_html && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'Your account cannot post unfiltered HTML. Builder output that falls back to HTML is filtered, so iframes and embeds in it are removed.',
						'byebyebuilder'
					) }
				</Notice>
			) }
			{ ! status.jobs && (
				<Notice status="error" isDismissible={ false }>
					{ __(
						'Action Scheduler is missing, so conversions cannot run in the background. Reinstall the plugin.',
						'byebyebuilder'
					) }
				</Notice>
			) }
			{ hasMultilingual && (
				<Notice status="info" isDismissible={ false }>
					{ sprintf(
						/* translators: %s: plugin names. */
						__(
							'Multilingual plugin active: %s. See the scan report for what this means for translations.',
							'byebyebuilder'
						),
						status.multilingual.join( ', ' )
					) }
				</Notice>
			) }
			<Table
				data={ builders }
				fields={ BUILDER_FIELDS }
				search={ false }
			/>
			<Table
				data={ status.capabilities }
				fields={ CAPABILITY_FIELDS }
				initialView={ { perPage: 10, titleField: 'name' } }
			/>
			<CheckboxControl
				__nextHasNoMarginBottom
				label={ __(
					'I have a current backup of this site.',
					'byebyebuilder'
				) }
				help={ __(
					'Every converted post keeps a snapshot for restore, but a full backup is still required.',
					'byebyebuilder'
				) }
				checked={ backup }
				onChange={ setBackup }
			/>
		</StepCard>
	);
}
