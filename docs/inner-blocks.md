# InnerBlocks layout loading

InnerBlocks builds its flexible-content layouts when ACF first loads the field,
rather than when the field group is registered. Requests that never load the
field avoid cloning, exporting, and registering every eligible block's children.
Once built, its layouts and subfields remain in ACF's local registry for the
request. Failed exports remain pending and retain partially exported builders
for retry. There is no persistent cache to invalidate.

The loader uses `acf/load_field/type=flexible_content` before ACF resolves the
layout children, and imports those children with `acf_add_local_field`. Generated
keys, layout order, include/exclude rules, value formatting, and editor choices
follow the existing layout builder. Deferred builders are scoped to the current
multisite blog and snapshot the InnerBlocks include/exclude configuration at
export time. Register the blocks before loading fields, as usual.

Use `acf_get_field($key)` when you need a complete definition. Registration arrays,
`InnerBlocks::toArray()`, and the raw `acf_get_local_field()` store initially have
empty layouts. Code that exports raw definitions without loading them first can
opt into eager generation:

```php
InnerBlocks::make('Blocks')
    ->include(['acf/heading', 'acf/paragraph'])
    ->lazyLayouts(false);
```

Without ACF's local-field API, exports are eager automatically. Lazy loading does
not remove any layout or disable any InnerBlocks field.

## Value-aware block parsing

With a compatible CloakWP BlockParser, lazy InnerBlocks registration also enables
value-aware loading. The parser inspects Gutenberg's saved field references before
loading a block's field group. An InnerBlocks field with no rows and no default
keeps empty layouts during that transformation, even inside a group or repeater.
Populated fields export only layouts named in saved rows. All occurrences of a
shared field key contribute their layout names, including mixed repeater rows.
Defaults and unknown value shapes keep the complete definition. Ordinary fields
and Query defaults are still discovered and formatted by ACF.

The parser uses a temporary copy of ACF's field cache for each transformation.
Partial definitions cannot affect later populated blocks, normal ACF reads, or
editor controls. Generated local definitions remain available for reuse within
the request. Custom field-cache implementations fall back to normal loading.

The `cloakwp/block/data` definition tree contains only the layouts used by that
block's InnerBlocks values. Integrations that inspect those layouts or supply rows
through runtime value filters can use `lazyLayouts(false)` on the affected field,
or disable this parser optimization globally:

```php
add_filter('cloakwp/block_parser/value_aware_fields', '__return_false');
```

## Verification

Run the usual PHPUnit suite with `composer test`. For actual ACF import, load,
format, and render checks, run the standalone integration check in a local
WordPress installation with ACF active:

```sh
docker exec pillar-wordpress wp --allow-root eval-file \
  /var/www/local-packages/acf-abstractions/tests/Integration/LazyInnerBlocksWordPress.php \
  --use-include --url=https://wp.localhost/hyland/
```

This registers a temporary in-memory block and field group for the request. It
does not save content or definitions to the database. The check covers deferred
registration, configuration snapshots, excluded children, distinct parent keys,
repeated loading, nested values, rendered controls, and eager exports.
The parser's `tests/Integration/ValueAwareFieldsWordPress.php` additionally checks
empty groups, mixed repeater rows, omitted Query defaults, cache isolation, and
ordinary ACF reads after parsing.

## Separate schema import from block registration

`Block::register()` registers WordPress block metadata, the site's catalog entry,
value callbacks. Its schema import can be skipped
through `cloakwp/acf/block/register_field_group` (`bool $register, Block $block`),
which defaults to true. Use `Block::registerFieldGroup()` to import a skipped
schema later; repeated calls on the same instance are ignored, as are UI-managed
fields. Register a complete eligible catalog before loading InnerBlocks.

`BlockFieldIndex` locates a native post-object, relationship, taxonomy, or user
selector among block builders without exporting them. `find($key, $type)` returns
its owning block and the lazy ancestor keys to load, or null for missing or
ambiguous matches. Custom key/export behavior requires validation against the
imported ACF field and a full-registration fallback. Catalog entries are keyed
by block name within each multisite blog.

`tests/Integration/TargetedBlockFieldsWordPress.php` verifies metadata and callback
retention, nested selector import, idempotent schema import, callback deduplication,
retry after a partial export, and multisite catalog isolation without saving posts.

## Editor templates

InnerBlocks renders saved rows immediately and keeps every eligible child in the
Add block menu. Hidden clone controls load through authenticated AJAX the first
time a layout is added, then remain available for subsequent additions within
that field instance. ACF handles row initialization, duplication, sorting, and
serialization. Failed requests leave the form intact and can be retried.

This requires ACF Pro's native context permission helper (ACF 6.7.2+) and flexible
content layout renderer. Earlier versions, public forms, and edit contexts the
current user cannot access retain eager controls. Requests verify
the field nonce, edit permission for the current object, and the selected layout.
By default ACF still gets the complete field definitions. A request that
renders a single saved block form can filter
`cloakwp/acf/inner_blocks/form_layouts` to return the list of layout names
used by that field. ACF gets controls for those rows and menu entries for all
layouts. Return `null` when the saved rows are unknown. This optimization only
applies when the editor can load templates on demand.

