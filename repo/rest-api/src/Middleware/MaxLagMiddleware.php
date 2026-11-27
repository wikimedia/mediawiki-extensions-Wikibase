<?php declare( strict_types=1 );

namespace Wikibase\Repo\RestApi\Middleware;

use MediaWiki\Rest\Handler;
use MediaWiki\Rest\Response;

/**
 * @license GPL-2.0-or-later
 */
class MaxLagMiddleware implements Middleware {

	private LagInfoProvider $lagInfoProvider;

	public function __construct( LagInfoProvider $lagInfoProvider ) {
		$this->lagInfoProvider = $lagInfoProvider;
	}

	public function run( Handler $routeHandler, callable $runNext ): Response {
		$maxLag = filter_var( $routeHandler->getRequest()->getHeaderLine( 'Maxlag' ), FILTER_VALIDATE_INT );
		if ( $maxLag === false ) {
			return $runNext();
		}

		$lagInfo = $this->lagInfoProvider->getLagInfo();
		if ( $lagInfo['lag'] <= $maxLag ) {
			return $runNext();
		}

		$response = $routeHandler->getResponseFactory()->createJson( [
			'code' => 'maxlag-exceeded',
			'message' => 'Current server lag greater than requested maxlag',
			'context' => $lagInfo,
		] );
		$response->setStatus( 503 );
		$response->setHeader( 'Retry-After', (string)max( $maxLag, 5 ) );
		$response->setHeader( 'X-Database-Lag', (string)(int)$lagInfo['lag'] );
		$response->setHeader( 'Content-Language', 'en' );

		return $response;
	}

}
