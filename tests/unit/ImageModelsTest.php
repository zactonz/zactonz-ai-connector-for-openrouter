<?php

declare( strict_types=1 );

namespace Zactonz\AiConnectorForOpenRouter\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Zactonz\AiConnectorForOpenRouter\Metadata\OpenRouterModelMetadataDirectory;
use Zactonz\AiConnectorForOpenRouter\Tests\Support\FakeHttpTransporter;
use Zactonz\AiConnectorForOpenRouter\Tests\Support\MemoryCache;
use Zactonz\AiConnectorForOpenRouter\Tests\Support\PassthroughAuthentication;
use WordPress\AiClient\AiClient;
use WordPress\AiClient\Files\DTO\File;
use WordPress\AiClient\Files\Enums\FileTypeEnum;
use WordPress\AiClient\Files\Enums\MediaOrientationEnum;
use WordPress\AiClient\Messages\DTO\Message;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\Enums\MessageRoleEnum;
use WordPress\AiClient\Messages\Enums\ModalityEnum;
use WordPress\AiClient\Providers\Models\DTO\ModelConfig;
use WordPress\AiClient\Providers\Models\DTO\ModelRequirements;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;

require_once dirname( __DIR__ ) . '/support/MemoryCache.php';

class ImageModelsTest extends TestCase {

	private const TRANSIENT = 'zctz_openrouter_image_models';

	/** @var FakeHttpTransporter */
	private $transporter;

	protected function setUp(): void {
		zctz_test_reset_credentials();
		$GLOBALS['zctz_test_options'] = array();
	}

	protected function tearDown(): void {
		AiClient::setCache( null );
	}

	private function listing( string $fixture ): array {
		return json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/' . $fixture ), true );
	}

	/** @param list<\WordPress\AiClient\Providers\Http\DTO\Response>|null $responses */
	private function directory( ?array $responses = null ): OpenRouterModelMetadataDirectory {
		$this->transporter = new FakeHttpTransporter(
			$responses ?? array(
				FakeHttpTransporter::json( $this->listing( 'models.json' ) ),
				FakeHttpTransporter::json( $this->listing( 'image-models.json' ) ),
			)
		);

		$directory = new OpenRouterModelMetadataDirectory();
		$directory->setHttpTransporter( $this->transporter );
		$directory->setRequestAuthentication( new PassthroughAuthentication() );

		return $directory;
	}

	private function choose( array $models ): void {
		$settings = array();
		foreach ( $models as $capability => $model_id ) {
			$settings[ 'model_' . $capability ] = $model_id;
		}
		$GLOBALS['zctz_test_options']['zctz_openrouter_settings'] = $settings;
	}

	/** @return list<string> */
	private function ids( OpenRouterModelMetadataDirectory $directory ): array {
		return array_map(
			static function ( $model ): string {
				return $model->getId();
			},
			$directory->listModelMetadata()
		);
	}

	/** @return list<string> */
	private function capabilities( OpenRouterModelMetadataDirectory $directory, string $model_id ): array {
		return $directory->getModelMetadata( $model_id )->toArray()['supportedCapabilities'];
	}

	/** Picks a model the way the AI Client does when the caller names none. */
	private function model_for( OpenRouterModelMetadataDirectory $directory, CapabilityEnum $task, ?ModelConfig $config = null, ?File $picture = null, int $turns = 1 ): ?string {
		$config = $config ?? new ModelConfig();
		$config->setOutputModalities( array( $task->isImageGeneration() ? ModalityEnum::image() : ModalityEnum::text() ) );

		$parts = array( new MessagePart( 'A lighthouse at dusk.' ) );
		if ( null !== $picture ) {
			$parts[] = new MessagePart( $picture );
		}

		$requirements = ModelRequirements::fromPromptData(
			$task,
			array_fill( 0, $turns, new Message( MessageRoleEnum::user(), $parts ) ),
			$config
		);

		foreach ( $directory->listModelMetadata() as $model ) {
			if ( $requirements->areMetBy( $model ) ) {
				return $model->getId();
			}
		}

		return null;
	}

	public function test_image_models_join_the_list(): void {
		$directory = $this->directory();

		$this->assertSame( array( 'image_generation' ), $this->capabilities( $directory, 'openai/gpt-image-2.6-flare' ) );
		$this->assertSame( array( 'text_generation', 'chat_history' ), $this->capabilities( $directory, 'openai/gpt-4o-mini' ) );
		$this->assertStringEndsWith( '/models', $this->transporter->requests[0]->getUri() );
		$this->assertStringEndsWith( '/images/models', $this->transporter->requests[1]->getUri() );
		$this->assertSame( 'OpenAI: GPT Image 2.6 Flare', $directory->getModelMetadata( 'openai/gpt-image-2.6-flare' )->getName() );
	}

