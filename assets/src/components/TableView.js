/**
 * DataViews in table layout over local data (filter, sort, search, paging).
 * Loaded on demand by Table.js: DataViews is most of the wizard's code.
 */
import { DataViews, filterSortAndPaginate } from '@wordpress/dataviews/wp';
import { useMemo, useState } from '@wordpress/element';

const NO_ACTIONS = [];

export default function TableView( {
	data,
	fields,
	initialView = {},
	actions = NO_ACTIONS,
	getItemId = ( item ) => String( item.id ),
	selection,
	onChangeSelection,
	isLoading = false,
	search = true,
} ) {
	const [ view, setView ] = useState( {
		type: 'table',
		page: 1,
		perPage: 20,
		search: '',
		filters: [],
		...initialView,
		fields: (
			initialView.fields || fields.map( ( field ) => field.id )
		).filter( ( id ) => id !== initialView.titleField ),
	} );
	const { data: shown, paginationInfo } = useMemo(
		() => filterSortAndPaginate( data, view, fields ),
		[ data, view, fields ]
	);
	return (
		<DataViews
			data={ shown }
			fields={ fields }
			view={ view }
			onChangeView={ setView }
			actions={ actions }
			paginationInfo={ paginationInfo }
			defaultLayouts={ { table: {} } }
			getItemId={ getItemId }
			selection={ selection }
			onChangeSelection={ onChangeSelection }
			isLoading={ isLoading }
			search={ search }
		/>
	);
}
