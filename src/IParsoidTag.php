<?php

namespace MWStake\MediaWiki\Component\GenericTagHandler;

/**
 * Tag that Parsoid renders natively, instead of calling the legacy parser for it.
 *
 * The handler of the tag must implement IStructuredTagHandler: Parsoid has no Parser and PPFrame
 * to pass to ITagHandler::getRenderedContent().
 */
interface IParsoidTag extends ITag {

	/**
	 * Options of the tag for Parsoid, e.g. `[ 'html2wt' => [ 'format' => 'block' ] ]` to write
	 * the tag on its own lines when serializing to wikitext. See the "options" of a tag in
	 * Parsoid's ExtensionModule::getConfig().
	 *
	 * @return array
	 */
	public function getParsoidOptions(): array;
}
