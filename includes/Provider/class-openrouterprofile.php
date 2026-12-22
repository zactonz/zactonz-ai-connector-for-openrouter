<?php
/**
 * Static description of the OpenRouter API.
 *
 * Generated from providers/providers.php. Every value that differs between the
 * connectors in this family is held here, so the rest of the plugin is shared.
 *
 * @package Zactonz\AiConnectorForOpenRouter\Provider
 */

declare( strict_types=1 );

namespace Zactonz\AiConnectorForOpenRouter\Provider;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class holding the provider profile.
 *
 * @since 1.0.0
 */
class OpenRouterProfile {

	/**
	 * Returns the raw profile data.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, mixed> Profile data.
	 */
	public static function data(): array {
		// phpcs:disable PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- Provider addresses registered with the WordPress AI Client, not a direct integration.
		return array(
			'releases'          => array(
				array(
					'version' => '1.1.0',
					'date'    => '2026-12-22',
					'notice'  => 'Adds image generation and editing with the image models OpenRouter lists, and stops batch-only models, which cannot answer a request from WordPress, being offered.',
					'changes' => array(
						'Added image generation. Any WordPress feature that asks the AI Client for a picture can now use the models in OpenRouter\'s image catalogue, and can pass along images for the model to edit or work from.',
						'Added the aspect ratios, orientations, file formats and number of images each model accepts, so a request goes to a model that can serve it.',
						'Added a default image model and an image timeout to the settings screen.',
						'Added the image catalogue to the diagnostics and the Site Health test. Text models keep working when it cannot be read.',
						'Fixed batch-only models being offered. OpenRouter lists a discounted :batch copy of many models that only its batch API serves, so WordPress could never get an answer from one.',
						'Fixed the settings screen guessing what each model can do on a site with a persistent object cache, such as Redis. The details are read from the OpenRouter catalogue there too.',
					),
				),
				array(
					'version' => '1.0.2',
					'date'    => '2026-10-29',
					'notice'  => 'Fixes a reply arriving empty when the provider answers in content chunks, stops models meant for other tasks being offered as text models, and makes the reasoning effort selector agree with what the connector accepts.',
					'changes' => array(
						'Fixed a reply arriving empty when the provider answers with a list of content chunks rather than a single string, which the AI Client\'s parser does not read. The chunks were being dropped, so the request looked successful and returned nothing.',
						'Fixed models the provider serves for other tasks - transcription, speech, moderation and the like - being offered as text models. The task the provider declares is now believed, rather than guessed from the model\'s name.',
						'Fixed entries the provider marks as internal reaching the model picker. They answer the listing but are not products.',
						'Fixed the reasoning effort selector being able to offer a level the connector would not then accept. The list the selector is built from and the list that is accepted are now the same one, and are tested against each other.',
						'Changed the reasoning effort description, which said a model that always reasons ignores the setting. Which levels a model accepts is the provider\'s business, and a model may ignore or refuse the level chosen.',
						'Changed the base URL override wording, which did not say that WordPress restricts which hosts and ports an outbound request may reach.',
					),
				),
				array(
					'version' => '1.0.1',
					'date'    => '2026-10-05',
					'notice'  => 'Corrects the feature list and stops a model the provider has retired being offered, or chosen as the default.',
					'changes' => array(
						'Fixed the feature list promising request timeouts for embeddings and images. This connector offers neither, and only the text timeout exists.',
						'Fixed a model the provider marks inactive being offered, and sorted ahead of the rest, so a site with no default set could pick one that no longer serves traffic.',
						'Fixed a callback that throws on the final stream event escaping raw instead of the wrapped error every other path reports.',
						'Changed the model discovery wording, which claimed capabilities are read from the provider rather than guessed. Where a provider publishes no per-model capability data the connector falls back to inference, so the claim was not true everywhere.',
						'Fixed the model-discovery answer in the FAQ, which described capability detection for embeddings this connector does not offer, and repeated the discovery claim corrected above.',
						'Fixed the settings screen reporting no saved API key, and hiding the control that removes it, on a site where AI support is switched off. The key is read back from the AI Client, which WordPress only populates while it is wiring connectors.',
					),
				),
				array(
					'version' => '1.0.0',
					'date'    => '2026-09-17',
					'notice'  => 'Initial release.',
					'changes' => array(
						'initial',
					),
				),
			),
			'name'              => 'OpenRouter',
			'article'           => 'An',
			'class'             => 'OpenRouter',
			'provider_id'       => 'openrouter',
			'menu_title'        => 'OpenRouter',
			'const_prefix'      => 'ZCTZ_OPENROUTER',
			'option_prefix'     => 'zctz_openrouter',
			'api_key_constant'  => 'OPENROUTER_API_KEY',
			'homepage'          => 'https://openrouter.ai/',
			'api_key_url'       => 'https://openrouter.ai/keys',
			'docs_url'          => 'https://openrouter.ai/docs',
			'default_base_url'  => 'https://openrouter.ai/api/v1',
			'auth'              => 'bearer',
			'auth_header'       => 'Authorization',
			'models_path'       => 'models',
			'image_models_path' => 'images/models',
			'image_preference'  => array(
				'google/gemini-3.1-flash-image',
				'google/gemini-3-pro-image',
				'openai/gpt-image-2.6-flare',
				'openai/gpt-image-2.5-flare',
				'google/gemini-2.5-flash-image',
			),
			'short_description' => 'Adds an OpenRouter connector to Settings > Connectors for the WordPress AI Client: hundreds of models for text and image generation.',
			'description'       => 'Text generation, image generation, vision, and tool calling through OpenRouter, a single gateway in front of hundreds of models.',
			'summary'           => 'OpenRouter is a routing gateway that exposes hundreds of models from dozens of labs behind one OpenAI-compatible API and one bill. This connector brings that catalogue into WordPress: every model your key can reach is discovered automatically, with vision, tool calling, structured output, and image generation detected per model from the OpenRouter catalogue rather than guessed.',
			'tags'              => 'connector, openrouter, ai, ai-client, image-generation',
			'capabilities'      => array(
				'text'              => true,
				'vision'            => true,
				'tools'             => true,
				'structured'        => true,
				'structured_schema' => true,
				'embedding'         => false,
				'image'             => true,
				'reasoning'         => true,
			),
			'extra_headers'     => array(
				'HTTP-Referer' => '{site_url}',
				'X-Title'      => '{site_name}',
			),
			'model_notes'       => 'Models are listed from the OpenRouter catalogue your API key can reach. Image models come from its separate image catalogue, which also says which aspect ratios, file formats and reference images each one accepts. Models that only OpenRouter\'s batch API serves, and image models that return SVG or take no prompt, are left out.',
			'trademark'         => 'OpenRouter is a trademark of OpenRouter, Inc.',
			'terms_url'         => 'https://openrouter.ai/terms',
			'privacy_url'       => 'https://openrouter.ai/privacy',
			'service_note'      => 'It also sends your site URL and site name in the HTTP-Referer and X-Title headers OpenRouter uses for attribution, so requests appear under your site in the OpenRouter activity view. OpenRouter keeps its image models in a second catalogue, which is requested at the same times.',
			'logo_color'        => '#6467F2',
			'logo_text'         => '#FFFFFF',
			'tagline'           => 'Hundreds of models behind one API key',
			'asset_color'       => '#6467F2',
			'asset_text'        => '#FFFFFF',
		);
		// phpcs:enable PluginCheck.CodeAnalysis.AIProvider.DirectIntegration
	}

