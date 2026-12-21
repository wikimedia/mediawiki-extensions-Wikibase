<?php
/**
 * One-off maintenance script to migrate saved RecentChanges and Watchlist
 * queries according to T449153.
 */

use MediaWiki\Json\FormatJson;
use MediaWiki\Maintenance\Maintenance;

require_once getenv( 'MW_INSTALL_PATH' ) . '/maintenance/Maintenance.php';

/**
 * @license GPL-2.0-or-later
 */
class MeasureSavedQueries extends Maintenance {

	// Deployment of
	// https://gerrit.wikimedia.org/r/c/operations/mediawiki-config/+/1382907
	// was roughly 2026-12-08T07:00:00 , converted here to a unix epoch in
	// milliseconds.  The threshold errs slightly earlier, to conservatively
	// never migrate a saved query that might have intentionally included LL.
	private const DATE_THRESHOLD_MS = 1796713200000;

	// All members of the `changeType` group
	private const TYPE_OF_CHANGE_GROUP = [
		// Core
		'hidepageedits' => null,
		'hidenewpages' => null,
		'hidecategorization' => null,
		'hidelog' => null,
		'hidenewuserlog' => null,
		// Extension:SubpageWatchlist
		'hidesubpages' => null,
		// Extension:Wikibase
		'hideWikibase' => null,
		'hideWikibaseOtherSiteLinks' => null,
	];

	private const SITE_LINK_FILTER = 'hideWikibaseOtherSiteLinks';

	private bool $doModify;

	public function __construct() {
		parent::__construct();
		$this->addOption( 'modify', 'Actually modify the database properties' );
	}

	public function execute() {
		$this->doModify = (bool)$this->getOption( 'modify', false );

		$dbr = $this->getReplicaDB();
		$dbw = $this->getPrimaryDB();

		$startId = 0;
		$stats = [
			'has_queries' => 0,
			'has_sitelink_filter' => 0,
			'has_type_of_change_filter' => 0,
			'modified_users' => 0,
			'newer' => 0,
			'no_queries' => 0,
			'no_type_of_change_filter' => 0,
			'older' => 0,
			'will_modify' => 0,
			'v1' => 0,
		];
		while ( true ) {
			$res = $dbr->newSelectQueryBuilder()
					->select( [ 'up_user', 'up_property', 'up_value' ] )
					->from( 'user_properties' )
					->where( [ 'up_property' => [ 'rcfilters-saved-queries', 'rcfilters-wl-saved-queries' ] ] )
					->andWhere( $dbr->expr( 'up_user', '>', $startId ) )
					->orderBy( 'up_user' )
					->limit( $this->getBatchSize() )
					->caller( __METHOD__ )
					->fetchResultSet();
			if ( !$res->numRows() ) {
				break;
			}
			foreach ( $res as $row ) {
				$startId = $row->up_user;

				$data = FormatJson::decode( $row->up_value, true );
				if ( $data['version'] !== '2' ) {
					$stats['v1']++;
					// Just forget about it, we are not here to migrate like that.
					continue;
				}

				if ( $data['queries'] === [] ) {
					$stats['no_queries']++;
					continue;
				} else {
					$stats['has_queries']++;
				}

				$shouldSave = false;
				foreach ( $data['queries'] as $ts => &$details ) {
					if ( $ts > self::DATE_THRESHOLD_MS ) {
						$stats['newer']++;
						continue;
					} else {
						$stats['older']++;
					}

					if ( array_intersect_key( $details['data']['params'], self::TYPE_OF_CHANGE_GROUP ) === [] ) {
						$stats['no_type_of_change_filter']++;
						continue;
					} else {
						$stats['has_type_of_change_filter']++;
					}

					if ( array_key_exists( self::SITE_LINK_FILTER, $details['data']['params'] ) ) {
						$stats['has_sitelink_filter']++;
						continue;
					}

					$stats['will_modify']++;
					$details['data']['params'][self::SITE_LINK_FILTER] = '1';
					$shouldSave = true;
				}

				if ( $this->doModify && $shouldSave ) {
					$stats['modified_users']++;
					$dbw->newUpdateQueryBuilder()
						->update( 'user_properties' )
						->set( [ 'up_value' => FormatJson::encode( $data ) ] )
						->where( [
							'up_user' => $row->up_user,
							'up_property' => $row->up_property,
						] )
						->caller( __METHOD__ )
						->execute();
				}
			}
		}

		$this->output( <<<EOT
			Done. Collected statistics:
				|
				*- Version "1", ignored: {$stats['v1']}
				*- Users with no saved queries: {$stats['no_queries']}
				*- Users with saved queries: {$stats['has_queries']}
				\
				*- Saved after cutoff time: {$stats['newer']}
				*- Saved before cutoff time: {$stats['older']}
				\
					*- No "Type of change" filters: {$stats['no_type_of_change_filter']}
					*- Has "Type of change" filters: {$stats['has_type_of_change_filter']}
					\
					*- Already has "Hide other language link": {$stats['has_sitelink_filter']}
					*- Should be modifed to add "Hide other language link": {$stats['will_modify']}


			EOT
		);

		if ( $this->doModify ) {
			$this->output(
				"The --modify flag was given, {$stats['will_modify']} queries " .
				"were changed for {$stats['modified_users']} users." );
		} else {
			$this->output( "The --modify flag was not given, no changes were made." );
		}
	}
}

$maintClass = MeasureSavedQueries::class;
require_once RUN_MAINTENANCE_IF_MAIN;
