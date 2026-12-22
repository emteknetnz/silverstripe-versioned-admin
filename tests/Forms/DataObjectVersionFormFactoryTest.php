<?php

namespace SilverStripe\VersionedAdmin\Tests\Forms;

use InvalidArgumentException;
use SilverStripe\Control\Controller;
use SilverStripe\CMS\Model\SiteTree;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Forms\ReadonlyField;
use SilverStripe\Forms\TextField;
use SilverStripe\VersionedAdmin\Forms\DataObjectVersionFormFactory;
use SilverStripe\VersionedAdmin\Tests\Forms\DataObjectVersionFormFactoryTest\ObjectWithFields;

class DataObjectVersionFormFactoryTest extends SapphireTest
{
    protected static $fixture_file = 'DataObjectVersionFormFactoryTest.yml';

    protected static $extra_dataobjects = [
        ObjectWithFields::class,
    ];

    /**
     * @var DataObjectVersionFormFactory
     */
    protected $factory;

    /**
     * @var Controller
     */
    protected $controller;

    protected function setUp(): void
    {
        parent::setUp();

        $this->factory = new DataObjectVersionFormFactory();
        $this->controller = new Controller();
    }

    public function testGetFormType()
    {
        $this->assertSame('custom', $this->factory->getFormType(['Type' => 'custom']));
        $this->assertSame('history', $this->factory->getFormType([]));
    }

    public function testIsReadonlyFormType()
    {
        $this->assertFalse(
            $this->factory->isReadonlyFormType(['Type' => 'custom'])
        );
        $this->assertTrue(
            $this->factory->isReadonlyFormType([])
        );
    }

    public function testGetFormThrowsExceptionOnMissingRequiredContext()
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Missing required context Record');
        $this->factory->getForm();
    }

    public function testFormFieldFromDataObjectAreAddedToForm()
    {
        $context = [
            'Record' => $this->objFromFixture(ObjectWithFields::class, 'object_one'),
            'Type' => 'custom_type',
        ];
        $form = $this->factory->getForm($this->controller, 'some_form', $context);
        $this->assertInstanceOf(TextField::class, $form->Fields()->fieldByName('Root.Main.Title'));
    }

    public function testHistoryViewerFieldsAreRemovedFromFieldLists()
    {
        $context = [
            'Record' => $this->objFromFixture(ObjectWithFields::class, 'object_one'),
            'Type' => 'custom_type',
        ];
        $form = $this->factory->getForm($this->controller, 'some_form', $context);
        $this->assertNull($form->Fields()->fieldByName('Root.CustomHistoryTab.History'));
    }

    public function testEmptyTabsAreRemovedAfterRemovingHistoryViewerFields()
    {
        $context = [
            'Record' => $this->objFromFixture(ObjectWithFields::class, 'object_one'),
        ];
        $form = $this->factory->getForm($this->controller, 'some_form', $context);
        $this->assertNull($form->Fields()->fieldByName('Root.CustomHistoryTab'));
        $this->assertNotNull($form->Fields()->fieldByName('Root.Main'));
    }

    public function testFieldsAreMadeReadonlyInDefaultContext()
    {
        $context = [
            'Record' => $this->objFromFixture(ObjectWithFields::class, 'object_one'),
        ];
        $form = $this->factory->getForm($this->controller, 'some_form', $context);
        $this->assertInstanceOf(
            ReadonlyField::class,
            $form->Fields()->fieldByName('Root.Main.Title')
        );
    }

    public function testSiteTreeMetaFieldsHaveNoRightTitle()
    {
        if (!class_exists(SiteTree::class)) {
            $this->markTestSkipped('This test requires the cms module to be installed.');
        }
        $record = new SiteTree();
        $record->write();
        $context = [
            'Record' => $record,
        ];
        $form = $this->factory->getForm($this->controller, 'some_form', $context);
        $field = $form->Fields()->dataFieldByName('MetaDescription');
        $this->assertInstanceOf(
            ReadonlyField::class,
            $field
        );
        $this->assertEmpty($field->RightTitle());
    }
}
