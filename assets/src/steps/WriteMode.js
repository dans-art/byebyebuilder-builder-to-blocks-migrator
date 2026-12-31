/**
 * Write mode and custom CSS, then start the run.
 */
import { Notice, RadioControl, ToggleControl } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { errorMessage, post } from '../api.js';
import StepCard from '../components/StepCard.js';

export default function WriteMode( {
	status,
	count,
	mode,
	setMode,
	customCss,
	setCustomCss,
	downloadFonts,
	setDownloadFonts,
	themeCss,
	setThemeCss,
	fontDownloads,
	onStart,
	onBack,
} ) {
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ skipped, setSkipped ] = useState( [] );
	const canMigrate = status.custom_css;
	const cssMode = canMigrate ? customCss : 'report';
	// Only when the scan found fonts that need it; scans from before the check have no list.
	const hasFontList = Array.isArray( fontDownloads );
	const showsFontSwitch = ! hasFontList || fontDownloads.length > 0;
	const fontHelp = hasFontList
		? sprintf(
				/* translators: %s: font names. */
				__(
					'Your pages use fonts this site does not have yet: %s. They are downloaded once from Google and stored on this site, so visitors no longer load them from Google. When off, these fonts are left out. If you are unsure, tick it.',
					'byebyebuilder-builder-to-blocks-migrator'
				),
				fontDownloads.join( ', ' )
			)
		: __(
				'Recommended if your builder uses Google Fonts. Fonts your new theme lacks are downloaded once from Google and stored on this site, so visitors no longer load them from Google. When off, only fonts already on this site are used. If your pages use no Google Fonts, nothing is downloaded, so if you are unsure, tick it.',
				'byebyebuilder-builder-to-blocks-migrator'
			);

	const start = async () => {
		setBusy( true );
		setError( '' );
		try {
			const created = await onStart( cssMode );
			setSkipped( created.skipped || [] );
		} catch ( failure ) {
			setError( errorMessage( failure ) );
			setSkipped( ( failure.data && failure.data.skipped ) || [] );
		}
		setBusy( false );
	};

	return (
		<StepCard
			onBack={ onBack }
			onNext={ start }
			nextBusy={ busy }
			nextLabel={ sprintf(
				/* translators: %d: number of posts. */
				_n(
					'Convert %d post',
					'Convert %d posts',
					count,
					'byebyebuilder-builder-to-blocks-migrator'
				),
				count
			) }
		>
			<RadioControl
				label={ __(
					'How to write the blocks',
					'byebyebuilder-builder-to-blocks-migrator'
				) }
				selected={ mode }
				onChange={ setMode }
				options={ [
					{
						value: 'overwrite',
						label: __(
							'Overwrite the original',
							'byebyebuilder-builder-to-blocks-migrator'
						),
						description: __(
							'A snapshot of each post is kept, so you can restore it from the review step.',
							'byebyebuilder-builder-to-blocks-migrator'
						),
					},
					{
						value: 'copy',
						label: __(
							'Create a second page',
							'byebyebuilder-builder-to-blocks-migrator'
						),
						description: __(
							'Creates a draft “(Blocks)” copy and leaves the original untouched. Apply the copy to the original after review.',
							'byebyebuilder-builder-to-blocks-migrator'
						),
					},
				] }
			/>
			<RadioControl
				label={ __(
					'Custom CSS',
					'byebyebuilder-builder-to-blocks-migrator'
				) }
				selected={ cssMode }
				onChange={ setCustomCss }
				options={ [
					{
						value: 'migrate',
						label: __(
							'Migrate to block custom CSS',
							'byebyebuilder-builder-to-blocks-migrator'
						),
						description: canMigrate
							? __(
									'Element and page CSS move onto the blocks.',
									'byebyebuilder-builder-to-blocks-migrator'
								)
							: __(
									'Needs WordPress 7.0 or later.',
									'byebyebuilder-builder-to-blocks-migrator'
								),
						disabled: ! canMigrate,
					},
					{
						value: 'report',
						label: __(
							'Report only',
							'byebyebuilder-builder-to-blocks-migrator'
						),
						description: __(
							'Custom CSS is listed in the report and not written.',
							'byebyebuilder-builder-to-blocks-migrator'
						),
					},
				] }
			/>
			{ status.edit_css && (
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __(
						'Keep the old theme’s CSS',
						'byebyebuilder-builder-to-blocks-migrator'
					) }
					help={ __(
						'When the theme changes, CSS rules already on your site (old theme, its Additional CSS and the builder’s site-wide custom CSS) for classes used in the converted content go to the new theme’s Additional CSS, where you can edit it in the Site Editor.',
						'byebyebuilder-builder-to-blocks-migrator'
					) }
					checked={ themeCss }
					onChange={ setThemeCss }
				/>
			) }
			{ showsFontSwitch && (
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __(
						'Download missing Google Fonts',
						'byebyebuilder-builder-to-blocks-migrator'
					) }
					help={ fontHelp }
					checked={ downloadFonts }
					onChange={ setDownloadFonts }
				/>
			) }
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			{ skipped.length > 0 && (
				<Notice status="warning" isDismissible={ false }>
					<ul>
						{ skipped.map( ( row ) => (
							<li
								key={ row.post_id }
							>{ `${ row.title || '#' + row.post_id }: ${ row.message }` }</li>
						) ) }
					</ul>
				</Notice>
			) }
		</StepCard>
	);
}

/**
 * Starts a convert run.
 *
 * @param {Object} options Run options.
 * @return {Promise<Object>} Created run.
 */
export const startRun = ( options ) =>
	post( '/runs', { type: 'convert', ...options } );
