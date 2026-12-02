/**
 TinyMCE datafields_editorplugin (for SilverStripe)
 license: http://www.opensource.org/licenses/mit-license.php

 A replaceable datafields (tokens) plugin for TinyMCE 6 (Silverstripe 5 and 6).
 Tokens act as placeholders for object datafields, eg a recipient's name, or a dropdown's value.

 In the editor a token is a non-editable span, <span class="mceNonEditable" data-datafield="Field.Path">value</span>;
 in the saved content it is the template tag {$Field.Path}, which is filled in when the content is rendered.

 TineMCE 'datafields' should be declared as an array of objects (or per editor in a data-datafields attribute).
 Each object can have the following properties:
 field	The field name/value (eg 'Recipient.Fullname'; stored as {$Recipient.Fullname})
 text	[optional] The name of this field in the insert-dropdown (eg 'Recipient name')
 value	[optional] The default text of the inserted token (eg 'John Doe'); HTML, newlines become <br>
 Other properties are ignored, so a project can keep its own metadata on the same entries.

 Optional attributes on the editor's textarea (JSON):
 data-datafields                       replaces the 'datafields' option for this editor
 data-datafields-static-tokenvalues    [{"field": ..., "value": ...}]: fixed values for these tokens
 data-datafields-dynamic-tokenvalues   [{"field": ..., "inputname": ...}]: values taken from form inputs, live
 On a dynamic input:
 data-datafields-dynamic-displayvaluemap  {"<input value>": "<display value>"}; '#altFieldName#Other' = value of input Other
 On any input:
 data-onchangenotify="InputName"       a change here re-triggers a change of input InputName

 1.x supported TinyMCE 3 and 4 (Silverstripe 3 and 4) and is maintained on branch v1. This version was rebuilt
 for TinyMCE 6: editor.ui.registry instead of editor.addButton, the GetContent event and the serializer instead
 of PostProcess, editor.dom.addStyle instead of editor.contentStyles, non-editable elements from TinyMCE's core
 instead of the removed 'noneditable' plugin, and one state per editor instead of one shared object.
 */

