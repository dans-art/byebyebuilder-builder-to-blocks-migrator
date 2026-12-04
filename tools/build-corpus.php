<?php
/**
 * Converts every builder document on this site (nothing is written to the
 * site) and stores the markup per target branch for the corpus gate:
 *
 *   wp eval-file tools/build-corpus.php [branch…] --user=<admin>
 *   npm run parity -- --corpus=.cache/corpus/<site>-7.1.json --branch=7.1
 *
 * Dev tooling only, never shipped.
 *
 * @package ByeByeBuilder
 */


use ByeByeBuilder\Convert\Converter;
use ByeByeBuilder\Detect\Detector;
use ByeByeBuilder\Theme\ThemeConverter;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the corpus files.
 *
 * @param array<int, string> $branches Target branches.
 */
function byebyebuilder_build_corpus( array $branches ): void {
	$root = dirname( __DIR__ ) . '/.cache/corpus';
	wp_mkdir_p( $root );
	$site     = sanitize_title( basename( untrailingslashit( ABSPATH ) ) );
	$adapters = ( new Detector() )->adapters();
	foreach ( $branches as $branch ) {
		$corpus = array();
		$failed = 0;
		foreach ( $adapters as $adapter ) {
			$converter  = Converter::create( $adapter, 'twentytwentyfive', true, array(), $branch );
			$post_types = array_merge( get_post_types( array( 'public' => true ) ), $adapter->template_post_types() );
			$ids        = get_posts(
				array(
					'post_type'   => $post_types,
					'post_status' => 'any',
					'numberposts' => -1,
					'fields'      => 'ids',
				)
			);
			foreach ( $ids as $id ) {
				$post = get_post( $id );
				if ( ! $post instanceof WP_Post || null === $adapter->detect( $post ) ) {
					continue;
				}
				try {
					$result = $converter->convert( $adapter->parse( $post ), $post );
				} catch ( \Throwable $error ) {
					++$failed;
					WP_CLI::warning( sprintf( '%d: %s', $post->ID, $error->getMessage() ) );
					continue;
				}
				if ( ! $result->is_valid() ) {
					++$failed;
					WP_CLI::warning( sprintf( '%d round trip: %s', $post->ID, implode( '; ', array_slice( $result->errors, 0, 3 ) ) ) );
				}
				$corpus[ $adapter->id() . '-' . $post->post_type . '-' . $post->ID ] = $result->markup;
			}
		}
		$theme = new ThemeConverter( $adapters, 0, 'twentytwentyfive', true, array(), $branch );
		$built = $theme->build( $theme->plan() );
		foreach ( array( 'parts' => 'template-part', 'templates' => 'template' ) as $group => $label ) {
			foreach ( $built[ $group ] as $slug => $object ) {
				if ( array() !== $object['errors'] ) {
					++$failed;
					WP_CLI::warning( sprintf( '%s %s: %s', $label, $slug, implode( '; ', array_slice( $object['errors'], 0, 3 ) ) ) );
				}
				$corpus[ $label . '-' . $slug ] = $object['markup'];
			}
		}
		$file = $root . '/' . $site . '-' . $branch . '.json';
		file_put_contents( $file, (string) wp_json_encode( $corpus, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Dev tool.
		WP_CLI::log( sprintf( '%s: %d documents, %d failed → %s', $branch, count( $corpus ), $failed, $file ) );
	}
}

byebyebuilder_build_corpus( array() !== $args ? $args : array( '6.6', '7.1' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- wp eval-file passes $args.
