<?php

namespace MWStake\MediaWiki\Component\GenericTagHandler;

use MediaWiki\Linker\LinkTarget;

/**
 * Output of a tag (see IStructuredTagHandler): the content and what the page needs besides it
 * (modules, dependencies, cache expiry, ...). The generic tag handler applies it to the parser
 * output, so handlers do not need to know the parser.
 *
 * The content consists of parts, rendered in order: HTML, wikitext (parsed in the context of the
 * page) and plain text (escaped).
 */
class TagOutput {

	public const PART_HTML = 'html';
	public const PART_WIKITEXT = 'wikitext';
	public const PART_TEXT = 'text';

	/** @var array<int, array{0: string, 1: string}> */
	private array $parts = [];

	/** @var string[] */
	private array $modules = [];

	/** @var string[] */
	private array $moduleStyles = [];

	/** @var array<int, array{0: LinkTarget, 1: int, 2: int}> */
	private array $dependencies = [];

	private ?int $cacheExpiry = null;

	/** @var string[] */
	private array $trackingCategories = [];

	/** @var string[] */
	private array $parserOptions = [];

	/** @var array<string, mixed> */
	private array $jsConfigVars = [];

	/**
	 * @param string $html
	 * @return self
	 */
	public static function newFromHtml( string $html ): self {
		return ( new self() )->addHtml( $html );
	}

	/**
	 * @param string $html
	 * @return $this
	 */
	public function addHtml( string $html ): self {
		$this->parts[] = [ self::PART_HTML, $html ];
		return $this;
	}

	/**
	 * Wikitext, parsed in the context of the page (e.g. the output of a template)
	 *
	 * @param string $wikitext
	 * @return $this
	 */
	public function addWikitext( string $wikitext ): self {
		$this->parts[] = [ self::PART_WIKITEXT, $wikitext ];
		return $this;
	}

	/**
	 * Plain text, escaped
	 *
	 * @param string $text
	 * @return $this
	 */
	public function addText( string $text ): self {
		$this->parts[] = [ self::PART_TEXT, $text ];
		return $this;
	}

	/**
	 * @param string[] $modules
	 * @return $this
	 */
	public function addModules( array $modules ): self {
		$this->modules = array_values( array_unique( array_merge( $this->modules, $modules ) ) );
		return $this;
	}

	/**
	 * @param string[] $moduleStyles
	 * @return $this
	 */
	public function addModuleStyles( array $moduleStyles ): self {
		$this->moduleStyles = array_values( array_unique( array_merge( $this->moduleStyles, $moduleStyles ) ) );
		return $this;
	}

	/**
	 * A page the output depends on: the page is re-rendered when that page changes (like a
	 * transcluded template)
	 *
	 * @param LinkTarget $page
	 * @param int $pageId 0 if the page does not exist
	 * @param int $revisionId 0 if the page does not exist
	 * @return $this
	 */
	public function addDependency( LinkTarget $page, int $pageId = 0, int $revisionId = 0 ): self {
		$this->dependencies[] = [ $page, $pageId, $revisionId ];
		return $this;
	}

	/**
	 * Limit how long the page may be cached. The smallest value wins; 0 disables the cache.
	 *
	 * @param int $seconds
	 * @return $this
	 */
	public function limitCacheExpiry( int $seconds ): self {
		$this->cacheExpiry = $this->cacheExpiry === null ? $seconds : min( $this->cacheExpiry, $seconds );
		return $this;
	}

	/**
	 * @param string $messageKey Key of the message with the category name; register it in
	 *  $wgTrackingCategories
	 * @return $this
	 */
	public function addTrackingCategory( string $messageKey ): self {
		$this->trackingCategories[] = $messageKey;
		return $this;
	}

	/**
	 * The output depends on a parser option: the parser cache keeps the page for each value of it
	 * (ParserOutput::recordOption())
	 *
	 * @param string $name
	 * @return $this
	 */
	public function recordParserOption( string $name ): self {
		$this->parserOptions[] = $name;
		return $this;
	}

	/**
	 * @param string $name
	 * @param mixed $value
	 * @return $this
	 */
	public function setJsConfigVar( string $name, mixed $value ): self {
		$this->jsConfigVars[$name] = $value;
		return $this;
	}

	/**
	 * @return array<int, array{0: string, 1: string}> [ PART_* type, content ]
	 */
	public function getParts(): array {
		return $this->parts;
	}

	/**
	 * @return string[]
	 */
	public function getModules(): array {
		return $this->modules;
	}

	/**
	 * @return string[]
	 */
	public function getModuleStyles(): array {
		return $this->moduleStyles;
	}

	/**
	 * @return array<int, array{0: LinkTarget, 1: int, 2: int}> [ page, page ID, revision ID ]
	 */
	public function getDependencies(): array {
		return $this->dependencies;
	}

	/**
	 * @return int|null Seconds, null for no limit
	 */
	public function getCacheExpiry(): ?int {
		return $this->cacheExpiry;
	}

	/**
	 * @return string[]
	 */
	public function getTrackingCategories(): array {
		return array_values( array_unique( $this->trackingCategories ) );
	}

	/**
	 * @return string[]
	 */
	public function getParserOptions(): array {
		return array_values( array_unique( $this->parserOptions ) );
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getJsConfigVars(): array {
		return $this->jsConfigVars;
	}
}