(function () {
    if (typeof tinymce === 'undefined') {
        return;
    }

    // helper: escape a literal string for use inside a RegExp
    function escapeRegExp(str) {
        return String(str).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    }

    // helper: escape a string for use inside a double-quoted HTML attribute
    function escapeAttr(str) {
        return String(str).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
    }

    // helper: JSON from a data attribute, or null when absent or not valid JSON
    function jsonAttr(el, name) {
        var raw = el && el.getAttribute ? el.getAttribute(name) : null;
        if (!raw) {
            return null;
        }
        try {
            return JSON.parse(raw);
        } catch (err) {
            if (window.console) {
                window.console.warn('datafields: ' + name + ' is not valid JSON', err);
            }
            return null;
        }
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

    // helper: form inputs by name
    function findInputs(name) {
        return document.querySelectorAll('[name="' + String(name).replace(/["\\]/g, '\\$&') + '"]');
    }

    tinymce.PluginManager.add('datafields', function (editor) {

        // Register the 'datafields' option (TinyMCE 6 only returns registered options). Lenient on purpose:
        // the value comes from PHP config, and a wrong shape should cost the dropdown, not the editor.
        if (editor.options && !editor.options.isRegistered('datafields')) {
            editor.options.register('datafields', {
                processor: function (value) { return { valid: true, value: asList(value) }; },
                default: []
            });
        }

        var element = editor.getElement();

        // Get TOKENS: from the data-datafields attribute if present, else from the editor config.
        // Copied, so the config's own objects are not changed by the value updates below.
        var source = jsonAttr(element, 'data-datafields');
        if (!source) {
            source = editor.options ? editor.options.get('datafields') : editor.getParam('datafields', []);
        }
        // Some fixing & add to dropdown array
        var tokens = asList(source)
            .filter(function (token) { return token && token.field; })
            .map(function (token) {
                return {
                    field: String(token.field),
                    // if a title / value was not set then set a default one
                    text: token.text !== undefined ? String(token.text) : String(token.field).replace('$', ''),
                    value: token.value !== undefined ? token.value : (token.text !== undefined ? token.text : String(token.field).replace('$', ''))
                };
            });

        function findToken(field) {
            for (var i = 0; i < tokens.length; i++) {
                if (tokens[i].field === field) {
                    return tokens[i];
                }
            }
            return null;
        }

        // update token-values with static-values if defined: array( array('field' => [token-field], 'value' => 'fixed-value'), array( ...
        asList(jsonAttr(element, 'data-datafields-static-tokenvalues')).forEach(function (staticValue) {
            var token = staticValue ? findToken(staticValue.field) : null;
            if (token) {
                token.value = staticValue.value;
            }
        });

        // The HTML shown in the editor for a token value (insert breaks instead of newlines)
        function displayHtml(value) {
            var html = String(value === null || value === undefined ? '' : value).replace(/(?:\r\n|\r|\n)/g, '<br>');
            // an empty span would be invisible and hard to remove
            return html === '' ? '&nbsp;' : html;
        }

        //
        // source -> WYSIWYG: substitute the stored {$field} tags with visible non-editable spans
        //
        function fromSrc(content) {
            for (var i = tokens.length - 1; i >= 0; i--) {
                // match {$Field.Path} not already inside a tag (eg in an attribute)
                var re = new RegExp('\\{\\$' + escapeRegExp(tokens[i].field) + '(?![^<>]*>)\\}', 'gi');
                content = content.replace(re,
                    '<span class="mceNonEditable" data-datafield="' + escapeAttr(tokens[i].field) + '">'
                    + displayHtml(tokens[i].value) + '</span>');
            }
            return content;
        }

        // Listeners: tags -> spans on the way in (setContent, also the initial load of the field's value)
        editor.on('BeforeSetContent', function (e) {
            if (e.content && e.format !== 'raw') {
                e.content = fromSrc(e.content);
            }
        });

        // ... and spans -> tags on the way out. A serializer filter instead of a regex over the HTML string:
        // it sees the parsed nodes, so attribute order, nested markup and <br>s inside a value do not matter.
        // It runs for getContent() and save(), not for the raw format the undo manager uses.
        editor.on('PreInit', function () {
            editor.serializer.addAttributeFilter('data-datafield', function (nodes) {
                for (var i = 0; i < nodes.length; i++) {
                    var node = nodes[i];
                    var field = node.attr('data-datafield');
                    if (!field) {
                        continue;
                    }
                    var text = new tinymce.html.Node('#text', 3);
                    text.value = '{$' + field + '}';
                    node.replace(text);
                }
            });
        });

        //
        // dynamic token values: tokens that follow an <input> or <select> elsewhere on the page
        // array( array('field' => [token-field], 'inputname' => [field-name] ), array( ...
        //
        var dynamicTokenMap = asList(jsonAttr(element, 'data-datafields-dynamic-tokenvalues'))
            .filter(function (entry) { return entry && entry.field && entry.inputname; });

        // The value to show for an input (switch per input type and property to display)
        function inputValue(input) {
            var value;
            // @TODO: handle checkboxes/multi selects and radios
            if (input.tagName === 'SELECT') {
                // display selected TEXT value for selects
                var option = input.options[input.selectedIndex];
                value = option ? option.text : '';
            } else {
                value = input.value;
            }
            // or get value from json map on the input (eg on selects and autocomplete fields)
            var displayValueMap = jsonAttr(input, 'data-datafields-dynamic-displayvaluemap');
            if (displayValueMap) {
                value = displayValueMap[input.value];
                // additional option: get value from different field for selected option;
                if (typeof value === 'string' && value.substring(0, 14) === '#altFieldName#') {
                    var alt = findInputs(value.substring(14))[0];
                    value = alt ? alt.value : '';
                }
            }
            return value;
        }

        // Read all mapped inputs into the tokens; returns the tokens whose value changed
        function updateDynamicValues() {
            var changed = [];
            dynamicTokenMap.forEach(function (entry) {
                var input = findInputs(entry.inputname)[0];
                var token = findToken(entry.field);
                if (!input || !token) {
                    return;
                }
                var value = inputValue(input);
                if (!value) { value = '&nbsp;'; } // or '...'?
                if (token.value !== value) {
                    token.value = value;
                    changed.push(token);
                }
            });
            return changed;
        }

        // Show the new values in the placeholders already in the content, in place: no setContent(), so the
        // caret, the undo history and the dirty state are left alone.
        function refreshPlaceholders(changedTokens) {
            if (!editor.initialized || !changedTokens.length) {
                return;
            }
            editor.undoManager.ignore(function () {
                // compare the attribute rather than build a selector from the field path (no escaping needed)
                var spans = editor.dom.select('[data-datafield]');
                changedTokens.forEach(function (token) {
                    for (var i = 0; i < spans.length; i++) {
                        if (spans[i].getAttribute('data-datafield') === token.field) {
                            editor.dom.setHTML(spans[i], displayHtml(token.value));
                        }
                    }
                });
            });
        }

        if (dynamicTokenMap.length) {
            var inputNames = dynamicTokenMap.map(function (entry) { return String(entry.inputname); });

            // One delegated listener on the document, so inputs that the CMS replaces (re-rendered form
            // fields) keep working without re-binding. Through jQuery when the page has it: the admin's
            // "chosen" dropdowns announce a new value with a jQuery-triggered change event, which a native
            // listener never sees. (blur = focusout, which bubbles)
            var onInputChange = function (e) {
                var target = e.target;
                if (!target || !target.getAttribute) {
                    return;
                }
                var name = target.getAttribute('name');
                if (name && inputNames.indexOf(name) !== -1) {
                    refreshPlaceholders(updateDynamicValues());
                }
                // data-onchangenotify: re-trigger a change of the named input (eg a value depending on two fields)
                var notify = target.getAttribute('data-onchangenotify');
                if (notify && inputNames.indexOf(notify) !== -1) {
                    refreshPlaceholders(updateDynamicValues());
                }
            };
            if (window.jQuery) {
                window.jQuery(document).on('change focusout', onInputChange);
                editor.on('remove', function () { window.jQuery(document).off('change focusout', onInputChange); });
            } else {
                document.addEventListener('change', onInputChange);
                document.addEventListener('focusout', onInputChange);
                editor.on('remove', function () {
                    document.removeEventListener('change', onInputChange);
                    document.removeEventListener('focusout', onInputChange);
                });
            }

            // and updates once on init (before the content is loaded, so the first render shows them)
            updateDynamicValues();
        }

        // add some styling (inside the editor's iframe; the content_style option is left to the project)
        var datafieldStyles =
            'span[data-datafield], strong[data-datafield] { ' +
                'user-select: none; ' +
                'background-color: rgb(255,235,60); ' +
                'background-color: rgba(255,235,60,.5); ' +
                'border-radius: 4px; ' +
                'padding: 1px 1px; border: 1px dashed #EFDB3B; ' +
                'margin-right: 2px; ' +
            '}';
        editor.on('init', function () {
            editor.dom.addStyle(datafieldStyles);
        });

        //
        // Process events when live datafields might have to become editable (on clicking them twice)
        //
        editor.on('dblclick', function (e) {
            var node = e.target && e.target.closest ? e.target.closest('[data-datafield]') : null;
            if (!node || !editor.getBody().contains(node)) {
                return;
            }
            var make_editable = window.confirm(editor.translate(
                'Make this placeholder editable text? It will no longer be replaced with data.'));
            if (make_editable === true) {
                editor.undoManager.transact(function () {
                    editor.dom.remove(node, true); // unwrap: keep the text, drop the placeholder span
                });
                editor.nodeChanged();
            }
        });

        // @TODO: make the editable-dialog & functionality work as well when pressing backspace right before the non-editable object
        // editor.on('keydown', function(e) {
        //     // detecting backspace or delete keypresses
        //     if(e.keyCode == 46 || e.keyCode==8)
        //         console.log(e.target);
        // });

        //
        // Insert button: a menu button listing all available datafields
        //
        editor.ui.registry.addMenuButton('datafields', {
            text: editor.translate('Data fields'),
            tooltip: editor.translate('Insert a data field'),
            fetch: function (callback) {
                callback(tokens.map(function (token) {
                    return {
                        type: 'menuitem',
                        text: token.text,
                        onAction: function () {
                            editor.insertContent(fromSrc('{$' + token.field + '}'));
                        }
                    };
                }));
            }
        });

        return {
            getMetadata: function () {
                return {
                    name: 'Datafields',
                    url: 'https://github.com/restruct/silverstripe-editor-datafields'
                };
            }
        };
    });

})();
