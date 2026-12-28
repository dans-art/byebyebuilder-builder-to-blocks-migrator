<?php
/**
 * Avada maps without the builder's map script.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Avada;

defined( 'ABSPATH' ) || exit;

/**
 * Avada's OpenStreetMap element draws its map with Leaflet, which goes with
 * the builder. It becomes OpenStreetMap's own embedded map (an iframe, no
 * script on the site): fitted to the markers like Avada (or at the element's
 * zoom when fitting is off), with the first marker shown.
 */
final class AvadaMaps {

	/**
	 * Width the map area is assumed to have when the zoom becomes a bounding box.
	 */
	private const ASSUMED_WIDTH = 600;

	/**
	 * Share of the map area the box covers, so the embedded map fits it at
	 * the element's zoom instead of rounding down to the next level.
	 */
	private const FIT = 0.8;

	/**
	 * Leaflet's default maximum zoom.
	 */
	private const MAX_ZOOM = 18;

	/**
	 * Props of a raw_html node for a Google map. Google's embedded map, as
	 * wide and high as the element. Where the site asks visitors before it
	 * loads Google Maps (Avada's privacy embeds), nothing is loaded from
	 * Google: a box as large as the map links to it instead.
	 *
	 * @param array<string, string> $atts    Element attributes.
	 * @param AvadaOptions          $options Global Options.
	 * @return array<string, mixed>
	 */
	public static function google( array $atts, AvadaOptions $options ): array {
		$address = trim( (string) strtok( (string) ( $atts['address'] ?? '' ), '|' ) );
		if ( '' === $address ) {
			return array( 'html' => '' );
		}
		$height = self::css_size( (string) ( $atts['height'] ?? '' ), '300px' );
		$width  = self::css_size( (string) ( $atts['width'] ?? '' ), '100%' );
		$zoom   = (int) ( $atts['zoom'] ?? 14 );
		$box    = 'display:block;width:100%;max-width:' . $width . ';height:' . $height . ';border:0';
		$asks   = $options->is_on( 'privacy_embeds' ) && $options->lists( 'privacy_embed_types', 'gmaps' );
		$link   = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $address );
		if ( $asks ) {
			$background = $options->resolve( $options->value( 'privacy_bg_color' ) );
			$color      = $options->resolve( $options->value( 'privacy_color' ) );
			$look       = 'display:flex;flex-direction:column;align-items:center;justify-content:center;gap:1em;box-sizing:border-box;padding:20px;text-align:center;width:100%;max-width:' . $width . ';min-height:' . $height
				. ( '' !== $background ? ';background:' . $background : '' ) . ( '' !== $color ? ';color:' . $color : '' );
			return array(
				'html' => sprintf(
					'<div style="%1$s"><p style="margin:0">%2$s</p><p style="margin:0"><a href="%3$s" style="color:inherit">%4$s</a></p></div>',
					esc_attr( $look ),
					esc_html__( 'For privacy reasons, Google Maps is not loaded here.', 'byebyebuilder-builder-to-blocks-migrator' ),
					esc_url( $link ),
					esc_html__( 'Open the map on Google Maps', 'byebyebuilder-builder-to-blocks-migrator' )
				),
			);
		}
		$source = 'https://maps.google.com/maps?q=' . rawurlencode( $address ) . '&t=m&z=' . ( $zoom > 0 ? $zoom : 14 ) . '&output=embed&iwloc=near';
		return array(
			'html' => sprintf( '<iframe loading="lazy" src="%1$s" title="%2$s" style="%3$s"></iframe>', esc_url( $source ), esc_attr( $address ), esc_attr( $box ) ),
		);
	}

	/**
	 * A size with its unit (a bare number is in px).
	 *
	 * @param string $size     Size.
	 * @param string $fallback Size where none is set.
	 */
	private static function css_size( string $size, string $fallback ): string {
		$size = trim( $size );
		if ( '' === $size ) {
			return $fallback;
		}
		return is_numeric( $size ) ? $size . 'px' : $size;
	}

	/**
	 * Props of a raw_html node for an OpenStreetMap element.
	 *
	 * @param array<string, string>            $atts    Element attributes.
	 * @param array<int, array<string, mixed>> $markers Child elements (fusion_openstreetmap_marker).
	 * @return array<string, mixed>
	 */
	public static function openstreetmap( array $atts, array $markers ): array {
		$points = array();
		foreach ( $markers as $marker ) {
			$marker_atts = (array) ( $marker['atts'] ?? array() );
			$latitude    = (string) ( $marker_atts['latitude'] ?? '' );
			$longitude   = (string) ( $marker_atts['longitude'] ?? '' );
			$is_point    = is_numeric( $latitude ) && is_numeric( $longitude );
			if ( $is_point ) {
				$points[] = array(
					'lat'   => (float) $latitude,
					'lon'   => (float) $longitude,
					'title' => (string) ( $marker_atts['title'] ?? '' ),
				);
			}
		}
		if ( array() === $points ) {
			return array( 'html' => '' );
		}
		$height = trim( (string) ( $atts['height'] ?? '' ) );
		$height = '' !== $height ? $height : '300px';
		$height = is_numeric( $height ) ? $height . 'px' : $height;
		// Fit to the markers (Avada's default): Leaflet zooms in as far as the
		// markers allow, to its maximum zoom (18) for a single marker.
		$fits  = 'no' !== ( $atts['fitbounds'] ?? 'yes' );
		$zoom  = $fits ? self::MAX_ZOOM : (int) ( $atts['zoom'] ?? 14 );
		$box   = self::bounding_box( $points, max( 1, min( 19, $zoom ) ), (float) $height );
		$first = $points[0];
		$url   = add_query_arg(
			array(
				'bbox'   => implode( ',', array_map( static fn( float $value ): string => (string) round( $value, 6 ), $box ) ),
				'layer'  => 'mapnik',
				'marker' => round( $first['lat'], 6 ) . ',' . round( $first['lon'], 6 ),
			),
			'https://www.openstreetmap.org/export/embed.html'
		);
		$title = '' !== $first['title'] ? $first['title'] : __( 'Map', 'byebyebuilder-builder-to-blocks-migrator' );
		$html  = sprintf(
			'<iframe class="bbb-map" title="%1$s" src="%2$s" style="border:0;width:100%%;height:%3$s" loading="lazy"></iframe>',
			esc_attr( $title ),
			esc_url( $url ),
			esc_attr( $height )
		);
		$props = array( 'html' => $html );
		if ( count( $points ) > 1 ) {
			$props['note'] = 'map: only the first marker is shown';
		}
		return $props;
	}

	/**
	 * Bounding box (min lon, min lat, max lon, max lat) around the markers at a zoom level.
	 *
	 * @param array<int, array{lat: float, lon: float, title: string}> $points Markers.
	 * @param int                                                      $zoom   Zoom level.
	 * @param float                                                    $height Map height in px (0 when not in px).
	 * @return array{0: float, 1: float, 2: float, 3: float}
	 */
	private static function bounding_box( array $points, int $zoom, float $height ): array {
		$latitudes  = array_column( $points, 'lat' );
		$longitudes = array_column( $points, 'lon' );
		$center_lat = ( min( $latitudes ) + max( $latitudes ) ) / 2;
		$center_lon = ( min( $longitudes ) + max( $longitudes ) ) / 2;
		$per_pixel  = 360 / ( 256 * 2 ** $zoom ) * self::FIT;
		$half_lon   = max( $per_pixel * self::ASSUMED_WIDTH / 2, ( max( $longitudes ) - min( $longitudes ) ) / 2 );
		$half_lat   = max( $per_pixel * ( $height > 0 ? $height : 300 ) / 2 * cos( deg2rad( $center_lat ) ), ( max( $latitudes ) - min( $latitudes ) ) / 2 );
		return array( $center_lon - $half_lon, $center_lat - $half_lat, $center_lon + $half_lon, $center_lat + $half_lat );
	}
}
