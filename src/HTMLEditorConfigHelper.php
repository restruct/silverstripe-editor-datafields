<?php
/**
 * A class that inherits from HtmlEditorConfig to allow accessing protected properties
 **/

namespace Restruct\HTMLEditor\DataFields;

use SilverStripe\Core\Manifest\ModuleResourceLoader;
use SilverStripe\Forms\HTMLEditor\HTMLEditorConfig;
use SilverStripe\Forms\HTMLEditor\TinyMCEConfig;

class HTMLEditorConfigHelper extends TinyMCEConfig
{
    // allows accessing protected properties
    public static function get_config_property($configName, $propertyName)
    {
        $config = parent::get($configName);
        return $config->$propertyName;
    }

    public static function duplicate_config($existingName, $newName)
    {
        // Create a HTMLEditorConfig for statusupdates
        $html_conf_options = self::get_config_property($existingName,'settings');
        $html_conf_plugins = self::get_config_property($existingName,'plugins');
        $html_conf_buttons = self::get_config_property($existingName,'buttons');
        // duplicate options & plugins
        $newconf = HtmlEditorConfig::get($newName)
            ->setOptions( $html_conf_options )
            ->enablePlugins( $html_conf_plugins );
        // dup buttons
        foreach($html_conf_buttons as $line => $buttons){
            $newconf->setButtonsForLine($line, $buttons);
        }

        return $newconf;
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

    public static function apply_datafields_base($configName)
    {
        $jsUrl = self::plugin_url('datafields');
        HtmlEditorConfig::get($configName)
            ->enablePlugins(
                array(
                    'noneditable',
                    'datafields' => $jsUrl,
                ))
            ->addButtonsToLine(2, [ 'datafields' ])
        ;
    }

    public static function apply_mergetags_base($configName)
    {
        $jsUrl = self::plugin_url('mergetags');
        HtmlEditorConfig::get($configName)
            ->enablePlugins(
                array(
                    'noneditable',
                    'mergetags' => $jsUrl,
                ))
            ->addButtonsToLine(2, [ 'mergetags' ])
        ;
    }

}
