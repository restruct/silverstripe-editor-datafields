# Changelog

All notable changes to this module are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the module uses
[semantic versioning](https://semver.org/spec/v2.0.0.html), independent of Silverstripe's own version numbers.

## [1.0.0] - (unreleased)

First tagged release: the Silverstripe 4 line (TinyMCE 4), maintained on branch `v1`.

### Added

- `HTMLEditorConfigHelper::plugin_url()`: the exposed URL of `datafields.js` or `mergetags.js`, for a
  TinyMCE initialised outside the CMS (pass it in `external_plugins`), so the plugin no longer has to
  be copied into TinyMCE's own plugin directory.
- README: installation, configuration, helper API, the data attribute contract, a front-end
  `tinymce.init()` example and the merge tags options.
- CI: PHP syntax check and a JavaScript parse check of the plugin scripts.

### Changed

- `composer.json`: licence identifier `MIT` (was the non-SPDX `MIT License`), PHP `^7.4 || ^8.0`
  declared, description, keywords, authors and funding updated.

### Removed

- Unused files: `client/js/trash_datafields.js`, `client/js/trash_old_v1_datafields_editorplugin.js`
  (earlier plugin versions, not loaded anywhere) and `client/css/shortcodable.css` (only referenced
  from the removed script, pointing at an image that does not exist).

[1.0.0]: https://github.com/restruct/silverstripe-editor-datafields/releases/tag/1.0.0
