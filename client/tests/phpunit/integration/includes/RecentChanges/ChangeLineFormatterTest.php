<?php

namespace Wikibase\Client\Tests\Integration\RecentChanges;

use MediaWiki\CommentFormatter\CommentFormatter;
use MediaWiki\Context\DerivativeContext;
use MediaWiki\Context\RequestContext;
use MediaWiki\Linker\LinkRenderer;
use MediaWiki\MainConfigNames;
use MediaWiki\RecentChanges\ChangesList;
use MediaWiki\RecentChanges\RecentChange;
use MediaWiki\Revision\RevisionRecord;
use MediaWiki\Title\Title;
use MediaWiki\User\UserNameUtils;
use MediaWikiLangTestCase;
use Wikibase\Client\RecentChanges\ChangeLineFormatter;
use Wikibase\Client\RecentChanges\ExternalChangeFactory;
use Wikibase\Client\RecentChanges\RecentChangeFactory;
use Wikibase\Client\RepoLinker;
use Wikibase\Client\WikibaseClient;
use Wikibase\DataAccess\EntitySourceDefinitions;
use Wikibase\DataModel\Entity\BasicEntityIdParser;
use Wikibase\Lib\SubEntityTypesMapper;

/**
 * @covers \Wikibase\Client\RecentChanges\ChangeLineFormatter
 *
 * @group WikibaseClient
 * @group Wikibase
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 * @author Katie Filbert < aude.wiki@gmail.com >
 */
class ChangeLineFormatterTest extends MediaWikiLangTestCase {
	protected RepoLinker $repoLinker;
	protected UserNameUtils $userNameUtils;
	protected LinkRenderer $linkRenderer;
	protected CommentFormatter $commentFormatter;

	protected function setUp(): void {
		parent::setUp();

		$clientSettings = clone WikibaseClient::getSettings();
		$clientSettings->setSetting( 'enableWikidataIconsInClientWatchlist', true );
		$this->setService( 'WikibaseClient.Settings', $clientSettings );

		// these are required because MediaWiki\CommentFormatter\CommentFormatter is used in ChangeLineFormatter
		// @todo eliminate Linker or at least use of Linker in Wikibase :)
		$this->overrideConfigValues( [
			MainConfigNames::ScriptPath => '',
			MainConfigNames::Script => '/index.php',
			MainConfigNames::ArticlePath => '/wiki/$1',
		] );

		$this->repoLinker = new RepoLinker(
			new EntitySourceDefinitions( [], new SubEntityTypesMapper( [] ) ),
			'http://www.wikidata.org',
			'/wiki/$1',
			'/w'
		);

		$this->userNameUtils = $this->getServiceContainer()->getUserNameUtils();

		$this->linkRenderer = $this->getServiceContainer()->getLinkRenderer();

		$this->commentFormatter = $this->getServiceContainer()->getCommentFormatter();
	}

	/**
	 * @dataProvider formatProvider
	 */
	public function testFormat( array $expectedTags, array $patterns, callable $recentChangeFactory ) {
		$recentChange = $recentChangeFactory( $this );
		$context = $this->getTestContext();
		$languageFactory = $this->getServiceContainer()->getLanguageFactory();

		// Use the actual setting, because our handler for the FormatAutocomment hook will check
		// the wiki id against this setting.
		$repoWikiId = WikibaseClient::getSettings()->getSetting( 'repoSiteId' );

		$changesList = ChangesList::newFromContext( $context );
		$changeFactory = new ExternalChangeFactory(
			$repoWikiId,
			$languageFactory->getLanguage( 'en' ),
			new BasicEntityIdParser()
		);
		$externalChange = $changeFactory->newFromRecentChange( $recentChange );
		$title = $recentChange->getTitle();

		$formatter = new ChangeLineFormatter(
			$this->repoLinker,
			$this->userNameUtils,
			$this->linkRenderer,
			$this->commentFormatter
		);

		$formattedLine = $formatter->format(
			$externalChange,
			$title,
			$recentChange->counter,
			$changesList->recentChangesFlags( [ 'wikibase-edit' => true ], '' ),
			$languageFactory->getLanguage( 'en' ),
			$this->getTestContext()->getUser()
		);

		foreach ( $expectedTags as $key => $regex ) {
			$message = $key . "\n\t" . $formattedLine;
			$this->assertMatchesRegularExpression(
				$regex,
				$formattedLine,
				$message
			);
		}

		foreach ( $patterns as $pattern ) {
			$this->assertMatchesRegularExpression( $pattern, $formattedLine );
		}
	}

