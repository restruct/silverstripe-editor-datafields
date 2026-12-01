<?php

/**
 * The actual fields available can be set like below, in site/module specific _config.php (or probably yaml)

HtmlEditorConfig::get('cms')->setOption( 'data_fields',
    array(
    array( 'field' => 'Person.Name', 'title' => 'Naam persoon', 'value' => 'John' ),
    array( 'field' => 'StatusDescription', 'title' => 'Desc' ),
    array( 'field' => 'Another' ),
    )
);
 */

// Render the resulting html like this: SSViewer::fromString($this->HTMLField)->process($this)

