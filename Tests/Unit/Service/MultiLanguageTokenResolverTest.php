<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Unit\Service;

use MauticPlugin\CustomObjectsBundle\Service\MultiLanguageTokenResolver;
use PHPUnit\Framework\TestCase;

class MultiLanguageTokenResolverTest extends TestCase
{
    private MultiLanguageTokenResolver $resolver;

    protected function setUp(): void
    {
        $connection = $this->createMock(\Doctrine\DBAL\Connection::class);
        $this->resolver = new MultiLanguageTokenResolver($connection);
    }

    public function testReturnsBaseAliasWhenNoLocale(): void
    {
        $result = $this->resolver->resolveFieldAlias(
            'description',
            [],
            '',
            ['description', 'description_fr', 'description_de']
        );

        $this->assertSame('description', $result);
    }

    public function testReturnsLocalizedAliasWhenAvailable(): void
    {
        $result = $this->resolver->resolveFieldAlias(
            'description',
            [],
            'fr',
            ['description', 'description_fr', 'description_de']
        );

        $this->assertSame('description_fr', $result);
    }

    public function testAutoDetectsFromContactPreferredLocale(): void
    {
        $result = $this->resolver->resolveFieldAlias(
            'description',
            ['preferred_locale' => 'de_DE'],
            'auto',
            ['description', 'description_fr', 'description_de']
        );

        $this->assertSame('description_de', $result);
    }

    public function testFallsBackToBaseAliasWhenLocaleNotAvailable(): void
    {
        $result = $this->resolver->resolveFieldAlias(
            'description',
            [],
            'ja',
            ['description', 'description_fr', 'description_de']
        );

        $this->assertSame('description', $result);
    }

    public function testAutoDetectsFromLanguageField(): void
    {
        $result = $this->resolver->resolveFieldAlias(
            'description',
            ['language' => 'fr'],
            'auto',
            ['description', 'description_fr']
        );

        $this->assertSame('description_fr', $result);
    }

    public function testNormalizesLocaleFormat(): void
    {
        $result = $this->resolver->resolveFieldAlias(
            'description',
            [],
            'FR_FR',
            ['description', 'description_fr']
        );

        $this->assertSame('description_fr', $result);
    }
}
