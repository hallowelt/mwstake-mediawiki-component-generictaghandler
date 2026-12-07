<?php

namespace MWStake\MediaWiki\Component\GenericTagHandler;

use Exception;
use MediaWiki\Exception\MWExceptionHandler;
use MediaWiki\Html\Html;
use MediaWiki\MediaWikiServices;
use MediaWiki\Message\Message;
use MediaWiki\Parser\Parser;
use MediaWiki\Parser\ParserFactory;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Parser\PPFrame;
use MediaWiki\Parser\Sanitizer;
use MediaWiki\Title\Title;
use MediaWiki\User\UserIdentity;
use MWStake\MediaWiki\Component\InputProcessor\Runner as InputProcessor;
use StatusValue;
use Throwable;

class TagRenderer {

	/** Message key of the tracking category of pages with tags that could not be rendered */
	public const ERROR_CATEGORY = 'generictaghandler-error-category';

	/** Created on first use, then reused for all occurrences of the tag */
	private ?ITagHandler $tagHandler = null;

	public function __construct(
		private readonly ParserFactory $parserFactory,
		private readonly InputProcessor $inputProcessor,
		private readonly ITag $tag,
		private readonly MediaWikiServices $services
	) {
	}

	/**
	 * @param string|null $input
	 * @param array $args
	 * @param Parser $parser
	 * @param PPFrame $frame
	 * @return array|string
	 * @throws Exception
	 */
	public function doRender( ?string $input, array $args, Parser $parser, PPFrame $frame ): array|string {
		try {
			return $this->renderTag( $input, $args, $parser, $frame );
		} catch ( Throwable $e ) {
			// A faulty tag must not break the whole page
			MWExceptionHandler::logException( $e, MWExceptionHandler::CAUGHT_BY_OTHER, [
				'tag' => $this->tag->getTagNames()[0] ?? '',
			] );
			return $this->showErrors( [ $parser->msg( 'generictaghandler-error-exception' )->text() ], $parser );
		}
	}

	/**
	 * @param string|null $input
	 * @param array $args
	 * @param Parser $parser
	 * @param PPFrame $frame
	 * @return array|string
	 */
	private function renderTag( ?string $input, array $args, Parser $parser, PPFrame $frame ): array|string {
		$tagHandler = $this->getTagHandler();
		$processedInput = $this->processInput( $input, $parser, $frame );
		$args = $this->processArgs( $args, $parser, $frame );
		$status = $this->validateParams( $args );
		if ( $status->isGood() ) {
			$processedParams = $status->getValue();
		} else {
			$errors = $status->getMessages( 'error' );
			$errorMessages = [];
			foreach ( $errors as $error ) {
				// The page language, not the user language: the result goes to the parser cache
				$errorMessages[] = Message::newFromSpecifier( $error )
					->inLanguage( $parser->getTargetLanguage() )
					->page( $parser->getPage() )
					->text();
			}
			return $this->showErrors( $errorMessages, $parser );
		}

		if ( $tagHandler instanceof IStructuredTagHandler ) {
			$content = TagOutputApplier::applyToParser(
				$tagHandler->getOutput( $processedInput, $processedParams, TagContext::newFromParser( $parser ) ),
				$parser,
				$frame
			);
		} else {
			$content = $tagHandler->getRenderedContent( $processedInput, $processedParams, $parser, $frame );
		}
		$modules = $this->tag->getResourceLoaderModules();
		if ( is_array( $modules ) ) {
			$parser->getOutput()->addModules( $modules );
		}
		$moduleStyles = $this->tag->getResourceLoaderModuleStyles();
		if ( is_array( $moduleStyles ) ) {
			$parser->getOutput()->addModuleStyles( $moduleStyles );
		}
		if ( $this->tag->shouldDisableParserCache() ) {
			$parser->getOutput()->updateCacheExpiry( 0 );
		}

		$wrapperTag = $this->tag->getContainerElementName();
		if ( $wrapperTag ) {
			$content = Html::rawElement( $wrapperTag, $this->makeWrapperAttributes( $input ?? '', $args ), $content );
		}
		return [
			$content,
			MarkerType::KEY => (string)$this->tag->getMarkerType()
		];
	}

	/**
	 * @return ITagHandler
	 */
	private function getTagHandler(): ITagHandler {
		$this->tagHandler ??= $this->tag->getHandler( $this->services );
		return $this->tagHandler;
	}

