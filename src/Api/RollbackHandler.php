<?php

declare(strict_types=1);

namespace SilverStripe\VersionedAdmin\Api;

use SilverStripe\Admin\Api\ApiContext;
use SilverStripe\Admin\Api\ApiException;
use SilverStripe\Admin\Api\Records\ApiKeyMapper;
use SilverStripe\Admin\Api\Operations\RecordOperationHandler;
use SilverStripe\Admin\Api\Records\RecordRepresenter;
use SilverStripe\Admin\Api\Forms\ServedFormFactory;
use SilverStripe\Control\Controller;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\ORM\DataObject;
use SilverStripe\Versioned\Versioned;

/**
 * The rollback operation: copies a version of the record, and of the records it owns, to the draft stage.
 */
class RollbackHandler implements RecordOperationHandler
{
    use Injectable;

    public function handle(ApiContext $context, array $data): array
    {
        foreach (array_keys($data) as $key) {
            if ($key !== 'version') {
                throw new ApiException(
                    422,
                    'field_not_writable',
                    _t(__CLASS__ . '.KEY', 'Only version can be sent.'),
                    (string) $key
                );
            }
        }
        $version = $data['version'] ?? null;
        if (!is_int($version) || $version < 1) {
            throw new ApiException(
                422,
                'validation_failed',
                _t(__CLASS__ . '.VERSION', 'The version must be a positive whole number.'),
                'version'
            );
        }
        $record = $context->getRecord();
        $target = Versioned::get_version($record::class, $record->ID, $version);
        if (!$target) {
            throw new ApiException(
                422,
                'version_not_found',
                _t(__CLASS__ . '.VERSION_NOT_FOUND', 'The record has no such version.')
            );
        }
        $field = $this->findChangedProtectedField($context, $target);
        if ($field !== null) {
            throw new ApiException(
                403,
                'forbidden',
                _t(__CLASS__ . '.PROTECTED', 'This version differs in a field that you cannot change.'),
                $field
            );
        }
        $record->rollbackRecursive($version);
        return RecordRepresenter::singleton()->representWritten($context);
    }

    /**
     * Protected: the group field and each field that a form of the user shows as read-only. The sort field is exempt.
     */
    private function findChangedProtectedField(ApiContext $context, DataObject $target): ?string
    {
        $record = $context->getRecord();
        $entry = $context->getEntry();
        $protected = $entry->getGroupField() ? [$entry->getGroupField()] : [];
        foreach (['', ...array_keys($entry->getVariants())] as $variant) {
            $form = ServedFormFactory::singleton()->createForm(
                ApiContext::create($context->getMember(), $entry, $record, false, $variant),
                Controller::curr()
            );
            $map = ApiKeyMapper::singleton()->map($form);
            foreach ($form->Fields()->dataFields() as $field) {
                $name = preg_replace('/\[\]$/', '', $field->getName());
                if (isset($map[$name]) && ($field->isReadonly() || $field->isDisabled())) {
                    $protected[] = $map[$name];
                }
            }
        }
        $sort = $entry->getExplicitSort();
        foreach (array_unique($protected) as $key) {
            if ($key !== $sort && (string) $record->getField($key) !== (string) $target->getField($key)) {
                return $key;
            }
        }
        return null;
    }
}
