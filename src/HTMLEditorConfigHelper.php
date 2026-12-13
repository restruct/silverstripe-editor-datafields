<?php

namespace Restruct\HTMLEditor\DataFields;

use LogicException;
use ReflectionClass;
use SilverStripe\Core\Manifest\ModuleResourceLoader;
use SilverStripe\Forms\HTMLEditor\HTMLEditorConfig;

/**
 * Wires this module's TinyMCE plugins (datafields, mergetags) onto a named HTMLEditorConfig, and copies an
 * existing editor config to a new name.
 *
 * Works on Silverstripe 5 (TinyMCEConfig in silverstripe/framework, TinyMCE 6 shipped by silverstripe/admin)
 * and Silverstripe 6 (TinyMCEConfig in silverstripe/htmleditor-tinymce). Until 1.x this class extended
 * TinyMCEConfig to read its protected properties; it no longer does, because that class moved namespace in
 * Silverstripe 6. Every method is static and takes a config name, as before.
 */
class HTMLEditorConfigHelper
{
    /**
     * TinyMCE config classes of the supported Silverstripe majors, by name: neither is guaranteed to exist
     * (SS5 has only the first, SS6 the second and only with silverstripe/htmleditor-tinymce installed).
     */
    private const TINYMCE_CONFIG_CLASSES = [
        'SilverStripe\\TinyMCE\\TinyMCEConfig',
        'SilverStripe\\Forms\\HTMLEditor\\TinyMCEConfig',
    ];

    /**
     * Attributes a datafield placeholder span needs in the editor: class (mceNonEditable) and data-datafield
     * (the field path, which is how the plugin finds the span again when the content is saved).
     */
    private const PLACEHOLDER_SPAN_ATTRIBUTES = ['class', 'data-datafield'];

    /**
     * Reads a non-public property of an editor config, eg the toolbar buttons or (SS5) 'settings'.
     *
     * Kept from 1.x for backward compatibility; duplicate_config() no longer needs it. Walks up the class
     * hierarchy so private properties of a parent class (SS6 TinyMCEConfig::$options) are found as well.
     *
     * @param string $configName
     * @param string $propertyName
     * @return mixed
     */
    public static function get_config_property($configName, $propertyName)
    {
        $config = HTMLEditorConfig::get($configName);
        $class = new ReflectionClass($config);
        do {
            if ($class->hasProperty($propertyName)) {
                $property = $class->getProperty($propertyName);
                # setAccessible() is a no-op since PHP 8.1 (reflection reaches non-public members without it) and deprecated in PHP 8.5.
                // $property->setAccessible(true);
                return $property->getValue($config);
            }
        } while ($class = $class->getParentClass());

        throw new LogicException(sprintf(
            'Editor config "%s" (%s) has no property "%s"',
            $configName,
            get_class($config),
            $propertyName
        ));
    }

    /**
     * Copies the options, plugins and toolbar buttons of an existing editor config to a new named config.
     *
     * @param string $existingName eg 'cms'
     * @param string $newName
     * @return HTMLEditorConfig the new config
     */
    public static function duplicate_config($existingName, $newName)
    {
        $source = self::tinymce_config($existingName);
        $target = self::tinymce_config($newName);

        # SS6 has a public getOptions(); SS5 keeps the options in the protected $settings
        $options = method_exists($source, 'getOptions')
            ? $source->getOptions()
            : self::get_config_property($existingName, 'settings');

        # duplicate options & plugins
        $target->setOptions($options);
        $target->enablePlugins($source->getPlugins());
        # dup buttons
        foreach ($source->getButtons() as $line => $buttons) {
            $target->setButtonsForLine((int) $line, $buttons);
        }

        return $target;
    }

    /**
     * URL of one of this module's TinyMCE plugin scripts ('datafields' or 'mergetags'), as exposed by
     * silverstripe/vendor-plugin (eg /_resources/vendor/restruct/silverstripe-editor-datafields/client/js/datafields.js).
     *
     * Use it when initialising TinyMCE yourself (eg in a front-end form), as the plugin's entry in TinyMCE's
     * external_plugins option. Listing 'datafields' in plugins alone makes TinyMCE look for
     * plugins/datafields/plugin.min.js next to its own files, which does not exist.
     *
     * @param string $plugin 'datafields' or 'mergetags'
     * @return string
     */
    public static function plugin_url($plugin = 'datafields')
    {
        return ModuleResourceLoader::singleton()
            ->resolveURL('restruct/silverstripe-editor-datafields:client/js/' . $plugin . '.js');
    }

    /**
     * Enables the datafields plugin on an editor config and adds its "Data fields" toolbar button.
     *
     * The fields themselves are set on the same config: ->setOption('datafields', [['field' => ..., ...]]).
     *
     * @param string $configName
     * @param int|string $lineOrButton toolbar line number (default 2, as in 1.x), or the name of a button to
     *                                 insert after (falls back to the end of line 1 if that button is absent)
     * @return HTMLEditorConfig
     */
    public static function apply_datafields_base($configName, $lineOrButton = 2)
    {
        $config = self::tinymce_config($configName);
        self::allow_placeholder_spans($config);
        $config->enablePlugins(['datafields' => self::plugin_url('datafields')]);
        self::add_button($config, 'datafields', $lineOrButton);

        return $config;
    }

