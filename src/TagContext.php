<?php

namespace MWStake\MediaWiki\Component\GenericTagHandler;

use MediaWiki\Content\TextContent;
use MediaWiki\Language\Language;
use MediaWiki\Page\PageReference;
use MediaWiki\Parser\Parser;
use MediaWiki\Revision\SlotRecord;
use MediaWiki\User\UserIdentity;
use Throwable;

/**
 * What a tag is rendered for: the page, the user, the language and the content of the page being
 * parsed. Tag handlers can create it from the parser, so they do not need to know where to find
 * these (e.g. the unsaved text during a preview):
 *
 *     $context = TagContext::newFromParser( $parser );
 */
class TagContext {

	/**
	 * @param PageReference $page Page being parsed
	 * @param UserIdentity $user User of the parser options: the output is cached for users
	 *  with the same parser options, so do not use other users (e.g. of the web request)
	 * @param Language $targetLanguage Language of the output (page language)
	 * @param string|null $pageText Wikitext of the main slot of the revision being parsed,
	 *  during a preview the unsaved text; null if not known or not text
	 * @param int|null $revisionId ID of the revision being parsed, null if not saved yet
	 */
	public function __construct(
		private readonly PageReference $page,
		private readonly UserIdentity $user,
		private readonly Language $targetLanguage,
		private readonly ?string $pageText = null,
		private readonly ?int $revisionId = null
	) {
	}

	/**
	 * @param Parser $parser
	 * @return self
	 */
	public static function newFromParser( Parser $parser ): self {
		$page = $parser->getPage();
		$pageText = null;
		$revisionId = null;
		try {
			$revision = $parser->getRevisionRecordObject();
			if ( $revision && $revision->getPage()->isSamePageAs( $page ) ) {
				$content = $revision->getContent( SlotRecord::MAIN );
				$pageText = $content instanceof TextContent ? $content->getText() : null;
				$revisionId = $revision->getId() ?: null;
			}
		} catch ( Throwable ) {
			// No revision, e.g. when parsing interface messages
		}
		return new self(
			$page,
			$parser->getOptions()->getUserIdentity(),
			$parser->getTargetLanguage(),
			$pageText,
			$revisionId
		);
	}

	/**
	 * @return PageReference
	 */
	public function getPage(): PageReference {
		return $this->page;
	}

	/**
	 * @return UserIdentity
	 */
	public function getUser(): UserIdentity {
		return $this->user;
	}

	/**
	 * @return Language
	 */
	public function getTargetLanguage(): Language {
		return $this->targetLanguage;
	}

	/**
	 * @return string|null
	 */
	public function getPageText(): ?string {
		return $this->pageText;
	}

	/**
	 * @return int|null
	 */
	public function getRevisionId(): ?int {
		return $this->revisionId;
	}
}
