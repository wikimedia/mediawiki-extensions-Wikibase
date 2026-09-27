<?php

declare( strict_types = 1 );

namespace Wikibase\Client\Tests\Integration\Usage\Sql;

use MediaWikiIntegrationTestCase;
use Wikibase\Client\Tests\Integration\Usage\UsageLookupContractTester;
use Wikibase\Client\Tests\Integration\Usage\UsageTrackerContractTester;
use Wikibase\Client\Usage\EntityUsage;
use Wikibase\Client\Usage\Sql\EntityUsageDomainDb;
use Wikibase\Client\Usage\Sql\EntityUsageTable;
use Wikibase\Client\Usage\Sql\SqlUsageTracker;
use Wikibase\Client\WikibaseClient;
use Wikibase\DataModel\Entity\ItemId;
use Wikibase\DataModel\Entity\ItemIdParser;

/**
 * @covers \Wikibase\Client\Usage\Sql\SqlUsageTracker
 *
 * @group Wikibase
 * @group WikibaseClient
 * @group WikibaseUsageTracking
 * @group Database
 *
 * @license GPL-2.0-or-later
 * @author Daniel Kinzler
 */
class SqlUsageTrackerTest extends MediaWikiIntegrationTestCase {

	use LocalEntityUsageDbTestHelper;

	/**
	 * @var SqlUsageTracker
	 */
	private $sqlUsageTracker;

	/**
	 * @var UsageTrackerContractTester
	 */
	private $trackerTester;

	/**
	 * @var UsageLookupContractTester
	 */
	private $lookupTester;

	protected function setUp(): void {
		parent::setUp();

		$euDb = $this->getEntityUsageDomainDb( $this->getDb() );
		$this->setService( 'WikibaseClient.EntityUsageDomainDb', $euDb );

		$this->sqlUsageTracker = new SqlUsageTracker(
			new ItemIdParser(),
			new EntityUsageDomainDb(
				$this->getServiceContainer()->getConnectionProvider()
			),
			[],
			100
		);

		$this->trackerTester = new UsageTrackerContractTester( $this->sqlUsageTracker, $this->getUsages( ... ) );
		$this->lookupTester = new UsageLookupContractTester( $this->sqlUsageTracker, $this->putUsages( ... ) );
	}

	private function getUsages( int $pageId ): array {
		$updater = new EntityUsageTable( new ItemIdParser(), WikibaseClient::getEntityUsageDomainDb(),
			$this->getDb() );
		return $updater->queryUsages( $pageId );
	}

	private function putUsages( int $pageId, array $usages ): int {
		$updater = new EntityUsageTable( new ItemIdParser(), WikibaseClient::getEntityUsageDomainDb(),
			$this->getDb() );
		return $updater->addUsages( $pageId, $usages );
	}

	public function testAddUsedEntities() {
		$this->trackerTester->testAddUsedEntities();
	}

	public function testAddUsedEntitiesDisabledAspects() {
		$q3 = new ItemId( 'Q3' );
		$q4 = new ItemId( 'Q4' );
		$q5 = new ItemId( 'Q5' );

		$usages = [
			new EntityUsage( $q3, EntityUsage::SITELINK_USAGE ),
			new EntityUsage( $q3, EntityUsage::STATEMENT_USAGE, 'P12' ),
			new EntityUsage( $q3, EntityUsage::DESCRIPTION_USAGE, 'es' ),
			new EntityUsage( $q4, EntityUsage::LABEL_USAGE, 'de' ),
			new EntityUsage( $q4, EntityUsage::OTHER_USAGE ),
			new EntityUsage( $q5, EntityUsage::OTHER_USAGE ),
			new EntityUsage( $q5, EntityUsage::DESCRIPTION_USAGE, 'ru' ),
		];

		$sqlUsageTracker = new SqlUsageTracker(
			new ItemIdParser(),
			new EntityUsageDomainDb(
				$this->getServiceContainer()->getConnectionProvider()
			),
			[ EntityUsage::STATEMENT_USAGE, EntityUsage::DESCRIPTION_USAGE =>
				EntityUsage::OTHER_USAGE ],
			100
		);
		$sqlUsageTracker->addUsedEntities( 23, $usages );

		// All entries but the disabled ones should be set
		$this->assertEquals(
			[ 'Q3#S', 'Q3#O', 'Q4#L.de', 'Q4#O', 'Q5#O' ],
			array_keys( $this->getUsages( 23 ) )
		);
	}

