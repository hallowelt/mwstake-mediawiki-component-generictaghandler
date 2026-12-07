<?php

namespace MWStake\MediaWiki\Component\GenericTagHandler\Tests\Integration;

use MediaWiki\MediaWikiServices;
use MediaWiki\Page\PageReferenceValue;
use MediaWiki\Parser\Parser;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Parser\ParserOutputLinkTypes;
use MediaWiki\Parser\PPFrame;
use MediaWiki\Title\TitleValue;
use MediaWiki\User\UserIdentityValue;
use MediaWikiIntegrationTestCase;
use MWStake\MediaWiki\Component\GenericTagHandler\GenericTag;
use MWStake\MediaWiki\Component\GenericTagHandler\ITagHandler;
use MWStake\MediaWiki\Component\GenericTagHandler\StructuredTagHandler;
use MWStake\MediaWiki\Component\GenericTagHandler\TagContext;
use MWStake\MediaWiki\Component\GenericTagHandler\TagOutput;
use MWStake\MediaWiki\Component\GenericTagHandler\TagRenderer;

/**
 * @covers \MWStake\MediaWiki\Component\GenericTagHandler\TagOutput
 * @covers \MWStake\MediaWiki\Component\GenericTagHandler\TagOutputApplier
 * @covers \MWStake\MediaWiki\Component\GenericTagHandler\StructuredTagHandler
 * @covers \MWStake\MediaWiki\Component\GenericTagHandler\TagRenderer
 */
class StructuredTagHandlerTest extends MediaWikiIntegrationTestCase {

	/** @var string[] */
	private array $trackingCategories = [];

	private ?TagContext $context = null;

	private function makeHandler(): StructuredTagHandler {
		return new class( $this ) extends StructuredTagHandler {
			public function __construct( private readonly StructuredTagHandlerTest $test ) {
			}

			public function getOutput( string $input, array $params, TagContext $context ): TagOutput {
				$this->test->setContext( $context );
				return TagOutput::newFromHtml( '<b>html</b>' )
					->addWikitext( "''wikitext''" )
					->addText( '<text & more>' )
					->addModules( [ 'ext.test', 'ext.test' ] )
					->addModuleStyles( [ 'ext.test.styles' ] )
					->addDependency( new TitleValue( NS_MAIN, 'Source' ), 12, 34 )
					->limitCacheExpiry( 600 )
					->limitCacheExpiry( 3600 )
					->addTrackingCategory( 'test-category' )
					->recordParserOption( 'userlang' )
					->setJsConfigVar( 'wgTestVar', 5 );
			}
		};
	}

	/**
	 * @internal For the test handler
	 * @param TagContext $context
	 */
	public function setContext( TagContext $context ): void {
		$this->context = $context;
	}

	/**
	 * @return array{0: Parser, 1: ParserOutput}
	 */
	private function makeParser(): array {
		$output = new ParserOutput();
		$options = $this->createMock( ParserOptions::class );
		$options->method( 'getUserIdentity' )->willReturn( new UserIdentityValue( 3, 'Reader' ) );
		$parser = $this->createMock( Parser::class );
		$parser->method( 'getOutput' )->willReturn( $output );
		$parser->method( 'getOptions' )->willReturn( $options );
		$parser->method( 'getPage' )->willReturn( PageReferenceValue::localReference( NS_MAIN, 'Page' ) );
		$parser->method( 'getTargetLanguage' )->willReturn(
			$this->getServiceContainer()->getLanguageFactory()->getLanguage( 'en' )
		);
		$parser->method( 'recursiveTagParse' )->willReturnCallback(
			static fn ( string $wikitext ) => '<i>' . trim( $wikitext, "'" ) . '</i>'
		);
		$parser->method( 'addTrackingCategory' )->willReturnCallback( function ( string $key ) {
			$this->trackingCategories[] = $key;
			return true;
		} );
		return [ $parser, $output ];
	}

	/**
	 * @param string $html
	 * @param ParserOutput $output
	 */
	private function assertOutputApplied( string $html, ParserOutput $output ): void {
		$this->assertSame( '<b>html</b><i>wikitext</i>&lt;text &amp; more&gt;', $html );
		$this->assertSame( [ 'ext.test' ], $output->getModules() );
		$this->assertSame( [ 'ext.test.styles' ], $output->getModuleStyles() );
		$templates = $output->getLinkList( ParserOutputLinkTypes::TEMPLATE );
		$this->assertCount( 1, $templates );
		$this->assertSame( 'Source', $templates[0]['link']->getDBkey() );
		$this->assertSame( 12, $templates[0]['pageid'] );
		$this->assertSame( 34, $templates[0]['revid'] );
		$this->assertSame( 600, $output->getCacheExpiry() );
		$this->assertContains( 'userlang', $output->getUsedOptions() );
		$this->assertSame( 5, $output->getJsConfigVars()['wgTestVar'] );
		$this->assertSame( [ 'test-category' ], $this->trackingCategories );
		$this->assertSame( 'Reader', $this->context->getUser()->getName() );
		$this->assertSame( 'Page', $this->context->getPage()->getDBkey() );
	}

	public function testTagRendererAppliesOutput() {
		$handler = $this->makeHandler();
		$tag = new class( $handler ) extends GenericTag {
			public function __construct( private readonly ITagHandler $handler ) {
			}

			public function getTagNames(): array {
				return [ 'gthtesttag' ];
			}

			public function hasContent(): bool {
				return false;
			}

			public function getParamDefinition(): ?array {
				return null;
			}

			public function shouldDisableParserCache(): bool {
				return false;
			}

			public function getContainerElementName(): ?string {
				return null;
			}

			public function getHandler( MediaWikiServices $services ): ITagHandler {
				return $this->handler;
			}
		};
		$services = $this->getServiceContainer();
		$renderer = new TagRenderer(
			$services->getParserFactory(), $services->getService( 'MWStake.InputProcessor' ), $tag, $services
		);
		[ $parser, $output ] = $this->makeParser();
		$result = $renderer->doRender( null, [], $parser, $this->createMock( PPFrame::class ) );
		$this->assertOutputApplied( $result[0], $output );
	}

	public function testGetRenderedContentForCallersOfITagHandler() {
		[ $parser, $output ] = $this->makeParser();
		$html = $this->makeHandler()->getRenderedContent( '', [], $parser, $this->createMock( PPFrame::class ) );
		$this->assertOutputApplied( $html, $output );
	}
}
