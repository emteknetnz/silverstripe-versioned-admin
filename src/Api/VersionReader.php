<?php

declare(strict_types=1);

namespace SilverStripe\VersionedAdmin\Api;

use SilverStripe\Admin\Api\ApiContext;
use SilverStripe\Admin\Api\ApiController;
use SilverStripe\Admin\Api\ApiException;
use SilverStripe\Admin\Api\Forms\ServedSchemaFactory;
use SilverStripe\Admin\Api\SubResourceItemHandler;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Forms\Form;
use SilverStripe\Forms\FormField;
use SilverStripe\ORM\DataObject;
use SilverStripe\Versioned\Versioned;
use SilverStripe\VersionedAdmin\Forms\DataObjectVersionFormFactory;
use SilverStripe\VersionedAdmin\Forms\DiffTransformation;

/**
 * GET /<resource>/<id>/versions/<n>: one version of a record as a read-only form, or as a diff against another version.
 */
class VersionReader implements SubResourceItemHandler
{
    public function appliesTo(DataObject $record): bool
    {
        return $record->hasExtension(Versioned::class) && $record->hasStages();
    }

    /**
     * @return array{schema: array, state: array}
     */
    public function readSubResource(
        HTTPRequest $request,
        ApiContext $context,
        string $item,
        ApiController $controller
    ): array {
        // Old drafts show content that a reader never saw
        if (!$context->canEdit()) {
            throw new ApiException(
                403,
                'forbidden',
                _t(__CLASS__ . '.FORBIDDEN', 'You cannot read the versions of this record.')
            );
        }
        $record = $context->getRecord();
        $to = $this->findVersion($record, $item);
        $compareTo = $request->getVar('compareTo');
        $from = $compareTo === null ? null : $this->findVersion($record, is_string($compareTo) ? $compareTo : '');
        $form = DataObjectVersionFormFactory::singleton()->getForm(
            $controller,
            'ApiVersionForm_' . $context->getEntry()->getResourceName() . '_' . $record->ID . '_' . $item,
            ['Record' => $to]
        );
        if ($from) {
            $form->transform(DiffTransformation::create());
            $form->loadDataFrom($from);
        }
        $this->removeUnrenderableFields($form);
        $form->disableSecurityToken();
        $form->setFormAction($context->getEntry()->getRecordLink($record) . '/versions/' . $item);
        $answer = ServedSchemaFactory::singleton()->createSchema(
            $form,
            ApiContext::create($context->getMember(), $context->getEntry(), $to, false)
        );
        // A stored version is never written, so it has no etag to send back
        unset($answer['etag']);
        return $answer;
    }

    private function findVersion(DataObject $record, string $version): DataObject
    {
        $found = null;
        if (preg_match('/^[1-9][0-9]{0,9}$/', $version)) {
            $found = Versioned::get_version($record::class, $record->ID, (int) $version);
        }
        return $found ?? throw new ApiException(
            404,
            'not_found',
            _t(__CLASS__ . '.NOT_FOUND', 'The address does not exist.')
        );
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