	public function test_models_that_cannot_serve_a_wordpress_request_are_not_listed(): void {
		$ids = $this->ids( $this->directory() );

		$this->assertNotContains( 'google/gemini-helium:batch', $ids, 'Only the batch API serves this one.' );
		$this->assertNotContains( 'recraft/recraft-v4-vector', $ids, 'WordPress does not accept SVG.' );
		$this->assertNotContains( 'recraft/remove-background', $ids, 'It takes no prompt.' );
		$this->assertSame( count( $ids ), count( array_unique( $ids ) ) );
	}

	public function test_a_model_in_both_catalogues_is_offered_for_both_tasks(): void {
		$model   = json_decode( (string) json_encode( $this->directory()->getModelMetadata( 'google/gemini-3-pro-image' ) ), true );
		$options = array_column( $model['supportedOptions'], 'supportedValues', 'name' );

		$this->assertSame( array( 'text_generation', 'chat_history', 'image_generation' ), $model['supportedCapabilities'] );
		$this->assertSame( array( array( 'text' ), array( 'image' ) ), $options['outputModalities'] );
		$this->assertContains( array( 'text', 'image' ), $options['inputModalities'] );
		$this->assertContains( '16:9', $options['outputMediaAspectRatio'] );
		$this->assertContains( 'functionDeclarations', array_column( $model['supportedOptions'], 'name' ) );
		$this->assertNotContains( 'candidateCount', array_column( $model['supportedOptions'], 'name' ), 'It would claim several texts as well.' );
	}

	public function test_adding_images_leaves_the_order_of_text_models_alone(): void {
		$ids = $this->ids( $this->directory() );

		$this->assertSame(
			array( 'deepseek/deepseek-r1', 'meta-llama/llama-3.3-70b-instruct', 'openai/gpt-4o-mini', 'qwen/qwen3-vl-235b-instruct' ),
			array_slice( $ids, 0, 4 )
		);
		$this->assertSame(
			array( 'google/gemini-3.1-flash-image', 'google/gemini-3-pro-image', 'openai/gpt-image-2.6-flare', 'black-forest-labs/flux.2-pro' ),
			array_slice( $ids, 4, 4 ),
			'The recommended image models come first, then the rest by name.'
		);
	}

	public function test_each_request_reaches_a_model_that_can_serve_it(): void {
		$directory = $this->directory();
		$image     = CapabilityEnum::imageGeneration();
		$inline    = new ModelConfig();
		$inline->setOutputFileType( FileTypeEnum::inline() );
		$several = new ModelConfig();
		$several->setCandidateCount( 4 );
		$webp = new ModelConfig();
		$webp->setOutputMimeType( 'image/webp' );
		$wide = new ModelConfig();
		$wide->setOutputMediaAspectRatio( '2:1' );
		$portrait = new ModelConfig();
		$portrait->setOutputMediaOrientation( MediaOrientationEnum::portrait() );
		$odd = new ModelConfig();
		$odd->setOutputMediaAspectRatio( '17:3' );
		$texts = new ModelConfig();
		$texts->setCandidateCount( 2 );

		$this->assertSame( 'google/gemini-3.1-flash-image', $this->model_for( $directory, $image ) );
		$this->assertSame( 'google/gemini-3.1-flash-image', $this->model_for( $directory, $image, $inline ) );
		$this->assertSame( 'google/gemini-3.1-flash-image', $this->model_for( $directory, $image, null, new File( 'iVBORw0KGgo=', 'image/png' ) ) );
		$this->assertSame( 'google/gemini-3.1-flash-image', $this->model_for( $directory, $image, $portrait ) );
		$this->assertSame( 'google/gemini-3.1-flash-image', $this->model_for( $directory, $image, null, null, 3 ), 'A conversation needs a model that keeps history.' );
		$this->assertSame( 'openai/gpt-image-2.6-flare', $this->model_for( $directory, $image, $several ) );
		$this->assertSame( 'openai/gpt-image-2.6-flare', $this->model_for( $directory, $image, $webp ) );
		$this->assertSame( 'openai/gpt-image-2.6-flare', $this->model_for( $directory, $image, $wide ) );
		$this->assertNull( $this->model_for( $directory, $image, $odd ) );
		$this->assertSame( 'deepseek/deepseek-r1', $this->model_for( $directory, CapabilityEnum::textGeneration() ) );
		$this->assertNull( $this->model_for( $directory, CapabilityEnum::textGeneration(), $texts ), 'No model may claim several texts because it can draw several images.' );
	}

