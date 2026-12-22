<?php

declare( strict_types=1 );

namespace Zactonz\AiConnectorForOpenRouter\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Zactonz\AiConnectorForOpenRouter\Http\OpenRouterRequestAuthentication;
use Zactonz\AiConnectorForOpenRouter\Metadata\OpenRouterModelMetadataDirectory;
use Zactonz\AiConnectorForOpenRouter\Models\OpenRouterImageGenerationModel;
use Zactonz\AiConnectorForOpenRouter\Models\OpenRouterTextAndImageGenerationModel;
use Zactonz\AiConnectorForOpenRouter\Models\OpenRouterTextGenerationModel;
use Zactonz\AiConnectorForOpenRouter\Provider\OpenRouterProvider;
use Zactonz\AiConnectorForOpenRouter\Tests\Support\FakeHttpTransporter;
use Zactonz\AiConnectorForOpenRouter\Tests\Support\PassthroughAuthentication;
use WordPress\AiClient\Common\Exception\InvalidArgumentException;
use WordPress\AiClient\Files\DTO\File;
use WordPress\AiClient\Files\Enums\FileTypeEnum;
use WordPress\AiClient\Files\Enums\MediaOrientationEnum;
use WordPress\AiClient\Messages\DTO\Message;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\Enums\MessagePartChannelEnum;
use WordPress\AiClient\Messages\Enums\MessageRoleEnum;
use WordPress\AiClient\Providers\Http\DTO\RequestOptions;
use WordPress\AiClient\Providers\Http\DTO\Response;
use WordPress\AiClient\Providers\Http\Exception\ClientException;
use WordPress\AiClient\Providers\Http\Exception\ResponseException;
use WordPress\AiClient\Providers\Models\DTO\ModelConfig;
use WordPress\AiClient\Providers\Models\ImageGeneration\Contracts\ImageGenerationModelInterface;

class ImageGenerationModelTest extends TestCase {

	private const PNG  = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
	private const DUAL = 'google/gemini-3-pro-image';
	private const ONLY = 'openai/gpt-image-2.6-flare';

	/** @var FakeHttpTransporter */
	private $transporter;

	protected function setUp(): void {
		zctz_test_reset_credentials();
		$GLOBALS['zctz_test_options'] = array();
		zctz_test_seed_settings();
	}

