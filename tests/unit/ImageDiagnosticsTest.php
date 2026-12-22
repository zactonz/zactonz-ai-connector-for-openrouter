<?php

declare( strict_types=1 );

namespace Zactonz\AiConnectorForOpenRouter\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Zactonz\AiConnectorForOpenRouter\Diagnostics\OpenRouterDiagnostics;
use Zactonz\AiConnectorForOpenRouter\Diagnostics\OpenRouterSiteHealth;
use Zactonz\AiConnectorForOpenRouter\Metadata\OpenRouterModelMetadataDirectory;
use Zactonz\AiConnectorForOpenRouter\Tests\Support\FakeHttpTransporter;
use Zactonz\AiConnectorForOpenRouter\Tests\Support\PassthroughAuthentication;

class ImageDiagnosticsTest extends TestCase {

	private const TRANSIENT = 'zctz_openrouter_image_models';

	protected function setUp(): void {
		zctz_test_reset_credentials();
		$GLOBALS['zctz_test_options']        = array();
		$GLOBALS['zctz_test_http_responses'] = array();
		$GLOBALS['zctz_test_http_requests']  = array();
	}

	private function fixture( string $name ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/' . $name );
	}

	/** Lists the models as the model picker does, and returns how many there are. */
	private function remember_image_models(): int {
		$directory = new OpenRouterModelMetadataDirectory();
		$directory->setHttpTransporter(
			new FakeHttpTransporter(
				array(
					FakeHttpTransporter::json( json_decode( $this->fixture( 'models.json' ), true ) ),
					FakeHttpTransporter::json( json_decode( $this->fixture( 'image-models.json' ), true ) ),
				)
			)
		);
		$directory->setRequestAuthentication( new PassthroughAuthentication() );

		return count( $directory->listModelMetadata() );
	}

	public function test_the_report_counts_what_the_model_picker_shows(): void {
		zctz_test_seed_settings( array( 'model_image' => 'openai/gpt-image-2.6-flare' ) );
		zctz_test_queue_model_listings();
		$report = ( new OpenRouterDiagnostics() )->run();

		$this->assertSame( $this->remember_image_models(), $report['modelCount'] );
		$this->assertSame( array(), $report['missingDefaults'] );
		$this->assertSame( '', $report['error'] );
		$this->assertStringEndsWith( '/images/models', $GLOBALS['zctz_test_http_requests'][1]['url'] );
		$this->assertSame( 'Bearer zctz-test-key', $GLOBALS['zctz_test_http_requests'][1]['args']['headers']['Authorization'] );
	}

	/** @dataProvider failures */
	public function test_an_unreadable_image_catalogue_is_reported_without_failing_the_connection( $body, int $status ): void {
		zctz_test_seed_settings( array( 'model_image' => 'openai/gpt-image-2.6-flare' ) );
		zctz_test_queue_http_response( $this->fixture( 'models.json' ) );
		if ( $status > 0 ) {
			zctz_test_queue_http_response( $body, $status );
		}

		$report = ( new OpenRouterDiagnostics() )->run();

		$this->assertTrue( $report['connected'] );
		$this->assertStringContainsString( 'image models could not be read', $report['error'] );
		$this->assertSame( 7, $report['modelCount'] );
		$this->assertSame( array( 'image' => 'openai/gpt-image-2.6-flare' ), $report['missingDefaults'] );
	}

	/** @return array<string, array{mixed, int}> */
	public static function failures(): array {
		return array(
			'no answer'     => array( '', 0 ),
			'not found'     => array( '{"error":{"message":"Not found"}}', 404 ),
			'not json'      => array( '<html></html>', 200 ),
			'another shape' => array( '{"data":"none"}', 200 ),
		);
	}

	/** @dataProvider failures */
	public function test_a_failed_read_does_not_hide_the_list_still_in_use( $body, int $status ): void {
		zctz_test_seed_settings( array( 'model_image' => 'openai/gpt-image-2.6-flare' ) );
		zctz_test_queue_model_listings();
		$usual = ( new OpenRouterDiagnostics() )->run();
		$this->remember_image_models();

		zctz_test_queue_http_response( $this->fixture( 'models.json' ) );
		if ( $status > 0 ) {
			zctz_test_queue_http_response( $body, $status );
		}
		$report = ( new OpenRouterDiagnostics() )->run();

		$this->assertTrue( $report['connected'] );
		$this->assertStringContainsString( 'still using the one it read before', $report['error'] );
		$this->assertSame( $usual['modelCount'], $report['modelCount'] );
		$this->assertSame( array(), $report['missingDefaults'] );
	}

	public function test_a_successful_read_ends_the_wait_after_a_failed_one(): void {
		zctz_test_seed_settings();
		set_transient( self::TRANSIENT, array(), 900 );
		zctz_test_queue_model_listings();

		$report = ( new OpenRouterDiagnostics() )->run();

		$this->assertSame( '', $report['error'] );
		$this->assertFalse( get_transient( self::TRANSIENT ) );
	}

	public function test_a_failed_read_leaves_the_wait_alone(): void {
		zctz_test_seed_settings();
		set_transient( self::TRANSIENT, array(), 900 );
		zctz_test_queue_http_response( $this->fixture( 'models.json' ) );

		$report = ( new OpenRouterDiagnostics() )->run();

		$this->assertStringContainsString( 'image models may be missing', $report['error'] );
		$this->assertSame( array(), get_transient( self::TRANSIENT ) );
	}

	public function test_a_successful_read_keeps_a_list_that_is_in_use(): void {
		zctz_test_seed_settings();
		$this->remember_image_models();
		$remembered = get_transient( self::TRANSIENT );
		zctz_test_queue_model_listings();

		( new OpenRouterDiagnostics() )->run();

		$this->assertNotEmpty( $remembered );
		$this->assertSame( $remembered, get_transient( self::TRANSIENT ) );
	}

	public function test_the_image_catalogue_is_not_requested_when_the_connection_failed(): void {
		zctz_test_seed_settings();
		zctz_test_queue_http_response( '{"error":{"message":"No auth"}}', 401 );

		$report = ( new OpenRouterDiagnostics() )->run();

		$this->assertFalse( $report['connected'] );
		$this->assertStringContainsString( '401', $report['error'] );
		$this->assertCount( 1, $GLOBALS['zctz_test_http_requests'] );
	}

	public function test_site_health_stays_good_without_image_models(): void {
		zctz_test_seed_settings();
		zctz_test_queue_http_response( $this->fixture( 'models.json' ) );

		$this->assertSame( 'good', ( new OpenRouterSiteHealth() )->test_connection()['status'] );
	}
}
