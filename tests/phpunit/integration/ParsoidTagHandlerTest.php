<?php

namespace MWStake\MediaWiki\Component\GenericTagHandler\Tests\Integration;

use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Parser\Parsoid\Config\PageConfig;
use MediaWiki\Title\Title;
use MediaWiki\User\UserIdentityValue;
use MediaWikiIntegrationTestCase;
use MWStake\MediaWiki\Component\GenericTagHandler\GenericTag;
use MWStake\MediaWiki\Component\GenericTagHandler\IParsoidTag;
use MWStake\MediaWiki\Component\GenericTagHandler\ITagHandler;
use MWStake\MediaWiki\Component\GenericTagHandler\Parsoid\ParsoidModule;
use MWStake\MediaWiki\Component\GenericTagHandler\Parsoid\ParsoidTagHandler;
use MWStake\MediaWiki\Component\GenericTagHandler\StructuredTagHandler;
use MWStake\MediaWiki\Component\GenericTagHandler\TagContext;
use MWStake\MediaWiki\Component\GenericTagHandler\TagFactory;
use MWStake\MediaWiki\Component\GenericTagHandler\TagOutput;
use MWStake\MediaWiki\Component\GenericTagHandler\TagRenderer;
use MWStake\MediaWiki\Component\InputProcessor\Processor\IntValue;
use RuntimeException;
use Wikimedia\Bcp47Code\Bcp47CodeValue;
use Wikimedia\Parsoid\DOM\Document;
use Wikimedia\Parsoid\DOM\DocumentFragment;
use Wikimedia\Parsoid\Ext\ParsoidExtensionAPI;
use Wikimedia\Parsoid\Utils\DOMCompat;
use Wikimedia\Parsoid\Utils\DOMUtils;

/**
 * @covers \MWStake\MediaWiki\Component\GenericTagHandler\Parsoid\ParsoidModule
 * @covers \MWStake\MediaWiki\Component\GenericTagHandler\Parsoid\ParsoidTagHandler
 * @covers \MWStake\MediaWiki\Component\GenericTagHandler\TagContext
 */
class ParsoidTagHandlerTest extends MediaWikiIntegrationTestCase {

	private ?TagContext $context = null;

	/** @var string[] */
	private array $trackingCategories = [];

	/** @var array[] Options of the calls of wikitextToDOM() */
	private array $wikitextOptions = [];

	private ?Document $doc = null;

	/**
	 * @internal For the test handler
	 * @param TagContext $context
	 */
	public function setContext( TagContext $context ): void {
		$this->context = $context;
	}

	/**
	 * @param ITagHandler $handler
	 * @param string $container
	 * @return IParsoidTag
	 */
	private function makeTag( ITagHandler $handler, string $container = 'div' ): IParsoidTag {
		return new class( $handler, $container ) extends GenericTag implements IParsoidTag {
			public function __construct(
				private readonly ITagHandler $handler,
				private readonly string $container
			) {
			}

			public function getTagNames(): array {
				return [ 'Demo' ];
			}

			public function hasContent(): bool {
				return true;
			}

			public function getParamDefinition(): ?array {
				$count = new IntValue();
				$count->setRequired( true );
				return [ 'count' => $count ];
			}

			public function getResourceLoaderModules(): ?array {
				return [ 'ext.demo' ];
			}

			public function getContainerElementName(): ?string {
				return $this->container;
			}

			public function getParsoidOptions(): array {
				return [ 'html2wt' => [ 'format' => 'block' ] ];
			}

			public function getHandler( MediaWikiServices $services ): ITagHandler {
				return $this->handler;
			}
		};
	}

