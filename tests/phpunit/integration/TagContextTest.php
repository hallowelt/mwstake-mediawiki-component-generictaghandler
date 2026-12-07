<?php

namespace MWStake\MediaWiki\Component\GenericTagHandler\Tests\Integration;

use MediaWiki\Content\WikitextContent;
use MediaWiki\Page\PageIdentityValue;
use MediaWiki\Page\PageReferenceValue;
use MediaWiki\Parser\Parser;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Revision\MutableRevisionRecord;
use MediaWiki\Revision\SlotRecord;
use MediaWiki\User\UserIdentityValue;
use MediaWikiIntegrationTestCase;
use MWStake\MediaWiki\Component\GenericTagHandler\TagContext;
use RuntimeException;

/**
 * @covers \MWStake\MediaWiki\Component\GenericTagHandler\TagContext
 */
class TagContextTest extends MediaWikiIntegrationTestCase {

	/**
	 * @param MutableRevisionRecord|null|RuntimeException $revision
	 * @return Parser
	 */
	private function makeParser( $revision ): Parser {
		$user = new UserIdentityValue( 5, 'Editor' );
		$options = $this->createMock( ParserOptions::class );
		$options->method( 'getUserIdentity' )->willReturn( $user );
		$parser = $this->createMock( Parser::class );
		$parser->method( 'getPage' )->willReturn( PageReferenceValue::localReference( NS_MAIN, 'Edited' ) );
		$parser->method( 'getOptions' )->willReturn( $options );
		$parser->method( 'getTargetLanguage' )->willReturn(
			$this->getServiceContainer()->getLanguageFactory()->getLanguage( 'de' )
		);
		if ( $revision instanceof RuntimeException ) {
			$parser->method( 'getRevisionRecordObject' )->willThrowException( $revision );
		} else {
			$parser->method( 'getRevisionRecordObject' )->willReturn( $revision );
		}
		return $parser;
	}

	/**
	 * @param string $title
	 * @param int $id
	 * @return MutableRevisionRecord
	 */
	private function makeRevision( string $title, int $id ): MutableRevisionRecord {
		$revision = new MutableRevisionRecord( new PageIdentityValue( 7, NS_MAIN, $title, false ) );
		$revision->setContent( SlotRecord::MAIN, new WikitextContent( 'Unsaved text' ) );
		if ( $id ) {
			$revision->setId( $id );
		}
		return $revision;
	}

	public function testPreviewOfUnsavedText() {
		$context = TagContext::newFromParser( $this->makeParser( $this->makeRevision( 'Edited', 0 ) ) );
		$this->assertSame( 'Edited', $context->getPage()->getDBkey() );
		$this->assertSame( 'Editor', $context->getUser()->getName() );
		$this->assertSame( 'de', $context->getTargetLanguage()->getCode() );
		$this->assertSame( 'Unsaved text', $context->getPageText() );
		$this->assertNull( $context->getRevisionId() );
	}

	public function testSavedRevision() {
		$context = TagContext::newFromParser( $this->makeParser( $this->makeRevision( 'Edited', 42 ) ) );
		$this->assertSame( 42, $context->getRevisionId() );
	}

	public function testRevisionOfAnotherPageIsIgnored() {
		$context = TagContext::newFromParser( $this->makeParser( $this->makeRevision( 'Other', 42 ) ) );
		$this->assertNull( $context->getPageText() );
		$this->assertNull( $context->getRevisionId() );
	}

	public function testNoRevision() {
		$this->assertNull( TagContext::newFromParser( $this->makeParser( null ) )->getPageText() );
		$this->assertNull(
			TagContext::newFromParser( $this->makeParser( new RuntimeException( 'No revision' ) ) )->getPageText()
		);
	}
}
