<?php
/**
 * PHP serializer output equals the stored snapshots that passed the parity gate.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\Blocks\Block;
use ByeByeBuilder\Blocks\Factory;
use ByeByeBuilder\Blocks\Serializer;
use ByeByeBuilder\Capabilities\Capabilities;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SerializerSnapshotTest extends TestCase {

	/**
	 * @return array<string, array{string}>
	 */
	public static function branches(): array {
		$out = array();
		foreach ( glob( dirname( __DIR__ ) . '/fixtures/snapshots/blocks-*.json' ) as $file ) {
			$branch         = substr( basename( $file, '.json' ), 7 );
			$out[ $branch ] = array( $branch );
		}
		return $out;
	}

	#[DataProvider( 'branches' )]
	public function test_snapshots_match( string $branch ): void {
		$fixtures = require dirname( __DIR__ ) . '/fixtures/blocks/fixtures.php';
		$stored   = json_decode( (string) file_get_contents( dirname( __DIR__ ) . "/fixtures/snapshots/blocks-{$branch}.json" ), true );
		$factory  = new Factory( Capabilities::for_site( $branch ) );
		$this->assertGreaterThanOrEqual( 60, count( $stored ) );
		foreach ( $stored as $id => $expected ) {
			$blocks = array_map( fn( array $spec ): Block => $this->build( $factory, $spec ), $fixtures[ $id ]['blocks'] );
			$markup = Serializer::serialize( $blocks );
			$this->assertSame( $expected, $markup, "{$branch} {$id}" );
			$this->assertSame( array(), Serializer::round_trip_errors( $markup, $blocks ), "{$branch} {$id} round trip" );
		}
	}

	/**
	 * @param array<int, mixed> $spec [ name, attrs, inner ].
	 */
	private function build( Factory $factory, array $spec ): Block {
		$inner = array_map( fn( array $child ): Block => $this->build( $factory, $child ), $spec[2] ?? array() );
		return $factory->make( $spec[0], $spec[1] ?? array(), $inner );
	}
}
