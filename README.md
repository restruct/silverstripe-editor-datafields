# Editor data fields

A TinyMCE plugin for Silverstripe that lets editors drop placeholders ("data fields") such as the
recipient's name or an appointment date into an HTML editor field. In the editor each placeholder shows
as a highlighted, non-editable sample value; in the saved HTML it is a plain template tag
(`{$Recipient.FirstName}`), so it is filled in with real data when the content is rendered. The sample
values can follow the form around the editor live: pick another sender in a dropdown and every
placeholder for the sender updates in the text.

*Maintained by [Restruct](https://github.com/restruct). If this module saves you time, you can
[support ongoing maintenance](https://github.com/sponsors/restruct).*

## Templated text without template syntax

Letters, e-mails and status updates written in the CMS often need a few values that differ per
recipient or per case. Asking editors to type `{$Contact.FirstName}` by hand is error-prone, and the raw
tag tells them nothing about what the text will look like. This plugin gives them a toolbar dropdown of
the available fields, shows a readable value in place of each tag, and keeps the tag intact so it cannot
be half-edited by accident.

## What it does

- **Insert dropdown** ("Data fields" toolbar button) listing the configured fields.
- **Placeholders as non-editable spans** in the editor, stored as `{$Field.Path}` template tags.
- **Static sample values** per editor, for example the actual recipient's data, passed in a data attribute.
- **Dynamic sample values** that follow `<input>` and `<select>` fields elsewhere on the page.
- **Double-click a placeholder** to turn it into ordinary editable text (it is then no longer replaced).
- **Merge tags** (`mergetags` plugin): a second, simpler dropdown that inserts literal tag text, with
  optional sub-menus.

## Requirements and compatibility

`composer.json` is the source of truth; this table is a convenience copy.

| Branch | Module version | Silverstripe | TinyMCE | PHP |
|--------|----------------|--------------|---------|-----|
| `v1`   | 1.x            | 4            | 4 (also 3 in the plugin code) | 7.4, 8.x |

## Installation

```sh
composer require restruct/silverstripe-editor-datafields:^1
```

The plugin scripts in `client/` are exposed by `silverstripe/vendor-plugin` (on install, or with
`composer vendor-expose`) to `_resources/vendor/restruct/silverstripe-editor-datafields/client/`.

## Configuration

### 1. Declare the fields

Set the `datafields` option on the editor config the field uses. Each entry has:

| Key     | Required | Meaning |
|---------|----------|---------|
| `field` | yes      | Field path written into the tag, eg `Contact.FirstName` gives `{$Contact.FirstName}` |
| `text`  | no       | Label in the insert dropdown (default: `field`) |
| `value` | no       | Sample value shown in the editor (default: `text`). Newlines become `<br>` |

Extra keys are ignored by the plugin, so a project can keep its own metadata on the same entries.

```php
use Restruct\HTMLEditor\DataFields\HTMLEditorConfigHelper;
use SilverStripe\Forms\HTMLEditor\HTMLEditorConfig;

# A separate editor config, so the CMS default config stays untouched
HTMLEditorConfigHelper::duplicate_config('cms', 'letters');
HTMLEditorConfigHelper::apply_datafields_base('letters');

HTMLEditorConfig::get('letters')->setOption('datafields', [
    ['field' => 'Contact.FirstName', 'text' => 'Recipient first name', 'value' => 'First name'],
    ['field' => 'Contact.FullName', 'text' => 'Recipient name', 'value' => 'Full name'],
    ['field' => 'Sender.FullName', 'text' => 'Sender name', 'value' => 'Sender'],
]);
```

Then use that config on the field: `HTMLEditorField::create('Body')->setEditorConfig('letters')`.

### Helper API (`HTMLEditorConfigHelper`)

| Method | What it does |
|--------|--------------|
| `duplicate_config($existing, $new)` | Copies options, plugins and toolbar buttons of an editor config to a new named config, and returns it |
| `apply_datafields_base($config)` | Enables `noneditable` and the `datafields` plugin, adds the `datafields` button to toolbar line 2 |
| `apply_mergetags_base($config)` | Enables `noneditable` and the `mergetags` plugin, adds the `mergetags` button to toolbar line 2 |
| `plugin_url($plugin = 'datafields')` | The exposed URL of `datafields.js` or `mergetags.js`, for a TinyMCE you initialise yourself |
| `get_config_property($config, $property)` | Reads a protected property of an editor config (used by `duplicate_config`) |

### 2. Render the content

The saved HTML contains plain template tags. Render it against the record that holds the data:

```php
use SilverStripe\View\SSViewer;

$html = SSViewer::fromString($letter->Body)->process($recipientRecord);
```

## The data attribute contract

All of these are optional and go on the editor's `<textarea>` (the `HTMLEditorField`) unless stated
otherwise. Values are JSON.

| Attribute | On | Format | Effect |
|-----------|----|--------|--------|
| `data-datafields` | editor | `[{"field": ..., "text": ..., "value": ...}]` | Replaces the `datafields` config option for this editor |
| `data-datafields-static-tokenvalues` | editor | `[{"field": "Contact.FirstName", "value": "Anna"}]` | Sets the sample value of those fields |
| `data-datafields-dynamic-tokenvalues` | editor | `[{"field": "Sender.FullName", "inputname": "SenderID"}]` | Takes the sample value from the form input with that `name`, and updates all editors on the page on its `change` and `blur` |
| `data-datafields-dynamic-displayvaluemap` | input | `{"<input value>": "<display value>"}` | Maps the input's value to the text shown; a mapped value `#altFieldName#OtherInput` takes the value of input `OtherInput` instead |
| `data-onchangenotify` | any input | the `name` of a dynamic input | A change here re-triggers `change` on that input (for values that depend on two fields) |

For a `<select>` the selected option's text is used, unless a display value map is set. For a date
field with a separate visible input (`<name>Visible`), the visible value is used.

Sample values are inserted into the editor as HTML. Escape plain-text values, as below, so a value
holding `<` or `&` shows as text. Static values for the current record:

```php
use SilverStripe\Core\Convert;

$values = [];
foreach ($fields as $field) {
    # relField() follows dotted paths such as Contact.FirstName
    $value = $record->relField($field['field']);
    if ($value) {
        $values[] = ['field' => $field['field'], 'value' => Convert::raw2xml((string) $value)];
    }
}
$editorField->setAttribute('data-datafields-static-tokenvalues', json_encode($values));

$editorField->setAttribute('data-datafields-dynamic-tokenvalues', json_encode([
    ['field' => 'Sender.FullName', 'inputname' => 'SenderID'],
    ['field' => 'Appointment.Date', 'inputname' => 'Date'],
]));
$locationDropdown->setAttribute(
    'data-datafields-dynamic-displayvaluemap',
    json_encode($locations->map('ID', 'FullAddress')->toArray())
);
```

The plugin reads these attributes with jQuery, which the Silverstripe admin provides; a front end that
initialises TinyMCE itself needs jQuery on the page for them.

## Using the plugin in a TinyMCE you initialise yourself

In the CMS, `apply_datafields_base()` is all that is needed: the editor config carries the plugin's URL.
A front end that calls `tinymce.init()` itself must pass that URL as an external plugin. Naming
`datafields` only in `plugins` makes TinyMCE look for `plugins/datafields/plugin.min.js` next to its own
files, which is why such setups ended up copying the plugin by hand.

Pass the URL from PHP, for example as a data attribute:

```php
$editorField->setAttribute('data-datafields-plugin', HTMLEditorConfigHelper::plugin_url());
$editorField->setAttribute('data-datafields', json_encode($fields));
```

and initialise TinyMCE with it:

```js
var textarea = document.querySelector('textarea.letter-body');
tinymce.init({
    target: textarea,
    plugins: 'noneditable',
    external_plugins: { datafields: textarea.getAttribute('data-datafields-plugin') },
    toolbar: 'datafields',
    // the fields come from the data-datafields attribute, or from a datafields option here
});
```

If the field is a Silverstripe `HTMLEditorField`, its `data-config` attribute already holds the complete
editor config, `external_plugins` included: `tinymce.init(Object.assign(JSON.parse(textarea.dataset.config), { target: textarea }))`.

## Merge tags

`apply_mergetags_base($config)` adds a "Merge tags" dropdown that inserts the tag text as-is. Declare the
entries in the `mergetags` option (or a `data-mergetags` attribute):

| Key        | Meaning |
|------------|---------|
| `tag`      | Text to insert, eg `{$Recipient.FirstName}` |
| `label`    | Label in the dropdown (default: `tag`) |
| `menu`     | `true` starts a sub-menu titled `label`; the following entries go into it |
| `disabled` | Shows the entry greyed out |

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

MIT, see [LICENSE](LICENSE).
