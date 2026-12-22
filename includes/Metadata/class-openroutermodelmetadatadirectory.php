<?php
/**
 * Model discovery for OpenRouter, including its image models.
 *
 * @package Zactonz\AiConnectorForOpenRouter\Metadata
 */

declare( strict_types=1 );

namespace Zactonz\AiConnectorForOpenRouter\Metadata;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Zactonz\AiConnectorForOpenRouter\Provider\OpenRouterProfile;
use Zactonz\AiConnectorForOpenRouter\Settings\OpenRouterSettings;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\DTO\SupportedOption;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;

/**
 * Adds the models OpenRouter lists for images to the ones it lists for text.
 *
 * The general catalogue says which models can chat. The image catalogue has its own
 * address and is the only place that says what an image request may contain, so both are
 * read. A few models appear in both, and are offered for both tasks.
 *
 * @since 1.1.0
 */
class OpenRouterModelMetadataDirectory extends OpenRouterModelMetadataDirectoryBase {

	/**
	 * Transient holding the image catalogue.
	 *
	 * The AI Client keeps its own copy of the finished list, but only a site with a
	 * persistent object cache still has that copy on the next request. Every other site
	 * rebuilds the list each time an AI feature runs, and this spares it the second
	 * catalogue request.
	 *
	 * @since 1.1.0
	 */
	private const IMAGE_CATALOG = 'zctz_openrouter_image_models';

	/**
	 * Seconds to remember an image catalogue that was read: twelve hours.
	 *
	 * @since 1.1.0
	 */
	private const REMEMBER_FOR = 43200;

	/**
	 * Seconds to wait before asking again when it could not be read: fifteen minutes.
	 *
	 * Long enough that an address which does not answer cannot slow every text request
	 * down, short enough that image models return soon after it does.
	 *
	 * @since 1.1.0
	 */
	private const RETRY_AFTER = 900;

	/**
	 * Image catalogue entries from the last listing, keyed by model ID.
	 *
	 * @since 1.1.0
	 * @var array<string, array<string, mixed>>
	 */
	private $image_entries = array();

	/**
	 * Whether the raw entries have been requested for their own sake.
	 *
	 * @since 1.1.0
	 * @var bool
	 */
	private $entries_requested = false;

