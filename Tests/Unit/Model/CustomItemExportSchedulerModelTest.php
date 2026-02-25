<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Unit\Model;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManager;
use Mautic\CoreBundle\Helper\CoreParametersHelper;
use Mautic\CoreBundle\Helper\ExportHelper;
use Mautic\CoreBundle\Helper\UserHelper;
use Mautic\EmailBundle\Helper\MailHelper;
use Mautic\UserBundle\Entity\User;
use MauticPlugin\CustomObjectsBundle\CustomItemEvents;
use MauticPlugin\CustomObjectsBundle\Entity\CustomField;
use MauticPlugin\CustomObjectsBundle\Entity\CustomItem;
use MauticPlugin\CustomObjectsBundle\Entity\CustomItemExportScheduler;
use MauticPlugin\CustomObjectsBundle\Entity\CustomObject;
use MauticPlugin\CustomObjectsBundle\Model\CustomFieldValueModel;
use MauticPlugin\CustomObjectsBundle\Model\CustomItemExportSchedulerModel;
use MauticPlugin\CustomObjectsBundle\Provider\CustomItemRouteProvider;
use MauticPlugin\CustomObjectsBundle\Repository\CustomItemExportSchedulerRepository;
use MauticPlugin\CustomObjectsBundle\Repository\CustomItemRepository;
use MauticPlugin\CustomObjectsBundle\Repository\CustomItemXrefContactRepository;
use MauticPlugin\CustomObjectsBundle\Repository\CustomObjectRepository;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Contracts\Translation\TranslatorInterface;

class CustomItemExportSchedulerModelTest extends TestCase
{
    /**
     * @var MockObject&ExportHelper
     */
    private $exportHelper;

    /**
     * @var MockObject&MailHelper
     */
    private $mailHelper;

    /**
     * @var MockObject&CustomFieldValueModel
     */
    private $customFieldValueModel;

    /**
     * @var MockObject&CustomItemRouteProvider
     */
    private $customItemRouteProvider;

    /**
     * @var MockObject&CustomItemXrefContactRepository
     */
    private $customItemXrefContactRepository;

    /**
     * @var MockObject&CustomItemRepository
     */
    private $customItemRepository;

    /**
     * @var MockObject&EventDispatcherInterface
     */
    private $eventDispatcher;

    /**
     * @var MockObject&EntityManager
     */
    private $entityManager;

    /**
     * @var MockObject&UserHelper
     */
    private $userHelper;

    /**
     * @var MockObject&TranslatorInterface
     */
    private $translator;

    /**
     * @var MockObject&CoreParametersHelper
     */
    private $coreParametersHelper;

    /**
     * @var CustomItemExportSchedulerModel
     */
    private $model;

    protected function setUp(): void
    {
        parent::setUp();

        $this->exportHelper                    = $this->createMock(ExportHelper::class);
        $this->mailHelper                      = $this->createMock(MailHelper::class);
        $this->customFieldValueModel           = $this->createMock(CustomFieldValueModel::class);
        $this->customItemRouteProvider         = $this->createMock(CustomItemRouteProvider::class);
        $this->customItemXrefContactRepository = $this->createMock(CustomItemXrefContactRepository::class);
        $this->customItemRepository            = $this->createMock(CustomItemRepository::class);
        $this->eventDispatcher                 = $this->createMock(EventDispatcherInterface::class);
        $this->entityManager                   = $this->createMock(EntityManager::class);
        $this->userHelper                      = $this->createMock(UserHelper::class);
        $this->translator                      = $this->createMock(TranslatorInterface::class);
        $this->coreParametersHelper            = $this->createMock(CoreParametersHelper::class);

        $this->model = new CustomItemExportSchedulerModel(
            $this->exportHelper,
            $this->mailHelper,
            $this->customFieldValueModel,
            $this->customItemRouteProvider,
            $this->customItemXrefContactRepository,
            $this->customItemRepository,
            $this->eventDispatcher
        );

        // setEntityManager() removed in Mautic 7 - EntityManager injected via AbstractCommonModel
        // $this->model->setEntityManager($this->entityManager);
        $this->model->setUserHelper($this->userHelper);
        $this->model->setCoreParametersHelper($this->coreParametersHelper);
    }

    public function testGetRepository(): void
    {
        $repository = $this->createMock(CustomItemExportSchedulerRepository::class);

        $this->entityManager->expects($this->once())
            ->method('getRepository')
            ->with(CustomItemExportScheduler::class)
            ->willReturn($repository);

        $result = $this->model->getRepository();

        $this->assertSame($repository, $result);
    }

    public function testSaveEntity(): void
    {
        $user = $this->createMock(User::class);

        $this->userHelper->expects($this->once())
            ->method('getUser')
            ->willReturn($user);

        $this->entityManager->expects($this->once())
            ->method('persist')
            ->with($this->isInstanceOf(CustomItemExportScheduler::class));

        $this->entityManager->expects($this->once())
            ->method('flush');

        $result = $this->model->saveEntity(123);

        $this->assertInstanceOf(CustomItemExportScheduler::class, $result);
        $this->assertSame(123, $result->getCustomObjectId());
        $this->assertInstanceOf(DateTimeImmutable::class, $result->getScheduledDateTime());
    }

