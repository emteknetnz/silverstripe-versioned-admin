<?php

namespace SilverStripe\VersionedAdmin\Tests\Api;

use PHPUnit\Framework\Attributes\DataProvider;
use SilverStripe\Admin\Tests\Contract\PageApiTestCase;
use SilverStripe\CMS\Model\SiteTree;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\Security\Member;
use SilverStripe\Versioned\Versioned;

class VersionsTest extends PageApiTestCase
{
    private function createMember(string $firstName, string $surname): Member
    {
        $member = Member::create(['FirstName' => $firstName, 'Surname' => $surname]);
        $member->write();
        return $member;
    }

    private function writeTitles(SiteTree $page, int $versions): void
    {
        for ($number = 2; $number <= $versions; $number++) {
            $page->Title = "V$number";
            $page->write();
        }
    }

    /**
     * @return array<int, array<string, mixed>> the version rows, newest first
     */
    private function versionRows(SiteTree $page): array
    {
        $rows = [];
        foreach (Versioned::get_all_versions(SiteTree::class, $page->ID) as $row) {
            $rows[(int) $row->Version] = $row->toMap();
        }
        krsort($rows);
        return array_values($rows);
    }

    private function readCounted(string $url): array
    {
        $response = $this->send('GET', $url, null, 'version-list');
        $this->assertStatus(200, $response);
        return [$this->decode($response), $this->queryCountOf($response)];
    }

    private function titleEntry(array $answer): array
    {
        return $this->stateEntry($answer, 'Title');
    }

    private function stateEntry(array $answer, string $name): array
    {
        $entries = array_values(array_filter(
            $answer['state']['fields'],
            fn (array $entry) => $entry['name'] === $name && !str_ends_with($entry['id'], '_Group')
        ));
        $this->assertCount(1, $entries);
        return $entries[0];
    }

    /**
     * @return string[] the names of the entries that are not read-only
     */
    private function writableNames(array $fields): array
    {
        $names = [];
        foreach ($fields as $field) {
            if (($field['readOnly'] ?? null) !== true) {
                $names[] = $field['name'] ?? '(no name)';
            }
            $names = array_merge($names, $this->writableNames($field['children'] ?? []));
        }
        return $names;
    }

    /**
     * @return string[] every name found in the tree
     */
    private function allNames(array $fields): array
    {
        $names = [];
        foreach ($fields as $field) {
            $names[] = $field['name'] ?? '';
            $names = array_merge($names, $this->allNames($field['children'] ?? []));
        }
        return $names;
    }

    public function testVersionsListReturnsEveryVersionNewestFirstWithTheItemShape(): void
    {
        $ada = $this->createMember('Ada', 'Lovelace');
        $this->logInAs($ada);
        DBDatetime::set_mock_now('2026-01-10 09:00:00');
        $page = $this->createPage('First');
        $this->logOut();
        DBDatetime::set_mock_now('2026-01-10 09:05:00');
        $page->publishRecursive();
        DBDatetime::set_mock_now('2026-01-10 09:10:00');
        $page->Title = 'Third';
        $page->write();
        DBDatetime::clear_mock_now();
        $rows = $this->versionRows($page);
        $this->assertCount(3, $rows);
        $this->actAs('administrator');
        $response = $this->send('GET', $this->pageUrl($page, '/versions'), null, 'version-list');
        $this->assertStatus(200, $response);
        $body = $this->decode($response);
        $keys = array_keys($body);
        sort($keys);
        $this->assertSame(['items', 'limit', 'offset', 'total'], $keys);
        $this->assertSame(count($rows), $body['total']);
        $this->assertCount(count($rows), $body['items']);
        $currentVersion = (int) $this->storedDraft($page->ID)->Version;
        $this->assertSame($currentVersion, $body['items'][0]['version']);
        $published = 0;
        foreach ($body['items'] as $index => $item) {
            $itemKeys = array_keys($item);
            sort($itemKeys);
            $this->assertSame(['author', 'isCurrent', 'lastEdited', 'published', 'title', 'version'], $itemKeys);
            $row = $rows[$index];
            $this->assertSame((int) $row['Version'], $item['version']);
            $this->assertSame($row['Title'], $item['title']);
            $this->assertSame($row['LastEdited'], $item['lastEdited']);
            $this->assertSame((bool) $row['WasPublished'], $item['published']);
            $this->assertSame($index === 0, $item['isCurrent']);
            $published += $item['published'] ? 1 : 0;
        }
        $this->assertSame(1, $published);
        $this->assertSame('2026-01-10 09:10:00', $body['items'][0]['lastEdited']);
        $this->assertNull($body['items'][0]['author']);
        $this->assertSame('2026-01-10 09:00:00', $body['items'][2]['lastEdited']);
        $this->assertSame('Ada Lovelace', $body['items'][2]['author']);
    }

