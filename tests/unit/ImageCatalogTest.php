<?php

declare( strict_types=1 );

namespace Zactonz\AiConnectorForOpenRouter\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Zactonz\AiConnectorForOpenRouter\Metadata\OpenRouterImageCatalog;
use WordPress\AiClient\Files\Enums\MediaOrientationEnum;

class ImageCatalogTest extends TestCase {

	/** @return array<string, array<string, mixed>> */
	private function entries(): array {
		$listing = json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/image-models.json' ), true );

		return OpenRouterImageCatalog::usable_entries( $listing['data'] );
	}

	/** @return array<string, list<mixed>|null> Option values by name, enums as strings. */
	private function options( string $model_id ): array {
		$options = array();

		foreach ( OpenRouterImageCatalog::supported_options( $this->entries()[ $model_id ] ) as $option ) {
			$options[ $option->getName()->value ] = json_decode( (string) json_encode( $option ), true )['supportedValues'] ?? null;
		}

		return $options;
	}

	public function test_models_wordpress_could_not_use_are_left_out(): void {
		$this->assertSame(
			array(
				'tencent/hy-world-2.1-panorama',
				'openai/gpt-image-2.6-flare',
				'google/gemini-3.1-flash-image',
				'google/gemini-3-pro-image',
				'recraft/recraft-v2',
				'krea/k3-edit',
				'black-forest-labs/flux.2-pro',
				'openai/gpt-5.4-image-2',
			),
			array_keys( $this->entries() ),
			'Only the SVG model and the one that takes no prompt should be missing.'
		);
	}

	public function test_only_the_fields_the_connector_reads_are_kept(): void {
		foreach ( $this->entries() as $entry ) {
			$this->assertSame( array( 'id', 'name', 'supported_parameters' ), array_keys( $entry ) );
		}
	}

	public function test_malformed_entries_are_ignored(): void {
		$usable = OpenRouterImageCatalog::usable_entries(
			array(
				'a string',
				null,
				array(),
				array( 'id' => '' ),
				array( 'id' => array( 'x' ) ),
				array( 'id' => 'a/odd-architecture', 'architecture' => 'text' ),
				array( 'id' => 'b/odd-inputs', 'architecture' => array( 'input_modalities' => 'text' ) ),
				array( 'id' => 'c/odd-parameters', 'supported_parameters' => 'none' ),
				array( 'id' => 'd/odd-values', 'supported_parameters' => array( 'output_format' => array( 'values' => 'png' ), 'n' => array( 'max' => 'many' ), 'aspect_ratio' => array( 'values' => array( 5, null, '0:0', '1:0' ) ) ) ),
			)
		);

		$this->assertSame( array( 'a/odd-architecture', 'c/odd-parameters', 'd/odd-values' ), array_keys( $usable ) );

		foreach ( $usable as $entry ) {
			$names = array();
			foreach ( OpenRouterImageCatalog::supported_options( $entry ) as $option ) {
				$names[] = $option->getName()->value;
			}
			$this->assertNotContains( 'outputMediaAspectRatio', $names );
			$this->assertNotContains( 'outputMimeType', $names );
		}
	}

	public function test_options_follow_what_the_catalogue_lists(): void {
		$options = $this->options( 'openai/gpt-image-2.6-flare' );

		$this->assertSame( array( array( 'image' ) ), $options['outputModalities'] );
		$this->assertSame( array( array( 'text' ), array( 'text', 'image' ) ), $options['inputModalities'] );
		$this->assertSame( array( 'image/png', 'image/jpeg', 'image/webp', 'image/gif' ), $options['outputMimeType'] );
		$this->assertSame( range( 1, 10 ), $options['candidateCount'] );
		$this->assertSame( array( 'inline' ), $options['outputFileType'] );
		$this->assertSame( array( 'square', 'landscape', 'portrait' ), $options['outputMediaOrientation'] );
		$this->assertContains( '21:9', $options['outputMediaAspectRatio'] );
		$this->assertNotContains( 'auto', $options['outputMediaAspectRatio'], 'The AI Client only takes ratios made of whole numbers.' );
		$this->assertArrayHasKey( 'customOptions', $options );
		$this->assertNull( $options['customOptions'] );
	}

	public function test_a_model_claims_nothing_the_catalogue_does_not_list(): void {
		$options = $this->options( 'tencent/hy-world-2.1-panorama' );

		$this->assertArrayNotHasKey( 'outputMediaAspectRatio', $options );
		$this->assertArrayNotHasKey( 'outputMediaOrientation', $options );
		$this->assertArrayNotHasKey( 'outputMimeType', $options );
		$this->assertSame( array( array( 'text' ) ), $options['inputModalities'] );
		$this->assertSame( array( 1 ), $options['candidateCount'] );
	}

	public function test_a_model_that_only_edits_is_offered_for_prompts_with_a_picture(): void {
		$options = $this->options( 'krea/k3-edit' );

		$this->assertSame( array( array( 'text', 'image' ) ), $options['inputModalities'] );
		$this->assertSame( array( 1 ), $options['candidateCount'], 'One image is what every model makes, listed or not.' );
	}

	/** @dataProvider orientations */
	public function test_an_orientation_becomes_a_ratio_the_model_accepts( string $orientation, array $ratios, ?string $expected ): void {
		$this->assertSame( $expected, OpenRouterImageCatalog::aspect_ratio_for( MediaOrientationEnum::from( $orientation ), $ratios ) );
	}

	/** @return array<string, array{string, list<string>, ?string}> */
	public static function orientations(): array {
		return array(
			'the usual shape is preferred'          => array( 'landscape', array( '16:9', '3:2' ), '3:2' ),
			'the first other shape stands in'       => array( 'portrait', array( '1:1', '9:16', '4:5' ), '9:16' ),
			'square'                                => array( 'square', array( '16:9', '1:1' ), '1:1' ),
			'a square under another name'           => array( 'square', array( '2:3', '2:2' ), '2:2' ),
			'nothing with that orientation'         => array( 'portrait', array( '1:1', '16:9' ), null ),
			'a model without a choice of shape'     => array( 'square', array(), null ),
		);
	}
}
