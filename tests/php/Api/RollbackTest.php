<?php

namespace SilverStripe\VersionedAdmin\Tests\Api;

use PHPUnit\Framework\Attributes\DataProvider;
use SilverStripe\Admin\Tests\Contract\PageApiTestCase;
use SilverStripe\CMS\Model\SiteTree;
use SilverStripe\Versioned\Versioned;
use stdClass;

class RollbackTest extends PageApiTestCase
{
    private function writeTitles(SiteTree $page, int $versions): void
    {
        for ($number = 2; $number <= $versions; $number++) {
            $page->Title = "V$number";
            $page->write();
        }
    }

    private function firstVersionOf(SiteTree $page): int
    {
        $numbers = Versioned::get_all_versions(SiteTree::class, $page->ID)->column('Version');
        return (int) min($numbers);
    }

    public function testRollbackCopiesAVersionToTheDraftStageOnly(): void
    {
        $page = $this->createPublishedPage('First');
        $page->Title = 'Second';
        $page->write();
        $page->publishRecursive();
        $first = $this->firstVersionOf($page);
        $this->actAs('administrator');
        $response = $this->sendOperation($page, 'rollback', ['version' => $first]);
        $this->assertStatus(200, $response);
        $body = $this->decode($response);
        $this->assertSame('First', $body['Title']);
        $this->assertSame('modified', $body['meta']['status']);
        $this->assertSame('First', $this->storedDraft($page->ID)->Title);
        $this->assertSame('Second', $this->storedLive($page->ID)->Title);
    }

    public static function provideRollbackBodyErrors(): array
    {
        return [
            'missing version' => [
                'body' => 'empty',
                'status' => 422,
                'code' => 'validation_failed',
                'field' => 'version',
            ],
            'string version' => [
                'body' => ['version' => 'one'],
                'status' => 422,
                'code' => 'validation_failed',
                'field' => 'version',
            ],
            'fraction version' => [
                'body' => ['version' => 1.5],
                'status' => 422,
                'code' => 'validation_failed',
                'field' => 'version',
            ],
            'unknown version' => [
                'body' => ['version' => 999],
                'status' => 422,
                'code' => 'version_not_found',
                'field' => null,
            ],
            'version of another page' => [
                'body' => ['version' => 6],
                'status' => 422,
                'code' => 'version_not_found',
                'field' => null,
            ],
            'other key' => ['body' => 'other key', 'status' => 422, 'code' => 'field_not_writable', 'field' => 'Title'],
        ];
    }

    #[DataProvider('provideRollbackBodyErrors')]
    public function testRollbackBodyErrors(array|string $body, int $status, string $code, ?string $field): void
    {
        $page = $this->createPage('One');
        $page->Title = 'Two';
        $page->write();
        $other = $this->createPage('Other');
        $this->writeTitles($other, 6);
        if ($body === 'empty') {
            $body = new stdClass();
        } elseif ($body === 'other key') {
            $body = ['version' => $this->firstVersionOf($page), 'Title' => 'X'];
        }
        $this->actAs('administrator');
        $response = $this->sendOperation($page, 'rollback', $body);
        $this->assertStatus($status, $response);
        $errors = $this->decode($response)['errors'];
        $this->assertCount(1, $errors);
        $this->assertSame($code, $errors[0]['code']);
        if ($field !== null) {
            $this->assertSame($field, $errors[0]['field']);
        }
        $this->assertSame('Two', $this->storedDraft($page->ID)->Title);
    }

    public function testRollbackRefusesAVersionThatDiffersInTheGroupFieldEvenForAnAdministrator(): void
    {
        $parent = $this->createPage('Parent');
        $child = $this->createPage('Child', $parent->ID);
        $first = $this->firstVersionOf($child);
        $child->ParentID = 0;
        $child->Title = 'Moved';
        $child->write();
        $this->actAs('administrator');
        $response = $this->sendOperation($child, 'rollback', ['version' => $first]);
        $this->assertSingleError(403, 'forbidden', $response, 'ParentID');
        $this->assertSame('0', (string) $this->storedDraft($child->ID)->ParentID);
        $this->assertSame('Moved', $this->storedDraft($child->ID)->Title);
    }

    public function testRollbackRefusesAVersionThatDiffersInAFieldTheUsersFormShowsReadOnly(): void
    {
        $page = $this->createPage('Page', 0, \Page::class, ['CanViewType' => 'Anyone']);
        $first = $this->firstVersionOf($page);
        $page->CanViewType = 'LoggedInUsers';
        $page->write();
        $this->actAs('editor');
        $response = $this->sendOperation($page, 'rollback', ['version' => $first]);
        $this->assertSingleError(403, 'forbidden', $response, 'CanViewType');
        $this->assertSame('LoggedInUsers', $this->storedDraft($page->ID)->CanViewType);
    }

    public function testRollbackIgnoresTheSortField(): void
    {
        $page = $this->createPage('First');
        $first = $this->firstVersionOf($page);
        $sort = (int) $this->storedDraft($page->ID)->Sort;
        $page->Title = 'Second';
        $page->Sort = $sort + 5;
        $page->write();
        $this->actAs('administrator');
        $response = $this->sendOperation($page, 'rollback', ['version' => $first]);
        $this->assertStatus(200, $response);
        $this->assertSame('First', $this->storedDraft($page->ID)->Title);
    }

    public function testRollbackNeedsEditRightsRunsOnTheDraftStageOnlyAndShowsInMetaCan(): void
    {
        $locked = $this->createPage('Locked', 0, \Page::class, ['CanEditType' => 'OnlyTheseUsers']);
        $lockedFirst = $this->firstVersionOf($locked);
        $locked->Title = 'Locked 2';
        $locked->write();
        $plain = $this->createPublishedPage('Plain');
        $plain->Title = 'Plain 2';
        $plain->write();
        $plainFirst = $this->firstVersionOf($plain);
        $this->actAs('editor');
        $response = $this->sendOperation($locked, 'rollback', ['version' => $lockedFirst]);
        $this->assertSingleError(403, 'forbidden', $response);
        $this->assertSame('Locked 2', $this->storedDraft($locked->ID)->Title);
        $this->actAs('administrator');
        $body = ['version' => $plainFirst];
        $response = $this->sendOperation($plain, 'rollback', $body, 'record', false, '?stage=Live');
        $this->assertSingleError(400, 'invalid_stage', $response);
        $this->assertTrue($this->decode($this->send('GET', $this->pageUrl($plain)))['meta']['can']['rollback']);
        $this->actAs('editor');
        $this->assertFalse($this->decode($this->send('GET', $this->pageUrl($locked)))['meta']['can']['rollback']);
    }
}
