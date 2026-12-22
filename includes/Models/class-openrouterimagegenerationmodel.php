<?php
/**
 * Image-generation model for OpenRouter.
 *
 * @package Zactonz\AiConnectorForOpenRouter\Models
 */

declare( strict_types=1 );

namespace Zactonz\AiConnectorForOpenRouter\Models;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Zactonz\AiConnectorForOpenRouter\Metadata\OpenRouterImageCatalog;
use WordPress\AiClient\AiClient;
use WordPress\AiClient\Common\Exception\InvalidArgumentException;
use WordPress\AiClient\Messages\DTO\Message;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Providers\Http\DTO\Response;
use WordPress\AiClient\Providers\Http\Exception\ResponseException;
use WordPress\AiClient\Providers\Models\Enums\OptionEnum;
use WordPress\AiClient\Results\DTO\Candidate;
use WordPress\AiClient\Results\DTO\GenerativeAiResult;
use WordPress\AiClient\Results\DTO\TokenUsage;

/**
 * Generates and edits images through the OpenRouter image API.
 *
 * The address is the one OpenAI uses, but the request is not: the shape of the image is
 * named as an aspect ratio, and pictures to work from travel in the same request.
 *
 * @since 1.1.0
 */
class OpenRouterImageGenerationModel extends OpenRouterImageGenerationModelBase {