	/**
	 * {@inheritDoc}
	 *
	 * The descriptor is built from raw catalogue entries, which are not part of the list
	 * the AI Client caches. On a site with a persistent object cache they are therefore
	 * missing here, and every detail would be guessed from the model's name, so they are
	 * requested once.
	 *
	 * @since 1.1.0
	 *
	 * @param string $model_id Model identifier.
	 * @return array<string, mixed> Model descriptor.
	 */
	public function getModelDescriptor( string $model_id ): array { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
		if ( empty( $this->model_entries ) && ! $this->entries_requested ) {
			$this->entries_requested = true;

			try {
				$this->sendListModelsRequest();
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}

		$descriptor = parent::getModelDescriptor( $model_id );

		if ( ! isset( $this->image_entries[ $model_id ] ) ) {
			return $descriptor;
		}

		$features = is_array( $descriptor['features'] ) ? $descriptor['features'] : array();

		if ( ! isset( $this->model_entries[ $model_id ] ) ) {
			$features            = array_fill_keys( array_keys( $features ), false );
			$descriptor['label'] = $this->extract_label( $model_id, $this->image_entries[ $model_id ] );
		}

		$features['image']      = true;
		$descriptor['features'] = $features;

		return $descriptor;
	}

	/**
	 * Returns the image models found by the last attempt to read the catalogue.
	 *
	 * @since 1.1.0
	 *
	 * @return array<int, string>|null Model identifiers, none when that attempt failed, or
	 *                                 null when no attempt is remembered.
	 */
	public function remembered_image_model_ids(): ?array {
		$entries = get_transient( self::IMAGE_CATALOG );

		return is_array( $entries ) ? array_keys( $entries ) : null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since 1.1.0
	 */
	public function invalidateCaches(): void { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
		parent::invalidateCaches();
		delete_transient( self::IMAGE_CATALOG );
	}

	/**
	 * {@inheritDoc}
	 *
	 * The list outlives a plugin update on a site with a persistent object cache. Naming
	 * the version keeps a release that lists more models from showing the old list for the
	 * rest of the day.
	 *
	 * @since 1.1.0
	 *
	 * @return string The base cache key.
	 */
	protected function getBaseCacheKey(): string { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
		return parent::getBaseCacheKey() . '_' . ZCTZ_OPENROUTER_VERSION;
	}

	/**
	 * {@inheritDoc}
	 *
	 * The AI Client asks for the list to be kept for a day. A list put together while the
	 * image catalogue could not be read is kept only until the next attempt, so one failed
	 * request does not cost the site its image models until tomorrow.
	 *
	 * @since 1.1.0
	 *
	 * @param string                 $key Cache key suffix.
	 * @param mixed                  $value Value to cache.
	 * @param int|\DateInterval|null $ttl Lifetime of the entry.
	 * @return bool True on success.
	 */
	protected function setCache( string $key, $value, $ttl = null ): bool { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
		return parent::setCache( $key, $value, array() === $this->image_entries ? self::RETRY_AFTER : $ttl );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since 1.1.0
	 *
	 * @return array<string, ModelMetadata> Discovered model metadata.
	 */
	protected function sendListModelsRequest(): array { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
		$models_map          = parent::sendListModelsRequest();
		$this->image_entries = $this->load_image_entries();
		$text_only           = $this->models_kept_for_text();

		foreach ( $this->image_entries as $model_id => $entry ) {
			$options = OpenRouterImageCatalog::supported_options( $entry );

			if ( ! isset( $models_map[ $model_id ] ) ) {
				$models_map[ $model_id ] = new ModelMetadata(
					$model_id,
					$this->extract_label( $model_id, $entry ),
					array( CapabilityEnum::imageGeneration() ),
					$options
				);
				continue;
			}

			if ( ! in_array( $model_id, $text_only, true ) ) {
				$models_map[ $model_id ] = $this->add_image_generation( $models_map[ $model_id ], $options );
			}
		}

		return $this->sort_models_map( $models_map );
	}

	/**
	 * Returns the image catalogue, from the transient when it is still fresh.
	 *
	 * Text models must keep working whatever happens to this request, so a failure leaves
	 * the site without image models for a few minutes instead of without a list.
	 *
	 * @since 1.1.0
	 *
	 * @return array<string, array<string, mixed>> Entries keyed by model identifier.
	 */
	private function load_image_entries(): array {
		$entries = get_transient( self::IMAGE_CATALOG );

		if ( is_array( $entries ) ) {
			return $entries;
		}

		try {
			$entries = OpenRouterImageCatalog::usable_entries(
				$this->fetch_model_entries( (string) OpenRouterProfile::get( 'image_models_path' ) )
			);
		} catch ( \Throwable $e ) {
			$entries = array();
		}

		set_transient( self::IMAGE_CATALOG, $entries, array() === $entries ? self::RETRY_AFTER : self::REMEMBER_FOR );

		return $entries;
	}

	/**
	 * Returns the chosen text models that have to leave image requests to another model.
	 *
	 * The AI Client serves a request with the first listed model that can, and the models
	 * chosen for text lead the list. One of them that can also draw would answer every
	 * image request too, so the model the site chose for images would never be reached.
	 *
	 * @since 1.1.0
	 *
	 * @return array<int, string> Model identifiers to offer for text only.
	 */
	private function models_kept_for_text(): array {
		$image_model = OpenRouterSettings::get_preferred_model( 'image' );

		return isset( $this->image_entries[ $image_model ] )
			? array_diff( $this->models_chosen_for_text(), array( $image_model ) )
			: array();
	}

	/**
	 * Returns the default models that answer with text.
	 *
	 * @since 1.1.0
	 *
	 * @return array<int, string> Model identifiers, empty strings where none is chosen.
	 */
	private function models_chosen_for_text(): array {
		return array_map( array( OpenRouterSettings::class, 'get_preferred_model' ), array( 'text', 'tools', 'vision' ) );
	}

	/**
	 * Extends a text model's metadata with what it can do in an image request.
	 *
	 * The number of images is left out. The AI Client keeps one set of options per model,
	 * so declaring it here would also claim that the model can return several texts, and
	 * would make an image model the only answer to a request for them.
	 *
	 * @since 1.1.0
	 *
	 * @param ModelMetadata               $metadata Text model metadata.
	 * @param array<int, SupportedOption> $image_options Options from the image catalogue.
	 * @return ModelMetadata Metadata covering both tasks.
	 */
	private function add_image_generation( ModelMetadata $metadata, array $image_options ): ModelMetadata {
		$merged = array();

		foreach ( $metadata->getSupportedOptions() as $option ) {
			$merged[ $option->getName()->value ] = $option;
		}

		foreach ( $image_options as $option ) {
			$name = $option->getName()->value;

			if ( $option->getName()->isCandidateCount() ) {
				continue;
			}

			$text_values  = isset( $merged[ $name ] ) ? $merged[ $name ]->getSupportedValues() : array();
			$image_values = $option->getSupportedValues();

			if ( null === $text_values || null === $image_values ) {
				$merged[ $name ] = new SupportedOption( $option->getName() );
				continue;
			}

			$merged[ $name ] = new SupportedOption(
				$option->getName(),
				array_values( array_unique( array_merge( $text_values, $image_values ), SORT_REGULAR ) )
			);
		}

		return new ModelMetadata(
			$metadata->getId(),
			$metadata->getName(),
			array_merge( $metadata->getSupportedCapabilities(), array( CapabilityEnum::imageGeneration() ) ),
			array_values( $merged )
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * Models that draw go behind the ones that only write, unless the site chose one of
	 * them for text. That keeps automatic text requests on the models they used before
	 * images were offered, and makes the first model that draws the one an image request
	 * reaches: the site's own choice, then the ones this connector recommends.
	 *
	 * @since 1.1.0
	 *
	 * @param array<string, ModelMetadata> $models_map Models keyed by identifier.
	 * @return array<string, ModelMetadata> Sorted models.
	 */
	protected function sort_models_map( array $models_map ): array {
		$models_map = parent::sort_models_map( $models_map );
		$chosen     = $this->models_chosen_for_text();
		$drawing    = array();

		foreach ( $models_map as $model_id => $metadata ) {
			if ( ! in_array( $model_id, $chosen, true ) && self::generates_images( $metadata ) ) {
				$drawing[ $model_id ] = $metadata;
			}
		}

		$leading = array();
		foreach ( array_merge( array( OpenRouterSettings::get_preferred_model( 'image' ) ), (array) OpenRouterProfile::get( 'image_preference', array() ) ) as $model_id ) {
			if ( isset( $drawing[ $model_id ] ) ) {
				$leading[ $model_id ] = $drawing[ $model_id ];
			}
		}

		return array_diff_key( $models_map, $drawing ) + $leading + $drawing;
	}

	/**
	 * Reports whether a model is offered for images.
	 *
	 * @since 1.1.0
	 *
	 * @param ModelMetadata $metadata Model metadata.
	 * @return bool True when the model can generate images.
	 */
	private static function generates_images( ModelMetadata $metadata ): bool {
		foreach ( $metadata->getSupportedCapabilities() as $capability ) {
			if ( $capability->isImageGeneration() ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * {@inheritDoc}
	 *
	 * Every entry names the API paths that serve it. The discounted `:batch` entries are
	 * only served by the asynchronous batch API, so a prompt sent to one always fails.
	 *
	 * @since 1.1.0
	 *
	 * @param array<string, mixed> $entry Raw model entry.
	 * @return bool True when the entry can serve requests.
	 */
	protected function is_usable( array $entry ): bool {
		if ( ! parent::is_usable( $entry ) ) {
			return false;
		}

		$paths = isset( $entry['endpoints'] ) && is_array( $entry['endpoints'] ) ? $entry['endpoints'] : array();

		return array() === $paths || array() !== preg_grep( '#/chat/completions$#', array_filter( $paths, 'is_string' ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * The shared rules read an image output as an image model and nothing else. Here the
	 * image catalogue decides that, and a model that outputs both still writes, so only its
	 * text side is judged from this entry.
	 *
	 * @since 1.1.0
	 *
	 * @param string               $model_id Model identifier.
	 * @param array<string, mixed> $entry Raw model entry.
	 * @return array<string, bool> Feature flags.
	 */
	protected function detect_features( string $model_id, array $entry ): array {
		$outputs = $this->extract_modalities( $entry, 'output' );

		if ( array() === $outputs || in_array( 'text', $outputs, true ) ) {
			$entry['architecture'] = array_merge(
				isset( $entry['architecture'] ) && is_array( $entry['architecture'] ) ? $entry['architecture'] : array(),
				array( 'output_modalities' => array( 'text' ) )
			);
		}

		return array_merge( parent::detect_features( $model_id, $entry ), array( 'image' => false ) );
	}
}
