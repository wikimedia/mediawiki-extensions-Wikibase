<?php declare( strict_types=1 );

namespace Wikibase\Repo\RestApi;

use MediaWiki\Rest\Handler;
use MediaWiki\Rest\Response;
use MediaWiki\Rest\SimpleHandler;
use MediaWiki\Rest\StringStream;
use Wikibase\Repo\Hooks\WikibaseRepoHookRunner;
use Wikibase\Repo\WikibaseRepo;

/**
 * @license GPL-2.0-or-later
 */
class GetOpenApiDocRouteHandler extends SimpleHandler {

	private const OPENAPI_FILE = __DIR__ . '/openapi.json';

	private WikibaseRepoHookRunner $hookRunner;

	public function __construct( WikibaseRepoHookRunner $hookRunner ) {
		$this->hookRunner = $hookRunner;
	}

	public static function factory(): Handler {
		return new self( WikibaseRepo::getHookRunner() );
	}

	public function run(): Response {
		$joiner = new OpenApiDocFragmentJoiner(
			file_get_contents( self::OPENAPI_FILE ),
			$this->getRoutableEndpoints()
		);
		$this->hookRunner->onWikibaseRepoOpenApiDocFragments( $joiner );

		$httpResponse = $this->getResponseFactory()->create();
		$httpResponse->setHeader( 'Content-Type', 'application/json' );

		$httpResponse->setBody( new StringStream( $joiner->getDocumentJson() ) );

		return $httpResponse;
	}

	public function needsWriteAccess(): bool {
		return false;
	}

	/**
	 * The endpoints the wiki's REST router can actually serve: their HTTP
	 * methods, keyed by path. Paths are relative to the document's ".../rest.php"
	 * server, i.e. they include their module prefix.
	 * Restricting the join to these is what lets
	 * extensions register their fragments unconditionally: the served
	 * document never describes a route the wiki cannot serve, however the
	 * extensions' routes are registered.
	 *
	 * @return array<string,string[]>
	 */
	private function getRoutableEndpoints(): array {
		$router = $this->getRouter();

		$endpoints = [];
		foreach ( $router->getModuleIds() as $moduleId ) {
			$module = $router->getModule( $moduleId );
			if ( !$module ) {
				continue;
			}
			$modulePrefix = $moduleId === '' ? '' : '/' . $moduleId;
			foreach ( $module->getDefinedPaths() as $path => $methods ) {
				$fullPath = $modulePrefix . $path;
				$endpoints[$fullPath] = array_merge( $endpoints[$fullPath] ?? [], $methods );
			}
		}

		return $endpoints;
	}

}
