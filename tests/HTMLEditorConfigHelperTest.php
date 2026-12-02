<?php

namespace Restruct\HTMLEditor\DataFields\Tests;

use LogicException;
use Restruct\HTMLEditor\DataFields\HTMLEditorConfigHelper;
use SilverStripe\Core\Manifest\ClassLoader;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Forms\HTMLEditor\HTMLEditorConfig;

/**
 * The PHP half of the module: wiring the plugins onto an editor config, and copying a config.
 * The plugin's behaviour in the editor is covered by the browser tests in tests/browser.
 *
 * HTMLEditorConfig keeps its configs in a static registry that is not reset between tests, so every test
 * uses config names of its own.
 */
class HTMLEditorConfigHelperTest extends SapphireTest
{
    protected $usesDatabase = false;

    /** The Silverstripe default valid_elements allow span[class|align|style] (SS5 and SS6 alike). */
    private const SS_DEFAULT_SPAN = '-span[class|align|style]';

    public function testDuplicateConfigCopiesOptionsPluginsAndButtons(): void
    {
        $source = HTMLEditorConfig::get('edf_dup_source');
        $source->setOption('valid_elements', 'p,br,' . self::SS_DEFAULT_SPAN);
        $source->setOption('friendly_name', 'Source');
        $source->enablePlugins(['someplugin' => '/some/plugin.js']);
        $source->setButtonsForLine(1, ['bold', 'italic']);
        $source->setButtonsForLine(2, ['someplugin']);

        $copy = HTMLEditorConfigHelper::duplicate_config('edf_dup_source', 'edf_dup_copy');

        $this->assertSame(HTMLEditorConfig::get('edf_dup_copy'), $copy, 'returns the new named config');
        $this->assertSame('p,br,' . self::SS_DEFAULT_SPAN, $copy->getOption('valid_elements'));
        $this->assertSame('Source', $copy->getOption('friendly_name'));
        $this->assertSame('/some/plugin.js', $copy->getPlugins()['someplugin'] ?? null);
        $this->assertSame(['bold', 'italic'], $copy->getButtons()[1]);
        $this->assertSame(['someplugin'], $copy->getButtons()[2]);

        # the copy is independent: changing it leaves the source alone
        $copy->setOption('friendly_name', 'Copy');
        $copy->addButtonsToLine(1, 'underline');
        $this->assertSame('Source', $source->getOption('friendly_name'));
        $this->assertSame(['bold', 'italic'], $source->getButtons()[1]);
    }

    public function testDuplicateConfigOfTheCmsConfig(): void
    {
        $copy = HTMLEditorConfigHelper::duplicate_config('cms', 'edf_dup_cms');
        $cms = HTMLEditorConfig::get('cms');

        $this->assertSame($cms->getOption('valid_elements'), $copy->getOption('valid_elements'));
        $this->assertNotEmpty($copy->getOption('valid_elements'), 'the cms config has a valid_elements to copy');
        $this->assertEquals($cms->getButtons(), $copy->getButtons());
        $this->assertEquals(array_keys($cms->getPlugins()), array_keys($copy->getPlugins()));
    }

    public function testApplyDatafieldsBaseEnablesThePluginOnLineTwo(): void
    {
        HTMLEditorConfig::get('edf_apply')->setButtonsForLine(1, ['bold']);

        $config = HTMLEditorConfigHelper::apply_datafields_base('edf_apply');

        $this->assertSame(HTMLEditorConfig::get('edf_apply'), $config);
        $plugins = $config->getPlugins();
        $this->assertArrayHasKey('datafields', $plugins);
        $this->assertStringContainsString(
            'restruct/silverstripe-editor-datafields/client/js/datafields.js',
            (string) $plugins['datafields']
        );
        $this->assertSame(HTMLEditorConfigHelper::plugin_url('datafields'), $plugins['datafields']);
        $this->assertContains('datafields', $config->getButtons()[2], 'button on line 2 by default, as in 1.x');
        $this->assertNotContains('datafields', $config->getButtons()[1]);
    }

