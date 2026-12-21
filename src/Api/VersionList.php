<?php

declare(strict_types=1);

namespace SilverStripe\VersionedAdmin\Api;

use SilverStripe\Admin\Api\ApiContext;
use SilverStripe\Admin\Api\ApiController;
use SilverStripe\Admin\Api\ApiException;
use SilverStripe\Admin\Api\Records\RecordLister;
use SilverStripe\Admin\Api\SubResourceListHandler;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\ORM\DataObject;
use SilverStripe\Security\Member;
use SilverStripe\Versioned\Versioned;

/**
 * GET /<resource>/<id>/versions: the versions of a record, newest first.
 */
class VersionList implements SubResourceListHandler
{
    public function appliesTo(DataObject $record): bool
    {
        return $record->hasExtension(Versioned::class) && $record->hasStages();
    }

    /**
     * @return array{items: array, total: int, limit: int, offset: int}
     */
    public function listSubResource(HTTPRequest $request, ApiContext $context, ApiController $controller): array
    {
        // Old drafts show content that a reader never saw, and a live stage request has no draft to compare
        if (!$context->canEdit()) {
            throw new ApiException(
                403,
                'forbidden',
                _t(__CLASS__ . '.FORBIDDEN', 'You cannot read the versions of this record.')
            );
        }
        [$limit, $offset] = RecordLister::singleton()->readPaging($request);
        $record = $context->getRecord();
        $versions = Versioned::get_all_versions($record::class, $record->ID)->sort('Version', 'DESC');
        $total = $versions->count();
        $rows = $versions->limit($limit, $offset)->toArray();
        // One query for every author of the page
        $authorIDs = array_values(array_unique(array_filter(array_map(fn (DataObject $row) => $row->AuthorID, $rows))));
        $authors = [];
        if ($authorIDs) {
            foreach (Member::get()->byIDs($authorIDs) as $author) {
                $authors[$author->ID] = $author->getName();
            }
        }
        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'version' => (int) $row->Version,
                'title' => (string) $row->getTitle(),
                'lastEdited' => (string) $row->LastEdited,
                'author' => $authors[$row->AuthorID] ?? null,
                'published' => (bool) $row->WasPublished,
                'isCurrent' => (int) $row->Version === (int) $record->Version,
            ];
        }
        return ['items' => $items, 'total' => $total, 'limit' => $limit, 'offset' => $offset];
    }
}
