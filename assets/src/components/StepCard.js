/**
 * One wizard step: a Card with a numbered heading and Back/Next buttons (D25).
 */
import {
	Button,
	Card,
	CardBody,
	CardFooter,
	CardHeader,
	__experimentalHeading as Heading,
	__experimentalHStack as HStack,
	__experimentalVStack as VStack,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

export const STEP_COUNT = 7;

export default function StepCard( {
	number,
	title,
	children,
	onBack,
	onNext,
	nextLabel,
	nextDisabled = false,
	nextBusy = false,
	extraActions = null,
} ) {
	const hasBack = typeof onBack === 'function';
	const hasNext = typeof onNext === 'function';
	return (
		<Card>
			<CardHeader>
				<Heading level={ 2 }>
					{ sprintf(
						/* translators: 1: step number, 2: number of steps, 3: step title. */
						__( 'Step %1$d of %2$d: %3$s', 'byebyebuilder' ),
						number,
						STEP_COUNT,
						title
					) }
				</Heading>
			</CardHeader>
			<CardBody>
				<VStack spacing={ 4 }>{ children }</VStack>
			</CardBody>
			<CardFooter>
				<HStack justify="space-between">
					<div>
						{ hasBack && (
							<Button variant="secondary" onClick={ onBack }>
								{ __( 'Back', 'byebyebuilder' ) }
							</Button>
						) }
					</div>
					<HStack spacing={ 2 } expanded={ false }>
						{ extraActions }
						{ hasNext && (
							<Button
								variant="primary"
								onClick={ onNext }
								disabled={ nextDisabled || nextBusy }
								isBusy={ nextBusy }
								accessibleWhenDisabled
							>
								{ nextLabel || __( 'Next', 'byebyebuilder' ) }
							</Button>
						) }
					</HStack>
				</HStack>
			</CardFooter>
		</Card>
	);
}
