/**
 * wp-scripts defaults. VStack, HStack and Heading are only exported under
 * __experimental names, and the plugin uses core components only, so exactly these are allowlisted.
 */
const defaultConfig = require( '@wordpress/scripts/config/eslint.config.cjs' );

module.exports = [
	...defaultConfig,
	{
		ignores: [
			'build/**',
			'vendor/**',
			'node_modules/**',
			'tools/**',
			'tests/**',
		],
	},
	{
		files: [ 'assets/src/**/*.js' ],
		rules: {
			// The WordPress.org slug.
			'@wordpress/i18n-text-domain': [
				'error',
				{
					allowedTextDomain:
						'byebyebuilder-builder-to-blocks-migrator',
				},
			],
			'@wordpress/no-unsafe-wp-apis': [
				'error',
				{
					'@wordpress/components': [
						'__experimentalHStack',
						'__experimentalVStack',
						'__experimentalHeading',
					],
				},
			],
		},
	},
];