    /**
     * Enables the mergetags plugin on an editor config and adds its "Merge tags" toolbar button.
     *
     * The tags are set on the same config: ->setOption('mergetags', [['tag' => ..., 'label' => ...], ...]).
     *
     * @param string $configName
     * @param int|string $lineOrButton see apply_datafields_base()
     * @return HTMLEditorConfig
     */
    public static function apply_mergetags_base($configName, $lineOrButton = 2)
    {
        $config = self::tinymce_config($configName);
        $config->enablePlugins(['mergetags' => self::plugin_url('mergetags')]);
        self::add_button($config, 'mergetags', $lineOrButton);

        return $config;
    }

    /**
     * Makes sure the editor keeps span[class|data-datafield], which the placeholders are made of.
     *
     * A project's own restricted valid_elements may not allow span, or span without class: TinyMCE would then
     * drop the placeholder span (or its mceNonEditable class) and the stored tag would be lost on save.
     * (TinyMCE 6 keeps data-* attributes on an element it allows, measured with the Silverstripe default
     * span[class|align|style]; data-datafield is listed anyway, to say what the placeholder needs.)
     * A span rule in extended_valid_elements REPLACES the span rule from valid_elements rather than adding to
     * it, so the attributes of both are merged into one rule here. A config without valid_elements uses
     * TinyMCE's own schema and is left alone.
     *
     * Note: TinyMCE 6 has non-editable elements (class mceNonEditable) in its core; the separate
     * 'noneditable' plugin of TinyMCE 4 no longer exists, so it is not enabled (that would 404).
     *
     * @param HTMLEditorConfig $config
     */
    private static function allow_placeholder_spans($config)
    {
        $valid = (string) $config->getOption('valid_elements');
        if (trim($valid) === '') {
            return;
        }
        $extended = (string) $config->getOption('extended_valid_elements');

        $prefix = '';
        $attributes = [];
        foreach ([$valid, $extended] as $rules) {
            $rule = self::find_element_rule($rules, 'span');
            if ($rule !== null) {
                # keep the rule's prefix (eg '-' = remove the element when empty), the extended rule's if it has one
                $prefix = $rule['prefix'] !== '' ? $rule['prefix'] : $prefix;
                $attributes = array_merge($attributes, $rule['attributes']);
            }
        }
        $attributes = array_values(array_unique(array_merge($attributes, self::PLACEHOLDER_SPAN_ATTRIBUTES)));
        $spanRule = $prefix . 'span[' . implode('|', $attributes) . ']';

        # replace an existing span rule in extended_valid_elements, or append one
        $rules = self::split_rules($extended);
        $replaced = false;
        foreach ($rules as $i => $rule) {
            if (self::rule_names($rule) === ['span']) {
                $rules[$i] = $spanRule;
                $replaced = true;
            }
        }
        if (!$replaced) {
            $rules[] = $spanRule;
        }
        $config->setOption('extended_valid_elements', implode(',', $rules));
    }

    /**
     * Finds the rule for one element in a TinyMCE valid_elements string.
     *
     * @param string $rules eg '@[id|class],a[href],-span[class|style]'
     * @param string $element
     * @return array|null ['prefix' => '-', 'attributes' => ['class', 'style']], or null if absent
     */
    private static function find_element_rule($rules, $element)
    {
        foreach (self::split_rules($rules) as $rule) {
            if (!in_array($element, self::rule_names($rule), true)) {
                continue;
            }
            preg_match('/^([-#+!]?)/', $rule, $prefix);
            $attributes = [];
            if (preg_match('/\[(.*)\]$/s', $rule, $match) && $match[1] !== '') {
                $attributes = explode('|', $match[1]);
            }
            return ['prefix' => $prefix[1], 'attributes' => $attributes];
        }
        return null;
    }

    /**
     * Splits a valid_elements string on the commas between rules (not the ones inside [...]).
     *
     * @param string $rules
     * @return string[]
     */
    private static function split_rules($rules)
    {
        $parts = preg_split('/,(?![^\[]*\])/', (string) $rules) ?: [];
        return array_values(array_filter(array_map('trim', $parts), 'strlen'));
    }

    /**
     * Element names one rule applies to, eg '-strong/-b[class]' gives ['strong', 'b'].
     *
     * @param string $rule
     * @return string[]
     */
    private static function rule_names($rule)
    {
        $names = preg_replace('/\[.*$/s', '', $rule);
        return array_map(function ($name) {
            return ltrim(trim($name), '-#+!');
        }, explode('/', $names));
    }

    /**
     * @param HTMLEditorConfig $config
     * @param string $button
     * @param int|string $lineOrButton
     */
    private static function add_button($config, $button, $lineOrButton)
    {
        if (is_int($lineOrButton) || ctype_digit((string) $lineOrButton)) {
            $config->addButtonsToLine((int) $lineOrButton, $button);
            return;
        }
        # insertButtonsAfter() returns false when the anchor button is not on any line
        if (!$config->insertButtonsAfter((string) $lineOrButton, $button)) {
            $config->addButtonsToLine(1, $button);
        }
    }

    /**
     * The named editor config, which must be a TinyMCE config.
     *
     * @param string $configName
     * @return HTMLEditorConfig
     * @throws LogicException when the config is not a TinyMCE config (SS6 without silverstripe/htmleditor-tinymce)
     */
    private static function tinymce_config($configName)
    {
        $config = HTMLEditorConfig::get($configName);
        foreach (self::TINYMCE_CONFIG_CLASSES as $class) {
            if (is_a($config, $class)) {
                return $config;
            }
        }

        throw new LogicException(sprintf(
            'Editor config "%s" is a %s, not a TinyMCE config. On Silverstripe 6, install '
            . 'silverstripe/htmleditor-tinymce to use restruct/silverstripe-editor-datafields.',
            $configName,
            get_class($config)
        ));
    }
}