	/**
	 * @param string $input
	 * @param array $args
	 * @param Title $title
	 * @param UserIdentity|null $forUser
	 * @return array|string
	 * @throws Exception
	 */
	public function render( string $input, array $args, Title $title, ?UserIdentity $forUser = null ) {
		$parser = $this->parserFactory->create();
		if ( $forUser ) {
			$parser->setUser( $forUser );
			$options = ParserOptions::newFromUser( $forUser );
		} else {
			$options = ParserOptions::newFromAnon();
		}
		// Typed Parser properties (MW 1.47) must be initialized, which resetOutput() alone does not do
		$parser->startExternalParse( $title, $options, Parser::OT_HTML );
		return $this->doRender( $input, $args, $parser, $parser->getPreprocessor()->newFrame() );
	}

	/**
	 * @param string|null $input
	 * @param Parser $parser
	 * @param PPFrame $frame
	 * @return string
	 */
	private function processInput( ?string $input, Parser $parser, PPFrame $frame ): string {
		if ( !$input || !$this->tag->hasContent() ) {
			return '';
		}
		if ( $this->tag->shouldParseInput() ) {
			return $parser->recursiveTagParse( $input, $frame );
		}

		return $input;
	}

	private function processArgs( array $args, Parser $parser, PPFrame $frame ): array {
		if ( !$this->tag->shouldParseArguments() ) {
			return $args;
		}
		$processedArgs = [];
		foreach ( $args as $key => $value ) {
			$processedArgs[$key] = $parser->recursiveTagParse( $value, $frame );
		}
		return $processedArgs;
	}

	/**
	 * @param array $args
	 * @return StatusValue
	 * @throws Exception
	 */
	private function validateParams( array $args ): StatusValue {
		$processors = $this->tag->getParamDefinition();
		if ( !$processors ) {
			return StatusValue::newGood( [] );
		}
		return $this->inputProcessor->process( $processors, $args );
	}

	/**
	 * @param string $input
	 * @param array $args
	 * @return array
	 */
	private function makeWrapperAttributes( string $input, array $args ) {
		return self::makeWrapperAttributesForTag( $this->tag, $input, $args );
	}

	/**
	 * Attributes of the container element of a tag, also used in Parsoid
	 *
	 * @param ITag $tag
	 * @param string $input Source of the body
	 * @param array $args
	 * @return array
	 */
	public static function makeWrapperAttributesForTag( ITag $tag, string $input, array $args ): array {
		$cssClasses = [ 'mwstake-components-generictaghandler-tag' ];
		foreach ( $tag->getTagNames() as $tagName ) {
			$cssClasses[] = Sanitizer::escapeClass( "mwstake-components-generictaghandler-tag-$tagName" );
		}

		$attribs = [
			'class' => implode( ' ', array_unique( $cssClasses ) )
		];

		foreach ( $args as $argName => $argValue ) {
			$attribs["data-mwstake-components-generictaghandler-arg-$argName"] = $argValue;
		}

		$attribs["data-mwstake-components-generictaghandler-input"] = $input;

		return $attribs;
	}

	/**
	 * @param array $messages
	 * @param Parser $parser
	 * @return string
	 */
	private function showErrors( array $messages, Parser $parser ): string {
		$parser->addTrackingCategory( self::ERROR_CATEGORY );
		// A plain Codex message box instead of an OOUI widget, which needs OOUI on the page
		$parser->getOutput()->addModuleStyles( [ 'mediawiki.codex.messagebox.styles' ] );
		$errorMsg = $parser->msg( 'generictaghandler-error', $this->tag->getTagNames()[0] );
		return self::makeErrorHtml( $errorMsg->text(), $messages );
	}

	/**
	 * Error box of a tag, also used in Parsoid. Needs the module styles
	 * "mediawiki.codex.messagebox.styles".
	 *
	 * @param string $heading Plain text
	 * @param string[] $messages Plain text
	 * @return string
	 */
	public static function makeErrorHtml( string $heading, array $messages ): string {
		$html = Html::element( 'span', [], $heading );
		$html .= Html::openElement( 'ul' );
		foreach ( $messages as $message ) {
			$html .= Html::element( 'li', [], $message );
		}
		$html .= Html::closeElement( 'ul' );
		return Html::errorBox( $html, '', 'mwstake-components-generictaghandler-error' );
	}
}
