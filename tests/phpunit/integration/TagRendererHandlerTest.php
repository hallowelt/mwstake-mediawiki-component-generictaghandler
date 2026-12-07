<?php

namespace MWStake\MediaWiki\Component\GenericTagHandler\Tests\Integration;

use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\Parser;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Parser\PPFrame;
use MediaWikiIntegrationTestCase;
use MWStake\MediaWiki\Component\GenericTagHandler\GenericTag;
use MWStake\MediaWiki\Component\GenericTagHandler\ITagHandler;
use MWStake\MediaWiki\Component\GenericTagHandler\TagRenderer;

/**
 * @covers \MWStake\MediaWiki\Component\GenericTagHandler\TagRenderer
 */
class TagRendererHandlerTest extends MediaWikiIntegrationTestCase {

	public function testHandlerIsCreatedOnce() {
		$tag = new class extends GenericTag {
			public int $handlersCreated = 0;

			public function getTagNames(): array {
				return [ 'gthtesttag' ];
			}

			public function hasContent(): bool {
				return false;
			}

			public function getParamDefinition(): ?array {
				return null;
			}

			public function getContainerElementName(): ?string {
				return null;
			}

			public function getHandler( MediaWikiServices $services ): ITagHandler {
				$this->handlersCreated++;
				return new class implements ITagHandler {
					public function getRenderedContent(
						string $input, array $params, Parser $parser, PPFrame $frame
					): string {
						return 'ok';
					}
				};
			}
		};
		$services = $this->getServiceContainer();
		$renderer = new TagRenderer(
			$services->getParserFactory(), $services->getService( 'MWStake.InputProcessor' ), $tag, $services
		);
		$parser = $this->createMock( Parser::class );
		$parser->method( 'getOutput' )->willReturn( new ParserOutput() );
		$frame = $this->createMock( PPFrame::class );
		for ( $i = 0; $i < 3; $i++ ) {
			$this->assertSame( 'ok', $renderer->doRender( null, [], $parser, $frame )[0] );
		}
		$this->assertSame( 1, $tag->handlersCreated );
	}
}