    public function testApplyDatafieldsBaseDoesNotEnableTheRemovedNoneditablePlugin(): void
    {
        # TinyMCE 6 has non-editable elements in its core; a 'noneditable' plugin entry would make the
        # editor request plugins/noneditable/plugin.min.js, which TinyMCE 6 does not ship
        $config = HTMLEditorConfigHelper::apply_datafields_base('edf_noneditable');
        $this->assertArrayNotHasKey('noneditable', $config->getPlugins());
    }

    public function testApplyDatafieldsBaseOnAGivenLine(): void
    {
        $config = $this->freshConfig('edf_line1');
        HTMLEditorConfigHelper::apply_datafields_base('edf_line1', 1);
        $this->assertSame(['bold', 'italic', 'datafields'], $config->getButtons()[1]);
    }

    public function testApplyDatafieldsBaseAfterAGivenButton(): void
    {
        $config = $this->freshConfig('edf_after');
        HTMLEditorConfigHelper::apply_datafields_base('edf_after', 'bold');
        $this->assertSame(['bold', 'datafields', 'italic'], $config->getButtons()[1]);
    }

    public function testApplyDatafieldsBaseAfterAMissingButtonFallsBackToLineOne(): void
    {
        $config = $this->freshConfig('edf_after_missing');
        HTMLEditorConfigHelper::apply_datafields_base('edf_after_missing', 'nosuchbutton');
        $this->assertSame(['bold', 'italic', 'datafields'], $config->getButtons()[1]);
    }

    public function testPlaceholderSpansAreMergedWithTheExistingSpanRule(): void
    {
        $config = HTMLEditorConfig::get('edf_span_merge');
        $config->setOption('valid_elements', '@[id|class],p,br,' . self::SS_DEFAULT_SPAN . ',-strong/-b[class]');

        HTMLEditorConfigHelper::apply_datafields_base('edf_span_merge');

        # one span rule, with the attributes valid_elements allowed plus data-datafield, and its '-' prefix
        $this->assertSame('-span[class|align|style|data-datafield]', $config->getOption('extended_valid_elements'));
        $this->assertSame(
            '@[id|class],p,br,' . self::SS_DEFAULT_SPAN . ',-strong/-b[class]',
            $config->getOption('valid_elements'),
            'valid_elements itself is left alone'
        );
    }

    public function testPlaceholderSpansWhenValidElementsHasNoSpan(): void
    {
        $config = HTMLEditorConfig::get('edf_span_none');
        $config->setOption('valid_elements', 'p,br,a[href]');
        $config->setOption('extended_valid_elements', 'img[src|alt]');

        HTMLEditorConfigHelper::apply_datafields_base('edf_span_none');

        $this->assertSame('img[src|alt],span[class|data-datafield]', $config->getOption('extended_valid_elements'));
    }

    public function testPlaceholderSpansReplaceAnExtendedSpanRule(): void
    {
        $config = HTMLEditorConfig::get('edf_span_ext');
        $config->setOption('valid_elements', 'p,' . self::SS_DEFAULT_SPAN);
        $config->setOption('extended_valid_elements', 'span[id|title],img[src]');

        HTMLEditorConfigHelper::apply_datafields_base('edf_span_ext');

        $this->assertSame(
            '-span[class|align|style|id|title|data-datafield],img[src]',
            $config->getOption('extended_valid_elements')
        );
    }

    public function testPlaceholderSpansIsIdempotent(): void
    {
        $config = HTMLEditorConfig::get('edf_span_twice');
        $config->setOption('valid_elements', 'p,' . self::SS_DEFAULT_SPAN);

        HTMLEditorConfigHelper::apply_datafields_base('edf_span_twice');
        $once = $config->getOption('extended_valid_elements');
        HTMLEditorConfigHelper::apply_datafields_base('edf_span_twice');

        $this->assertSame($once, $config->getOption('extended_valid_elements'));
    }