	/**
	 * Returns one profile value.
	 *
	 * @since 1.0.0
	 *
	 * @param string $key Profile key.
	 * @param mixed  $default_value Value returned when the key is absent.
	 * @return mixed Profile value.
	 */
	public static function get( string $key, $default_value = '' ) {
		$data = self::data();

		return array_key_exists( $key, $data ) ? $data[ $key ] : $default_value;
	}

	/**
	 * Returns the AI Client provider ID.
	 *
	 * @since 1.0.0
	 *
	 * @return string Provider ID.
	 */
	public static function id(): string {
		return (string) self::get( 'provider_id' );
	}

	/**
	 * Returns the provider display name.
	 *
	 * @since 1.0.0
	 *
	 * @return string Provider name.
	 */
	public static function name(): string {
		return (string) self::get( 'name' );
	}

	/**
	 * Returns the provider home page.
	 *
	 * @since 1.0.0
	 *
	 * @return string Home page URL.
	 */
	public static function homepage(): string {
		return (string) self::get( 'homepage' );
	}

	/**
	 * Returns the page where an API key is issued.
	 *
	 * @since 1.0.0
	 *
	 * @return string API key URL.
	 */
	public static function api_key_url(): string {
		return (string) self::get( 'api_key_url' );
	}

	/**
	 * Returns the provider documentation URL.
	 *
	 * @since 1.0.0
	 *
	 * @return string Documentation URL.
	 */
	public static function docs_url(): string {
		return (string) self::get( 'docs_url' );
	}