Use `InnerBlocks::make('Blocks')->lazyTemplates(false)` for integrations that
inspect all clone controls upfront or require `field.add()` to return a row
synchronously on its first addition. The
`cloakwp/acf/inner_blocks/lazy_templates` filter can also disable this per field.
`lazyLayouts(false)` controls PHP definition construction independently.

Run `node --test tests/JavaScript/inner-blocks-layouts.test.cjs` for the loading
lifecycle checks, and run `tests/Integration/LayoutTemplatesWordPress.php`
through `wp eval-file --use-include --url=<site>` with ACF Pro active for native
rendering and value compatibility checks.

## Conditional groups in saved forms

A saved block can offer multiple layouts through a single-choice button group,
radio or select field. `ConditionalGroups::fields()` keeps ACF’s wrappers and
conditions in place for inactive groups. It skips their values, control markup
and nested block menus until the choice changes. It requires a saved
name-to-key reference, a known choice and one equality rule on a sibling
field. Complex rules, ambiguous values and multi-select fields keep ACF’s
ordinary controls.

The integration calls the same method for the initial form and for the
groups ACF shows later. This example assumes the handler already verified
the editor’s nonce, edit permission and the identity of the saved block.

```php
use CloakWP\ACF\Forms\ConditionalGroups;

$fields = ConditionalGroups::fields(
    $block['data'],
    static fn() => array_values(acf_get_block_fields($block)),
    $requestedGroupKeys,
);
```

Pass an empty list on first selection. On a later request pass the keys of the
wrappers that ACF revealed. An unknown, duplicate or active key returns an
empty list. Fall back to ACF when the block changed. Keep the wrapper and
insert the new controls into its input area so ACF keeps listening to the
original field.

The [Decoupled editor](https://github.com/cloak-labs/cloakwp-decoupled/pull/7)
handles those requests, pauses saves during a switch and keeps edits in the
mounted controls. It imports `ConditionalGroups::moduleUrl()` alongside the
first form request. The module limits its widget changes to ACF 6.8 forms
inside a `data-cloakwp-form` container. A conditional post picker starts
Select2 when its controls become available.

A site can call `BlockRegistry::getInstance()->deferCatalog($load)` with a
callback that returns its eligible block builders in menu order. The first
call to `getBlocks()` resolves the catalog for that site. Register the selected
block normally so the editor can verify it before rendering its fields.

## Collapsed repeater rows

A saved block can show a list of titles and leave each row’s controls in PHP
until the editor opens it. Set `cloakwp_row_labels` to the ordered list of
field names to try for the summary. Use ACF’s flattened names for fields
inside groups. In this example the title comes from the Bio group.

```php
use Extended\ACF\Fields\{Group, Repeater, Text};

Repeater::make('Speakers')
    ->layout('block')
    ->withSettings(['cloakwp_row_labels' => ['bio_name', 'company']])
    ->fields([
        Group::make('Bio')->fields([Text::make('Name')]),
        Text::make('Company'),
    ]);
```

The setting starts saved rows collapsed. It also defers ACF’s empty template
until the first Add. The editor keeps each opened row and the template for
later use. It can sort and delete unopened rows. Duplicating an unopened row
loads the source before asking ACF to copy it.

Use this on top-level block or row repeaters containing single-value fields,
links and groups. Leave the setting off to keep the existing display. ACF
also keeps the full form for tables, pagination, repeaters with an existing
collapse target, conditional repeaters, nested collections, incompatible
values and missing saved references.

### Using the helper outside Decoupled

1. Verify the nonce, post permissions and saved block. Set up the block’s ACF
   meta and prefix the fields as usual. Call `DeferredRows::fields($fields, $data)`
   from the `CloakWP\ACF\Forms` namespace only when the editor supports the
   row module. Render the returned fields with ACF.
2. Import `DeferredRows::moduleUrl()` on selection. After ACF initializes the
   form, call `mountRows(form, savedData, fetchRow)` before recording the
   form’s initial values. The module builds hidden inputs from the saved block
   in Gutenberg. They travel with the row until its own controls replace them.
3. Have `fetchRow(key, id)` return a promise for an HTML table row. On the
   server, repeat the authorization checks and call
   `DeferredRows::row($fields, $data, $blockId, $key, $id)` with the original
   prefixed fields. The ID identifies the original saved row even after a
   sort. ACF uses `acfcloneindex` for the blank template. If the helper returns
   `null`, fall back to ACF using the original snapshot.

Run `tests/Integration/DeferredRowsWordPress.php` through
`wp eval-file --use-include --url=<site>` to check the generated fields,
template and invalid requests against ACF Pro.
