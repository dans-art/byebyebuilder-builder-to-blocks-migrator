/**
 * One wizard step: a Card with the step indicator and Back/Next buttons.
 */
import {
	Button,
	Card,
	CardBody,
	CardFooter,
	CardHeader,
	__experimentalHStack as HStack,
	__experimentalVStack as VStack,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import StepIntro from './StepIntro.js';
import Steps from './Steps.js';

export default function StepCard( {
	children,
	onBack,
	onNext,
	nextLabel,
	nextDisabled = false,
	nextBusy = false,
	extraActions = null,
	footerNote = null,
} ) {
	const hasBack = typeof onBack === 'function';
	const hasNext = typeof onNext === 'function';
	return (
		<Card className="byebyebuilder-card">
			<CardHeader>
				<Steps />
			</CardHeader>
			<CardBody>
				<VStack spacing={ 4 }>
					<StepIntro />
					{ children }
					{ footerNote }
				</VStack>
			</CardBody>
			<CardFooter>
				<HStack justify="space-between">
					<div>
						{ hasBack && (
							<Button
								__next40pxDefaultSize
								variant="secondary"
								onClick={ onBack }
							>
								{ __(
									'Back',
									'byebyebuilder-builder-to-blocks-migrator'
								) }
							</Button>
						) }
					</div>
					<HStack spacing={ 2 } expanded={ false }>
						{ extraActions }
						{ hasNext && (
							<Button
								__next40pxDefaultSize
								variant="primary"
								onClick={ onNext }
								disabled={ nextDisabled || nextBusy }
								isBusy={ nextBusy }
								accessibleWhenDisabled
							>
								{ nextLabel ||
									__(
										'Continue',
										'byebyebuilder-builder-to-blocks-migrator'
									) }
							</Button>
						) }
					</HStack>
				</HStack>
			</CardFooter>
		</Card>
	);
}
