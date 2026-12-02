/**
 TinyMCE mergetags editor plugin (for SilverStripe)
 license: http://www.opensource.org/licenses/mit-license.php

 For TinyMCE 6 (Silverstripe 5 and 6); 1.x (TinyMCE 3 and 4) is maintained on branch v1.

 TineMCE 'mergetags' should be declared as an array of objects (or per editor in a data-mergetags attribute).
 Each object can have the following properties:
 tag	Tag field name + fallback(s) (after |, first returning value will be used) (eg '{$Recipient.FirstName|there}')
 label	[optional] The name of this tag in the insert-dropdown (eg 'Recipient firstname')
 menu	[optional] true: start a sub-menu titled 'label'; the entries after it go into that sub-menu
 disabled	[optional] true: show the entry greyed out
 */

(function () {
    if (typeof tinymce === 'undefined') {
        return;
    }

    // helper: accept an array, or an object of entries (a PHP array with non-sequential keys becomes a JSON object)
    function asList(value) {
        if (Array.isArray(value)) {
            return value;
        }
        if (value && typeof value === 'object') {
            return Object.keys(value).map(function (key) { return value[key]; });
        }
        return [];
    }

    tinymce.PluginManager.add('mergetags', function (editor) {

        // Register the 'mergetags' option (TinyMCE 6 only returns registered options)
        if (editor.options && !editor.options.isRegistered('mergetags')) {
            editor.options.register('mergetags', {
                processor: function (value) { return { valid: true, value: asList(value) }; },
                default: []
            });
        }

        // Get mergetags: from the data-mergetags attribute if present (and valid JSON), else from the editor config
        var mergetags = null;
        var element = editor.getElement();
        var raw = element && element.getAttribute ? element.getAttribute('data-mergetags') : null;
        if (raw) {
            try {
                mergetags = JSON.parse(raw);
            } catch (err) {
                mergetags = null;
            }
        }
        if (!mergetags) {
            mergetags = editor.options ? editor.options.get('mergetags') : editor.getParam('mergetags', []);
        }
        mergetags = asList(mergetags);

        function menuItem(mergetag) {
            var tag = mergetag.tag ? String(mergetag.tag) : '';
            return {
                type: 'menuitem',
                text: mergetag.label ? String(mergetag.label) : tag,
                enabled: !mergetag.disabled,
                onAction: function () {
                    // the tag is inserted as text: a '<' in it must not become markup
                    editor.insertContent(editor.dom.encode(tag));
                }
            };
        }

        // Build the menu: regular items, and sub-menus collecting the items that follow a 'menu' entry
        function buildItems() {
            var items = [];
            var current = items;
            mergetags.forEach(function (mergetag) {
                if (!mergetag) {
                    return;
                }
                // insert menus if defined...
                if (mergetag.menu) {
                    var children = [];
                    items.push({
                        type: 'nestedmenuitem',
                        text: mergetag.label ? String(mergetag.label) : '',
                        enabled: !mergetag.disabled,
                        getSubmenuItems: function () { return children; }
                    });
                    current = children;
                    return;
                }
                // insert regular items
                current.push(menuItem(mergetag));
            });
            return items;
        }

        editor.ui.registry.addMenuButton('mergetags', {
            text: editor.translate('Merge tags'),
            tooltip: editor.translate('Insert a merge tag'),
            fetch: function (callback) {
                callback(buildItems());
            }
        });

        return {
            getMetadata: function () {
                return {
                    name: 'Mergetags',
                    url: 'https://github.com/restruct/silverstripe-editor-datafields'
                };
            }
        };
    });

})();
