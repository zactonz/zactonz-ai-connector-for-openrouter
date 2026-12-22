# Zactonz AI Connector for OpenRouter

[![Documentation](https://img.shields.io/badge/docs-developers.zactonz.com-ff6700)](https://developers.zactonz.com/wordpress/plugins/zactonz-ai-connector-for-openrouter/)
[![Latest release](https://img.shields.io/github/v/release/zactonz/zactonz-ai-connector-for-openrouter?include_prereleases&label=release)](https://github.com/zactonz/zactonz-ai-connector-for-openrouter/releases)
[![License: GPL v2 or later](https://img.shields.io/badge/license-GPL--2.0--or--later-blue.svg)](LICENSE)
[![PHP 7.4+](https://img.shields.io/badge/PHP-7.4%2B-777bb4?logo=php)](composer.json)

Adds an OpenRouter connector to Settings > Connectors for the WordPress AI Client: hundreds of models for text and image generation.

OpenRouter is a routing gateway that exposes hundreds of models from dozens of labs behind one OpenAI-compatible API and one bill. This connector brings that catalogue into WordPress: every model your key can reach is discovered automatically, with vision, tool calling, structured output, and image generation detected per model from the OpenRouter catalogue rather than guessed.

WordPress 7.0 introduced the AI Client and a **Settings > Connectors** screen where
every provider's credentials live in one place. Core ships OpenAI, Anthropic and
Google. This plugin adds OpenRouter to that same screen, so anything built on
`wp_ai_client_prompt()` can use it without knowing anything about this plugin.

Version 1.1.0 · Developer: [Zactonz Technologies](https://zactonz.com/)

**Documentation:** [developers.zactonz.com](https://developers.zactonz.com/wordpress/plugins/zactonz-ai-connector-for-openrouter/) ·
[Releases](https://github.com/zactonz/zactonz-ai-connector-for-openrouter/releases) ·
[Report an issue](https://github.com/zactonz/zactonz-ai-connector-for-openrouter/issues)

> OpenRouter is a third-party service. This plugin is developed by Zactonz
> Technologies and is not affiliated with, endorsed by or sponsored by its owner.
> OpenRouter is a trademark of OpenRouter, Inc.

## Requirements

- WordPress 7.0 or higher
- PHP 7.4 or higher
- An OpenRouter account and API key

## Installation

1. Copy this directory to `wp-content/plugins/zactonz-ai-connector-for-openrouter/`.
2. Activate **Zactonz AI Connector for OpenRouter** from the Plugins screen.
3. Add the credentials on **Settings > Connectors**, or on **Settings > OpenRouter**.

## Credentials

You can supply the API key in three ways. They are checked in this order, and the
first one found wins:

1. A **PHP constant**, defined before WordPress loads — normally in `wp-config.php`:

   ```php
   define( 'OPENROUTER_API_KEY', 'your-api-key' );
   ```

2. An **environment variable** of the same name:

   ```bash
   export OPENROUTER_API_KEY="your-api-key"
   ```

3. The **admin field** on **Settings > Connectors**, stored in its own option and
   never rendered back into the page.

When a constant or environment variable is set, the admin field is disabled and
labelled as overridden, so nobody edits a value that cannot take effect. This is
the recommended setup for version-controlled or multi-environment sites: the key
stays out of the database and out of any export of it.

Get a key at [openrouter.ai](https://openrouter.ai/keys).

## Usage

Once the connector is configured, use it through the WordPress AI Client by
provider ID. Nothing in your code needs to reference this plugin:

```php
$text = wp_ai_client_prompt( 'Write a short WordPress release note.' )
	->using_provider( 'openrouter' )
	->generate_text();
```

To pin a specific model rather than the configured default:

```php
use Zactonz\AiConnectorForOpenRouter\Provider\OpenRouterProvider;

$model  = OpenRouterProvider::model( 'your-model-id' );
$result = $model->generateTextResult(
	array( new UserMessage( array( new MessagePart( 'Write a release note.' ) ) ) )
);
```

### Images

Ask for an image the same way. The request goes to the default image model. While none
is set, it goes to the first recommended model that can serve it:

```php
$image = wp_ai_client_prompt( 'A lighthouse at dusk, in watercolor' )
	->using_provider( 'openrouter' )
	->as_output_media_aspect_ratio( '16:9' )
	->generate_image();

if ( ! is_wp_error( $image ) ) {
	$data = base64_decode( $image->getBase64Data() ); // $image->getMimeType() names the type.
}
```

To edit a picture, or have the model work from one, add it to the prompt with
`->with_file( $url_or_data_uri )`. Anything else a model takes, such as `resolution`,
`quality`, `background` or `seed`, goes in as a custom option:

```php
use WordPress\AiClient\Providers\Models\DTO\ModelConfig;

$config = new ModelConfig();
$config->setCustomOption( 'resolution', '2K' );

$image = wp_ai_client_prompt( 'A lighthouse at dusk, in watercolor' )
	->using_provider( 'openrouter' )
	->using_model_config( $config )
	->generate_image();
```

OpenRouter's [image generation guide](https://openrouter.ai/docs/guides/overview/multimodal/image-generation)
lists the fields.

If you ask for a remote file instead of the image data, OpenRouter returns a link that
expires after 24 hours. Download the image rather than storing the link.

### Streaming

The AI Client has no provider-neutral streaming contract yet, so the text model
exposes `generateStreamResult()`. Each event has a `type` of `content_delta`,
`thinking_delta`, `tool_call_delta` or `done`. Return `false` from the callback to
stop and receive the partial result.

```php
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\DTO\UserMessage;
use Zactonz\AiConnectorForOpenRouter\Provider\OpenRouterProvider;

$model  = OpenRouterProvider::model( 'your-model-id' );
$result = $model->generateStreamResult(
	array( new UserMessage( array( new MessagePart( 'Write a release note.' ) ) ) ),
	static function ( array $event ) {
		if ( 'content_delta' === $event['type'] ) {
			echo esc_html( $event['delta'] );
			flush();
		}
	}
);
```

Streaming is an ordinary `wp_remote_post()`. The body arrives through the
`requests-request.progress` action that WordPress has bridged from the Requests
library since 4.7, so there is no cURL call anywhere in this plugin. Where a host
has no transport that delivers incrementally, the whole response is replayed
through the same parser: every event still arrives, just at once.

## Configuration

| Setting | Purpose |
| --- | --- |
| API key | The credential sent with every request. Stored in its own option and never rendered back. |
| Default models | One default per capability: text, and whichever of vision, images, embeddings and tool calling this provider supports. |
| Reasoning effort | Applied to the default text model when the model reports reasoning support. |
| API base URL | Overrides the default endpoint for a proxy or private gateway. |
| Timeouts | Separate request windows for text, embeddings and images. |

## Model discovery

Models are listed from the OpenRouter catalogue your API key can reach. Image models come from its separate image catalogue, which also says which aspect ratios, file formats and reference images each one accepts. Models that only OpenRouter's batch API serves, and image models that return SVG or take no prompt, are left out.

Each model is offered as vision, tool-calling, structured-output or image-generation capable according to what OpenRouter publishes about it, and the connector falls back to the model identifier only where OpenRouter publishes nothing.

## Diagnostics

**Settings > OpenRouter** has a diagnostics button reporting the endpoint,
HTTP status, latency, number of discovered models, any configured defaults missing
from the current model list, and the AI Client version. Credentials never appear in
the report. The same check is registered as a WordPress Site Health test.

## Development

```bash
composer install
composer lint
```

`composer lint` runs PHP_CodeSniffer against the WordPress standards, PHPStan at
level 8, and the PHPUnit suite.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## Security

See [SECURITY.md](SECURITY.md) for how to report a vulnerability.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