	/** @param array<string, mixed>|Response|null $answer */
	private function model( string $model_id = self::ONLY, $answer = null, ?ModelConfig $config = null ): ImageGenerationModelInterface {
		$listings  = array();
		foreach ( array( 'models.json', 'image-models.json' ) as $fixture ) {
			$listings[] = FakeHttpTransporter::json( json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/' . $fixture ), true ) );
		}

		$directory = new OpenRouterModelMetadataDirectory();
		$directory->setHttpTransporter( new FakeHttpTransporter( $listings ) );
		$directory->setRequestAuthentication( new PassthroughAuthentication() );

		$create = new \ReflectionMethod( OpenRouterProvider::class, 'createModel' );
		if ( PHP_VERSION_ID < 80100 ) {
			$create->setAccessible( true );
		}

		$this->transporter = new FakeHttpTransporter(
			array( $answer instanceof Response ? $answer : FakeHttpTransporter::json( $answer ?? $this->answer() ) )
		);

		$model = $create->invoke( null, $directory->getModelMetadata( $model_id ), OpenRouterProvider::metadata() );
		$model->setHttpTransporter( $this->transporter );
		$model->setRequestAuthentication( new OpenRouterRequestAuthentication( 'zctz-test-key' ) );
		if ( null !== $config ) {
			$model->setConfig( $config );
		}

		return $model;
	}

	/** @return array<string, mixed> The answer documented for the image API. */
	private function answer( array $image = array( 'b64_json' => self::PNG, 'media_type' => 'image/png' ) ): array {
		return array(
			'created' => 1748372400,
			'data'    => array( $image ),
			'usage'   => array(
				'prompt_tokens'     => 16,
				'completion_tokens' => 272,
				'total_tokens'      => 288,
				'cost'              => 0.011,
			),
		);
	}

	/** @param mixed ...$parts Text, files or message parts. */
	private function message( ...$parts ): Message {
		return new Message(
			MessageRoleEnum::user(),
			array_map(
				static function ( $part ): MessagePart {
					return $part instanceof MessagePart ? $part : new MessagePart( $part );
				},
				$parts
			)
		);
	}

	/** @return array<string, mixed> */
	private function sent(): array {
		return (array) $this->transporter->lastRequest()->getData();
	}

	private function config( callable $set ): ModelConfig {
		$config = new ModelConfig();
		$set( $config );

		return $config;
	}

	public function test_a_prompt_becomes_the_smallest_request_the_api_takes(): void {
		$this->model()->generateImageResult( array( $this->message( 'A lighthouse at dusk.' ) ) );
		$request = $this->transporter->lastRequest();

		$this->assertSame( 'POST', $request->getMethod()->value );
		$this->assertSame( 'https://openrouter.ai/api/v1/images/generations', $request->getUri() );
		$this->assertSame( 'application/json', $request->getHeaderAsString( 'Content-Type' ) );
		$this->assertSame( 'Bearer zctz-test-key', $request->getHeaderAsString( 'Authorization' ) );
		$this->assertSame(
			array(
				'model'           => self::ONLY,
				'prompt'          => 'A lighthouse at dusk.',
				'response_format' => 'b64_json',
			),
			$this->sent()
		);
	}

	public function test_the_answer_becomes_a_file_wordpress_can_store(): void {
		$answer = new Response( 200, array( 'X-Generation-Id' => 'gen-img-1' ), (string) json_encode( $this->answer( array( 'b64_json' => self::PNG, 'media_type' => 'image/webp' ) ) ) );
		$result = $this->model( self::ONLY, $answer )->generateImageResult( array( $this->message( 'A lighthouse.' ) ) );
		$file   = $result->toImageFile();

		$this->assertTrue( $file->isInline() );
		$this->assertSame( self::PNG, $file->getBase64Data() );
		$this->assertSame( 'image/webp', $file->getMimeType(), 'The type the provider reports is the one to store.' );
		$this->assertSame( 'gen-img-1', $result->getId() );
		$this->assertSame( array( 16, 272, 288 ), array( $result->getTokenUsage()->getPromptTokens(), $result->getTokenUsage()->getCompletionTokens(), $result->getTokenUsage()->getTotalTokens() ) );
	}

	public function test_several_images_come_back_as_several_candidates(): void {
		$answer         = $this->answer();
		$answer['data'] = array_fill( 0, 3, $answer['data'][0] );
		$result         = $this->model( self::ONLY, $answer, $this->config( static function ( $config ) { $config->setCandidateCount( 3 ); } ) )
			->generateImageResult( array( $this->message( 'Three lighthouses.' ) ) );

		$this->assertSame( 3, $this->sent()['n'] );
		$this->assertCount( 3, $result->toImageFiles() );
	}

	public function test_one_image_is_not_asked_for_by_number(): void {
		$this->model( self::ONLY, null, $this->config( static function ( $config ) { $config->setCandidateCount( 1 ); } ) )
			->generateImageResult( array( $this->message( 'A lighthouse.' ) ) );

		$this->assertArrayNotHasKey( 'n', $this->sent() );
	}

	public function test_pictures_travel_with_the_prompt(): void {
		$this->model()->generateImageResult(
			array( $this->message( 'Make the sky stormy.', new File( self::PNG, 'image/png' ), new File( 'https://example.com/beach.jpg' ) ) )
		);

		$this->assertSame(
			array(
				array( 'type' => 'image_url', 'image_url' => array( 'url' => 'data:image/png;base64,' . self::PNG ) ),
				array( 'type' => 'image_url', 'image_url' => array( 'url' => 'https://example.com/beach.jpg' ) ),
			),
			$this->sent()['input_references']
		);
	}

	public function test_a_conversation_is_read_as_one_prompt(): void {
		$config = $this->config( static function ( $config ) { $config->setSystemInstruction( 'Paint in watercolor.' ); } );
		$this->model( self::DUAL, null, $config )->generateImageResult(
			array(
				$this->message( 'A lighthouse.' ),
				new Message(
					MessageRoleEnum::model(),
					array(
						new MessagePart( 'The user wants a lighthouse.', MessagePartChannelEnum::thought() ),
						new MessagePart( new File( self::PNG, 'image/png' ) ),
					)
				),
				$this->message( ' ', 'Now at night.' ),
			)
		);

		$this->assertSame( "Paint in watercolor.\n\nA lighthouse.\n\nNow at night.", $this->sent()['prompt'] );
		$this->assertCount( 1, $this->sent()['input_references'], 'The picture drawn earlier is what the next turn changes.' );
	}

	public function test_a_prompt_that_looks_empty_to_php_is_still_sent(): void {
		$this->model()->generateImageResult( array( $this->message( '0' ) ) );

		$this->assertSame( '0', $this->sent()['prompt'] );
	}

	public function test_the_shape_and_format_are_sent_in_the_fields_the_api_reads(): void {
		$config = $this->config(
			static function ( $config ) {
				$config->setOutputMediaAspectRatio( '16:9' );
				$config->setOutputMediaOrientation( MediaOrientationEnum::landscape() );
				$config->setOutputMimeType( 'image/jpeg' );
			}
		);
		$result = $this->model( self::ONLY, $this->answer( array( 'b64_json' => self::PNG ) ), $config )->generateImageResult( array( $this->message( 'A lighthouse.' ) ) );

		$this->assertSame( '16:9', $this->sent()['aspect_ratio'], 'A ratio says more than an orientation.' );
		$this->assertSame( 'jpeg', $this->sent()['output_format'] );
		$this->assertArrayNotHasKey( 'size', $this->sent() );
		$this->assertSame( 'image/jpeg', $result->toImageFile()->getMimeType(), 'Without a reported type, the one asked for is the best answer.' );
	}

	public function test_an_orientation_is_sent_as_a_ratio(): void {
		$this->model( self::DUAL, null, $this->config( static function ( $config ) { $config->setOutputMediaOrientation( MediaOrientationEnum::portrait() ); } ) )
			->generateImageResult( array( $this->message( 'A lighthouse.' ) ) );

		$this->assertSame( '2:3', $this->sent()['aspect_ratio'] );
	}

	/** @dataProvider choices_a_model_does_not_offer */
	public function test_a_named_model_refuses_what_it_does_not_offer( string $model_id, callable $set, string $choice ): void {
		$model = $this->model( $model_id, null, $this->config( $set ) );

		try {
			$model->generateImageResult( array( $this->message( 'A lighthouse.' ) ) );
			$this->fail( 'The request should not have been sent.' );
		} catch ( InvalidArgumentException $e ) {
			$this->assertSame( sprintf( 'The model %1$s does not offer %2$s images.', $model_id, $choice ), $e->getMessage() );
			$this->assertCount( 0, $this->transporter->requests );
		}
	}

	/** @return array<string, array{string, callable, string}> */
	public static function choices_a_model_does_not_offer(): array {
		return array(
			'a ratio'                       => array( self::DUAL, static function ( $config ) { $config->setOutputMediaAspectRatio( '17:3' ); }, '17:3' ),
			'an orientation'                => array( 'tencent/hy-world-2.1-panorama', static function ( $config ) { $config->setOutputMediaOrientation( MediaOrientationEnum::landscape() ); }, 'landscape' ),
			'a format'                      => array( 'black-forest-labs/flux.2-pro', static function ( $config ) { $config->setOutputMimeType( 'image/webp' ); }, 'image/webp' ),
			'any format'                    => array( self::DUAL, static function ( $config ) { $config->setOutputMimeType( 'image/png' ); }, 'image/png' ),
			'a format it writes text in'    => array( self::DUAL, static function ( $config ) { $config->setOutputMimeType( 'application/json' ); }, 'application/json' ),
		);
	}

	public function test_an_address_can_be_asked_for_instead_of_the_data(): void {
		$answer = $this->answer( array( 'url' => 'https://openrouter.ai/media/lighthouse', 'media_type' => 'image/png', 'expires_at' => 1748458800 ) );
		$config = $this->config( static function ( $config ) { $config->setOutputFileType( FileTypeEnum::remote() ); } );
		$file   = $this->model( self::ONLY, $answer, $config )->generateImageResult( array( $this->message( 'A lighthouse.' ) ) )->toImageFile();

		$this->assertSame( 'url', $this->sent()['response_format'] );
		$this->assertSame( 'https://openrouter.ai/media/lighthouse', $file->getUrl() );
	}

	public function test_fields_the_ai_client_has_no_name_for_are_custom_options(): void {
		$config = $this->config(
			static function ( $config ) {
				$config->setCustomOption( 'resolution', '2K' );
				$config->setCustomOption( 'openrouter.request_timeout', 45 );
			}
		);
		$this->model( self::DUAL, null, $config )->generateImageResult( array( $this->message( 'A lighthouse.' ) ) );

		$this->assertSame( '2K', $this->sent()['resolution'] );
		$this->assertArrayNotHasKey( 'openrouter.request_timeout', $this->sent() );
		$this->assertSame( 45.0, $this->transporter->lastRequest()->getOptions()->getTimeout() );
	}

	public function test_a_custom_option_cannot_replace_a_field_of_the_request(): void {
		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( '"model"' );

		$this->model( self::ONLY, null, $this->config( static function ( $config ) { $config->setCustomOption( 'model', 'another/model' ); } ) )
			->generateImageResult( array( $this->message( 'A lighthouse.' ) ) );
	}

	public function test_the_image_timeout_applies(): void {
		$GLOBALS['zctz_test_options']['zctz_openrouter_settings']['image_request_timeout'] = 240;
		$this->model()->generateImageResult( array( $this->message( 'A lighthouse.' ) ) );

		$this->assertSame( 240.0, $this->transporter->lastRequest()->getOptions()->getTimeout() );
	}

	public function test_a_picture_alone_is_not_a_prompt(): void {
		$this->expectException( InvalidArgumentException::class );
		$this->model()->generateImageResult( array( $this->message( new File( self::PNG, 'image/png' ) ) ) );
	}

	public function test_only_pictures_can_accompany_a_prompt(): void {
		$this->expectException( InvalidArgumentException::class );
		$this->model()->generateImageResult( array( $this->message( 'A lighthouse.', new File( 'JVBERi0=', 'application/pdf' ) ) ) );
	}

	/** @dataProvider answers_without_an_image */
	public function test_an_answer_without_an_image_is_an_error( array $answer ): void {
		$this->expectException( \Throwable::class );
		$this->model( self::ONLY, $answer )->generateImageResult( array( $this->message( 'A lighthouse.' ) ) );
	}

	/** @return array<string, array{array<string, mixed>}> */
	public static function answers_without_an_image(): array {
		return array(
			'nothing'             => array( array( 'created' => 1 ) ),
			'an empty list'       => array( array( 'data' => array() ) ),
			'a list of nothing'   => array( array( 'data' => array( array() ) ) ),
			'a word'              => array( array( 'data' => 'done' ) ),
			'a list of words'     => array( array( 'data' => array( 'done' ) ) ),
			'empty data'          => array( array( 'data' => array( array( 'b64_json' => '' ) ) ) ),
			'data that is not'    => array( array( 'data' => array( array( 'b64_json' => 'not base64!' ) ) ) ),
			'a script address'    => array( array( 'data' => array( array( 'url' => 'javascript:alert(1)' ) ) ) ),
		);
	}

	public function test_an_answer_can_never_name_a_file_on_the_server(): void {
		$path = sys_get_temp_dir() . '/zctz' . bin2hex( random_bytes( 6 ) );
		$this->assertNotFalse( file_put_contents( $path, 'a secret on this server' ) );
		$secret = base64_encode( 'a secret on this server' );

		try {
			foreach ( array( 'b64_json' => array( $path, 'file://' . $path ), 'url' => array( $path, 'file://' . $path ) ) as $field => $values ) {
				foreach ( $values as $value ) {
					$data = '';
					try {
						$data = (string) $this->model( self::ONLY, $this->answer( array( $field => $value ) ) )
							->generateImageResult( array( $this->message( 'A lighthouse.' ) ) )->toImageFile()->getBase64Data();
					} catch ( \Throwable $e ) {
						$this->assertStringNotContainsString( 'secret', $e->getMessage() );
					}
					$this->assertStringNotContainsString( $secret, $data );
				}
			}
		} finally {
			unlink( $path );
		}
	}

	public function test_a_reported_type_that_is_no_image_type_is_ignored(): void {
		foreach ( array( 'text/html', 'image/', 'image/png; charset=x', "image/png\n", 42 ) as $type ) {
			$file = $this->model( self::ONLY, $this->answer( array( 'b64_json' => self::PNG, 'media_type' => $type ) ) )
				->generateImageResult( array( $this->message( 'A lighthouse.' ) ) )->toImageFile();

			$this->assertSame( 'image/png', $file->getMimeType() );
		}
	}

	/** @dataProvider reported_types */
	public function test_only_a_type_wordpress_can_store_is_believed( string $reported, string $expected ): void {
		foreach ( array( array( 'b64_json' => self::PNG ), array( 'url' => 'https://openrouter.ai/media/lighthouse' ) ) as $image ) {
			$file = $this->model( self::ONLY, $this->answer( $image + array( 'media_type' => $reported ) ) )
				->generateImageResult( array( $this->message( 'A lighthouse.' ) ) )->toImageFile();

			$this->assertSame( $expected, $file->getMimeType() );
		}
	}

	/** @return array<string, array{string, string}> */
	public static function reported_types(): array {
		return array(
			'png'          => array( 'image/png', 'image/png' ),
			'jpeg'         => array( 'image/jpeg', 'image/jpeg' ),
			'webp'         => array( 'image/webp', 'image/webp' ),
			'gif'          => array( 'image/gif', 'image/gif' ),
			'svg'          => array( 'image/svg+xml', 'image/png' ),
			'unknown type' => array( 'image/x-anything', 'image/png' ),
		);
	}

	public function test_a_refusal_keeps_the_reason_the_provider_gave(): void {
		$answer = FakeHttpTransporter::json( array( 'error' => array( 'code' => 402, 'message' => 'Insufficient credits' ) ), 402 );

		$this->expectException( ClientException::class );
		$this->expectExceptionMessage( 'Insufficient credits' );

		$this->model( self::ONLY, $answer )->generateImageResult( array( $this->message( 'A lighthouse.' ) ) );
	}

	public function test_missing_images_are_reported_as_the_provider_s_fault(): void {
		$this->expectException( ResponseException::class );
		$this->model( self::ONLY, array( 'created' => 1 ) )->generateImageResult( array( $this->message( 'A lighthouse.' ) ) );
	}

	public function test_a_large_image_survives_the_trip(): void {
		$image = base64_encode( random_bytes( 6 * 1024 * 1024 ) );
		$file  = $this->model( self::ONLY, $this->answer( array( 'b64_json' => $image ) ) )
			->generateImageResult( array( $this->message( 'A lighthouse.' ) ) )->toImageFile();

		$this->assertSame( strlen( $image ), strlen( (string) $file->getBase64Data() ) );
	}

	public function test_each_model_gets_the_class_its_tasks_need(): void {
		$this->assertInstanceOf( OpenRouterImageGenerationModel::class, $this->model( self::ONLY ) );
		$this->assertNotInstanceOf( OpenRouterTextGenerationModel::class, $this->model( self::ONLY ) );

		$both = $this->model( self::DUAL );
		$this->assertInstanceOf( OpenRouterTextAndImageGenerationModel::class, $both );
		$this->assertInstanceOf( OpenRouterTextGenerationModel::class, $both );
	}

	public function test_a_model_that_does_both_sends_each_task_to_its_own_address(): void {
		$text = $this->model(
			self::DUAL,
			array(
				'id'      => 'gen-1',
				'choices' => array( array( 'message' => array( 'role' => 'assistant', 'content' => 'A tall tower with a light.' ), 'finish_reason' => 'stop' ) ),
			)
		);
		$this->assertSame( 'A tall tower with a light.', $text->generateTextResult( array( $this->message( 'What is a lighthouse?' ) ) )->toText() );
		$this->assertStringEndsWith( '/chat/completions', $this->transporter->lastRequest()->getUri() );

		$image   = $this->model( self::DUAL, null, $this->config( static function ( $config ) { $config->setOutputMediaAspectRatio( '16:9' ); } ) );
		$options = new RequestOptions();
		$options->setMaxRedirects( 0 );
		$image->setRequestOptions( $options );
		$image->generateImageResult( array( $this->message( 'A lighthouse.' ) ) );
		$request = $this->transporter->lastRequest();

		$this->assertStringEndsWith( '/images/generations', $request->getUri() );
		$this->assertSame( '16:9', $this->sent()['aspect_ratio'] );
		$this->assertSame( 'Bearer zctz-test-key', $request->getHeaderAsString( 'Authorization' ) );
		$this->assertSame( 0, $request->getOptions()->getMaxRedirects(), 'What the caller asked of the connection still applies.' );
	}
}
