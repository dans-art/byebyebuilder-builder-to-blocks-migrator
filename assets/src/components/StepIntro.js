/**
 * Plain-language explanation at the top of every step (D69): what the step
 * does, and what to know before going on. Texts depend on the wizard mode.
 */
import { useContext } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { WizardContext } from './wizard.js';

/**
 * Lead sentence and notes of a step.
 *
 * @param {string} step Step ID.
 * @param {string} mode Wizard mode: convert, removal or cleanup.
 * @return {{lead: string, notes: string[]}|null} Texts, or null for none.
 */
const introFor = ( step, mode ) => {
	const isCleanup = mode === 'cleanup';
	const isRemoval = mode === 'removal';
	switch ( step ) {
		case 'status':
			return {
				lead: __(
					'First, a look at this site: the WordPress version, the builders and themes, and how much builder content there is.',
					'byebyebuilder'
				),
				notes: [
					__( 'Nothing is changed in this step.', 'byebyebuilder' ),
					__(
						'Warnings tell you what would work better after an update. You can still go on.',
						'byebyebuilder'
					),
				],
			};
		case 'mode':
			return {
				lead: __(
					'Choose how far to go. You can start small: convert first, and remove the builder later.',
					'byebyebuilder'
				),
				notes: [
					__(
						'Convert only and Complete removal keep a snapshot of every page, so you can restore it.',
						'byebyebuilder'
					),
					__(
						'Cleanup is for sites that no longer use the builder: it only deletes what the builder left behind.',
						'byebyebuilder'
					),
				],
			};
		case 'theme':
			return {
				lead: isRemoval
					? __(
							'The block theme your site will use after the builder is gone. It is activated later, in the “Switch theme” step.',
							'byebyebuilder'
						)
					: __(
							'The block theme the converted pages are made for. It is not activated; you switch themes yourself when you are ready.',
							'byebyebuilder'
						),
				notes: [
					__(
						'The builder’s colors and fonts are matched to the colors and fonts of this theme.',
						'byebyebuilder'
					),
					__(
						'Headers, footers and other builder templates become templates of this theme.',
						'byebyebuilder'
					),
				],
			};
		case 'preview':
			if ( isCleanup ) {
				return {
					lead: __(
						'A list of everything the builder left behind, before anything is deleted.',
						'byebyebuilder'
					),
					notes: [
						__(
							'Settings, post data, templates, database tables and files in the uploads folder.',
							'byebyebuilder'
						),
						__(
							'Deleting is permanent: afterwards, pages can no longer be restored to the builder version. Make a backup first.',
							'byebyebuilder'
						),
					],
				};
			}
			return {
				lead: __(
					'Pick the content to convert, then scan it to see the result before anything is saved.',
					'byebyebuilder'
				),
				notes: [
					__(
						'The scan only converts in memory. Your pages do not change yet.',
						'byebyebuilder'
					),
					__(
						'Each page shows how well it converts and why something is only partly converted. Open the preview to compare.',
						'byebyebuilder'
					),
					__(
						'Untick pages you want to leave as they are.',
						'byebyebuilder'
					),
				],
			};
		case 'write':
			return {
				lead: __(
					'Choose how the new blocks are saved.',
					'byebyebuilder'
				),
				notes: [
					__(
						'Overwrite: the page keeps its address and links. The builder version is kept as a snapshot.',
						'byebyebuilder'
					),
					__(
						'Second page: a draft copy gets the blocks and the original stays as it is, until you apply the copy.',
						'byebyebuilder'
					),
				],
			};
		case 'run':
			if ( isCleanup ) {
				return {
					lead: __(
						'The builder data from the list is deleted now, in small batches in the background.',
						'byebyebuilder'
					),
					notes: [
						__(
							'You can close this tab. The run goes on, and this screen opens again when you come back.',
							'byebyebuilder'
						),
					],
				};
			}
			return {
				lead: __(
					'The pages are converted now, in small batches in the background.',
					'byebyebuilder'
				),
				notes: [
					__(
						'You can close this tab. The run goes on, and this screen opens again when you come back.',
						'byebyebuilder'
					),
					__(
						'A snapshot of each page is saved before it changes.',
						'byebyebuilder'
					),
				],
			};
		case 'review':
			return {
				lead: __(
					'Check the converted pages before you go on.',
					'byebyebuilder'
				),
				notes: [
					__(
						'Open each page and compare it with how it looked before.',
						'byebyebuilder'
					),
					__(
						'Something wrong? Restore one page or the whole run, and the builder version comes back.',
						'byebyebuilder'
					),
					...( isRemoval
						? [
								__(
									'When you are happy with the result, continue to remove the builder.',
									'byebyebuilder'
								),
							]
						: [] ),
				],
			};
		case 'freeze':
			return {
				lead: __(
					'Anything that is still built with the builder is saved as plain HTML, so it keeps working when the builder is switched off.',
					'byebyebuilder'
				),
				notes: [
					__(
						'Why: without the builder, pages that were not converted show a broken layout or raw codes like [fusion_builder_container].',
						'byebyebuilder'
					),
					__(
						'Pages still built with the builder become one “Custom HTML” block. They look the same, but you can no longer edit them visually.',
						'byebyebuilder'
					),
					__(
						'Builder codes inside other content are replaced by their HTML. Everything else stays as it is, and codes of other plugins (forms, events) keep working.',
						'byebyebuilder'
					),
					__(
						'This needs the builder to be active, so it comes before the theme switch. Each page gets a snapshot first.',
						'byebyebuilder'
					),
				],
			};
		case 'finalise':
			return {
				lead: __(
					'The new theme is activated and the builder plugins are switched off.',
					'byebyebuilder'
				),
				notes: [
					__(
						'Nothing is deleted yet: you can switch the plugins back on under Plugins.',
						'byebyebuilder'
					),
					__(
						'Afterwards, converted pages are checked for builder codes that would show as plain text.',
						'byebyebuilder'
					),
				],
			};
		case 'cleanup':
			return {
				lead: __(
					'The last step: everything the builder left in the database and the uploads folder is deleted.',
					'byebyebuilder'
				),
				notes: [
					__(
						'You see the full list first. Deleting starts only after you type the domain name.',
						'byebyebuilder'
					),
					__(
						'Afterwards the snapshots of builder pages and the builder theme’s settings are gone, so nothing can be restored.',
						'byebyebuilder'
					),
					__(
						'Then ByeByeBuilder is not needed any more either. You can delete it.',
						'byebyebuilder'
					),
				],
			};
		default:
			return null;
	}
};

export default function StepIntro() {
	const { steps, current, mode } = useContext( WizardContext );
	const step = steps.find( ( item ) => item.id === current );
	// Steps added by extensions bring their own explanation.
	const intro = step && step.intro ? step.intro : introFor( current, mode );
	if ( ! intro ) {
		return null;
	}
	return (
		<div className="byebyebuilder-intro">
			<p className="byebyebuilder-intro__lead">{ intro.lead }</p>
			{ Array.isArray( intro.notes ) && intro.notes.length > 0 && (
				<ul className="byebyebuilder-intro__notes">
					{ intro.notes.map( ( note ) => (
						<li key={ note }>{ note }</li>
					) ) }
				</ul>
			) }
		</div>
	);
}