	/**
	 * @return StructuredTagHandler
	 */
	private function makeHandler(): StructuredTagHandler {
		return new class( $this ) extends StructuredTagHandler {
			public function __construct( private readonly ParsoidTagHandlerTest $test ) {
			}

			public function getOutput( string $input, array $params, TagContext $context ): TagOutput {
				if ( $params['count'] === 13 ) {
					throw new RuntimeException( 'Failure' );
				}
				$this->test->setContext( $context );
				return TagOutput::newFromHtml( '<b>' . $params['count'] . '</b>' )
					->addText( ' <text> ' )
					->addWikitext( "''wikitext''" )
					->addHtml( '<span>' . $input . '</span>' )
					->addModuleStyles( [ 'ext.demo.styles' ] )
					->addTrackingCategory( 'demo-category' )
					->limitCacheExpiry( 600 );
			}
		};
	}

	/**
	 * @param ParserOutput $metadata
	 * @return ParsoidExtensionAPI
	 */
	private function makeExtApi( ParserOutput $metadata ): ParsoidExtensionAPI {
		$this->doc = DOMUtils::parseHTML( '' );
		$options = $this->createMock( ParserOptions::class );
		$options->method( 'getUserIdentity' )->willReturn( new UserIdentityValue( 3, 'Reader' ) );
		$pageConfig = $this->createMock( PageConfig::class );
		$pageConfig->method( 'getLinkTarget' )->willReturn( Title::makeTitle( NS_MAIN, 'Demo page' ) );
		$pageConfig->method( 'getPageLanguageBcp47' )->willReturn( new Bcp47CodeValue( 'en' ) );
		$pageConfig->method( 'getParserOptions' )->willReturn( $options );
		$pageConfig->method( 'getRevisionContent' )->willReturn( null );
		$pageConfig->method( 'getRevisionId' )->willReturn( 42 );

		$extApi = $this->createMock( ParsoidExtensionAPI::class );
		$extApi->method( 'getPageConfig' )->willReturn( $pageConfig );
		$extApi->method( 'getMetadata' )->willReturn( $metadata );
		$extApi->method( 'getTopLevelDoc' )->willReturn( $this->doc );
		$extApi->method( 'extArgsToArray' )->willReturnArgument( 0 );
		$extApi->method( 'htmlToDom' )->willReturnCallback(
			fn ( string $html ) => DOMUtils::parseHTMLToFragment( $this->doc, $html )
		);
		$extApi->method( 'wikitextToDOM' )->willReturnCallback(
			function ( string $wikitext, array $opts, bool $sol ) {
				$this->wikitextOptions[] = [ $opts['parseOpts']['context'], $sol ];
				return DOMUtils::parseHTMLToFragment( $this->doc, '<i>' . trim( $wikitext, "'\n" ) . '</i>' );
			}
		);
		$extApi->method( 'domToHtml' )->willReturnCallback( fn ( $node ) => $this->toHtml( $node ) );
		$extApi->method( 'addTrackingCategory' )->willReturnCallback( function ( string $key ) {
			$this->trackingCategories[] = $key;
		} );
		return $extApi;
	}

	/**
	 * @param DocumentFragment $fragment
	 * @return string
	 */
	private function toHtml( DocumentFragment $fragment ): string {
		$body = $this->doc->createElement( 'body' );
		$body->appendChild( $fragment );
		return DOMCompat::getInnerHTML( $body );
	}

	/**
	 * @param IParsoidTag $tag
	 * @param string $src
	 * @param array $args
	 * @param ParserOutput|null $metadata
	 * @return string
	 */
	private function render( IParsoidTag $tag, string $src, array $args, ?ParserOutput $metadata = null ): string {
		$extApi = $this->makeExtApi( $metadata ?? new ParserOutput() );
		$handler = new ParsoidTagHandler( $tag, 'demo', $this->getServiceContainer() );
		return $this->toHtml( $handler->sourceToDom( $extApi, $src, $args ) );
	}

