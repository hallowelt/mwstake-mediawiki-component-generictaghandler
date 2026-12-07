<?php

if ( defined( 'MWSTAKE_MEDIAWIKI_COMPONENT_GENERICTAGHANDLER_VERSION' ) ) {
	return;
}

define( 'MWSTAKE_MEDIAWIKI_COMPONENT_GENERICTAGHANDLER_VERSION', '3.0.1' );

MWStake\MediaWiki\ComponentLoader\Bootstrapper::getInstance()
	->register( 'generictaghandler', static function () {
		$GLOBALS['wgServiceWiringFiles'][] = __DIR__ . '/includes/ServiceWiring.php';
		$GLOBALS['wgMessagesDirs']['mwstake-component-generictaghandler'] = __DIR__ . '/i18n';
		$GLOBALS['wgTrackingCategories'][] = 'generictaghandler-error-category';

		$GLOBALS['wgHooks']['ParserFirstCallInit'][] = static function ( \Parser $parser ) {
			if ( MW_ENTRY_POINT === 'load' || defined( 'MW_QUIBBLE_CI' ) ) {
				return true;
			}
			$services = \MediaWiki\MediaWikiServices::getInstance();
			/** @var \MWStake\MediaWiki\Component\GenericTagHandler\TagFactory $factory */
			$factory = $services->getService( 'MWStake.GenericTagHandler.TagFactory' );
			$tags = $factory->getAll();
			foreach ( $tags as $tag ) {
				$renderer = $factory->makeTagRendererForTag( $tag );
				$tagNames = $tag->getTagNames();
				foreach ( $tagNames as $tagName ) {
					$parser->setHook( $tagName, [ $renderer, 'doRender' ] );
				}
			}

			return true;
		};
		// Native Parsoid rendering of the tags implementing IParsoidTag
		$GLOBALS['wgHooks']['MediaWikiServices'][] = static function ( \MediaWiki\MediaWikiServices $services ) {
			$services->addServiceManipulator(
				'ParsoidSiteConfig',
				static function ( \Wikimedia\Parsoid\Config\SiteConfig $siteConfig, $services ) {
					$siteConfig->registerExtensionModule( [
						'class' => \MWStake\MediaWiki\Component\GenericTagHandler\Parsoid\ParsoidModule::class,
						'services' => [ 'MWStake.GenericTagHandler.TagFactory' ],
						'args' => [ $services ],
					] );
				}
			);
		};
		$GLOBALS['mwsgGenericTagRegistry'] = [];
		$GLOBALS['mwsgGenericTagExcludeList'] ??= [];

		$restFilePath = wfRelativePath( __DIR__ . '/rest-routes.json', $GLOBALS['IP'] );
		$GLOBALS['wgRestAPIAdditionalRouteFiles'][] = $restFilePath;
	} );
