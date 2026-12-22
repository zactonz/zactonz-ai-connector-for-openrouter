<?php
/**
 * What the OpenRouter image catalogue says about each model.
 *
 * @package Zactonz\AiConnectorForOpenRouter\Metadata
 */

declare( strict_types=1 );

namespace Zactonz\AiConnectorForOpenRouter\Metadata;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WordPress\AiClient\Files\Enums\FileTypeEnum;
use WordPress\AiClient\Files\Enums\MediaOrientationEnum;
use WordPress\AiClient\Messages\Enums\ModalityEnum;
use WordPress\AiClient\Providers\Models\DTO\SupportedOption;
use WordPress\AiClient\Providers\Models\Enums\OptionEnum;

/**
 * Translates image catalogue entries into options the AI Client understands.
 *
 * Every entry lists the fields an image request to that model may carry: its aspect
 * ratios, its output formats, how many reference images it takes. Declaring them is
 * what lets the AI Client send a request to a model that can serve it, rather than to
 * one that answers with an error.
 *
 * @since 1.1.0
 */
class OpenRouterImageCatalog {

	/**
	 * Output formats WordPress can store, keyed by the name the catalogue uses.
	 *
	 * @since 1.1.0
	 */
	private const FORMATS = array(
		'png'  => 'image/png',
		'jpeg' => 'image/jpeg',
		'webp' => 'image/webp',
		'gif'  => 'image/gif',
	);

	/**
	 * The aspect ratio an orientation asks for when the request names no ratio.
	 *
	 * These are the shapes the AI Client uses for the same three words with other
	 * providers.
	 *
	 * @since 1.1.0
	 */
	private const ORIENTATION_RATIOS = array(
		'square'    => '1:1',
		'landscape' => '3:2',
		'portrait'  => '2:3',
	);

	/**
	 * Keeps the entries a WordPress feature could use, and the fields worth remembering.
	 *
	 * Two kinds of model are left out. One takes a picture and no prompt, which is not
	 * something the AI Client can ask for. The other returns only SVG, which the media
	 * library does not accept.
	 *
	 * @since 1.1.0
	 *
	 * @param array<int, mixed> $entries Raw image catalogue entries.
	 * @return array<string, array<string, mixed>> Entries keyed by model identifier.
	 */
	public static function usable_entries( array $entries ): array {
		$usable = array();

		foreach ( $entries as $entry ) {
			if ( ! is_array( $entry ) || ! isset( $entry['id'] ) || ! is_string( $entry['id'] ) || '' === $entry['id'] ) {
				continue;
			}

			$inputs = $entry['architecture']['input_modalities'] ?? array( 'text' );
			if ( ! is_array( $inputs ) || ! in_array( 'text', $inputs, true ) ) {
				continue;
			}

			if ( array() !== self::parameter_values( $entry, 'output_format' ) && array() === self::mime_types( $entry ) ) {
				continue;
			}

			$usable[ $entry['id'] ] = array_intersect_key(
				$entry,
				array(
					'id'                   => true,
					'name'                 => true,
					'supported_parameters' => true,
				)
			);
		}

		return $usable;
	}

	/**
	 * Reports whether an image type is one WordPress can store.
	 *
	 * @since 1.1.0
	 *
	 * @param string $mime_type MIME type, such as image/png.
	 * @return bool True for the formats models are offered in, which leaves SVG out.
	 */
	public static function can_store( string $mime_type ): bool {
		return in_array( $mime_type, self::FORMATS, true );
	}

	/**
	 * Returns the options one model supports in an image request.
	 *
	 * @since 1.1.0
	 *
	 * @param array<string, mixed> $entry Image catalogue entry.
	 * @return list<SupportedOption> Supported options.
	 */
	public static function supported_options( array $entry ): array {
		$options = array(
			new SupportedOption( OptionEnum::inputModalities(), self::input_modalities( $entry ) ),
			new SupportedOption( OptionEnum::outputModalities(), array( array( ModalityEnum::image() ) ) ),
			new SupportedOption( OptionEnum::outputFileType(), array( FileTypeEnum::inline() ) ),
			new SupportedOption( OptionEnum::candidateCount(), range( 1, max( 1, self::parameter_limit( $entry, 'n', 'max' ) ) ) ),
			new SupportedOption( OptionEnum::customOptions() ),
		);

		$mime_types = self::mime_types( $entry );
		if ( array() !== $mime_types ) {
			$options[] = new SupportedOption( OptionEnum::outputMimeType(), $mime_types );
		}

		$ratios = self::aspect_ratios( $entry );
		if ( array() !== $ratios ) {
			$options[] = new SupportedOption( OptionEnum::outputMediaAspectRatio(), $ratios );
		}

		$orientations = array();
		foreach ( array( MediaOrientationEnum::square(), MediaOrientationEnum::landscape(), MediaOrientationEnum::portrait() ) as $orientation ) {
			if ( null !== self::aspect_ratio_for( $orientation, $ratios ) ) {
				$orientations[] = $orientation;
			}
		}
		if ( array() !== $orientations ) {
			$options[] = new SupportedOption( OptionEnum::outputMediaOrientation(), $orientations );
		}

		return $options;
	}

