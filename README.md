# GenericTagHandler for MediaWiki

## Compatibility
- `3.0.x` -> MediaWiki 1.47
- \>= `1.0.x` -> MediaWiki 1.43

## Use in a MediaWiki extension

Require this component in the `composer.json` of your extension:

```json
{
	"require": {
		"mwstake/mediawiki-component-generictaghandler": "~3"
	}
}
```

## Register tags

## Tag definition

Implement an instance of `MWStake\MediaWiki\Component\GenericTagHandler\ITag` interface and register it:

```php

// By global
$GLOBALS['mwsgGenericTagRegistry'] = [
    'class' => 'MyClass',
    'services' => [ '...' ]
];

// By hook
$wgHooks['MWStakeGenericTagHandlerInitTags'][] = function ( &$tags ) {
    $tags[] = new MyTag(...);
};

// By registry
$registry = \MediaWiki\MediaWikiServices::getInstance()->getService( 'MWStake.GenericTagHandler.TagFactory' );
$registry->register( new MyTag( ... ) );
```

## Render context

A tag handler gets the `Parser`. `TagContext::newFromParser( $parser )` collects what a handler
usually needs from it:

* `getPage()`: the page being parsed
* `getUser()`: the user of the parser options. The output is cached for all users with the same
  parser options, so do not use other users (e.g. the user of the web request)
* `getTargetLanguage()`: the language of the output; use it for messages
* `getPageText()`: the wikitext of the revision being parsed; during a preview, the unsaved text
* `getRevisionId()`: the ID of that revision, `null` if it is not saved yet

The handler of a tag (`ITag::getHandler()`) is created once per request and reused for all
occurrences of the tag.

## Structured output

Instead of returning HTML from `getRenderedContent()` and writing metadata into the parser output
yourself, a handler can extend `StructuredTagHandler` and return a `TagOutput`:

```php
class MyHandler extends StructuredTagHandler {
	public function getOutput( string $input, array $params, TagContext $context ): TagOutput {
		$source = Title::newFromText( $params['source'] );
		return TagOutput::newFromHtml( '<strong class="my-tag">' . (int)$params['count'] . '</strong>' )
			->addWikitext( '{{MyTemplate|' . $params['value'] . '}}' )
			->addText( $context->getPage()->getDBkey() )
			->addModules( [ 'ext.myExtension' ] )
			// Re-render the page when the source page changes
			->addDependency( $source, $source->getId(), $source->getLatestRevID() )
			->limitCacheExpiry( 3600 )
			->addTrackingCategory( 'my-tracking-category' );
	}
}
```

The parts (HTML, wikitext, escaped text) are rendered in order. The generic tag handler applies
the metadata (modules, module styles, JS config variables, dependencies, cache expiry, tracking
categories, recorded parser options) to the parser output. Handlers do not touch the parser,
so the same handler can also be used for Parsoid. Each HTML part must be balanced (close all
elements it opens): Parsoid converts each part into DOM nodes on its own.

## Parsoid

By default, Parsoid calls the legacy parser for the tags. To render a tag natively in Parsoid,
implement `IParsoidTag` and use a handler that implements `IStructuredTagHandler` (e.g. by
extending `StructuredTagHandler`):

```php
class MyTag extends GenericTag implements IParsoidTag {
	// ...
	public function getParsoidOptions(): array {
		// Options of the tag for Parsoid, see Wikimedia\Parsoid\Ext\ExtensionModule
		return [ 'html2wt' => [ 'format' => 'block' ] ];
	}
}
```

The tag is then rendered with the same `getOutput()` as in the legacy parser, with the same
validation, error messages, modules and container element. The wikitext is restored from the
`data-mw` attribute Parsoid adds, so the tag can be edited in the visual editor.

Differences to the legacy parser:

* Arguments: templates and template arguments are expanded (if the tag parses arguments), but the
  values are not converted to HTML.
* Wikitext (body and wikitext parts): a single line is parsed inline, multiple lines as blocks
  (tables, lists, paragraphs), unless the container element is a `span`.
* `TagContext::getUser()` is the user of the parser options Parsoid uses, which is usually
  anonymous, also in the visual editor.

## Exclude tags

To disable tags for a setup without unloading their extension, configure the
following setting in `LocalSettings.php`:

```php
$mwsgGenericTagExcludeList = [
	'mytagname',
];
```

The default is an empty array, which keeps all registered tags enabled. Names are
matched case-insensitively against all names returned by `ITag::getTagNames()`.
Matching any name excludes the entire tag, including all its aliases. Unknown names have
no effect.

The filter applies to both registry and hook registrations. Excluded tags are not
registered with the parser or returned by the REST tag list. REST rendering returns
the existing `404` response for unknown tags. Existing wikitext is not modified;
excluded tags are treated as unregistered tags. Invalidate affected parser caches
after changing this setting.


## VisualEditor integration (over VisualEditorPlus)

You can return a `MWStake\MediaWiki\Component\GenericTagHandler\ClientTagSpecification` from your tag implementation
to automatically register a tag in VisualEditor.

### Without a custom form

Pass `null` to `$formSpecification` param to let the default form be used.

### With server-side-defined form

Pass a `MWStake\MediaWiki\Component\FormEngine\StandaloneFormSpecification` object to `$formSpecification`
param to use a custom form.

```php
$formSpec = new StandaloneFormSpecification();
		$formSpec->setItems( [
			[
				'type' => 'text',
				'name' => 'field',
				'label' => 'My field',
			],
			[
				'type' => 'checkbox',
				'name' => 'framed',
				'label' => 'Is framed'
			],
		] );

```

### With client-side defined form

You can implement an instance of `mw.ext.forms.standalone.Form` client-side and use it in the `ClientTagSpecification`

For that you would pass a `MWStake\MediaWiki\Component\FormEngine\FormLoaderSpecification` as `$formSpecification` param.

```php
$formSpec = new FormLoaderSpecification( 'my.form.class', [ 'modules.loading.the.form.class' ] );
```

### Register custom VisualEditor definition classes

In very specific cases you may want to override the default VisualEditor tag definition class

Load a JS file using `getResourceLoaderModules` method, that will override the tag class

```js
mw.hook( 'ext.visualEditorPlus.tags.getTagDefinition' ).add( ( definitionData, tagDefinition ) =>  {
	if ( definitionData.tagname !== 'myfancytag' ) {
		return;
    }

	// definition data contains the info from `ClientTagSpecification`

	tagDefinition = new my.class.inheriting.from.ext.visualEditorPlus.ui.tags.Definition( {
        ... data
    } );
};
```

In this case, you would likely pass `null` to `$formSpecification` param in the PHP class.