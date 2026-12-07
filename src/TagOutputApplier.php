<?php

namespace MWStake\MediaWiki\Component\GenericTagHandler;

use MediaWiki\Parser\Parser;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Parser\PPFrame;
use Wikimedia\Parsoid\Core\ContentMetadataCollector;

/**
 * Applies a TagOutput to the output of the parser
 */
class TagOutputApplier {

	/**
	 * Legacy parser: applies the metadata and returns the HTML of the content
	 *
	 * @param TagOutput $output
	 * @param Parser $parser
	 * @param PPFrame $frame
	 * @return string
	 */
	public static function applyToParser( TagOutput $output, Parser $parser, PPFrame $frame ): string {
		self::applyMetadata( $output, $parser->getOutput() );
		foreach ( $output->getTrackingCategories() as $category ) {
			$parser->addTrackingCategory( $category );
		}
		$html = '';
		foreach ( $output->getParts() as [ $type, $content ] ) {
			$html .= match ( $type ) {
				TagOutput::PART_WIKITEXT => $parser->recursiveTagParse( $content, $frame ),
				TagOutput::PART_TEXT => htmlspecialchars( $content, ENT_QUOTES ),
				default => $content,
			};
		}
		return $html;
	}

	/**
	 * Metadata (all but the content and tracking categories), for the legacy parser and Parsoid
	 *
	 * @param TagOutput $output
	 * @param ContentMetadataCollector $metadata
	 */
	public static function applyMetadata( TagOutput $output, ContentMetadataCollector $metadata ): void {
		if ( $output->getModules() ) {
			$metadata->addModules( $output->getModules() );
		}
		if ( $output->getModuleStyles() ) {
			$metadata->addModuleStyles( $output->getModuleStyles() );
		}
		foreach ( $output->getJsConfigVars() as $name => $value ) {
			$metadata->setJsConfigVar( $name, $value );
		}
		if ( !$metadata instanceof ParserOutput ) {
			// Not in MediaWiki (Parsoid tests)
			return;
		}
		foreach ( $output->getDependencies() as [ $page, $pageId, $revisionId ] ) {
			$metadata->addTemplate( $page, $pageId, $revisionId );
		}
		if ( $output->getCacheExpiry() !== null ) {
			$metadata->updateCacheExpiry( $output->getCacheExpiry() );
		}
		if ( $output->getParserOptions() ) {
			$metadata->recordOptions( $output->getParserOptions() );
		}
	}
}