    public function testVersionsListPagesWithLimitAndOffset(): void
    {
        $page = $this->createPage('V1');
        $this->writeTitles($page, 4);
        $versions = array_column($this->versionRows($page), 'Version');
        $this->actAs('administrator');
        $response = $this->send('GET', $this->pageUrl($page, '/versions?limit=2&offset=1'), null, 'version-list');
        $this->assertStatus(200, $response);
        $body = $this->decode($response);
        $this->assertSame(4, $body['total']);
        $this->assertSame(2, $body['limit']);
        $this->assertSame(1, $body['offset']);
        $this->assertSame([(int) $versions[1], (int) $versions[2]], array_column($body['items'], 'version'));
        $this->assertSame(['V3', 'V2'], array_column($body['items'], 'title'));
    }

    public static function provideVersionRoutesNeedEditRights(): array
    {
        return [
            'list' => ['suffix' => '/versions'],
            'item' => ['suffix' => '/versions/1'],
        ];
    }

    #[DataProvider('provideVersionRoutesNeedEditRights')]
    public function testVersionRoutesNeedEditRights(string $suffix): void
    {
        $page = $this->createPage('Locked', 0, \Page::class, ['CanEditType' => 'OnlyTheseUsers']);
        $this->actAs('editor');
        $response = $this->send('GET', $this->pageUrl($page, $suffix), null, 'version-list');
        $this->assertSingleError(403, 'forbidden', $response);
    }

    public function testLiveStageRequestForTheVersionsListIsForbidden(): void
    {
        $page = $this->createPublishedPage('Live');
        $this->actAs('administrator');
        $response = $this->send('GET', $this->pageUrl($page, '/versions?stage=Live'), null, 'version-list');
        $this->assertSingleError(403, 'forbidden', $response);
    }

    public static function provideVersionRoutesAreAbsentForOtherRecords(): array
    {
        return [
            'hidden page list' => ['role' => 'editor', 'url' => 'hidden', 'suffix' => '/versions'],
            'hidden page item' => ['role' => 'editor', 'url' => 'hidden', 'suffix' => '/versions/1'],
            'member list' => ['role' => 'administrator', 'url' => 'member', 'suffix' => '/versions'],
            'member item' => ['role' => 'administrator', 'url' => 'member', 'suffix' => '/versions/1'],
        ];
    }

    #[DataProvider('provideVersionRoutesAreAbsentForOtherRecords')]
    public function testVersionRoutesAreAbsentForOtherRecords(string $role, string $url, string $suffix): void
    {
        $hidden = $this->createHiddenPage('Hidden');
        $member = $this->createMember('Mia', 'Member');
        $base = $url === 'hidden' ? $this->pageUrl($hidden) : 'admin/api/framework/members/' . $member->ID;
        $this->actAs($role);
        $this->assertSingleError(404, 'not_found', $this->send('GET', $base . $suffix, null, 'version-list'));
    }

    public function testVersionsListRunsTheSameNumberOfQueriesForTwoVersionsAndForTen(): void
    {
        $this->logInAs($this->createMember('Ada', 'Lovelace'));
        $page = $this->createPage('V1');
        $this->writeTitles($page, 2);
        $url = $this->pageUrl($page, '/versions?limit=50');
        $this->actAs('administrator');
        $this->readCounted($url);
        [$small, $smallCount] = $this->readCounted($url);
        $this->logInAs($this->createMember('Grace', 'Hopper'));
        $this->writeTitles($page, 10);
        $this->actAs('administrator');
        $this->readCounted($url);
        [$large, $largeCount] = $this->readCounted($url);
        $this->assertCount(2, $small['items']);
        $this->assertCount(10, $large['items']);
        $this->assertGreaterThan(0, $smallCount);
        $this->assertSame($smallCount, $largeCount);
    }

    public function testVersionIsAReadOnlyFormHoldingThatVersionsValues(): void
    {
        $page = $this->createPage('First');
        $this->writeTitles($page, 2);
        $first = $this->versionRows($page)[1]['Version'];
        $this->actAs('administrator');
        $response = $this->apiRequest(
            'GET',
            $this->pageUrl($page, '/versions/' . $first),
            'form-schema',
            null,
            ['X-Formschema-Request' => 'schema']
        );
        $this->assertStatus(200, $response);
        $body = $this->decode($response);
        $this->assertArrayHasKey('schema', $body);
        $this->assertArrayHasKey('state', $body);
        $this->assertSame('First', $this->titleEntry($body)['value']);
        $this->assertSame([], $this->writableNames($body['schema']['fields']));
        $this->assertContains('Title', $this->allNames($body['schema']['fields']));
    }

    public static function provideVersionThatIsNotOfThisRecordIsNotFound(): array
    {
        return [
            'zero' => ['item' => '0'],
            'letters' => ['item' => 'abc'],
            'fraction' => ['item' => '1.5'],
            'negative' => ['item' => '-1'],
            'version of another page' => ['item' => '5'],
            'version that does not exist' => ['item' => '999'],
        ];
    }

