/**
 * A table of local data. DataViews and the packages it brings along are
 * loaded the first time a table is shown, so the wizard starts with a small
 * script (§14).
 */
import { Suspense, lazy } from '@wordpress/element';
import { Spinner } from '@wordpress/components';

const TableView = lazy(
	() => import( /* webpackChunkName: "table" */ './TableView.js' )
);

export default function Table( props ) {
	return (
		<Suspense fallback={ <Spinner /> }>
			<TableView { ...props } />
		</Suspense>
	);
}