	public function test_the_chosen_image_model_answers_image_requests_only(): void {
		$this->choose( array( 'image' => 'openai/gpt-5.4-image-2' ) );
		$directory = $this->directory();

		$this->assertSame( 'openai/gpt-5.4-image-2', $this->model_for( $directory, CapabilityEnum::imageGeneration() ) );
		$this->assertSame( 'deepseek/deepseek-r1', $this->model_for( $directory, CapabilityEnum::textGeneration() ), 'Choosing an image model must not change who writes.' );
	}

	public function test_every_chosen_default_answers_its_own_task(): void {
		$this->choose(
			array(
				'text'  => 'google/gemini-3-pro-image',
				'image' => 'black-forest-labs/flux.2-pro',
			)
		);
		$directory = $this->directory();

		$this->assertSame( 'google/gemini-3-pro-image', $this->model_for( $directory, CapabilityEnum::textGeneration() ) );
		$this->assertSame( 'black-forest-labs/flux.2-pro', $this->model_for( $directory, CapabilityEnum::imageGeneration() ) );
		$this->assertTrue( $directory->getModelDescriptor( 'google/gemini-3-pro-image' )['features']['image'], 'The settings screen still has to offer it for images.' );
	}

	public function test_one_model_can_be_chosen_for_both_tasks(): void {
		$this->choose(
			array(
				'text'  => 'google/gemini-3-pro-image',
				'image' => 'google/gemini-3-pro-image',
			)
		);
		$directory = $this->directory();

		$this->assertSame( 'google/gemini-3-pro-image', $this->model_for( $directory, CapabilityEnum::textGeneration() ) );
		$this->assertSame( 'google/gemini-3-pro-image', $this->model_for( $directory, CapabilityEnum::imageGeneration() ) );
	}

	public function test_an_image_default_that_left_the_catalogue_is_passed_over(): void {
		$this->choose(
			array(
				'text'  => 'google/gemini-3-pro-image',
				'image' => 'gone/from-the-catalogue',
			)
		);
		$directory = $this->directory();

		$this->assertNotNull( $this->model_for( $directory, CapabilityEnum::imageGeneration() ) );
		$this->assertContains( 'image_generation', $this->capabilities( $directory, 'google/gemini-3-pro-image' ) );
	}

	/** @dataProvider unreadable_catalogues */
	public function test_text_models_survive_an_image_catalogue_that_cannot_be_read( ?array $answer, int $status ): void {
		$responses = array( FakeHttpTransporter::json( $this->listing( 'models.json' ) ) );
		if ( null !== $answer ) {
			$responses[] = FakeHttpTransporter::json( $answer, $status );
		}

		$directory = $this->directory( $responses );

		$this->assertCount( 7, $directory->listModelMetadata() );
		$this->assertSame( 'deepseek/deepseek-r1', $this->model_for( $directory, CapabilityEnum::textGeneration() ) );
		$this->assertNull( $this->model_for( $directory, CapabilityEnum::imageGeneration() ) );
		$this->assertSame( array(), get_transient( self::TRANSIENT ) );
		$this->assertSame( 900, get_option( '_transient_timeout_' . self::TRANSIENT ) );
	}

	/** @return array<string, array{?array<string, mixed>, int}> */
	public static function unreadable_catalogues(): array {
		return array(
			'no answer at all'          => array( null, 0 ),
			'a gateway without the path' => array( array( 'error' => array( 'message' => 'Not found' ) ), 404 ),
			'an error page'             => array( array( 'error' => array( 'message' => 'Upstream' ) ), 502 ),
			'something else entirely'   => array( array( 'hello' => 'world' ), 200 ),
			'an empty list'             => array( array( 'data' => array() ), 200 ),
		);
	}

	public function test_the_image_catalogue_is_not_requested_again_while_it_is_fresh(): void {
		$this->directory()->listModelMetadata();
		$this->assertSame( 43200, get_option( '_transient_timeout_' . self::TRANSIENT ) );

		$directory = $this->directory( array( FakeHttpTransporter::json( $this->listing( 'models.json' ) ) ) );

		$this->assertContains( 'openai/gpt-image-2.6-flare', $this->ids( $directory ) );
		$this->assertCount( 1, $this->transporter->requests );
	}