    #[DataProvider('provideVersionThatIsNotOfThisRecordIsNotFound')]
    public function testVersionThatIsNotOfThisRecordIsNotFound(string $item): void
    {
        $pageA = $this->createPage('A1');
        $this->writeTitles($pageA, 2);
        $pageB = $this->createPage('B1');
        $this->writeTitles($pageB, 5);
        $this->actAs('administrator');
        $response = $this->send('GET', $this->pageUrl($pageA, '/versions/' . $item), null, 'form-schema');
        $this->assertSingleError(404, 'not_found', $response);
    }

    public function testCompareToTurnsEachValueIntoADelInsDiff(): void
    {
        $page = $this->createPage('Alpha');
        $page->Title = 'Beta';
        $page->write();
        $this->actAs('administrator');
        $response = $this->send('GET', $this->pageUrl($page, '/versions/2?compareTo=1'), null, 'form-schema');
        $this->assertStatus(200, $response);
        $value = $this->titleEntry($this->decode($response))['value'];
        $this->assertIsArray($value);
        $this->assertSame(['html'], array_keys($value));
        $this->assertIsString($value['html']);
        $this->assertMatchesRegularExpression('#<del[^>]*>[^<]*Alpha[^<]*</del>#', $value['html']);
        $this->assertMatchesRegularExpression('#<ins[^>]*>[^<]*Beta[^<]*</ins>#', $value['html']);
    }

    public function testDiffEscapesTheValuesOfAPlainField(): void
    {
        $page = $this->createPage('Plain');
        $page->Title = '<b>Bold</b>';
        $page->write();
        $this->actAs('administrator');
        $response = $this->send('GET', $this->pageUrl($page, '/versions/2?compareTo=1'), null, 'form-schema');
        $this->assertStatus(200, $response);
        $html = $this->titleEntry($this->decode($response))['value']['html'];
        $this->assertStringContainsString('&lt;b&gt;', $html);
        $this->assertStringNotContainsString('<b>', $html);
    }

    public static function provideCompareToThatIsNotOfThisRecordIsNotFound(): array
    {
        return [
            'letters' => ['compareTo' => 'abc'],
            'zero' => ['compareTo' => '0'],
            'version that does not exist' => ['compareTo' => '999'],
        ];
    }

    #[DataProvider('provideCompareToThatIsNotOfThisRecordIsNotFound')]
    public function testCompareToThatIsNotOfThisRecordIsNotFound(string $compareTo): void
    {
        $page = $this->createPage('V1');
        $this->writeTitles($page, 2);
        $this->actAs('administrator');
        $url = $this->pageUrl($page, '/versions/2?compareTo=' . $compareTo);
        $response = $this->send('GET', $url, null, 'form-schema');
        $this->assertSingleError(404, 'not_found', $response);
    }

    public function testAVersionFormServesNoActions(): void
    {
        $page = $this->createPage('First');
        $this->writeTitles($page, 2);
        [$newer, $older] = array_column($this->versionRows($page), 'Version');
        $this->actAs('administrator');
        foreach (["/versions/$older", "/versions/$newer?compareTo=$older"] as $suffix) {
            $response = $this->apiRequest(
                'GET',
                $this->pageUrl($page, $suffix),
                'form-schema',
                null,
                ['X-Formschema-Request' => 'schema']
            );
            $this->assertStatus(200, $response);
            $this->assertSame([], $this->decode($response)['schema']['actions']);
        }
    }

    public function testAVersionFormServesTheContentAsHtml(): void
    {
        $page = $this->createPage('Versioned', 0, \Page::class, ['Content' => '<p>Something</p>']);
        $this->actAs('administrator');
        $response = $this->send('GET', $this->pageUrl($page, '/versions/1'), null, 'form-schema');
        $this->assertStatus(200, $response);
        $entry = $this->stateEntry($this->decode($response), 'Content');
        $this->assertSame(['html' => '<p>Something</p>'], $entry['value']);
    }

    public function testACompareToVersionFormServesTheDiffOfTheContentNotEscaped(): void
    {
        $page = $this->createPage('Versioned', 0, \Page::class, ['Content' => 'Something']);
        $page->Content = 'Something <strong>bold</strong>';
        $page->write();
        $this->actAs('administrator');
        $response = $this->send('GET', $this->pageUrl($page, '/versions/2?compareTo=1'), null, 'form-schema');
        $this->assertStatus(200, $response);
        $value = $this->stateEntry($this->decode($response), 'Content')['value'];
        $this->assertSame(['html'], array_keys($value));
        $this->assertStringContainsString('<ins>', $value['html']);
        $this->assertStringContainsString('<strong>', $value['html']);
        $this->assertStringNotContainsString('&lt;strong', $value['html']);
    }
}