	/**
	 * @dataProvider formatProvider
	 */
	public function testFormatDataForEnhancedLine( array $expectedTags, array $patterns, callable $recentChangeFactory ) {
		$recentChange = $recentChangeFactory( $this );
		$formatter = new ChangeLineFormatter(
			$this->repoLinker,
			$this->userNameUtils,
			$this->linkRenderer,
			$this->commentFormatter
		);
		$languageFactory = $this->getServiceContainer()->getLanguageFactory();

		// Use the actual setting, because out handler for the FormatAutocomment hook will check
		// the wiki id against this setting.
		$repoWikiId = WikibaseClient::getSettings()->getSetting( 'repoSiteId' );

		$changeFactory = new ExternalChangeFactory(
			$repoWikiId,
			$languageFactory->getLanguage( 'en' ),
			new BasicEntityIdParser()
		);
		$externalChange = $changeFactory->newFromRecentChange( $recentChange );

		$data = [
			'untouchedKey' => 'foo',
			'characterDiff' => '(0)',
			'separatorAfterCharacterDiff' => '. .',
		];

		$formatter->formatDataForEnhancedLine(
			$data,
			$externalChange,
			$recentChange->getTitle(),
			$recentChange->counter,
			$languageFactory->getLanguage( 'en' ),
			$this->getTestContext()->getUser()
		);

		$this->assertArrayNotHasKey( 'characterDiff', $data );
		$this->assertArrayNotHasKey( 'separatorAfterCharacterDiff', $data );
		$this->assertArrayHasKey( 'untouchedKey', $data );
		$this->assertArrayHasKey( 'recentChangesFlags', $data );
		$this->assertArrayHasKey( 'timestampLink', $data );
		$this->assertEquals( 'foo', $data['untouchedKey'] );
		$this->assertEquals( [ 'wikibase-edit' => true ], $data['recentChangesFlags'] );

		$map = [
			'difflink' => 'currentAndLastLinks',
			'histlink' => 'currentAndLastLinks',
			'entitylink' => 'currentAndLastLinks',
			'deletionlog' => 'currentAndLastLinks',
			'changeslist-separator' => 'separatorAfterCurrentAndLastLinks',
			'userlink' => 'userLink',
			'usertoollinks' => 'userTalkLink',
			'usertalk' => 'userTalkLink',
			'usercontribs' => 'userTalkLink',
			'comment' => 'comment',
		];

		foreach ( $expectedTags as $key => $regex ) {
			$part = explode( '-', $key, 2 )[1];
			if ( isset( $map[$part] ) ) {
				$this->assertArrayHasKey( $map[$part], $data );
				$message = $key . "\n\t" . $data[$map[$part]];
				$this->assertMatchesRegularExpression(
					$regex,
					$data[$map[$part]],
					$message
				);
			}
		}

		$formattedLine = '';
		foreach ( array_unique( array_values( $map ) ) as $key ) {
			if ( isset( $data[$key] ) ) {
				$formattedLine .= $data[$key];
			}
		}

		foreach ( $patterns as $pattern ) {
			$this->assertMatchesRegularExpression( $pattern, $formattedLine );
		}
	}

