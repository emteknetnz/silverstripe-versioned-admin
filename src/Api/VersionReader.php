<?php

namespace SilverStripe\VersionedAdmin\Api;

use SilverStripe\Admin\Api\ApiContext;
use SilverStripe\Admin\Api\ApiException;
use SilverStripe\Admin\Api\RecordResolver;
use SilverStripe\Admin\Api\ServedSchemaFactory;
use SilverStripe\Admin\Api\SubResourceItemHandler;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\RequestHandler;
use SilverStripe\Forms\Form;
use SilverStripe\Forms\FormField;
use SilverStripe\ORM\DataObject;
use SilverStripe\Versioned\Versioned;
use SilverStripe\VersionedAdmin\Forms\DataObjectVersionFormFactory;
use SilverStripe\VersionedAdmin\Forms\DiffTransformation;

/**
 * Serves one version of a record as a read-only form, or as a diff against another version.
 */
class VersionReader implements SubResourceItemHandler
{
    public function appliesTo(DataObject $record): bool
    {
        return $record->hasExtension(Versioned::class);
    }

    /**
     * @return array{schema: array, state: array}
     */
    public function readSubResource(
        HTTPRequest $request,
        ApiContext $context,
        string $item,
        RequestHandler $controller
    ): array {
        $record = $context->getRecord();
        // Old drafts show content that a reader never saw
        if (!$context->canEdit()) {
            throw new ApiException(403, 'forbidden', 'You cannot read the versions of this record.');
        }
        $versionNumber = $item;
        $to = $this->findVersion($record, $versionNumber);
        $compareTo = $request->getVar('compareTo');
        $from = $compareTo === null ? null : $this->findVersion($record, (string) $compareTo);
        $form = DataObjectVersionFormFactory::singleton()->getForm(
            $controller,
            'ApiVersionForm_' . $context->getEntry()->getResourceName() . '_' . $record->ID . '_' . $versionNumber,
            ['Record' => $to]
        );
        if ($from) {
            $form->transform(DiffTransformation::create());
            $form->loadDataFrom($from);
        }
        $this->removeUnrenderableFields($form);
        $form->disableSecurityToken();
        $link = $context->getEntry()->getRecordLink($record) . '/versions/' . $versionNumber;
        $form->setFormAction($link);
        return ServedSchemaFactory::singleton()->createSchema($form, 'schema,state', $link);
    }

    private function findVersion(DataObject $record, string $version): DataObject
    {
        $found = null;
        if (preg_match('/^[1-9][0-9]*$/', $version)) {
            $found = Versioned::get_version($record::class, $record->ID, (int) $version);
        }
        if (!$found) {
            throw RecordResolver::singleton()->createNotFound();
        }
        return $found;
    }

    /**
     * Fields with no schema type and no component cannot be shown, as in HistoryViewerController.
     */
    private function removeUnrenderableFields(Form $form): void
    {
        $toRemove = [];
        $form->Fields()->recursiveWalk(function (FormField $field) use (&$toRemove) {
            $data = $field->getSchemaData();
            if (!$data['schemaType'] && !$data['component']) {
                $toRemove[] = $field->getName();
            }
        });
        if ($toRemove) {
            $form->Fields()->removeByName($toRemove);
        }
    }
}