	public function testRendersStructuredOutput() {
		$metadata = new ParserOutput();
		$html = $this->render( $this->makeTag( $this->makeHandler() ), "''body''", [ 'Count' => '5' ], $metadata );

		$this->assertSame(
			'<div class="mwstake-components-generictaghandler-tag mwstake-components-generictaghandler-tag-Demo"'
			. ' data-mwstake-components-generictaghandler-arg-count="5"'
			. ' data-mwstake-components-generictaghandler-input="\'\'body\'\'">'
			. '<b>5</b> &lt;text> <i>wikitext</i><span><i>body</i></span></div>',
			$html
		);
		$this->assertSame( [ 'ext.demo' ], $metadata->getModules() );
		$this->assertSame( [ 'ext.demo.styles' ], $metadata->getModuleStyles() );
		$this->assertSame( [ 'demo-category' ], $this->trackingCategories );
		// The tag disables the parser cache (default of GenericTag)
		$this->assertSame( 0, $metadata->getCacheExpiry() );
		// Single lines (body and wikitext part) are parsed inline
		$this->assertSame( [ [ 'inline', false ], [ 'inline', false ] ], $this->wikitextOptions );

		$this->assertSame( 'Demo_page', $this->context->getPage()->getDBkey() );
		$this->assertSame( 'Reader', $this->context->getUser()->getName() );
		$this->assertSame( 'en', $this->context->getTargetLanguage()->getCode() );
		$this->assertNull( $this->context->getPageText() );
		$this->assertSame( 42, $this->context->getRevisionId() );
	}

	public function testMultipleLinesAreParsedAsBlocks() {
		$this->render( $this->makeTag( $this->makeHandler() ), "* a\n* b", [ 'count' => '1' ] );
		$this->assertSame( [ 'block', true ], $this->wikitextOptions[0] );
	}

	public function testMultipleLinesAreParsedInlineInSpans() {
		$this->render( $this->makeTag( $this->makeHandler(), 'span' ), "a\nb", [ 'count' => '1' ] );
		$this->assertSame( [ 'inline', false ], $this->wikitextOptions[0] );
	}

	public function testShowsValidationErrors() {
		$html = $this->render( $this->makeTag( $this->makeHandler() ), '', [] );
		$this->assertStringContainsString( 'mwstake-components-generictaghandler-error', $html );
		$this->assertStringContainsString( 'Cannot render tag "demo"', $html );
		$this->assertSame( [ TagRenderer::ERROR_CATEGORY ], $this->trackingCategories );
		$this->assertNull( $this->context );
	}

	public function testCatchesExceptions() {
		$html = $this->render( $this->makeTag( $this->makeHandler() ), '', [ 'count' => '13' ] );
		$this->assertStringContainsString( 'An internal error occurred', $html );
		$this->assertStringNotContainsString( 'Failure', $html );
		$this->assertSame( [ TagRenderer::ERROR_CATEGORY ], $this->trackingCategories );
	}

	public function testRequiresStructuredHandler() {
		$html = $this->render( $this->makeTag( $this->createMock( ITagHandler::class ) ), '', [ 'count' => '1' ] );
		$this->assertStringContainsString( 'An internal error occurred', $html );
	}

	public function testModuleRegistersOnlyParsoidTags() {
		$parsoidTag = $this->makeTag( $this->makeHandler() );
		$legacyTag = $this->createMock( GenericTag::class );
		$legacyTag->method( 'getTagNames' )->willReturn( [ 'legacy' ] );
		$factory = $this->createMock( TagFactory::class );
		$factory->method( 'getAll' )->willReturn( [ $legacyTag, $parsoidTag ] );

		$config = ( new ParsoidModule( $factory, $this->getServiceContainer() ) )->getConfig();
		$this->assertCount( 1, $config['tags'] );
		$this->assertSame( 'demo', $config['tags'][0]['name'] );
		$this->assertSame( [ 'html2wt' => [ 'format' => 'block' ] ], $config['tags'][0]['options'] );
		$this->assertInstanceOf( ParsoidTagHandler::class, ( $config['tags'][0]['handler']['factory'] )() );
	}
}