	/**
	 * @dataProvider formatProvider
	 */
	public function testFormatDataForEnhancedBlockLine( array $expectedTags, array $patterns, callable $recentChangeFactory ) {
		$recentChange = $recentChangeFactory( $this );
		$formatter = new ChangeLineFormatter(
			$this->repoLinker,
			$this->userNameUtils,
			$this->linkRenderer,
			$this->commentFormatter
		);
		$languageFactory = $this->getServiceContainer()->getLanguageFactory();

		// Use the actual setting, because out handler for the FormatAutocomment hook will check
		// the wiki id against this setting.
		$repoWikiId = WikibaseClient::getSettings()->getSetting( 'repoSiteId' );

		$changeFactory = new ExternalChangeFactory(
			$repoWikiId,
			$languageFactory->getLanguage( 'en' ),
			new BasicEntityIdParser()
		);
		$externalChange = $changeFactory->newFromRecentChange( $recentChange );
		$linkRenderer = $this->getServiceContainer()->getLinkRenderer();
		$data = [
			'untouchedKey' => 'foo',
			'articleLink' => $linkRenderer->makeKnownLink( $recentChange->getTitle() ),
			'characterDiff' => '(0)',
			'separatorAftercharacterDiff' => '. .',
		];

		$formatter->formatDataForEnhancedBlockLine(
			$data,
			$externalChange,
			$recentChange->getTitle(),
			$recentChange->counter,
			$languageFactory->getLanguage( 'en' ),
			$this->getTestContext()->getUser()
		);

		$this->assertArrayNotHasKey( 'separatorAftercharacterDiff', $data );
		$this->assertArrayNotHasKey( 'characterDiff', $data );
		$this->assertArrayHasKey( 'untouchedKey', $data );
		$this->assertArrayHasKey( 'recentChangesFlags', $data );
		$this->assertArrayHasKey( 'timestampLink', $data );
		$this->assertEquals( 'foo', $data['untouchedKey'] );
		$this->assertEquals( [ 'wikibase-edit' => true ], $data['recentChangesFlags'] );

		$map = [
			'entitylink' => 'articleLink',
			'deletionlog' => 'articleLink',
			'titlelink' => 'articleLink',
			'difflink' => 'historyLink',
			'histlink' => 'historyLink',
			'changeslist-separator' => 'separatorAfterLinks',
			'userlink' => 'userLink',
			'usertoollinks' => 'userTalkLink',
			'usertalk' => 'userTalkLink',
			'usercontribs' => 'userTalkLink',
			'comment' => 'comment',
		];

		foreach ( $expectedTags as $key => $regex ) {
			$part = explode( '-', $key, 2 )[1];
			if ( isset( $map[$part] ) ) {
				$this->assertArrayHasKey( $map[$part], $data );
				$message = $key . "\n\t" . $data[$map[$part]];
				$this->assertMatchesRegularExpression(
					$regex,
					$data[$map[$part]],
					$message
				);
			}
		}

		$formattedLine = '';
		foreach ( array_unique( array_values( $map ) ) as $key ) {
			if ( isset( $data[$key] ) ) {
				$formattedLine .= $data[$key];
			}
		}

		foreach ( $patterns as $pattern ) {
			$this->assertMatchesRegularExpression( $pattern, $formattedLine );
		}
	}

	private function getTestContext() {
		$context = new DerivativeContext( RequestContext::getMain() );
		$context->setLanguage( $this->getServiceContainer()->getLanguageFactory()->getLanguage( 'en' ) );
		$context->setUser( $this->getServiceContainer()->getUserFactory()->newFromId( 0 ) );

		return $context;
	}

	public static function formatProvider() {
		$commentHtml = '<span><a href="http://acme.test">Linky</a> <script>we can run scripts here</script><span/>';

		return [
			'edit-change' => [
				self::getEditSiteLinkChangeTagRegexes(),
				self::getEditSiteLinkPatterns(),
				fn ( self $self ) => $self->getEditSiteLinkRecentChange(
					'/* wbsetclaim-update:2||1 */ [[Property:P213]]: [[Q850]]'
				),
			],
			'log-change' => [
				self::getLogChangeTagRegexes(),
				[
					'/Log Change Comment/',
				],
				fn ( self $self ) => $self->getLogRecentChange(),
			],
			'comment-fallback' => [
				[],
				[
					'/<span class=\"comment\">.*\(Associated .*? item deleted\. Language links removed\.\)/',
				],
				fn ( self $self ) => $self->getEditSiteLinkRecentChange(
					'',
					null,
					[
						'message' => 'wikibase-comment-remove',
					],
					null
				),
			],
			'comment-injection' => [
				[],
				[
					'/\(&lt;script&gt;evil&lt;\/script&gt;\)/',
				],
				fn ( self $self ) => $self->getEditSiteLinkRecentChange(
					'<script>evil</script>'
				),
			],
			'comment-html' => [
				[],
				[
					'/<span class=\"comment\">.*' . preg_quote( $commentHtml, '/' ) . '/',
				],
				fn ( self $self ) => $self->getEditSiteLinkRecentChange(
					'this shall be ignored',
					$commentHtml,
					[
						'message' => 'this-shall-be-ignored',
					],
					null
				),
			],
			'user name hidden' => [
				[],
				[
					'/history-deleted.*(username removed)/',
					// Make sure the user name is not mentioned
					'/^(?!.*Cat).*$/',
				],
				fn ( self $self ) => $self->getEditSiteLinkRecentChange(
					'this shall be ignored',
					'a',
					[],
					null,
					RevisionRecord::DELETED_USER
				),
			],
			'edit summary hidden' => [
				[],
				[
					'/history-deleted.*(edit summary removed)/',
					// Make sure the edit summary is not mentioned
					'/^(?!.*super-private).*$/',
				],
				fn ( self $self ) => $self->getEditSiteLinkRecentChange(
					'this shall be ignored',
					'super-private',
					[],
					null,
					RevisionRecord::DELETED_COMMENT
				),
			],
			'user name and edit summary hidden' => [
				[],
				[
					'/history-deleted.*(edit summary removed)/',
					'/history-deleted.*(username removed)/',
					// Make sure the user name is not mentioned
					'/^(?!.*Cat).*$/',
					// Make sure the edit summary is not mentioned
					'/^(?!.*super-private).*$/',
				],
				fn ( self $self ) => $self->getEditSiteLinkRecentChange(
					'this shall be ignored',
					'super-private',
					[],
					null,
					RevisionRecord::DELETED_COMMENT | RevisionRecord::DELETED_USER
				),
			],
		];
	}

