<?php

namespace Restruct\EdfBrowser;

use Restruct\HTMLEditor\DataFields\HTMLEditorConfigHelper;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\HTMLEditor\HTMLEditorConfig;
use SilverStripe\Forms\HTMLEditor\HTMLEditorField;
use SilverStripe\Forms\TextField;
use SilverStripe\ORM\DataObject;

/**
 * BROWSER-TEST FIXTURE ONLY - a record with an HTML editor field on an editor config with the datafields and
 * mergetags plugins, as a project sets it up: the config is a copy of 'cms' (so it carries the Silverstripe
 * default valid_elements, the restrictive case), with the fields declared in the 'datafields' option, static
 * values and dynamic inputs passed as data attributes on the field.
 *
 * Never loaded by a real install: it lives under tests/browser/, which carries a _manifest_exclude marker, and
 * the browser job copies it into a host's app/ before the database build. Written to load on both Silverstripe
 * 5 and 6 (no class imports that moved between the two).
 *
 * Every database build wipes and re-seeds the records, so a run starts from the same state whatever earlier
 * runs saved.
 *
 * @property string $Title
 * @property string $Body
 * @property string $Sender
 * @property string $Location
 */
class EdfBRecord extends DataObject
{
    private static $table_name = 'EdfBRecord';

    private static $singular_name = 'Browser Record';

    private static $db = [
        'Title' => 'Varchar(255)',
        'Body' => 'HTMLText',
        'Sender' => 'Varchar(10)',
        'Location' => 'Varchar(255)',
    ];

    private static $summary_fields = [
        'Title' => 'Title',
    ];

    /** The editor config the Body field uses. */
    public const EDITOR_CONFIG = 'edf_browser';

    /**
     * The same, but with a valid_elements that has no span at all (a project's own restricted config). Without
     * the span rule apply_datafields_base() adds, TinyMCE would drop the placeholder spans. Used by the records
     * whose title starts with "Strict".
     */
    public const STRICT_EDITOR_CONFIG = 'edf_browser_strict';

    /** The fields of the insert dropdown; the sample values are what the specs expect to see. */
    public const DATAFIELDS = [
        ['field' => 'Contact.FirstName', 'text' => 'Recipient first name', 'value' => 'First name'],
        ['field' => 'Contact.FullName', 'text' => 'Recipient name', 'value' => 'Full name'],
        ['field' => 'Sender.FullName', 'text' => 'Sender name', 'value' => 'Sender'],
        ['field' => 'Location.Title', 'text' => 'Location', 'value' => 'Location'],
        # a project's own keys on an entry are ignored by the plugin
        ['field' => 'Course.Summary.RAW', 'text' => 'Summary', 'value' => "Line one\nline two", 'type' => 'html'],
    ];

    public const MERGETAGS = [
        ['tag' => '{$Recipient.FirstName|there}', 'label' => 'First name'],
        ['label' => 'Links', 'menu' => true],
        ['tag' => '{$UnsubscribeLink}', 'label' => 'Unsubscribe link'],
    ];

    public const SENDERS = ['a' => 'Alice', 'b' => 'Bob'];

    /** What the editor shows for a sender (data-datafields-dynamic-displayvaluemap on the dropdown). */
    public const SENDER_DISPLAY = ['a' => 'Alice Adams (sender)', 'b' => 'Bob Brown (sender)'];

    private static $editor_configured = false;

    /**
     * Sets up the editor config once per request (getCMSFields can run more than once).
     */
    public static function configure_editor(): void
    {
        if (self::$editor_configured) {
            return;
        }
        self::$editor_configured = true;
        HTMLEditorConfigHelper::duplicate_config('cms', self::EDITOR_CONFIG);
        HTMLEditorConfigHelper::apply_datafields_base(self::EDITOR_CONFIG);
        HTMLEditorConfigHelper::apply_mergetags_base(self::EDITOR_CONFIG);
        HTMLEditorConfig::get(self::EDITOR_CONFIG)
            ->setOption('datafields', self::DATAFIELDS)
            ->setOption('mergetags', self::MERGETAGS);

        HTMLEditorConfigHelper::duplicate_config('cms', self::STRICT_EDITOR_CONFIG);
        HTMLEditorConfig::get(self::STRICT_EDITOR_CONFIG)
            ->setOption('valid_elements', 'p,br,strong,em')
            ->setOption('datafields', self::DATAFIELDS);
        HTMLEditorConfigHelper::apply_datafields_base(self::STRICT_EDITOR_CONFIG);
    }

    public function getCMSFields()
    {
        self::configure_editor();
        $fields = parent::getCMSFields();

        $sender = DropdownField::create('Sender', 'Sender', self::SENDERS)->setEmptyString('(none)');
        $sender->setAttribute('data-datafields-dynamic-displayvaluemap', json_encode(self::SENDER_DISPLAY));
        $fields->replaceField('Sender', $sender);
        $fields->replaceField('Location', TextField::create('Location', 'Location'));

        $editorConfig = strpos((string) $this->Title, 'Strict') === 0 ? self::STRICT_EDITOR_CONFIG : self::EDITOR_CONFIG;
        $body = HTMLEditorField::create('Body', 'Body')->setEditorConfig($editorConfig);
        # the static value: the recipient of this record
        $body->setAttribute('data-datafields-static-tokenvalues', json_encode([
            ['field' => 'Contact.FirstName', 'value' => 'Anna'],
        ]));
        # the dynamic values: they follow the two inputs above
        $body->setAttribute('data-datafields-dynamic-tokenvalues', json_encode([
            ['field' => 'Sender.FullName', 'inputname' => 'Sender'],
            ['field' => 'Location.Title', 'inputname' => 'Location'],
        ]));
        $fields->replaceField('Body', $body);

        return $fields;
    }

    public function requireDefaultRecords()
    {
        parent::requireDefaultRecords();

        foreach (static::get() as $old) {
            $old->delete();
        }
        # One record per spec, so specs never share a row and a save in one cannot break another.
        $seeds = [
            ['Title' => 'Static record', 'Body' => '<p>Dear {$Contact.FirstName}, regards {$Contact.FullName}</p>'],
            ['Title' => 'Insert record', 'Body' => '<p>Hello</p>'],
            ['Title' => 'Dynamic record', 'Sender' => 'a', 'Location' => 'Main office',
                'Body' => '<p>From {$Sender.FullName} at {$Location.Title}</p>'],
            ['Title' => 'Unwrap record', 'Body' => '<p>Name: {$Contact.FullName}</p>'],
            ['Title' => 'Keep record', 'Body' => '<p>Keep: {$Contact.FullName}</p>'],
            ['Title' => 'Multiline record', 'Body' => '<p>{$Course.Summary.RAW}</p>'],
            ['Title' => 'Mergetag record', 'Body' => '<p>Hi</p>'],
            ['Title' => 'Strict record', 'Body' => '<p>Dear {$Contact.FirstName}</p>'],
        ];
        foreach ($seeds as $seed) {
            static::create($seed)->write();
        }
    }
}
