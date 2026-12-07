<?php

namespace MWStake\MediaWiki\Component\GenericTagHandler\Parsoid;

use LogicException;
use MediaWiki\Exception\MWExceptionHandler;
use MediaWiki\MediaWikiServices;
use MediaWiki\Message\Message;
use MediaWiki\Parser\ParserOutput;
use MWStake\MediaWiki\Component\GenericTagHandler\IParsoidTag;
use MWStake\MediaWiki\Component\GenericTagHandler\IStructuredTagHandler;
use MWStake\MediaWiki\Component\GenericTagHandler\ITagHandler;
use MWStake\MediaWiki\Component\GenericTagHandler\TagContext;
use MWStake\MediaWiki\Component\GenericTagHandler\TagOutput;
use MWStake\MediaWiki\Component\GenericTagHandler\TagOutputApplier;
use MWStake\MediaWiki\Component\GenericTagHandler\TagRenderer;
use StatusValue;
use Throwable;
use Wikimedia\Parsoid\DOM\DocumentFragment;
use Wikimedia\Parsoid\Ext\ExtensionTagHandler;
use Wikimedia\Parsoid\Ext\ParsoidExtensionAPI;
use Wikimedia\Parsoid\Fragments\WikitextPFragment;

/**
 * Renders a tag implementing IParsoidTag in Parsoid, like TagRenderer does in the legacy parser.
 *
 * Differences to the legacy parser:
 * - Templates and template arguments in the arguments are expanded (if the tag parses its
 *   arguments), but the arguments are not converted to HTML.
 * - The user of the TagContext is the one of the parser options Parsoid uses, which is usually
 *   anonymous (also in the visual editor).
 * The default serialization of Parsoid (from data-mw) is used for HTML to wikitext.
 */
class ParsoidTagHandler extends ExtensionTagHandler {

	/** Created on first use, then reused for all occurrences of the tag */
	private ?ITagHandler $tagHandler = null;

	public function __construct(
		private readonly IParsoidTag $tag,
		private readonly string $tagName,
		private readonly MediaWikiServices $services
	) {
	}

	/** @inheritDoc */
	public function sourceToDom( ParsoidExtensionAPI $extApi, string $src, array $extArgs ): DocumentFragment {
		$context = TagContext::newFromParsoid(
			$extApi, $this->services->getTitleFactory(), $this->services->getLanguageFactory()
		);
		try {
			return $this->renderTag( $extApi, $src, $extArgs, $context );
		} catch ( Throwable $e ) {
			// A faulty tag must not break the whole page
			MWExceptionHandler::logException( $e, MWExceptionHandler::CAUGHT_BY_OTHER, [
				'tag' => $this->tagName,
			] );
			return $this->showErrors( $extApi, $context, [ 'generictaghandler-error-exception' ] );
		}
	}

	/**
	 * @param ParsoidExtensionAPI $extApi
	 * @param string $src
	 * @param array $extArgs
	 * @param TagContext $context
	 * @return DocumentFragment
	 */
	private function renderTag(
		ParsoidExtensionAPI $extApi, string $src, array $extArgs, TagContext $context
	): DocumentFragment {
		$tagHandler = $this->getTagHandler();
		if ( !$tagHandler instanceof IStructuredTagHandler ) {
			throw new LogicException(
				"The handler of tag \"$this->tagName\" must implement IStructuredTagHandler to be used in Parsoid"
			);
		}

		$args = $this->processArgs( $extApi, $extArgs );
		$status = $this->validateParams( $args );
		if ( !$status->isGood() ) {
			return $this->showErrors( $extApi, $context, $status->getMessages( 'error' ) );
		}
		$output = $tagHandler->getOutput( $this->processInput( $extApi, $src ), $status->getValue(), $context );

		$metadata = $extApi->getMetadata();
		TagOutputApplier::applyMetadata( $output, $metadata );
		foreach ( $output->getTrackingCategories() as $category ) {
			$extApi->addTrackingCategory( $category );
		}
		$modules = $this->tag->getResourceLoaderModules();
		if ( $modules ) {
			$metadata->addModules( $modules );
		}
		$moduleStyles = $this->tag->getResourceLoaderModuleStyles();
		if ( $moduleStyles ) {
			$metadata->addModuleStyles( $moduleStyles );
		}
		if ( $this->tag->shouldDisableParserCache() && $metadata instanceof ParserOutput ) {
			$metadata->updateCacheExpiry( 0 );
		}

		return $this->wrap( $extApi, $this->toDom( $extApi, $output ), $src, $args );
	}

	/**
	 * @return ITagHandler
	 */
	private function getTagHandler(): ITagHandler {
		$this->tagHandler ??= $this->tag->getHandler( $this->services );
		return $this->tagHandler;
	}

	/**
	 * @param ParsoidExtensionAPI $extApi
	 * @param array $extArgs
	 * @return array
	 */
	private function processArgs( ParsoidExtensionAPI $extApi, array $extArgs ): array {
		$args = [];
		foreach ( $extApi->extArgsToArray( $extArgs ) as $name => $value ) {
			$value = (string)$value;
			if ( $this->tag->shouldParseArguments() && str_contains( $value, '{{' ) ) {
				$value = $extApi->preprocessFragment( WikitextPFragment::newFromWt( $value, null ) )->killMarkers();
			}
			// The legacy parser lowercases the names, too
			$args[mb_strtolower( (string)$name )] = $value;
		}
		return $args;
	}