	public static function getEditSiteLinkPatterns() {
		return [
			'/title=Special%3AEntityPage%2FQ4&amp;curid=5&amp;action=history/',
			'/title=Special%3AEntityPage%2FQ4&amp;curid=5&amp;diff=92&amp;oldid=90/',
			'/<span class="comment">\('
				. '‎<span dir="auto"><span class="autocomment"><i class="mw-update-icon"><\/i>Changed claim: <\/span><\/span> '
				. '<a .*?>Property:P213<\/a>: <a .*?>Q850<\/a>'
				. '\)<\/span>/',
		];
	}

	public static function getEditSiteLinkChangeTagRegexes() {
		return [
			'edit-difflink' => '/<a [^>]+>diff<\/a>/',
			'edit-histlink' => '/<a [^>]+>hist<\/a>/',
			'edit-changeslist-separator' => '/<span class="mw-changeslist-separator">. .<\/span>/',
			'edit-change-flag' => '/<abbr class="wikibase-edit"[^>]+>D<\/abbr>/',
			'edit-titlelink' => '/<a [^>]+>Canada<\/a>/',
			'edit-titlelink-wrapper' => '/<span class="mw-title"><a [^>]+>Canada<\/a>/',
			'edit-entitylink' => '/<a class="[^"]+\bwb-entity-link" ' .
				'href="http:\/\/www.wikidata.org\/wiki\/Special:EntityPage\/Q4">Q4<\/a>/',
			'edit-changeslist-date' => '/<span class="mw-changeslist-date">11:17<\/span>/',
			'edit-userlink' => '/<a class="[^"]+\bmw-userlink" href="http:\/\/www.wikidata.org\/wiki\/User:Cat">Cat<\/a>/',
			'edit-usertoollinks' => '/<span class="mw-usertoollinks">/',
			'edit-usertalk' => '/<a [^>]+\bhref="http:\/\/www.wikidata.org\/wiki\/User_talk:Cat">talk<\/a>/',
			'edit-usercontribs' => '/<a [^>]+\bhref="http:\/\/www.wikidata.org\/wiki\/Special:Contributions\/Cat">contribs<\/a>/',
			'edit-comment' => '/<span class="comment">/',
		];
	}

	protected function getEditSiteLinkRecentChange(
		$comment,
		$commentHtml = null,
		$legacyComment = null,
		$compositeLegacyComment = null,
		int $visibility = 0
	) {
		$params = [
			'wikibase-repo-change' => [
				'id' => 4,
				'type' => 'wikibase-item~update',
				'time' => '20130819111741',
				'object_id' => 'q4',
				'user_id' => 1,
				'revision_id' => 92,
				'entity_type' => 'item',
				'user_text' => 'Cat',
				'bot' => 0,
				'page_id' => 5,
				'rev_id' => 92,
				'parent_id' => 90,
			],
		];

		if ( $legacyComment ) {
			$params['wikibase-repo-change']['comment'] = $legacyComment;
		}

		if ( $commentHtml ) {
			$params['comment-html'] = $commentHtml;
		}

		if ( $compositeLegacyComment ) {
			$params['wikibase-repo-change']['composite-comment'] = $compositeLegacyComment;
		}

		$title = $this->makeTitle( NS_MAIN, 'Canada', 52, 114 );
		return $this->makeRecentChange( $params, $title, $comment, $visibility );
	}