	/**
	 * Picks the aspect ratio to request for an orientation.
	 *
	 * @since 1.1.0
	 *
	 * @param MediaOrientationEnum $orientation Requested orientation.
	 * @param array<int, string>   $ratios Aspect ratios the model accepts, as width:height.
	 * @return string|null An accepted ratio, or null when none has that orientation.
	 */
	public static function aspect_ratio_for( MediaOrientationEnum $orientation, array $ratios ): ?string {
		$usual = self::ORIENTATION_RATIOS[ $orientation->value ] ?? '';

		if ( in_array( $usual, $ratios, true ) ) {
			return $usual;
		}

		foreach ( $ratios as $ratio ) {
			list( $width, $height ) = array_map( 'intval', explode( ':', $ratio ) );

			if (
				( $width === $height && $orientation->isSquare() )
				|| ( $width > $height && $orientation->isLandscape() )
				|| ( $width < $height && $orientation->isPortrait() )
			) {
				return $ratio;
			}
		}

		return null;
	}

	/**
	 * Returns the kinds of prompt one model accepts.
	 *
	 * A model that requires a reference image edits pictures and cannot start from words
	 * alone, so it is only declared for prompts that carry one.
	 *
	 * @since 1.1.0
	 *
	 * @param array<string, mixed> $entry Image catalogue entry.
	 * @return list<list<ModalityEnum>> Accepted combinations of input.
	 */
	private static function input_modalities( array $entry ): array {
		$text_only  = array( ModalityEnum::text() );
		$with_image = array( ModalityEnum::text(), ModalityEnum::image() );

		if ( self::parameter_limit( $entry, 'input_references', 'max' ) < 1 ) {
			return array( $text_only );
		}

		return self::parameter_limit( $entry, 'input_references', 'min' ) > 0
			? array( $with_image )
			: array( $text_only, $with_image );
	}

	/**
	 * Returns the image types one model can be asked for.
	 *
	 * @since 1.1.0
	 *
	 * @param array<string, mixed> $entry Image catalogue entry.
	 * @return list<string> MIME types, empty when the model does not take the choice.
	 */
	private static function mime_types( array $entry ): array {
		return array_values( array_intersect_key( self::FORMATS, array_flip( self::parameter_values( $entry, 'output_format' ) ) ) );
	}

	/**
	 * Returns the aspect ratios one model accepts that the AI Client can express.
	 *
	 * The catalogue also lists `auto`, and ratios such as `2.35:1`. The AI Client only
	 * takes whole numbers, so those are reached through a custom option instead.
	 *
	 * @since 1.1.0
	 *
	 * @param array<string, mixed> $entry Image catalogue entry.
	 * @return list<string> Aspect ratios as width:height.
	 */
	private static function aspect_ratios( array $entry ): array {
		return array_values(
			array_filter(
				self::parameter_values( $entry, 'aspect_ratio' ),
				static function ( string $ratio ): bool {
					return 1 === preg_match( '/^[1-9]\d*:[1-9]\d*$/', $ratio );
				}
			)
		);
	}

	/**
	 * Reads the accepted values of one request field.
	 *
	 * @since 1.1.0
	 *
	 * @param array<string, mixed> $entry Image catalogue entry.
	 * @param string               $parameter Request field.
	 * @return list<string> Accepted values, empty when the field is not a choice.
	 */
	private static function parameter_values( array $entry, string $parameter ): array {
		$values = $entry['supported_parameters'][ $parameter ]['values'] ?? array();

		return is_array( $values ) ? array_values( array_filter( $values, 'is_string' ) ) : array();
	}

	/**
	 * Reads one end of the range a request field accepts.
	 *
	 * @since 1.1.0
	 *
	 * @param array<string, mixed> $entry Image catalogue entry.
	 * @param string               $parameter Request field.
	 * @param string               $bound Either min or max.
	 * @return int The bound, or zero when the model does not take the field.
	 */
	private static function parameter_limit( array $entry, string $parameter, string $bound ): int {
		$limit = $entry['supported_parameters'][ $parameter ][ $bound ] ?? 0;

		return is_numeric( $limit ) ? (int) $limit : 0;
	}
}
