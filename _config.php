<?php

/**
 * The actual fields available can be set like below, in site/module specific _config.php (or probably yaml)
 * (option 'datafields', entry keys 'field', 'text', 'value'; see README.md):

HTMLEditorConfig::get('cms')->setOption('datafields', [
    ['field' => 'Person.Name', 'text' => 'Person name', 'value' => 'John'],
    ['field' => 'StatusDescription', 'text' => 'Desc'],
    ['field' => 'Another'],
]);
HTMLEditorConfigHelper::apply_datafields_base('cms');
 */

// Render the resulting html like this: SSViewer::fromString($this->HTMLField)->process($this)