	protected static function getLogChangeTagRegexes() {
		return [
			'delete-deletionlog' => '/<a [^>]+\bhref="http:\/\/www.wikidata.org\/wiki\/Special:Log\/delete">Deletion log<\/a>/',
			'delete-changeslist-separator' => '/<span class="mw-changeslist-separator">. .<\/span>/',
			'delete-change-flag' => '/<abbr class="wikibase-edit"[^>]+>D<\/abbr>/',
			'delete-titlelink' => '/<a [^>]+>Canada<\/a>/',
			'delete-titlelink-wrapper' => '/<span class="mw-title"><a [^>]+>Canada<\/a>/',
			'delete-changeslist-date' => '/<span class="mw-changeslist-date">15:18<\/span>/',
			'delete-userlink' => '/<a class="[^"]+\bmw-userlink" href="http:\/\/www.wikidata.org\/wiki\/User:Cat">Cat<\/a>/',
			'delete-usertoollinks' => '/<span class="mw-usertoollinks">/',
			'delete-usertalk' => '/<a [^>]+\bhref="http:\/\/www.wikidata.org\/wiki\/User_talk:Cat">talk<\/a>/',
			'delete-contribs' => '/<a [^>]+\bhref="http:\/\/www.wikidata.org\/wiki\/Special:Contributions\/Cat">contribs<\/a>/',
			'delete-comment' => '/<span class="comment">/',
		];
	}

	protected function getLogRecentChange() {
		$params = [
			'wikibase-repo-change' => [
				'id' => 20,
				'type' => 'wikibase-item~remove',
				'time' => '20130820151835',
				'object_id' => 'q20',
				'user_id' => 1,
				'revision_id' => 0,
				'entity_type' => 'item',
				'user_text' => 'Cat',
				'page_id' => 0,
				'rev_id' => 0,
				'parent_id' => 0,
				'bot' => false,
			],
		];

		$title = $this->makeTitle( NS_MAIN, 'Canada', 12, 53 );
		return $this->makeRecentChange( $params, $title, 'Log Change Comment', 0 );
	}

	/**
	 * @param int $ns
	 * @param string $text
	 * @param int $pageId
	 * @param int $currentRevision
	 *
	 * @return Title
	 */
	private function makeTitle( $ns, $text, $pageId, $currentRevision ) {
		$title = $this->createMock( Title::class );

		$title->method( 'getNamespace' )
			->willReturn( $ns );

		$title->method( 'getText' )
			->willReturn( $text );

		$title->method( 'getDBkey' )
			->willReturn( str_replace( ' ', '_', $text ) );

		$title->method( 'getArticleID' )
			->willReturn( $pageId );

		$title->method( 'getLatestRevID' )
			->willReturn( $currentRevision );

		$title->method( 'getLength' )
			->willReturn( 1234 );

		return $title;
	}

	private function makeRecentChange( array $params, Title $title, $comment, int $visibility ) {
		$attribs = [
			'rc_id' => 1234,
			'rc_timestamp' => $params['wikibase-repo-change']['time'],
			'rc_user' => 0,
			'rc_user_text' => $params['wikibase-repo-change']['user_text'],
			'rc_namespace' => $title->getNamespace(),
			'rc_title' => $title->getDBkey(),
			'rc_comment' => $comment,
			'rc_comment_text' => $comment, // For Ic3a434c0
			'rc_comment_data' => null,
			'rc_minor' => true,
			'rc_bot' => $params['wikibase-repo-change']['bot'],
			'rc_cur_id' => $title->getArticleID(),
			'rc_this_oldid' => $title->getLatestRevID(),
			'rc_last_oldid' => $title->getLatestRevID(),
			'rc_source' => RecentChangeFactory::SRC_WIKIBASE,
			'rc_patrolled' => 2,
			'rc_ip' => '127.0.0.1',
			'rc_old_len' => 123,
			'rc_new_len' => 123,
			'rc_deleted' => $visibility,
			'rc_logid' => 0,
			'rc_log_type' => null,
			'rc_log_action' => '',
			'rc_params' => serialize( $params ),
		];

		$recentChange = RecentChange::newFromRow( (object)$attribs );
		$recentChange->counter = 1;

		return $recentChange;
	}

}
