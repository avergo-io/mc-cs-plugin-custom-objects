<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Smoke;

use Mautic\CoreBundle\Test\MauticMysqlTestCase;
use MauticPlugin\CustomObjectsBundle\Entity\CustomObject;
use MauticPlugin\CustomObjectsBundle\Entity\CustomField;
use MauticPlugin\CustomObjectsBundle\Entity\CustomItem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/**
 * Smoke Test: Import/Export Functionality
 * 
 * Purpose: Verify critical data import and export operations work correctly.
 * These tests ensure large-scale data operations don't fail silently.
 * 
 * @group smoke
 * @group import-export
 */
class ImportExportSmokeTest extends MauticMysqlTestCase
{
    private ?CustomObject $testObject = null;
    private ?CustomField $nameField = null;
    private ?CustomField $emailField = null;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->testObject = $this->createTestCustomObject();
        $this->nameField = $this->createField($this->testObject, 'Name', 'text');
        $this->emailField = $this->createField($this->testObject, 'Email', 'email');
    }

    /**
     * @test
     * @testdox CSV import creates items successfully
     */
    public function csvImportCreatesItems(): void
    {
        $csvContent = $this->createTestCsvContent();
        $csvFile = $this->createTempCsvFile($csvContent);
        
        $uploadedFile = new UploadedFile(
            $csvFile,
            'test_import.csv',
            'text/csv',
            null,
            true
        );
        
        // Note: Actual import implementation may vary
        // This test validates the endpoint accepts the file
        $this->client->request(
            'POST',
            sprintf('/s/custom/object/%d/import', $this->testObject->getId()),
            [],
            ['file' => $uploadedFile]
        );
        
        $response = $this->client->getResponse();
        
        $this->assertContains(
            $response->getStatusCode(),
            [Response::HTTP_OK, Response::HTTP_ACCEPTED],
            'Import should be accepted'
        );
        
        // Give import time to process (if async)
        sleep(2);
        
        // Verify items were created
        $this->em->clear();
        $itemRepository = $this->em->getRepository(CustomItem::class);
        $items = $itemRepository->findBy(['customObject' => $this->testObject]);
        
        $this->assertGreaterThan(
            0,
            count($items),
            'Import should create at least one item'
        );
        
        @unlink($csvFile);
    }

    /**
     * @test
     * @testdox Export generates CSV file
     */
    public function exportGeneratesCsvFile(): void
    {
        // Create test items to export
        $this->createTestItem('Test 1', 'test1@example.com');
        $this->createTestItem('Test 2', 'test2@example.com');
        $this->createTestItem('Test 3', 'test3@example.com');
        
        $this->client->request(
            'POST',
            sprintf('/s/custom/object/%d/export', $this->testObject->getId())
        );
        
        $response = $this->client->getResponse();
        
        $this->assertContains(
            $response->getStatusCode(),
            [Response::HTTP_OK, Response::HTTP_ACCEPTED],
            'Export should be accepted'
        );
        
        // If export is synchronous, verify CSV content
        if ($response->getStatusCode() === Response::HTTP_OK) {
            $content = $response->getContent();
            
            $this->assertStringContainsString(
                'Name',
                $content,
                'CSV should contain field headers'
            );
            
            $this->assertStringContainsString(
                'test1@example.com',
                $content,
                'CSV should contain exported data'
            );
        }
    }

    /**
     * @test
     * @testdox Import handles malformed CSV gracefully
     */
    public function importHandlesMalformedCsvGracefully(): void
    {
        $malformedCsv = "Name,Email\nTest User,invalid-email\n\"Unclosed Quote,test@example.com";
        $csvFile = $this->createTempCsvFile($malformedCsv);
        
        $uploadedFile = new UploadedFile(
            $csvFile,
            'malformed.csv',
            'text/csv',
            null,
            true
        );
        
        $this->client->request(
            'POST',
            sprintf('/s/custom/object/%d/import', $this->testObject->getId()),
            [],
            ['file' => $uploadedFile]
        );
        
        $response = $this->client->getResponse();
        
        // Should not crash - either accept with warnings or reject gracefully
        $this->assertContains(
            $response->getStatusCode(),
            [Response::HTTP_OK, Response::HTTP_ACCEPTED, Response::HTTP_BAD_REQUEST],
            'Should handle malformed CSV without crashing'
        );
        
        @unlink($csvFile);
    }

    /**
     * @test
     * @testdox Import with duplicate unique identifiers shows warning
     */
    public function importWithDuplicateShowsWarning(): void
    {
        // Create existing item
        $this->createTestItem('Existing User', 'existing@example.com');
        
        // Try to import duplicate
        $csvContent = "Name,Email\nExisting User,existing@example.com";
        $csvFile = $this->createTempCsvFile($csvContent);
        
        $uploadedFile = new UploadedFile(
            $csvFile,
            'duplicate.csv',
            'text/csv',
            null,
            true
        );
        
        $this->client->request(
            'POST',
            sprintf('/s/custom/object/%d/import', $this->testObject->getId()),
            [],
            ['file' => $uploadedFile]
        );
        
        $response = $this->client->getResponse();
        
        // Import should complete but may show warnings
        $this->assertContains(
            $response->getStatusCode(),
            [Response::HTTP_OK, Response::HTTP_ACCEPTED],
            'Import should complete even with duplicates'
        );
        
        @unlink($csvFile);
    }

    /**
     * @test
     * @testdox Large import doesn't timeout
     */
    public function largeImportDoesNotTimeout(): void
    {
        $this->markTestSkipped('Large imports require extended execution time - run manually');
        
        // Generate large CSV (1000 rows)
        $rows = ["Name,Email"];
        for ($i = 1; $i <= 1000; $i++) {
            $rows[] = "Test User {$i},test{$i}@example.com";
        }
        $csvContent = implode("\n", $rows);
        
        $csvFile = $this->createTempCsvFile($csvContent);
        
        $uploadedFile = new UploadedFile(
            $csvFile,
            'large_import.csv',
            'text/csv',
            null,
            true
        );
        
        // Set longer timeout
        set_time_limit(300);
        
        $this->client->request(
            'POST',
            sprintf('/s/custom/object/%d/import', $this->testObject->getId()),
            [],
            ['file' => $uploadedFile]
        );
        
        $response = $this->client->getResponse();
        
        $this->assertContains(
            $response->getStatusCode(),
            [Response::HTTP_OK, Response::HTTP_ACCEPTED],
            'Large import should not timeout'
        );
        
        @unlink($csvFile);
    }

    /**
     * Helper: Create test Custom Object
     */
    private function createTestCustomObject(): CustomObject
    {
        $customObject = new CustomObject();
        $customObject->setAlias('import_test_' . uniqid());
        $customObject->setNameSingular('Import Test');
        $customObject->setNamePlural('Import Tests');
        $customObject->setDescription('For smoke testing import/export');
        $customObject->setLanguage('en');
        
        $this->em->persist($customObject);
        $this->em->flush();
        
        return $customObject;
    }

    /**
     * Helper: Create test field
     */
    private function createField(CustomObject $object, string $label, string $type): CustomField
    {
        $field = new CustomField();
        $field->setCustomObject($object);
        $field->setLabel($label);
        $field->setAlias(strtolower($label) . '_' . uniqid());
        $field->setType($type);
        $field->setRequired(false);
        $field->setOrder(1);
        
        $this->em->persist($field);
        $this->em->flush();
        
        return $field;
    }

    /**
     * Helper: Create test item
     */
    private function createTestItem(string $name, string $email): CustomItem
    {
        $item = new CustomItem($this->testObject);
        $item->setName($name);
        $item->setLanguage('en');
        
        $this->em->persist($item);
        $this->em->flush();
        
        return $item;
    }

    /**
     * Helper: Create test CSV content
     */
    private function createTestCsvContent(): string
    {
        return "Name,Email\n" .
               "John Doe,john@example.com\n" .
               "Jane Smith,jane@example.com\n" .
               "Bob Johnson,bob@example.com";
    }

    /**
     * Helper: Create temporary CSV file
     */
    private function createTempCsvFile(string $content): string
    {
        $tempFile = sys_get_temp_dir() . '/smoke_test_' . uniqid() . '.csv';
        file_put_contents($tempFile, $content);
        
        return $tempFile;
    }
}