	/**
	 * Returns the default API base URL.
	 *
	 * @since 1.0.0
	 *
	 * @return string Base URL without a trailing slash.
	 */
	public static function default_base_url(): string {
		return rtrim( (string) self::get( 'default_base_url' ), '/' );
	}

	/**
	 * Returns the authentication scheme.
	 *
	 * @since 1.0.0
	 *
	 * @return string One of bearer, header, or sigv4.
	 */
	public static function auth_scheme(): string {
		return (string) self::get( 'auth', 'bearer' );
	}

	/**
	 * Returns the header carrying the credential.
	 *
	 * @since 1.0.0
	 *
	 * @return string Header name.
	 */
	public static function auth_header(): string {
		return (string) self::get( 'auth_header', 'Authorization' );
	}

	/**
	 * Returns the constant and environment variable used to override the API key.
	 *
	 * @since 1.0.0
	 *
	 * @return string Constant name.
	 */
	public static function api_key_constant(): string {
		return (string) self::get( 'api_key_constant' );
	}

	/**
	 * Returns the path of the model listing endpoint.
	 *
	 * @since 1.0.0
	 *
	 * @return string Relative path.
	 */
	public static function models_path(): string {
		return (string) self::get( 'models_path', 'models' );
	}

	/**
	 * Returns the fallback model listing path, if the provider has one.
	 *
	 * @since 1.0.0
	 *
	 * @return string Relative path, or an empty string.
	 */
	public static function models_fallback_path(): string {
		return (string) self::get( 'models_fallback', '' );
	}

	/**
	 * Returns the default request timeout in seconds.
	 *
	 * @since 1.0.0
	 *
	 * @return float Timeout in seconds.
	 */
	public static function default_timeout(): float {
		$timeout = self::get( 'default_timeout', 180 );

		return is_numeric( $timeout ) ? (float) $timeout : 180.0;
	}

	/**
	 * Checks whether the provider can offer one capability at all.
	 *
	 * A true value only allows the capability. Whether an individual model
	 * advertises it is decided from the provider's own model listing.
	 *
	 * @since 1.0.0
	 *
	 * @param string $capability Capability key.
	 * @return bool True when the capability is possible for this provider.
	 */
	public static function supports( string $capability ): bool {
		$capabilities = self::get( 'capabilities', array() );

		return is_array( $capabilities ) && ! empty( $capabilities[ $capability ] );
	}

	/**
	 * Returns provider-specific headers sent with every request.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string> Header map.
	 */
	public static function extra_headers(): array {
		$headers = self::get( 'extra_headers', array() );
		if ( ! is_array( $headers ) || empty( $headers ) ) {
			return array();
		}

		$replacements = array(
			'{site_url}'  => function_exists( 'home_url' ) ? (string) home_url() : '',
			'{site_name}' => function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : '',
		);

		$resolved = array();
		foreach ( $headers as $name => $value ) {
			$value = strtr( (string) $value, $replacements );
			if ( '' === $value ) {
				continue;
			}
			$resolved[ (string) $name ] = $value;
		}

		return $resolved;
	}

	/**
	 * Returns the admin note describing where models come from.
	 *
	 * @since 1.0.0
	 *
	 * @return string Admin note.
	 */
	public static function model_notes(): string {
		return (string) self::get( 'model_notes' );
	}
}