    public function testPlaceholderSpansLeaveAConfigWithoutValidElementsAlone(): void
    {
        $config = HTMLEditorConfig::get('edf_span_schema');
        $config->setOption('valid_elements', null);

        HTMLEditorConfigHelper::apply_datafields_base('edf_span_schema');

        $this->assertEmpty($config->getOption('extended_valid_elements'));
    }

    public function testTheDatafieldsOptionIsPassedThroughUnchanged(): void
    {
        # projects keep their own keys on the entries (eg a type or an export tag) and read them back
        $fields = [
            ['field' => 'Course.Code', 'text' => 'Code', 'value' => 'CODE', 'type' => 'plain', 'tag' => 'C_CODE'],
            ['field' => 'Course.Summary.RAW', 'value' => "Line one\nline two"],
        ];
        HTMLEditorConfig::get('edf_option')->setOption('datafields', $fields);
        HTMLEditorConfigHelper::apply_datafields_base('edf_option');

        $this->assertSame($fields, HTMLEditorConfig::get('edf_option')->getOption('datafields'));
    }

    public function testApplyMergetagsBase(): void
    {
        $config = HTMLEditorConfigHelper::apply_mergetags_base('edf_mergetags');

        $this->assertSame(HTMLEditorConfigHelper::plugin_url('mergetags'), $config->getPlugins()['mergetags'] ?? null);
        $this->assertStringContainsString('client/js/mergetags.js', HTMLEditorConfigHelper::plugin_url('mergetags'));
        $this->assertContains('mergetags', $config->getButtons()[2]);
    }

    public function testPluginUrlIsTheExposedResource(): void
    {
        $url = HTMLEditorConfigHelper::plugin_url();
        $this->assertMatchesRegularExpression(
            '#/_resources/vendor/restruct/silverstripe-editor-datafields/client/js/datafields\.js(\?m=\d+)?$#',
            $url
        );
    }

    public function testGetConfigPropertyReadsANonPublicProperty(): void
    {
        $this->freshConfig('edf_property');
        $this->assertSame(
            ['bold', 'italic'],
            HTMLEditorConfigHelper::get_config_property('edf_property', 'buttons')[1]
        );
    }

    public function testGetConfigPropertyThrowsForAnUnknownProperty(): void
    {
        $this->expectException(LogicException::class);
        HTMLEditorConfigHelper::get_config_property('edf_property_unknown', 'noSuchProperty');
    }

    public function testANonTinyMceConfigGivesAClearError(): void
    {
        # SS6 without silverstripe/htmleditor-tinymce hands out a TextAreaConfig; SS5 has no such class
        $textAreaConfig = 'SilverStripe\\Forms\\HTMLEditor\\TextAreaConfig';
        if (!class_exists($textAreaConfig)) {
            $this->markTestSkipped('No TextAreaConfig on this Silverstripe major (SS5): every config is TinyMCE');
        }
        HTMLEditorConfig::set_config('edf_textarea', new $textAreaConfig());

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('silverstripe/htmleditor-tinymce');
        HTMLEditorConfigHelper::apply_datafields_base('edf_textarea');
    }

    public function testTheHelperResolvesUnderItsMixedCaseName(): void
    {
        # Projects that carried a copy of this module call it HtmlEditorConfigHelper. The file is
        # HTMLEditorConfigHelper.php, so Composer's PSR-4 lookup alone would miss the mixed-case name on a
        # case-sensitive disk; Silverstripe's class manifest (registered as an autoloader) resolves it.
        # class_exists() would prove nothing here: the class is already loaded, and PHP's class table
        # ignores case.
        $path = ClassLoader::inst()->getItemPath('Restruct\\HTMLEditor\\DataFields\\HtmlEditorConfigHelper');
        $this->assertNotEmpty($path);
        $this->assertSame('HTMLEditorConfigHelper.php', basename((string) $path));
    }

    /**
     * A config named $name with toolbar line 1 = bold, italic.
     */
    private function freshConfig(string $name): HTMLEditorConfig
    {
        $config = HTMLEditorConfig::get($name);
        $config->setButtonsForLine(1, ['bold', 'italic']);
        return $config;
    }
}