	/**
	 * @param ParsoidExtensionAPI $extApi
	 * @param string $src
	 * @return string
	 */
	private function processInput( ParsoidExtensionAPI $extApi, string $src ): string {
		if ( $src === '' || !$this->tag->hasContent() ) {
			return '';
		}
		if ( !$this->tag->shouldParseInput() ) {
			return $src;
		}
		return $extApi->domToHtml( $this->wikitextToDom( $extApi, $src ), true );
	}

	/**
	 * @param array $args
	 * @return StatusValue
	 */
	private function validateParams( array $args ): StatusValue {
		$processors = $this->tag->getParamDefinition();
		if ( !$processors ) {
			return StatusValue::newGood( [] );
		}
		return $this->services->getService( 'MWStake.InputProcessor' )->process( $processors, $args );
	}

	/**
	 * Single lines are parsed inline, like the legacy parser does with wikitext in a line of
	 * other content (no paragraph, no <pre> for a leading space). Multiple lines are parsed as
	 * blocks (tables, lists, paragraphs), unless the container element of the tag is a span.
	 *
	 * @param ParsoidExtensionAPI $extApi
	 * @param string $wikitext
	 * @return DocumentFragment
	 */
	private function wikitextToDom( ParsoidExtensionAPI $extApi, string $wikitext ): DocumentFragment {
		$inline = $this->tag->getContainerElementName() === 'span' || !str_contains( trim( $wikitext ), "\n" );
		return $extApi->wikitextToDOM( $wikitext, [
			'processInNewFrame' => true,
			'clearDSROffsets' => true,
			'parseOpts' => [
				'extTag' => $this->tagName,
				'context' => $inline ? 'inline' : 'block',
			],
		], !$inline );
	}

	/**
	 * @param ParsoidExtensionAPI $extApi
	 * @param TagOutput $output
	 * @return DocumentFragment
	 */
	private function toDom( ParsoidExtensionAPI $extApi, TagOutput $output ): DocumentFragment {
		$doc = $extApi->getTopLevelDoc();
		$fragment = $doc->createDocumentFragment();
		foreach ( $output->getParts() as [ $type, $content ] ) {
			if ( $content === '' ) {
				continue;
			}
			$fragment->appendChild( match ( $type ) {
				TagOutput::PART_WIKITEXT => $this->wikitextToDom( $extApi, $content ),
				TagOutput::PART_TEXT => $doc->createTextNode( $content ),
				default => $extApi->htmlToDom( $content ),
			} );
		}
		return $fragment;
	}

	/**
	 * Puts the content into the container element of the tag, as TagRenderer does
	 *
	 * @param ParsoidExtensionAPI $extApi
	 * @param DocumentFragment $content
	 * @param string $src
	 * @param array $args
	 * @return DocumentFragment
	 */
	private function wrap(
		ParsoidExtensionAPI $extApi, DocumentFragment $content, string $src, array $args
	): DocumentFragment {
		$elementName = $this->tag->getContainerElementName();
		if ( !$elementName ) {
			return $content;
		}
		$doc = $extApi->getTopLevelDoc();
		$wrapper = $doc->createElement( $elementName );
		foreach ( TagRenderer::makeWrapperAttributesForTag( $this->tag, $src, $args ) as $name => $value ) {
			$wrapper->setAttribute( $name, (string)$value );
		}
		$wrapper->appendChild( $content );
		$fragment = $doc->createDocumentFragment();
		$fragment->appendChild( $wrapper );
		return $fragment;
	}

	/**
	 * @param ParsoidExtensionAPI $extApi
	 * @param TagContext $context
	 * @param array $messages Message specifiers
	 * @return DocumentFragment
	 */
	private function showErrors( ParsoidExtensionAPI $extApi, TagContext $context, array $messages ): DocumentFragment {
		$extApi->addTrackingCategory( TagRenderer::ERROR_CATEGORY );
		$extApi->getMetadata()->addModuleStyles( [ 'mediawiki.codex.messagebox.styles' ] );
		$texts = [];
		foreach ( $messages as $message ) {
			$texts[] = $this->msg( $message, $context )->text();
		}
		return $extApi->htmlToDom( TagRenderer::makeErrorHtml(
			$this->msg( 'generictaghandler-error', $context, $this->tagName )->text(),
			$texts
		) );
	}

	/**
	 * Messages in the page language: the result goes to the parser cache
	 *
	 * @param mixed $specifier
	 * @param TagContext $context
	 * @param mixed ...$params
	 * @return Message
	 */
	private function msg( mixed $specifier, TagContext $context, ...$params ): Message {
		return Message::newFromSpecifier( $specifier )
			->params( ...$params )
			->inLanguage( $context->getTargetLanguage() )
			->page( $context->getPage() );
	}
}
