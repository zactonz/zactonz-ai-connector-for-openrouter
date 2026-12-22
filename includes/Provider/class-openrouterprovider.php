<?php
/**
 * Provider registration for OpenRouter with the WordPress AI Client.
 *
 * @package Zactonz\AiConnectorForOpenRouter\Provider
 */

declare( strict_types=1 );

namespace Zactonz\AiConnectorForOpenRouter\Provider;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Zactonz\AiConnectorForOpenRouter\Models\OpenRouterTextAndImageGenerationModel;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Models\Contracts\ModelInterface;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;

/**
 * Class for the OpenRouter provider.
 *
 * @since 1.0.0
 */
class OpenRouterProvider extends OpenRouterProviderBase {

	/**
	 * {@inheritDoc}
	 *
	 * @since 1.1.0
	 *
	 * @param ModelMetadata    $model_metadata Model metadata.
	 * @param ProviderMetadata $provider_metadata Provider metadata.
	 * @return ModelInterface The concrete model instance.
	 */
	protected static function createModel(
		ModelMetadata $model_metadata,
		ProviderMetadata $provider_metadata
	): ModelInterface {
		$capabilities = $model_metadata->toArray()[ ModelMetadata::KEY_SUPPORTED_CAPABILITIES ];

		if ( array() === array_diff( array( 'text_generation', 'image_generation' ), $capabilities ) ) {
			return new OpenRouterTextAndImageGenerationModel( $model_metadata, $provider_metadata );
		}

		return parent::createModel( $model_metadata, $provider_metadata );
	}
}
