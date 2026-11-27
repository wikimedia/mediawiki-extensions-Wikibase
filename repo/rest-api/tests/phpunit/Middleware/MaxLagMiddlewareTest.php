<?php declare( strict_types=1 );

namespace Wikibase\Repo\Tests\RestApi\Middleware;

use MediaWiki\Rest\Handler;
use MediaWiki\Rest\RequestData;
use MediaWiki\Rest\RequestInterface;
use MediaWiki\Rest\Response;
use MediaWiki\Tests\Rest\RestTestTrait;
use PHPUnit\Framework\TestCase;
use Wikibase\Repo\RestApi\Middleware\LagInfoProvider;
use Wikibase\Repo\RestApi\Middleware\MaxLagMiddleware;

/**
 * @covers \Wikibase\Repo\RestApi\Middleware\MaxLagMiddleware
 *
 * @group Wikibase
 *
 * @license GPL-2.0-or-later
 */
class MaxLagMiddlewareTest extends TestCase {
	use RestTestTrait;

	public function testGivenNoMaxLagHeader_doesNothing(): void {
		$lagInfoProvider = $this->createMock( LagInfoProvider::class );
		$lagInfoProvider->expects( $this->never() )->method( 'getLagInfo' );
		$expectedResponse = $this->createStub( Response::class );

		$response = ( new MaxLagMiddleware( $lagInfoProvider ) )->run(
			$this->newHandlerWithRequest( new RequestData() ),
			fn(): Response => $expectedResponse,
		);

		$this->assertSame( $expectedResponse, $response );
	}

	/**
	 * @dataProvider invalidHeaderProvider
	 */
	public function testGivenInvalidMaxLagHeader_doesNothing( string $maxLag ): void {
		$lagInfoProvider = $this->createMock( LagInfoProvider::class );
		$lagInfoProvider->expects( $this->never() )->method( 'getLagInfo' );
		$expectedResponse = $this->createStub( Response::class );

		$response = ( new MaxLagMiddleware( $lagInfoProvider ) )->run(
			$this->newHandlerWithRequest( new RequestData( [ 'headers' => [ 'Maxlag' => $maxLag ] ] ) ),
			fn(): Response => $expectedResponse,
		);

		$this->assertSame( $expectedResponse, $response );
	}

	public static function invalidHeaderProvider(): array {
		return [
			'empty' => [ '' ],
			'not a number' => [ 'potato' ],
			'decimal' => [ '1.5' ],
			'number with trailing text' => [ '5s' ],
		];
	}

	public function testGivenLagNotExceedingMaxLag_doesNothing(): void {
		$expectedResponse = $this->createStub( Response::class );

		$response = ( new MaxLagMiddleware( $this->newLagInfoProvider( [ 'host' => 'db1', 'lag' => 3, 'type' => 'db' ] ) ) )->run(
			$this->newHandlerWithRequest( new RequestData( [ 'headers' => [ 'Maxlag' => '5' ] ] ) ),
			fn(): Response => $expectedResponse,
		);

		$this->assertSame( $expectedResponse, $response );
	}

	public function testGivenLagExceedingMaxLag_responds503(): void {
		$lagInfo = [ 'host' => 'db1', 'lag' => 7.3, 'type' => 'db' ];

		$response = ( new MaxLagMiddleware( $this->newLagInfoProvider( $lagInfo ) ) )->run(
			$this->newHandlerWithRequest( new RequestData( [ 'headers' => [ 'Maxlag' => '6' ] ] ) ),
			fn() => $this->fail( 'should never be called' ),
		);

		$this->assertSame( 503, $response->getStatusCode() );
		$this->assertSame( '6', $response->getHeaderLine( 'Retry-After' ) );
		$this->assertSame( '7', $response->getHeaderLine( 'X-Database-Lag' ) );
		$this->assertSame( 'en', $response->getHeaderLine( 'Content-Language' ) );
		$this->assertEquals(
			[
				'code' => 'maxlag-exceeded',
				'message' => 'Current server lag greater than requested maxlag',
				'context' => $lagInfo,
			],
			json_decode( $response->getBody()->getContents(), true ),
		);
	}

	/**
	 * @dataProvider retryAfterProvider
	 */
	public function testRetryAfterHeaderIsAtLeastFiveSeconds( string $maxLag, string $expectedRetryAfter ): void {
		$response = ( new MaxLagMiddleware( $this->newLagInfoProvider( [ 'host' => 'db1', 'lag' => 100, 'type' => 'db' ] ) ) )->run(
			$this->newHandlerWithRequest( new RequestData( [ 'headers' => [ 'Maxlag' => $maxLag ] ] ) ),
			fn() => $this->fail( 'should never be called' ),
		);

		$this->assertSame( $expectedRetryAfter, $response->getHeaderLine( 'Retry-After' ) );
	}

	public static function retryAfterProvider(): array {
		return [
			'maxlag below 5' => [ '2', '5' ],
			'maxlag above 5' => [ '20', '20' ],
		];
	}

	private function newLagInfoProvider( array $lagInfo ): LagInfoProvider {
		$lagInfoProvider = $this->createStub( LagInfoProvider::class );
		$lagInfoProvider->method( 'getLagInfo' )->willReturn( $lagInfo );

		return $lagInfoProvider;
	}

	private function newHandlerWithRequest( RequestInterface $request ): Handler {
		$handler = $this->createStub( Handler::class );
		$handler->method( 'getResponseFactory' )->willReturn( $this->newResponseFactory() );
		$handler->method( 'getRequest' )->willReturn( $request );

		return $handler;
	}

}