	public function testReplaceUsedEntities() {
		$this->trackerTester->testReplaceUsedEntities();
	}

	public function testReplaceUsedEntitiesWithDisabledUsageAspects() {
		$q3 = new ItemId( 'Q3' );
		$q4 = new ItemId( 'Q4' );

		$usages = [
			new EntityUsage( $q3, EntityUsage::SITELINK_USAGE ),
			new EntityUsage( $q3, EntityUsage::STATEMENT_USAGE, 'P12' ),
			new EntityUsage( $q4, EntityUsage::LABEL_USAGE, 'de' ),
		];

		$dbProvider = $this->getServiceContainer()->getConnectionProvider();
		$sqlUsageTracker = new SqlUsageTracker(
			new ItemIdParser(),
			new EntityUsageDomainDb( $dbProvider ),
			[],
			100
		);
		// Make sure the disabled entries are actually removed.
		$sqlUsageTracker->addUsedEntities( 23, $usages );

		$sqlUsageTrackerWithDisabledUsageAspects = new SqlUsageTracker(
			new ItemIdParser(),
			new EntityUsageDomainDb( $dbProvider ),
			[ EntityUsage::STATEMENT_USAGE ],
			100
		);
		$sqlUsageTrackerWithDisabledUsageAspects->replaceUsedEntities( 23, $usages );

		// All entries but the disabled ones should be set
		$this->assertEquals(
			[ 'Q3#S', 'Q4#L.de' ],
			array_keys( $this->getUsages( 23 ) )
		);
	}

	public function testAddUsagesWithCollectiveStatementRemovesSpecificStatements() {
		$q3 = new ItemId( 'Q3' );
		$q4 = new ItemId( 'Q4' );

		$usages = [
			new EntityUsage( $q3, EntityUsage::SITELINK_USAGE ),
			new EntityUsage( $q3, EntityUsage::STATEMENT_USAGE, 'P12' ),
			new EntityUsage( $q4, EntityUsage::LABEL_USAGE, 'de' ),
		];

		$this->sqlUsageTracker->addUsedEntities( 23, $usages );
		$genericUsage = [
			new EntityUsage( $q3, EntityUsage::STATEMENT_USAGE ),
		];
		$this->sqlUsageTracker->addUsedEntities( 23, $genericUsage );

		// Specific usage (Q3#C.P12) should be replaced by generic (Q3#C)
		$this->assertArrayEquals(
			[ 'Q3#C', 'Q3#S', 'Q4#L.de' ],
			array_keys( $this->getUsages( 23 ) ),
			false,
		);
	}

	public function testAddUsagesWithSpecificStatementsDoesNothingIfCollectiveStatementPresent() {
		$q3 = new ItemId( 'Q3' );
		$q4 = new ItemId( 'Q4' );

		$usages = [
			new EntityUsage( $q3, EntityUsage::SITELINK_USAGE ),
			new EntityUsage( $q3, EntityUsage::STATEMENT_USAGE ),
			new EntityUsage( $q4, EntityUsage::LABEL_USAGE, 'de' ),
		];

		$this->sqlUsageTracker->addUsedEntities( 23, $usages );
		$genericUsage = [
			new EntityUsage( $q3, EntityUsage::STATEMENT_USAGE, 'P12' ),
		];
		$this->sqlUsageTracker->addUsedEntities( 23, $genericUsage );

		// Specific usage ('Q3#C.P12') should not appear since generic ('Q3#C') present
		$this->assertArrayEquals(
			[ 'Q3#C', 'Q3#S', 'Q4#L.de' ],
			array_keys( $this->getUsages( 23 ) ),
			false,
		);
	}

	public function testPruneUsages() {
		$this->trackerTester->testPruneUsages();
	}

	public function testGetUsageForPage() {
		$this->lookupTester->testGetUsageForPage();
	}

	public function testGetPagesUsing() {
		$this->lookupTester->testGetPagesUsing();
	}

	public function testGetUnusedEntities() {
		$this->lookupTester->testGetUnusedEntities( $this->db );
	}

}
