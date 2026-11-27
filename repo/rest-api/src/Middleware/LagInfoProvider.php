<?php declare( strict_types=1 );

namespace Wikibase\Repo\RestApi\Middleware;

use MediaWiki\HookContainer\HookContainer;
use MediaWiki\JobQueue\JobQueueGroup;
use Wikimedia\Rdbms\ILoadBalancer;

/**
 * This duplicates {@link ApiMain::getMaxLag()} from core. Ideally extract it into a core service and use that instead.
 *
 * @license GPL-2.0-or-later
 */
class LagInfoProvider {

	private ILoadBalancer $loadBalancer;
	private JobQueueGroup $jobQueueGroup;
	private HookContainer $hookContainer;
	private int|float|false $jobQueueLagFactor;

	public function __construct(
		ILoadBalancer $loadBalancer,
		JobQueueGroup $jobQueueGroup,
		HookContainer $hookContainer,
		int|float|false $jobQueueLagFactor
	) {
		$this->loadBalancer = $loadBalancer;
		$this->jobQueueGroup = $jobQueueGroup;
		$this->hookContainer = $hookContainer;
		$this->jobQueueLagFactor = $jobQueueLagFactor;
	}

	public function getLagInfo(): array {
		[ $host, $lag ] = $this->loadBalancer->getMaxLag();
		$lagInfo = [
			'host' => $host,
			'lag' => $lag,
			'type' => 'db',
		];

		if ( $this->jobQueueLagFactor ) {
			// Turn total number of jobs into seconds by using the configured value
			$totalJobs = array_sum( $this->jobQueueGroup->getQueueSizes() );
			$jobQueueLag = $totalJobs / (float)$this->jobQueueLagFactor;
			if ( $jobQueueLag > $lagInfo['lag'] ) {
				$lagInfo = [
					'host' => wfHostname(),
					'lag' => $jobQueueLag,
					'type' => 'jobqueue',
					'jobs' => $totalJobs,
				];
			}
		}

		$this->hookContainer->run( 'ApiMaxLagInfo', [ &$lagInfo ], [ 'abortable' => false ] );

		return $lagInfo;
	}

}
