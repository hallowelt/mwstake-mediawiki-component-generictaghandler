<?php

namespace MWStake\MediaWiki\Component\GenericTagHandler;

/**
 * Tag handler that returns a TagOutput instead of an HTML string, so it does not need to
 * access the parser. The generic tag handler applies the output to the page.
 *
 * Extend StructuredTagHandler, which implements getRenderedContent() of ITagHandler with
 * getOutput().
 */
interface IStructuredTagHandler extends ITagHandler {

	/**
	 * @param string $input Content of the tag; parsed to HTML if ITag::shouldParseInput()
	 * @param array $params Validated parameters (ITag::getParamDefinition())
	 * @param TagContext $context
	 * @return TagOutput
	 */
	public function getOutput( string $input, array $params, TagContext $context ): TagOutput;
}
