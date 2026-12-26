/**
 * Complete removal, Phase A – Freeze: what is left of the builder
 * becomes static HTML before the builder is switched off.
 */
import {
	CheckboxControl,
	Notice,
	Spinner,
	__experimentalHeading as Heading,
	__experimentalHStack as HStack,
	__experimentalVStack as VStack,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { errorMessage, post } from '../api.js';
import StepCard from '../components/StepCard.js';
import Table from '../components/Table.js';

const REASON_LABELS = {
	builder: __(
		'Builder page, not converted',
		'byebyebuilder-builder-to-blocks-migrator'
	),
	shortcodes: __(
		'Builder shortcodes in the content',
		'byebyebuilder-builder-to-blocks-migrator'
	),
};

const TARGET_FIELDS = [
	{
		id: 'title',
		label: __( 'Title', 'byebyebuilder-builder-to-blocks-migrator' ),
		enableGlobalSearch: true,
		enableHiding: false,
	},
	{
		id: 'post_type',
		label: __( 'Type', 'byebyebuilder-builder-to-blocks-migrator' ),
	},
	{
		id: 'status',
		label: __( 'Status', 'byebyebuilder-builder-to-blocks-migrator' ),
	},
	{
		id: 'reason',
		label: __( 'Why', 'byebyebuilder-builder-to-blocks-migrator' ),
		elements: Object.entries( REASON_LABELS ).map(
			( [ value, label ] ) => ( { value, label } )
		),
		filterBy: { operators: [ 'isAny' ] },
		render: ( { item } ) => REASON_LABELS[ item.reason ] || item.reason,
	},
];

export default function Freeze( { onBack, onStarted, onSkip } ) {
	const [ plan, setPlan ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ backup, setBackup ] = useState( false );
	const [ starting, setStarting ] = useState( false );

	useEffect( () => {
		post( '/freeze/dry-run' )
			.then( setPlan )
			.catch( ( failure ) => setError( errorMessage( failure ) ) );
	}, [] );

	const start = async () => {
		setStarting( true );
		setError( '' );
		try {
			const created = await post( '/freeze', { backup } );
			onStarted( created.run.id );
		} catch ( failure ) {
			setError( errorMessage( failure ) );
			setStarting( false );
		}
	};

	const hasPlan = Boolean( plan );
	const targets = hasPlan ? plan.targets : [];
	const listed = hasPlan ? plan.listed : [];
	const blocked = hasPlan
		? plan.checks.filter( ( check ) => ! check.ok )
		: [];
	const hasTargets = targets.length > 0;
	const nothingLeft = hasPlan && ! hasTargets;
	const canStart = hasTargets && blocked.length === 0 && backup && ! starting;

	// Nothing to freeze: the step only confirms that and moves on.
	const nextAction = nothingLeft ? onSkip : start;
	const nextLabel = nothingLeft
		? __( 'Continue', 'byebyebuilder-builder-to-blocks-migrator' )
		: sprintf(
				/* translators: %d: number of posts. */
				_n(
					'Freeze %d post',
					'Freeze %d posts',
					targets.length,
					'byebyebuilder-builder-to-blocks-migrator'
				),
				targets.length
			);

	return (
		<StepCard
			onBack={ onBack }
			onNext={ hasPlan ? nextAction : undefined }
			nextLabel={ nextLabel }
			nextDisabled={ ! nothingLeft && ! canStart }
			nextBusy={ starting }
			footerNote={
				hasTargets && (
					<Notice status="warning" isDismissible={ false }>
						<VStack spacing={ 3 }>
							<p>
								{ __(
									'Each post is saved first, so it can be restored until the builder data is deleted.',
									'byebyebuilder-builder-to-blocks-migrator'
								) }
							</p>
							<CheckboxControl
								id="byebyebuilder-freeze-backup"
								__nextHasNoMarginBottom
								label={ __(
									'I have a current backup of the database and the uploads folder.',
									'byebyebuilder-builder-to-blocks-migrator'
								) }
								checked={ backup }
								onChange={ setBackup }
							/>
						</VStack>
					</Notice>
				)
			}
		>
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			{ ! hasPlan && ! error && (
				<HStack justify="flex-start">
					<Spinner />
					<span>
						{ __(
							'Looking for builder content…',
							'byebyebuilder-builder-to-blocks-migrator'
						) }
					</span>
				</HStack>
			) }
			{ blocked.map( ( check ) => (
				<Notice key={ check.id } status="error" isDismissible={ false }>
					{ check.message }
				</Notice>
			) ) }
			{ nothingLeft && (
				<Notice status="success" isDismissible={ false }>
					{ __(
						'Nothing left to freeze. Every page is converted.',
						'byebyebuilder-builder-to-blocks-migrator'
					) }
				</Notice>
			) }
			{ listed.length > 0 && (
				<Notice status="warning" isDismissible={ false }>
					<p>
						{ __(
							'These widgets and settings contain builder shortcodes. They are not changed; edit them by hand:',
							'byebyebuilder-builder-to-blocks-migrator'
						) }
					</p>
					<ul>
						{ listed.map( ( line ) => (
							<li key={ line.name }>{ line.name }</li>
						) ) }
					</ul>
				</Notice>
			) }
			{ hasTargets && (
				<>
					<Heading level={ 3 }>
						{ sprintf(
							/* translators: %d: number of posts. */
							_n(
								'To freeze: %d post',
								'To freeze: %d posts',
								targets.length,
								'byebyebuilder-builder-to-blocks-migrator'
							),
							targets.length
						) }
					</Heading>
					<Table
						data={ targets }
						fields={ TARGET_FIELDS }
						getItemId={ ( item ) => String( item.post_id ) }
						initialView={ {
							titleField: 'title',
							fields: [ 'post_type', 'status', 'reason' ],
						} }
					/>
				</>
			) }
		</StepCard>
	);
}
