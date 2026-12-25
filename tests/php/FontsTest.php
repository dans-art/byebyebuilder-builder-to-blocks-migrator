<?php
/**
 * Fonts used by a site and font files on it (D42, D93).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\Fonts\AvadaFonts;
use ByeByeBuilder\Fonts\ElementorFonts;
use ByeByeBuilder\Fonts\FontInstaller;
use ByeByeBuilder\Fonts\FontUsage;
use ByeByeBuilder\Fonts\LocalFonts;
use PHPUnit\Framework\TestCase;

final class FontsTest extends TestCase {

	private const FACES = array(
		array(
			'weight' => '300',
			'style'  => 'normal',
		),
		array(
			'weight' => '400',
			'style'  => 'normal',
		),
		array(
			'weight' => '600',
			'style'  => 'normal',
		),
		array(
			'weight' => '700',
			'style'  => 'normal',
		),
		array(
			'weight' => '400',
			'style'  => 'italic',
		),
		array(
			'weight' => '700',
			'style'  => 'italic',
		),
	);

	private static function weights( FontUsage $usage, string $family ): array {
		return array_map( static fn( array $face ): string => $face['weight'] . $face['style'][0], $usage->needed( $family, self::FACES ) );
	}

	public function test_elementor_controls_atomic_styles_and_variables(): void {
		$usage = new FontUsage();
		ElementorFonts::collect(
			array(
				'system_typography' => array( array( 'typography_font_family' => 'Prata' ) ),
				'elements'          => array(
					array(
						'settings' => array(
							'title_font_family'      => 'Open Sans',
							'title_font_weight'      => '300',
							'typography_font_weight' => '600',
						),
					),
					array(
						'props' => array(
							'font-family' => array(
								'$$type' => 'string',
								'value'  => 'Poppins',
							),
							'font-weight' => array(
								'$$type' => 'string',
								'value'  => '500',
							),
						),
					),
				),
				'variables'         => array(
					'a' => array(
						'type'  => 'global-font-variable',
						'value' => 'Lora',
					),
				),
			),
			$usage
		);
		$this->assertSame( array( 'Prata', 'Open Sans', 'Poppins', 'Lora' ), $usage->families() );
		// 300 belongs to Open Sans only, the loose 600 to every font.
		$this->assertSame( array( '300n', '400n', '600n', '700n', '400i' ), self::weights( $usage, 'Open Sans' ) );
		$this->assertSame( array( '400n', '600n', '700n', '400i' ), self::weights( $usage, 'Prata' ) );
	}

	public function test_avada_options_and_shortcodes(): void {
		$usage = new FontUsage();
		AvadaFonts::collect_options(
			array(
				'typography_sets' => array(
					'typography1' => array(
						'font-family' => 'Nixie One',
						'variant'     => '700italic',
					),
				),
				'h1_typography'   => array( 'font-family' => 'var(--awb-typography1-font-family)' ),
				'nav_typography'  => array(
					'font-family' => '',
					'font-weight' => '600',
				),
			),
			$usage
		);
		AvadaFonts::collect_content( '[fusion_title fusion_font_variant_title_font="300" fusion_font_family_title_font="Lato" size="1"]x[/fusion_title]', $usage );
		$this->assertSame( array( 'Nixie One', 'Lato' ), $usage->families() );
		$this->assertContains( '700i', self::weights( $usage, 'Nixie One' ) );
		$this->assertContains( '300n', self::weights( $usage, 'Lato' ) );
		$this->assertNotContains( '300n', self::weights( $usage, 'Nixie One' ) );
	}

	public function test_all_faces_when_no_wanted_weight_exists(): void {
		$usage = new FontUsage();
		$usage->add( 'Thin Only' );
		$faces = array(
			array(
				'weight' => '100',
				'style'  => 'normal',
			),
		);
		$this->assertSame( $faces, $usage->needed( 'Thin Only', $faces ) );
	}

	public function test_only_fonts_without_any_source_need_the_download(): void {
		$theme = wp_get_theme( 'twentytwentyfive' );
		if ( ! $theme->exists() ) {
			$this->markTestSkipped( 'Twenty Twenty-Five is not installed.' );
		}
		$usage = new FontUsage();
		foreach ( array( 'Manrope', 'Arial', 'Bbb Local Sans', 'Bbb Remote Sans' ) as $family ) {
			$usage->add( $family, '400' );
		}
		$local = array(
			'bbb local sans' => array(
				array(
					'weight' => '400',
					'style'  => 'normal',
					'file'   => '/tmp/bbb-local-sans.woff2',
					'range'  => '',
				),
			),
		);
		$installer = new FontInstaller( $theme, $usage, $local, null, 0 );
		// Manrope: the theme has it; Arial: every device has it; Bbb Local Sans: the builder keeps its files.
		$this->assertSame( array( 'Bbb Remote Sans' ), $installer->downloads() );
	}

	public function test_generic_names_are_no_fonts(): void {
		$usage = new FontUsage();
		$usage->add( 'sans-serif' );
		$usage->add( 'inherit' );
		$usage->add( '' );
		$this->assertSame( array(), $usage->families() );
	}

	public function test_local_css_joins_variable_weights_and_skips_missing_files(): void {
		$dir = sys_get_temp_dir() . '/bbb-fonts-' . uniqid();
		mkdir( $dir );
		touch( $dir . '/roboto.woff2' );
		$rule  = "@font-face {\n font-family: 'Roboto';\n font-style: normal;\n font-weight: %d;\n src: url(https://old.example/x/%s.woff2) format('woff2');\n unicode-range: U+0000-00FF;\n}";
		$fonts = LocalFonts::from_css( array( sprintf( $rule, 100, 'roboto' ) . sprintf( $rule, 900, 'roboto' ) . sprintf( $rule, 400, 'missing' ) ), $dir );
		unlink( $dir . '/roboto.woff2' );
		rmdir( $dir );
		$this->assertSame(
			array(
				'roboto' => array(
					array(
						'weight' => '100 900',
						'style'  => 'normal',
						'file'   => $dir . '/roboto.woff2',
						'range'  => 'U+0000-00FF',
					),
				),
			),
			$fonts
		);
	}
}