	public function test_a_failed_catalogue_is_not_requested_on_every_prompt(): void {
		$this->directory( array( FakeHttpTransporter::json( $this->listing( 'models.json' ) ) ) )->listModelMetadata();

		$directory = $this->directory();

		$this->assertNotContains( 'openai/gpt-image-2.6-flare', $this->ids( $directory ) );
		$this->assertCount( 1, $this->transporter->requests );
	}

	public function test_saving_the_settings_forgets_the_image_catalogue(): void {
		$directory = $this->directory();
		$directory->listModelMetadata();
		$directory->invalidateCaches();

		$this->assertFalse( get_transient( self::TRANSIENT ) );
	}

	public function test_nothing_but_catalogue_facts_are_remembered(): void {
		$this->directory()->listModelMetadata();

		foreach ( get_transient( self::TRANSIENT ) as $model_id => $entry ) {
			$this->assertSame( $model_id, $entry['id'] );
			$this->assertSame( array( 'id', 'name', 'supported_parameters' ), array_keys( $entry ) );
		}
	}

	public function test_a_list_without_image_models_is_kept_only_until_the_next_attempt(): void {
		$cache = new MemoryCache();
		AiClient::setCache( $cache );

		$this->directory( array( FakeHttpTransporter::json( $this->listing( 'models.json' ) ) ) )->listModelMetadata();
		$this->assertSame( array( 900 ), array_values( $cache->lifetimes ) );

		$cache->clear();
		$cache->lifetimes = array();
		delete_transient( self::TRANSIENT );
		$this->directory()->listModelMetadata();
		$this->assertSame( array( 86400 ), array_values( $cache->lifetimes ) );
	}

	public function test_an_update_does_not_inherit_the_list_of_the_release_before(): void {
		$cache = new MemoryCache();
		AiClient::setCache( $cache );
		$this->directory()->listModelMetadata();

		$this->assertStringContainsString( ZCTZ_OPENROUTER_VERSION, (string) array_key_first( $cache->values ) );
	}

	public function test_a_list_from_an_object_cache_still_selects_and_describes_models(): void {
		AiClient::setCache( new MemoryCache() );
		$this->directory()->listModelMetadata();

		$directory = $this->directory();
		$ratio     = new ModelConfig();
		$ratio->setOutputMediaAspectRatio( '16:9' );

		$this->assertSame( 'google/gemini-3.1-flash-image', $this->model_for( $directory, CapabilityEnum::imageGeneration(), $ratio ) );
		$this->assertCount( 0, $this->transporter->requests, 'The list itself comes from the cache.' );

		$text = $directory->getModelDescriptor( 'meta-llama/llama-3.3-70b-instruct' );
		$this->assertSame( 131072, $text['contextLength'] );
		$this->assertFalse( $text['features']['tools'], 'Read from the catalogue, not guessed from the name.' );
		$this->assertTrue( $directory->getModelDescriptor( 'openai/gpt-image-2.6-flare' )['features']['image'] );
		$this->assertCount( 1, $this->transporter->requests, 'The entries are requested once, and the image catalogue is still remembered.' );
	}

	public function test_a_failure_to_describe_models_is_not_repeated_for_each_one(): void {
		AiClient::setCache( new MemoryCache() );
		$this->directory()->listModelMetadata();

		$directory = $this->directory( array() );
		foreach ( $directory->listModelMetadata() as $model ) {
			$directory->getModelDescriptor( $model->getId() );
		}

		$this->assertCount( 1, $this->transporter->requests );
	}

	public function test_an_image_model_is_described_as_nothing_else(): void {
		$directory  = $this->directory();
		$descriptor = $directory->getModelDescriptor( 'black-forest-labs/flux.2-pro' );

		$this->assertSame( array( 'image' ), $directory->getModelCapabilities( 'black-forest-labs/flux.2-pro' ) );
		$this->assertSame( 'Black Forest Labs: FLUX.2 Pro', $descriptor['label'] );

		$both = $directory->getModelCapabilities( 'google/gemini-3-pro-image' );
		$this->assertContains( 'text', $both );
		$this->assertContains( 'image', $both );
		$this->assertNotContains( 'image', $directory->getModelCapabilities( 'openai/gpt-4o-mini' ) );
	}
}
