<?php

namespace MWStake\MediaWiki\Component\GenericTagHandler\Tests\Integration;

use MediaWiki\MediaWikiServices;
use MediaWiki\Page\PageReferenceValue;
use MediaWiki\Parser\Parser;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Parser\PPFrame;
use MediaWikiIntegrationTestCase;
use MWStake\MediaWiki\Component\GenericTagHandler\GenericTag;
use MWStake\MediaWiki\Component\GenericTagHandler\ITag;
use MWStake\MediaWiki\Component\GenericTagHandler\ITagHandler;
use MWStake\MediaWiki\Component\GenericTagHandler\TagRenderer;
use MWStake\MediaWiki\Component\InputProcessor\Processor\IntValue;
use RuntimeException;

/**
 * @covers \MWStake\MediaWiki\Component\GenericTagHandler\TagRenderer
 */
class TagRendererErrorTest extends MediaWikiIntegrationTestCase {

	/** @var string[] */
	private array $trackingCategories = [];

	private function makeTag(): ITag {
		return new class extends GenericTag {
			public function getTagNames(): array {
				return [ 'gthtesttag' ];
			}

			public function hasContent(): bool {
				return false;
			}

			public function getParamDefinition(): ?array {
				$count = new IntValue();
				$count->setRequired( false );
				return [ 'count' => $count ];
			}

			public function getContainerElementName(): ?string {
				return null;
			}

			public function getHandler( MediaWikiServices $services ): ITagHandler {
				return new class implements ITagHandler {
					public function getRenderedContent(
						string $input, array $params, Parser $parser, PPFrame $frame
					): string {
						if ( ( $params['count'] ?? 0 ) === 13 ) {
							throw new RuntimeException( 'Secret details' );
						}
						return 'count=' . ( $params['count'] ?? 'none' );
					}
				};
			}
		};
	}

	/**
	 * @param string $pageLanguage
	 * @return array{0: Parser, 1: ParserOutput}
	 */
	private function makeParser( string $pageLanguage = 'en' ): array {
		$services = $this->getServiceContainer();
		$output = new ParserOutput();
		$language = $services->getLanguageFactory()->getLanguage( $pageLanguage );
		$parser = $this->createMock( Parser::class );
		$parser->method( 'getOutput' )->willReturn( $output );
		$parser->method( 'getTargetLanguage' )->willReturn( $language );
		$parser->method( 'getPage' )->willReturn( PageReferenceValue::localReference( NS_MAIN, 'GTH test' ) );
		$parser->method( 'msg' )->willReturnCallback(
			static fn ( string $key, ...$params ) => wfMessage( $key, ...$params )->inLanguage( $language )
		);
		$parser->method( 'recursiveTagParse' )->willReturnArgument( 0 );
		$parser->method( 'addTrackingCategory' )->willReturnCallback( function ( string $key ) {
			$this->trackingCategories[] = $key;
			return true;
		} );
		return [ $parser, $output ];
	}

	/**
	 * @param array $args
	 * @param Parser $parser
	 * @return string
	 */
	private function render( array $args, Parser $parser ): string {
		$services = $this->getServiceContainer();
		$renderer = new TagRenderer(
			$services->getParserFactory(),
			$services->getService( 'MWStake.InputProcessor' ),
			$this->makeTag(),
			$services
		);
		$result = $renderer->doRender( null, $args, $parser, $this->createMock( PPFrame::class ) );
		return is_array( $result ) ? $result[0] : $result;
	}

	public function testRendersTag() {
		[ $parser ] = $this->makeParser();
		$this->assertSame( 'count=3', $this->render( [ 'count' => '3' ], $parser ) );
		$this->assertSame( [], $this->trackingCategories );
	}

	public function testExceptionShowsErrorInsteadOfBreakingThePage() {
		[ $parser, $output ] = $this->makeParser();
		$html = $this->render( [ 'count' => '13' ], $parser );
		$this->assertStringContainsString( 'cdx-message--error', $html );
		$this->assertStringContainsString(
			htmlspecialchars( wfMessage( 'generictaghandler-error-exception' )->inLanguage( 'en' )->text() ), $html
		);
		$this->assertStringNotContainsString( 'Secret details', $html );
		$this->assertContains( 'mediawiki.codex.messagebox.styles', $output->getModuleStyles() );
		$this->assertFalse( $output->getEnableOOUI() );
		$this->assertSame( [ TagRenderer::ERROR_CATEGORY ], $this->trackingCategories );
	}

	public function testValidationErrorsAreInThePageLanguage() {
		$this->setUserLang( 'en' );
		// "qqx" shows message keys instead of texts
		[ $parser ] = $this->makeParser( 'qqx' );
		$html = $this->render( [ 'count' => 'abc' ], $parser );
		$this->assertStringContainsString( 'cdx-message--error', $html );
		$this->assertStringContainsString( '(generictaghandler-error: gthtesttag)', $html );
		$this->assertStringContainsString( '(inputprocessor-error-int-not-number', $html );
		$this->assertSame( [ TagRenderer::ERROR_CATEGORY ], $this->trackingCategories );
	}
}
