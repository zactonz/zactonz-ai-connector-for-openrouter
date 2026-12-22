<?php
/**
 * Model that both writes and draws, for OpenRouter.
 *
 * @package Zactonz\AiConnectorForOpenRouter\Models
 */

declare( strict_types=1 );

namespace Zactonz\AiConnectorForOpenRouter\Models;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WordPress\AiClient\Messages\DTO\Message;
use WordPress\AiClient\Providers\Models\ImageGeneration\Contracts\ImageGenerationModelInterface;
use WordPress\AiClient\Results\DTO\GenerativeAiResult;

/**
 * Serves the few models OpenRouter lists for text and for images.
 *
 * The AI Client asks one model object for either task, and the two go to different
 * addresses. Text is answered by the parent class, and an image request is handed to the
 * image model with everything this one was set up with.
 *
 * @since 1.1.0
 */
class OpenRouterTextAndImageGenerationModel extends OpenRouterTextGenerationModel implements ImageGenerationModelInterface {

	/**
	 * {@inheritDoc}
	 *
	 * @since 1.1.0
	 *
	 * @param array<int, Message> $prompt Prompt messages.
	 * @return GenerativeAiResult The generated images.
	 */
	public function generateImageResult( array $prompt ): GenerativeAiResult { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
		$model = new OpenRouterImageGenerationModel( $this->metadata(), $this->providerMetadata() );
		$model->setHttpTransporter( $this->getHttpTransporter() );
		$model->setRequestAuthentication( $this->getRequestAuthentication() );
		$model->setConfig( $this->getConfig() );

		$request_options = $this->getRequestOptions();
		if ( null !== $request_options ) {
			$model->setRequestOptions( $request_options );
		}

		return $model->generateImageResult( array_values( $prompt ) );
	}
}
