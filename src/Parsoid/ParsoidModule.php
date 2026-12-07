<?php

namespace MWStake\MediaWiki\Component\GenericTagHandler\Parsoid;

use MediaWiki\MediaWikiServices;
use MWStake\MediaWiki\Component\GenericTagHandler\IParsoidTag;
use MWStake\MediaWiki\Component\GenericTagHandler\TagFactory;
use Wikimedia\Parsoid\Ext\ExtensionModule;

/**
 * Registers the tags implementing IParsoidTag with Parsoid. All other tags are rendered by the
 * legacy parser, also when Parsoid parses the page.
 */
class ParsoidModule implements ExtensionModule {

	public function __construct(
		private readonly TagFactory $tagFactory,
		private readonly MediaWikiServices $services
	) {
	}

	/** @inheritDoc */
	public function getConfig(): array {
		$tags = [];
		// Same as for the legacy parser, see bootstrap.php
		if ( !defined( 'MW_QUIBBLE_CI' ) ) {
			foreach ( $this->tagFactory->getAll() as $tag ) {
				if ( !$tag instanceof IParsoidTag ) {
					continue;
				}
				foreach ( $tag->getTagNames() as $tagName ) {
					$tagName = mb_strtolower( $tagName );
					$tags[] = [
						'name' => $tagName,
						'handler' => [
							'factory' => fn () => new ParsoidTagHandler( $tag, $tagName, $this->services ),
						],
						'options' => $tag->getParsoidOptions(),
					];
				}
			}
		}
		return [
			'name' => 'MWStake GenericTagHandler',
			'tags' => $tags,
		];
	}
}
