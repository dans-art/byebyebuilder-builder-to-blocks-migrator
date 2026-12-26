/**
 * Status check: detected builders and what this WordPress version lacks.
 */
import { ExternalLink, Icon, Notice } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { check, closeSmall, plugins } from '@wordpress/icons';
import StepCard from '../components/StepCard.js';
import Table from '../components/Table.js';

const BUILDER_FIELDS = [
	{
		id: 'icon',
		label: __( 'Icon', 'byebyebuilder-builder-to-blocks-migrator' ),
		enableSorting: false,
		render: ( { item } ) =>
			item.icon ? (
				<img
					className="byebyebuilder-builder-icon"
					src={ item.icon }
					alt=""
					width="32"
					height="32"
				/>
			) : (
				<Icon icon={ plugins } size={ 32 } />
			),
	},
	{
		id: 'label',
		label: __( 'Builder', 'byebyebuilder-builder-to-blocks-migrator' ),
		enableHiding: false,
	},
	{
		id: 'version',
		label: __( 'Version', 'byebyebuilder-builder-to-blocks-migrator' ),
		getValue: ( { item } ) => {
			if ( ! item.installed ) {
				return __(
					'Not installed',
					'byebyebuilder-builder-to-blocks-migrator'
				);
			}
			return item.supported === false
				? sprintf(
						/* translators: 1: installed version, 2: minimum version. */
						__(
							'%1$s (needs %2$s)',
							'byebyebuilder-builder-to-blocks-migrator'
						),
						item.version,
						item.min_version
					)
				: item.version;
		},
	},
	{
		id: 'active',
		label: __( 'Active', 'byebyebuilder-builder-to-blocks-migrator' ),
		getValue: ( { item } ) =>
			item.active
				? __( 'Yes', 'byebyebuilder-builder-to-blocks-migrator' )
				: __( 'No', 'byebyebuilder-builder-to-blocks-migrator' ),
		render: ( { item } ) => (
			<Icon
				icon={ item.active ? check : closeSmall }
				aria-label={
					item.active
						? __(
								'Active',
								'byebyebuilder-builder-to-blocks-migrator'
							)
						: __(
								'Not active',
								'byebyebuilder-builder-to-blocks-migrator'
							)
				}
			/>
		),
	},
];

export default function Environment( { status, onBack, onNext } ) {
	const settings = window.byebyebuilderSettings || {};
	const builders = Object.entries( status.builders || {} ).map(
		( [ id, builder ] ) => ( { id, ...builder } )
	);
	const hasActiveBuilder = builders.some( ( builder ) => builder.active );
	const hasMultilingual = status.multilingual.length > 0;
	const elementor = ( status.builders || {} ).elementor || {};
	const usesElementorPro = Boolean(
		elementor.pro_active || elementor.pro_version
	);
	const showProLimit = usesElementorPro && ! settings.proActive;
	const missing = ( status.capabilities || [] ).filter(
		( capability ) => ! capability.available
	);
	const kindLabel = ( kind ) =>
		kind === 'block'
			? __( 'Block', 'byebyebuilder-builder-to-blocks-migrator' )
			: __( 'Feature', 'byebyebuilder-builder-to-blocks-migrator' );
	return (
		<StepCard onBack={ onBack } onNext={ onNext }>
			<Table
				data={ builders }
				fields={ BUILDER_FIELDS }
				search={ false }
				toolbar={ false }
				initialView={ {
					titleField: 'label',
					mediaField: 'icon',
					fields: [ 'version', 'active' ],
				} }
			/>
			{ missing.length > 0 && (
				<Notice status="warning" isDismissible={ false }>
					<p>
						{ sprintf(
							/* translators: %s: WordPress version. */
							__(
								'WordPress %s does not have all of the newest blocks. Update WordPress to use these blocks and features in the conversion:',
								'byebyebuilder-builder-to-blocks-migrator'
							),
							status.wordpress
						) }
					</p>
					<ul>
						{ missing.map( ( capability ) => (
							<li key={ capability.id }>
								{ sprintf(
									/* translators: 1: Block or Feature, 2: name, 3: WordPress version. */
									__(
										'%1$s: %2$s (WordPress %3$s)',
										'byebyebuilder-builder-to-blocks-migrator'
									),
									kindLabel( capability.kind ),
									capability.name,
									capability.since
								) }
							</li>
						) ) }
					</ul>
					{ settings.updatesUrl && (
						<ExternalLink href={ settings.updatesUrl }>
							{ __(
								'WordPress updates',
								'byebyebuilder-builder-to-blocks-migrator'
							) }
						</ExternalLink>
					) }
				</Notice>
			) }
			{ ! hasActiveBuilder && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'No page builder is active. Elements that need the builder to render cannot be converted until it is active again.',
						'byebyebuilder-builder-to-blocks-migrator'
					) }
				</Notice>
			) }
			{ ! status.unfiltered_html && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'Your account cannot post unfiltered HTML. Builder output that falls back to HTML is filtered, so iframes and embeds in it are removed.',
						'byebyebuilder-builder-to-blocks-migrator'
					) }
				</Notice>
			) }
			{ ! status.jobs && (
				<Notice status="error" isDismissible={ false }>
					{ __(
						'Action Scheduler is missing, so conversions cannot run in the background. Reinstall the plugin.',
						'byebyebuilder-builder-to-blocks-migrator'
					) }
				</Notice>
			) }
			{ showProLimit && (
				<Notice status="warning" isDismissible={ false }>
					{ elementor.pro_active
						? __(
								'Elementor Pro is active.',
								'byebyebuilder-builder-to-blocks-migrator'
							)
						: __(
								'Elementor Pro is installed. Pages made while it was active may still contain its elements.',
								'byebyebuilder-builder-to-blocks-migrator'
							) }{ ' ' }
					{ __(
						'The free ByeByeBuilder converts free Elementor elements only: Elementor Pro widgets stay HTML, and Theme Builder templates, popups and Pro custom CSS are not converted. ByeByeBuilder Pro converts them too.',
						'byebyebuilder-builder-to-blocks-migrator'
					) }
					{ settings.proUrl && (
						<>
							{ ' ' }
							<ExternalLink href={ settings.proUrl }>
								{ __(
									'Get ByeByeBuilder Pro',
									'byebyebuilder-builder-to-blocks-migrator'
								) }
							</ExternalLink>
						</>
					) }
				</Notice>
			) }
			{ hasMultilingual && (
				<Notice status="info" isDismissible={ false }>
					{ sprintf(
						/* translators: %s: plugin names. */
						__(
							'Multilingual plugin active: %s. See the preview for what this means for translations.',
							'byebyebuilder-builder-to-blocks-migrator'
						),
						status.multilingual.join( ', ' )
					) }
				</Notice>
			) }
			<p>
				{ sprintf(
					/* translators: 1: WordPress version, 2: block markup version, 3: PHP version. */
					__(
						'WordPress %1$s (block markup for %2$s) · PHP %3$s',
						'byebyebuilder-builder-to-blocks-migrator'
					),
					status.wordpress,
					status.target_version,
					status.php
				) }
			</p>
		</StepCard>
	);
}
