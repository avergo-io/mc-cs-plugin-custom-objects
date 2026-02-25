<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Integration;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Service Container Compilation Test
 * 
 * Ensures all critical services can be instantiated without errors.
 * Catches service definition issues before deployment.
 * 
 * Priority 6: P1-HIGH - Service Container Compilation Tests
 */
class ServiceContainerTest extends KernelTestCase
{
    /**
     * Test that critical services instantiate successfully
     * 
     * This prevents runtime errors from:
     * - Incorrect argument order in service definitions
     * - Missing service dependencies
     * - Type mismatches in constructor arguments
     * - Circular dependencies
     */
    public function testCriticalServicesInstantiate(): void
    {
        self::bootKernel();
        $container = self::getContainer();
        
        // Test import model (recently fixed argument order)
        $this->assertNotNull($container->get('mautic.custom.model.import.item'));
        
        // Test circuit breaker service
        $this->assertNotNull($container->get('custom_objects.service.circuit_breaker'));
        
        // Test cache manager service
        $this->assertNotNull($container->get('custom_objects.service.cache_manager'));
        
        // Test query performance logger (recently enabled)
        $this->assertNotNull($container->get('custom_objects.service.query_performance_logger'));
        
        // Test memory monitor (recently enabled)
        $this->assertNotNull($container->get('custom_objects.service.memory_monitor'));
    }
    
    /**
     * Test that core models instantiate successfully
     */
    public function testCoreModelsInstantiate(): void
    {
        self::bootKernel();
        $container = self::getContainer();
        
        $this->assertNotNull($container->get('mautic.custom.model.object'));
        $this->assertNotNull($container->get('mautic.custom.model.item'));
        $this->assertNotNull($container->get('mautic.custom.model.field'));
    }
    
    /**
     * Test that route providers instantiate successfully
     */
    public function testRouteProvidersInstantiate(): void
    {
        self::bootKernel();
        $container = self::getContainer();
        
        $this->assertNotNull($container->get('custom_field.route.provider'));
        $this->assertNotNull($container->get('custom_item.route.provider'));
        $this->assertNotNull($container->get('custom_object.route.provider'));
    }
}
