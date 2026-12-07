<?php

namespace MWStake\MediaWiki\Component\GenericTagHandler;

use MediaWiki\Parser\Parser;
use MediaWiki\Parser\PPFrame;

/**
 * Base class of tag handlers that return a TagOutput
 */
abstract class StructuredTagHandler implements IStructuredTagHandler {

	/**
	 * For callers of ITagHandler: renders the output with the legacy parser
	 *
	 * @inheritDoc
	 */
	public function getRenderedContent( string $input, array $params, Parser $parser, PPFrame $frame ): string {
		return TagOutputApplier::applyToParser(
			$this->getOutput( $input, $params, TagContext::newFromParser( $parser ) ),
			$parser,
			$frame
		);
	}
}
