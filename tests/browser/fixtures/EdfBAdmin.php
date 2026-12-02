<?php

namespace Restruct\EdfBrowser;

use SilverStripe\Admin\ModelAdmin;

/**
 * BROWSER-TEST FIXTURE ONLY - the CMS screen the specs open: /admin/edf-browser/records
 * (see EdfBRecord for why this never loads in a real install).
 */
class EdfBAdmin extends ModelAdmin
{
    private static $url_segment = 'edf-browser';

    private static $menu_title = 'Editor datafields browser test';

    # Keyed managed_models (SS5 and SS6): 'records' becomes the URL segment
    private static $managed_models = [
        'records' => [
            'dataClass' => EdfBRecord::class,
            'title' => 'Records',
        ],
    ];
}
