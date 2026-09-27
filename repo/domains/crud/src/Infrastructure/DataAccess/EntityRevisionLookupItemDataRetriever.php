<?php declare( strict_types=1 );

namespace Wikibase\Repo\Domains\Crud\Infrastructure\DataAccess;

use Wikibase\DataModel\Entity\Item as ItemWriteModel;
use Wikibase\DataModel\Entity\ItemId;
use Wikibase\DataModel\Entity\PropertyId;
use Wikibase\DataModel\Statement\StatementList as StatementListWriteModel;
use Wikibase\Lib\Store\EntityRevisionLookup;
use Wikibase\Lib\Store\RevisionedUnresolvedRedirectException;
use Wikibase\Repo\Domains\Crud\Domain\ReadModel\Aliases;
use Wikibase\Repo\Domains\Crud\Domain\ReadModel\Descriptions;
use Wikibase\Repo\Domains\Crud\Domain\ReadModel\Item;
use Wikibase\Repo\Domains\Crud\Domain\ReadModel\ItemParts;
use Wikibase\Repo\Domains\Crud\Domain\ReadModel\ItemPartsBuilder;
use Wikibase\Repo\Domains\Crud\Domain\ReadModel\Labels;
use Wikibase\Repo\Domains\Crud\Domain\ReadModel\Sitelink;
use Wikibase\Repo\Domains\Crud\Domain\ReadModel\Sitelinks;
use Wikibase\Repo\Domains\Crud\Domain\Services\ItemPartsRetriever;
use Wikibase\Repo\Domains\Crud\Domain\Services\ItemRetriever;
use Wikibase\Repo\Domains\Crud\Domain\Services\ItemStatementsRetriever;
use Wikibase\Repo\Domains\Crud\Domain\Services\ItemWriteModelRetriever;
use Wikibase\Repo\Domains\Crud\Domain\Services\SitelinkRetriever;
use Wikibase\Repo\Domains\Crud\Domain\Services\SitelinksRetriever;
use Wikibase\Repo\Domains\Crud\Infrastructure\SitelinksReadModelConverter;
use Wikibase\Repo\Domains\Statements\Domain\ReadModel\StatementList;
use Wikibase\Repo\Domains\Statements\Domain\Services\StatementReadModelConverter;

/**
 * @license GPL-2.0-or-later
 */
class EntityRevisionLookupItemDataRetriever implements
	ItemRetriever,
	ItemWriteModelRetriever,
	ItemPartsRetriever,
	ItemStatementsRetriever,
	SitelinkRetriever,
	SitelinksRetriever
{

	private EntityRevisionLookup $entityRevisionLookup;
	private StatementReadModelConverter $statementReadModelConverter;
	private SitelinksReadModelConverter $sitelinksReadModelConverter;

	public function __construct(
		EntityRevisionLookup $entityRevisionLookup,
		StatementReadModelConverter $statementReadModelConverter,
		SitelinksReadModelConverter $sitelinksReadModelConverter
	) {
		$this->entityRevisionLookup = $entityRevisionLookup;
		$this->statementReadModelConverter = $statementReadModelConverter;
		$this->sitelinksReadModelConverter = $sitelinksReadModelConverter;
	}

	public function getItemWriteModel( ItemId $itemId ): ?ItemWriteModel {
		try {
			$entityRevision = $this->entityRevisionLookup->getEntityRevision( $itemId );
		} catch ( RevisionedUnresolvedRedirectException ) {
			return null;
		}

		if ( !$entityRevision ) {
			return null;
		}

		// @phan-suppress-next-line PhanTypeMismatchReturn
		return $entityRevision->getEntity();
	}

	public function getItem( ItemId $itemId ): ?Item {
		$item = $this->getItemWriteModel( $itemId );

		if ( $item === null ) {
			return null;
		}

		return new Item(
			$item->getId(),
			Labels::fromTermList( $item->getLabels() ),
			Descriptions::fromTermList( $item->getDescriptions() ),
			Aliases::fromAliasGroupList( $item->getAliasGroups() ),
			$this->sitelinksReadModelConverter->convert( $item->getSiteLinkList() ),
			$this->convertStatementListWriteModelToReadModel( $item->getStatements() )
		);
	}

	public function getItemParts( ItemId $itemId, array $fields ): ?ItemParts {
		$item = $this->getItemWriteModel( $itemId );
		if ( $item === null ) {
			return null;
		}
		return $this->itemPartsFromRequestedFields( $fields, $item );
	}

	private function itemPartsFromRequestedFields( array $fields, ItemWriteModel $item ): ItemParts {
		$itemParts = ( new ItemPartsBuilder( $item->getId(), $fields ) );

		if ( in_array( ItemParts::FIELD_LABELS, $fields ) ) {
			$itemParts->setLabels( Labels::fromTermList( $item->getLabels() ) );
		}
		if ( in_array( ItemParts::FIELD_DESCRIPTIONS, $fields ) ) {
			$itemParts->setDescriptions( Descriptions::fromTermList( $item->getDescriptions() ) );
		}
		if ( in_array( ItemParts::FIELD_ALIASES, $fields ) ) {
			$itemParts->setAliases( Aliases::fromAliasGroupList( $item->getAliasGroups() ) );
		}
		if ( in_array( ItemParts::FIELD_STATEMENTS, $fields ) ) {
			$itemParts->setStatements( $this->convertStatementListWriteModelToReadModel( $item->getStatements() ) );
		}
		if ( in_array( ItemParts::FIELD_SITELINKS, $fields ) ) {
			$itemParts->setSitelinks( $this->sitelinksReadModelConverter->convert( $item->getSiteLinkList() ) );
		}

		return $itemParts->build();
	}

	public function getStatements( ItemId $itemId, ?PropertyId $propertyId = null ): ?StatementList {
		$item = $this->getItemWriteModel( $itemId );
		if ( $item === null ) {
			return null;
		}

		return $this->convertStatementListWriteModelToReadModel(
			$propertyId ? $item->getStatements()->getByPropertyId( $propertyId ) : $item->getStatements()
		);
	}

	private function convertStatementListWriteModelToReadModel( StatementListWriteModel $list ): StatementList {
		return new StatementList( ...array_map(
			$this->statementReadModelConverter->convert( ... ),
			iterator_to_array( $list )
		) );
	}

	public function getSitelinks( ItemId $itemId ): Sitelinks {
		return $this->getItemParts( $itemId, [ ItemParts::FIELD_SITELINKS ] )->getSitelinks() ?? new Sitelinks();
	}

	public function getSitelink( ItemId $itemId, string $siteId ): ?Sitelink {
		$sitelinks = $this->getItemParts( $itemId, [ ItemParts::FIELD_SITELINKS ] )->getSitelinks();
		return $sitelinks[ $siteId ] ?? null;
	}

}
