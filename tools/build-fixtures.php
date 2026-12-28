<?php
/**
 * Builds the serializer snapshots per WordPress branch.
 *
 * Run inside the test site:  wp eval-file tools/build-fixtures.php [check]
 * - default: writes tests/fixtures/snapshots/blocks-<branch>.json
 * - check:   compares the current PHP output with the stored snapshots (exit 1 on drift)
 *
 * Dev tooling only, never shipped.
 *
 * @package ByeByeBuilder
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- Dev CLI script writing into the repository.

use ByeByeBuilder\Blocks\Block;
use ByeByeBuilder\Blocks\Factory;
use ByeByeBuilder\Blocks\Serializer;
use ByeByeBuilder\Capabilities\Capabilities;

/**
 * Builds a block from a fixture spec.
 *
 * @param Factory           $factory Factory.
 * @param array<int, mixed> $spec    [ name, attrs, inner ].
 */
function byebyebuilder_fixture_block( Factory $factory, array $spec ): Block {
	$inner = array_map( static fn( array $child ): Block => byebyebuilder_fixture_block( $factory, $child ), $spec[2] ?? array() );
	return $factory->make( $spec[0], $spec[1] ?? array(), $inner );
}

/**
 * Whether the target has every capability a fixture requires.
 *
 * @param Capabilities       $caps         Target.
 * @param array<int, string> $requirements 'block:core/x' or 'feature:y'; a leading '!' negates.
 */
function byebyebuilder_fixture_supported( Capabilities $caps, array $requirements ): bool {
	foreach ( $requirements as $key ) {
		$negated         = str_starts_with( $key, '!' );
		[ $kind, $name ] = explode( ':', ltrim( $key, '!' ), 2 );
		$available       = 'block' === $kind ? $caps->has_block( $name ) : $caps->has_feature( $name );
		if ( $available === $negated ) {
			return false;
		}
	}
	return true;
}

/**
 * Builds or checks all snapshots. Returns false on drift or round-trip errors.
 *
 * @param bool $check Compare instead of write.
 */
function byebyebuilder_build_fixtures( bool $check ): bool {
	$root     = dirname( __DIR__ );
	$fixtures = require $root . '/tests/fixtures/blocks/fixtures.php';
	$ok       = true;
	foreach ( array( '6.6', '6.7', '6.8', '6.9', '7.0', '7.1', '7.2' ) as $branch ) {
		$caps    = Capabilities::for_site( $branch );
		$factory = new Factory( $caps );
		$out     = array();
		foreach ( $fixtures as $fixture_id => $fixture ) {
			$supported = byebyebuilder_fixture_supported( $caps, $fixture['requires'] ?? array() );
			if ( ! $supported ) {
				continue;
			}
			$blocks     = array_map( static fn( array $spec ): Block => byebyebuilder_fixture_block( $factory, $spec ), $fixture['blocks'] );
			$markup     = Serializer::serialize( $blocks );
			$round_trip = Serializer::round_trip_errors( $markup, $blocks );
			if ( array() !== $round_trip ) {
				$ok = false;
				WP_CLI::warning( "{$branch} {$fixture_id}: " . implode( '; ', $round_trip ) );
			}
			$out[ $fixture_id ] = $markup;
		}
		$file = "{$root}/tests/fixtures/snapshots/blocks-{$branch}.json";
		$json = wp_json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n";
		if ( $check ) {
			$stored = file_exists( $file ) ? (string) file_get_contents( $file ) : '';
			if ( $stored !== $json ) {
				$ok = false;
				WP_CLI::warning( "{$branch}: snapshot drift. Run `composer fixtures` and `npm run parity`." );
			}
			continue;
		}
		file_put_contents( $file, $json );
		WP_CLI::log( sprintf( '%s: %d fixtures → %s', $branch, count( $out ), basename( $file ) ) );
	}
	return $ok;
}

if ( ! class_exists( Factory::class ) ) {
	WP_CLI::error( 'ByeByeBuilder is not active on this site.' );
}
$byebyebuilder_check = in_array( 'check', $args ?? array(), true );
if ( ! byebyebuilder_build_fixtures( $byebyebuilder_check ) ) {
	WP_CLI::error( 'Fixture build failed.' );
}
WP_CLI::success( $byebyebuilder_check ? 'Snapshots match the PHP output.' : 'Snapshots written.' );