	/**
	 * {@inheritDoc}
	 *
	 * @since 1.1.0
	 *
	 * @param array<int, Message> $prompt Prompt messages.
	 * @return array<string, mixed> Request parameters.
	 * @throws InvalidArgumentException When a custom option repeats a parameter.
	 */
	protected function prepareGenerateImageParams( array $prompt ): array { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
		$config    = $this->getConfig();
		$file_type = $config->getOutputFileType();
		$count     = $config->getCandidateCount();

		$params = array_filter(
			array(
				'model'            => $this->metadata()->getId(),
				'prompt'           => $this->preparePromptParam( $prompt ),
				'response_format'  => null !== $file_type && $file_type->isRemote() ? 'url' : 'b64_json',
				'input_references' => $this->prepare_references( $prompt ),
				'aspect_ratio'     => $this->prepare_aspect_ratio(),
				'output_format'    => $this->prepare_output_format(),

				// A model that makes one image at a time may refuse the field itself.
				'n'                => null !== $count && $count > 1 ? $count : null,
			),
			static function ( $value ): bool {
				return null !== $value && array() !== $value;
			}
		);

		foreach ( $config->getCustomOptions() as $key => $value ) {
			if ( isset( $params[ $key ] ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message, not output.
				throw new InvalidArgumentException( sprintf( 'The custom option "%s" conflicts with an existing parameter.', $key ) );
			}

			$params[ $key ] = $value;
		}

		return $params;
	}

	/**
	 * {@inheritDoc}
	 *
	 * The image API takes one prompt, so the system instruction and every piece of text in
	 * the conversation go into it, in order.
	 *
	 * @since 1.1.0
	 *
	 * @param array<int, Message> $messages Prompt messages.
	 * @return string Prompt text.
	 * @throws InvalidArgumentException When the prompt has no text.
	 */
	protected function preparePromptParam( array $messages ): string { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
		$texts = array();

		foreach ( self::visible_parts( $messages ) as $part ) {
			$text = trim( (string) $part->getText() );

			if ( '' !== $text ) {
				$texts[] = $text;
			}
		}

		if ( array() === $texts ) {
			throw new InvalidArgumentException( 'Image generation requires a text prompt.' );
		}

		$instruction = trim( (string) $this->getConfig()->getSystemInstruction() );

		if ( '' !== $instruction ) {
			array_unshift( $texts, $instruction );
		}

		return implode( "\n\n", $texts );
	}

	/**
	 * Returns the pictures the prompt carries, for the model to work from.
	 *
	 * @since 1.1.0
	 *
	 * @param array<int, Message> $messages Prompt messages.
	 * @return list<array<string, mixed>> Reference images.
	 * @throws InvalidArgumentException When the prompt carries another kind of file.
	 */
	private function prepare_references( array $messages ): array {
		$references = array();

		foreach ( self::visible_parts( $messages ) as $part ) {
			$file = $part->getFile();

			if ( null === $file ) {
				continue;
			}

			if ( ! $file->isImage() ) {
				throw new InvalidArgumentException( 'Only images can accompany an image request.' );
			}

			$references[] = array(
				'type'      => 'image_url',
				'image_url' => array( 'url' => $file->isRemote() ? $file->getUrl() : $file->getDataUri() ),
			);
		}

		return $references;
	}

	/**
	 * Returns the aspect ratio to request.
	 *
	 * The AI Client only checks a request against a model's options when it picks the model
	 * itself. A model named by the caller is taken as it is, and one that does not know the
	 * ratio may ignore it and return another shape, so the ratio is checked here as well.
	 *
	 * @since 1.1.0
	 *
	 * @return string|null Aspect ratio, or null when the request leaves it to the model.
	 * @throws InvalidArgumentException When the model does not offer the shape.
	 */
	private function prepare_aspect_ratio(): ?string {
		$ratio       = $this->getConfig()->getOutputMediaAspectRatio();
		$orientation = $this->getConfig()->getOutputMediaOrientation();
		$accepted    = $this->accepted_values( OptionEnum::outputMediaAspectRatio() );

		if ( null === $ratio && null !== $orientation ) {
			$ratio = OpenRouterImageCatalog::aspect_ratio_for( $orientation, $accepted ) ?? $orientation->value;
		}

		return null === $ratio ? null : $this->require_offered( $ratio, $accepted );
	}

	/**
	 * Returns the image format to request.
	 *
	 * @since 1.1.0
	 *
	 * @return string|null Format name, or null when the request leaves it to the model.
	 * @throws InvalidArgumentException When the model does not offer the format.
	 */
	private function prepare_output_format(): ?string {
		$mime_type = $this->getConfig()->getOutputMimeType();

		if ( null === $mime_type ) {
			return null;
		}

		$offered = preg_grep( '#^image/#', $this->accepted_values( OptionEnum::outputMimeType() ) );

		return substr( $this->require_offered( $mime_type, (array) $offered ), strlen( 'image/' ) );
	}

	/**
	 * Returns the values the image catalogue lists for one option of this model.
	 *
	 * Names are compared by value because the metadata may come from an object cache, and
	 * an option read back from one is no longer the instance the AI Client compares with.
	 *
	 * @since 1.1.0
	 *
	 * @param OptionEnum $name Option to look up.
	 * @return array<int, string> Accepted values.
	 */
	private function accepted_values( OptionEnum $name ): array {
		foreach ( $this->metadata()->getSupportedOptions() as $option ) {
			if ( $option->getName()->value === $name->value ) {
				return array_filter( (array) $option->getSupportedValues(), 'is_string' );
			}
		}

		return array();
	}

	/**
	 * Returns a requested value when the model offers it.
	 *
	 * @since 1.1.0
	 *
	 * @param string             $value Requested value.
	 * @param array<int, string> $offered Values the model offers.
	 * @return string The same value.
	 * @throws InvalidArgumentException When the model does not offer it.
	 */
	private function require_offered( string $value, array $offered ): string {
		if ( in_array( $value, $offered, true ) ) {
			return $value;
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message, not output.
		throw new InvalidArgumentException( sprintf( 'The model %1$s does not offer %2$s images.', $this->metadata()->getId(), $value ) );
	}

	/**
	 * Returns the parts of a conversation, without a model's own reasoning.
	 *
	 * @since 1.1.0
	 *
	 * @param array<int, Message> $messages Prompt messages.
	 * @return list<MessagePart> Message parts.
	 */
	private static function visible_parts( array $messages ): array {
		$parts = array();

		foreach ( $messages as $message ) {
			foreach ( $message->getParts() as $part ) {
				if ( ! $part->getChannel()->isThought() ) {
					$parts[] = $part;
				}
			}
		}

		return $parts;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since 1.1.0
	 *
	 * @param Response $response Image response.
	 * @param string   $expected_mime_type Image type to assume where the response names none.
	 * @return GenerativeAiResult The generated images.
	 * @throws ResponseException When the response has no images.
	 */
	protected function parseResponseToGenerativeAiResult( Response $response, string $expected_mime_type = 'image/png' ): GenerativeAiResult { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
		$data   = $response->getData();
		$images = isset( $data['data'] ) && is_array( $data['data'] ) ? array_values( $data['data'] ) : array();
		$usage  = isset( $data['usage'] ) && is_array( $data['usage'] ) ? $data['usage'] : array();

		if ( array() === $images ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Provider exception data is not output directly.
			throw ResponseException::fromMissingData( $this->providerMetadata()->getName(), 'data' );
		}

		$candidates = array();
		foreach ( $images as $index => $image ) {
			$candidates[] = $this->parseResponseChoiceToCandidate( is_array( $image ) ? $image : array(), $index, $expected_mime_type );
		}

		return new GenerativeAiResult(
			(string) $response->getHeaderAsString( 'X-Generation-Id' ),
			$candidates,
			new TokenUsage(
				(int) ( $usage['prompt_tokens'] ?? 0 ),
				(int) ( $usage['completion_tokens'] ?? 0 ),
				(int) ( $usage['total_tokens'] ?? 0 )
			),
			$this->providerMetadata(),
			$this->metadata()
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since 1.1.0
	 *
	 * @param array<string, mixed> $choice_data One image from the response.
	 * @param int                  $index Position of the image.
	 * @param string               $expected_mime_type Image type to assume when it names none.
	 * @return Candidate The image.
	 * @throws ResponseException When there is no image to read.
	 */
	protected function parseResponseChoiceToCandidate( array $choice_data, int $index, string $expected_mime_type = 'image/png' ): Candidate { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
		$inline = isset( $choice_data['b64_json'] ) && is_string( $choice_data['b64_json'] ) ? $choice_data['b64_json'] : '';
		$url    = isset( $choice_data['url'] ) && is_string( $choice_data['url'] ) ? $choice_data['url'] : '';
		$type   = isset( $choice_data['media_type'] ) && is_string( $choice_data['media_type'] ) ? $choice_data['media_type'] : '';

		if ( ! OpenRouterImageCatalog::can_store( $type ) ) {
			$type = $expected_mime_type;
		}

		if ( '' === $inline ) {
			if ( 1 !== preg_match( '#^https?://#i', $url ) ) {
				// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Provider exception data is not output directly.
				throw ResponseException::fromInvalidData(
					$this->providerMetadata()->getName(),
					'data[' . $index . ']',
					'The value must hold base64 encoded image data or a web address.'
				);
				// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
			}

			return parent::parseResponseChoiceToCandidate( array( 'url' => $url ), $index, $type );
		}

		/*
		 * Before 1.5.1 the AI Client parses this value with a class that reads a local file
		 * when the string names one, and "/etc/hosts" is made of base64 characters only.
		 * Marking the data for what it is keeps a response from pointing at a file on the
		 * server. Later versions take it as base64 and nothing else, and refuse the mark.
		 */
		if ( version_compare( AiClient::VERSION, '1.5.1', '<' ) ) {
			$inline = 'data:' . $type . ';base64,' . $inline;
		}

		return parent::parseResponseChoiceToCandidate( array( 'b64_json' => $inline ), $index, $type );
	}
}