    public function testDeleteEntity(): void
    {
        $customItemExportScheduler = new CustomItemExportScheduler();

        $this->entityManager->expects($this->once())
            ->method('remove')
            ->with($customItemExportScheduler);

        $this->entityManager->expects($this->once())
            ->method('flush');

        $this->model->deleteEntity($customItemExportScheduler);
    }

    public function testGetEmailMessageWithLink(): void
    {
        $this->customItemRouteProvider->expects($this->once())
            ->method('buildExportDownloadRoute')
            ->with('export_file.zip')
            ->willReturn('http://localhost/download/export_file.zip');

        $this->translator->expects($this->once())
            ->method('trans')
            ->with(
                'custom.item.export.email',
                [
                    '%link%'  => 'http://localhost/download/export_file.zip',
                    '%label%' => 'export_file.zip',
                ]
            )
            ->willReturn('Download your export: http://localhost/download/export_file.zip');

        $result = $this->model->getEmailMessageWithLink('/path/to/export_file.zip');

        $this->assertSame('Download your export: http://localhost/download/export_file.zip', $result);
    }

    public function testSendEmail(): void
    {
        $user = $this->createMock(User::class);
        $user->method('getEmail')->willReturn('user@example.com');
        $user->method('getName')->willReturn('Test User');

        $customItemExportScheduler = new CustomItemExportScheduler();
        $customItemExportScheduler->setUser($user);

        $this->customItemRouteProvider->method('buildExportDownloadRoute')
            ->willReturn('http://localhost/download/export.zip');

        $this->translator->expects($this->exactly(2))
            ->method('trans')
            ->willReturnMap([
                ['custom.item.export.email_subject', ['%file_name%' => 'export.zip'], [], null, 'Export file: export.zip'],
                ['custom.item.export.email', $this->anything(), [], null, 'Your export is ready'],
            ]);

        $this->mailHelper->expects($this->once())
            ->method('setTo')
            ->with(['user@example.com' => 'Test User']);

        $this->mailHelper->expects($this->once())
            ->method('setSubject')
            ->with('Export file: export.zip');

        $this->mailHelper->expects($this->once())
            ->method('setBody')
            ->with('Your export is ready');

        $this->mailHelper->expects($this->once())
            ->method('parsePlainText')
            ->with('Your export is ready');

        $this->mailHelper->expects($this->once())
            ->method('send')
            ->with(true);

        $this->model->sendEmail($customItemExportScheduler, 'export.zip');
    }

    public function testGetExportFileToDownload(): void
    {
        $this->coreParametersHelper->expects($this->once())
            ->method('get')
            ->with('custom_item_export_dir')
            ->willReturn('/tmp/exports');

        $result = $this->model->getExportFileToDownload('test_export.zip');

        $this->assertInstanceOf(BinaryFileResponse::class, $result);
        $this->assertSame('/tmp/exports/test_export.zip', $result->getFile()->getPathname());
    }

    public function testProcessDataAndGetExportFilePathCreatesFile(): void
    {
        $customObject = $this->createMock(CustomObject::class);
        $customObject->method('getId')->willReturn(1);
        $customObject->method('getCustomFields')->willReturn(new ArrayCollection());

        $customObjectRepository = $this->createMock(CustomObjectRepository::class);
        $customObjectRepository->method('find')->willReturn($customObject);

        $this->entityManager->method('getRepository')
            ->with(CustomObject::class)
            ->willReturn($customObjectRepository);

        $scheduledDateTime = new DateTimeImmutable('2023-01-15 10:30:00', new DateTimeZone('UTC'));

        $customItemExportScheduler = new CustomItemExportScheduler();
        $customItemExportScheduler->setScheduledDateTime($scheduledDateTime);
        $customItemExportScheduler->setCustomObjectId(1);

        $tempFile = sys_get_temp_dir().'/test_export_'.uniqid().'.csv';

        $this->exportHelper->expects($this->once())
            ->method('getValidExportFileName')
            ->with('custom_items_export_2023_01_15_10_30_00.csv', 'custom_item_export_dir')
            ->willReturn($tempFile);

        $this->exportHelper->expects($this->once())
            ->method('zipFile')
            ->with($tempFile, 'custom_item_exports.csv')
            ->willReturn($tempFile.'.zip');

        $this->customItemRepository->method('getCustomItemsRelatedToProvidedCustomObject')
            ->willReturn([]);

        $result = $this->model->processDataAndGetExportFilePath($customItemExportScheduler);

        $this->assertSame($tempFile.'.zip', $result);

        // Clean up temp file if it was created
        if (file_exists($tempFile)) {
            @unlink($tempFile);
        }
    }
}
