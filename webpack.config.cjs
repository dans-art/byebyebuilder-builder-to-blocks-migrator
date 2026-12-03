/**
 * wp-scripts defaults, except that DataViews' stylesheet is bundled instead of
 * being mapped to a script handle (no WordPress release ships wp-dataviews).
 */
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );
const DependencyExtractionWebpackPlugin = require( '@wordpress/dependency-extraction-webpack-plugin' );

const isBundled = ( request ) =>
	request.startsWith( '@wordpress/dataviews/build-style/' );

module.exports = {
	...defaultConfig,
	module: {
		...defaultConfig.module,
		rules: [
			...defaultConfig.module.rules,
			// The package declares "sideEffects": false, which would drop the CSS import.
			{
				test: /[\\/]@wordpress[\\/]dataviews[\\/]build-style[\\/]style\.css$/,
				sideEffects: true,
			},
		],
	},
	plugins: [
		...defaultConfig.plugins.filter(
			( plugin ) =>
				! ( plugin instanceof DependencyExtractionWebpackPlugin )
		),
		new DependencyExtractionWebpackPlugin( {
			requestToExternal: ( request ) =>
				isBundled( request ) ? false : undefined,
			requestToHandle: ( request ) =>
				isBundled( request ) ? false : undefined,
		} ),
	],
};
