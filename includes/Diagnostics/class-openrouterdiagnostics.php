<?php
/**
 * Connection diagnostics.
 *
 * @package Zactonz\AiConnectorForOpenRouter\Diagnostics
 */

declare( strict_types=1 );

namespace Zactonz\AiConnectorForOpenRouter\Diagnostics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Zactonz\AiConnectorForOpenRouter\Metadata\OpenRouterImageCatalog;
use Zactonz\AiConnectorForOpenRouter\Metadata\OpenRouterModelMetadataDirectory;
use Zactonz\AiConnectorForOpenRouter\Provider\OpenRouterProfile;
use Zactonz\AiConnectorForOpenRouter\Settings\OpenRouterSettings;

/**
 * Adds the image catalogue to the report.
 *
 * @since 1.0.0
 */
class OpenRouterDiagnostics extends OpenRouterDiagnosticsBase {

	/**
	 * {@inheritDoc}
	 *
	 * The connection stands or falls with the general catalogue. The image catalogue only
	 * decides which image models are offered, so when it cannot be read the report says
	 * that, and counts the models the connector still offers from the last time it could.
	 *
	 * After a failed attempt the connector waits before it asks again. Once this report has
	 * read the catalogue there is nothing left to wait for, and keeping the wait would leave
	 * the model picker without the models counted here.
	 *
	 * @since 1.1.0
	 *
	 * @param bool               $connected Whether the provider answered.
	 * @param string             $endpoint Endpoint that was contacted.
	 * @param int                $status HTTP status code.
	 * @param int                $latency Round trip time in milliseconds.
	 * @param array<int, string> $model_ids Discovered model identifiers.
	 * @param string             $error Error message, when there is one.
	 * @return array<string, mixed> Diagnostic report.
	 */
	protected function report( bool $connected, string $endpoint, int $status, int $latency, array $model_ids, string $error ): array {
		if ( $connected ) {
			$directory       = new OpenRouterModelMetadataDirectory();
			$remembered      = $directory->remembered_image_model_ids();
			$image_model_ids = $this->image_model_ids();

			if ( array() === $image_model_ids ) {
				$image_model_ids = (array) $remembered;
				$error           = array() === $image_model_ids
					? __( 'The list of image models could not be read, so image models may be missing for now.', 'zactonz-ai-connector-for-openrouter' )
					: __( 'The list of image models could not be read. The connector is still using the one it read before.', 'zactonz-ai-connector-for-openrouter' );
			} elseif ( array() === $remembered ) {
				$directory->invalidateCaches();
			}

			$model_ids = array_values( array_unique( array_merge( $model_ids, $image_model_ids ) ) );
		}

		return parent::report( $connected, $endpoint, $status, $latency, $model_ids, $error );
	}

	/**
	 * Reads the image catalogue directly, as the rest of the report does.
	 *
	 * @since 1.1.0
	 *
	 * @return array<int, string> Identifiers of the image models the connector offers.
	 */
	private function image_model_ids(): array {
		$url      = OpenRouterSettings::get_base_url() . '/' . OpenRouterProfile::get( 'image_models_path' );
		$response = wp_remote_get(
			$url,
			array(
				'headers'     => OpenRouterSettings::get_request_headers( 'GET', $url ),
				'redirection' => 2,
				'timeout'     => 20,
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return array();
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		return isset( $body['data'] ) && is_array( $body['data'] )
			? array_keys( OpenRouterImageCatalog::usable_entries( $body['data'] ) )
			: array();
	}
}
