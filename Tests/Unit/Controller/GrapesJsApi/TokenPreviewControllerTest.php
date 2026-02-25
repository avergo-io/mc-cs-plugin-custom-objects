<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Unit\Controller\GrapesJsApi;

use Doctrine\Common\Collections\ArrayCollection;
use MauticPlugin\CustomObjectsBundle\Controller\GrapesJsApi\TokenPreviewController;
use MauticPlugin\CustomObjectsBundle\DTO\Token;
use MauticPlugin\CustomObjectsBundle\Exception\ForbiddenException;
use MauticPlugin\CustomObjectsBundle\Helper\TokenParser;
use MauticPlugin\CustomObjectsBundle\Provider\CustomObjectPermissionProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

class TokenPreviewControllerTest extends TestCase
{
    public function testPreviewActionParsesAndReturnsTokenStructure(): void
    {
        // Arrange
        $tokenString = '{custom-object=property:address | limit=5 | order=latest}';
        
        $token = $this->createMock(Token::class);
        $token->method('getCustomObjectAlias')->willReturn('property');
        $token->method('getCustomFieldAlias')->willReturn('address');
        $token->method('getLimit')->willReturn(5);
        $token->method('getOrder')->willReturn('latest');
        $token->method('getFormat')->willReturn('default');
        $token->method('getWhere')->willReturn(null);
        $token->method('getDefaultValue')->willReturn(null);

        $tokens = new ArrayCollection([$token]);

        $tokenParser = $this->createMock(TokenParser::class);
        $tokenParser->expects($this->once())
            ->method('findTokens')
            ->with($tokenString)
            ->willReturn($tokens);

        $request = new Request([], ['token' => $tokenString]);
        $requestStack = $this->createMock(RequestStack::class);
        $requestStack->method('getCurrentRequest')->willReturn($request);

        $permissionProvider = $this->createMock(CustomObjectPermissionProvider::class);
        $permissionProvider->expects($this->once())->method('canViewAtAll');

        $controller = new TokenPreviewController($requestStack, $tokenParser, $permissionProvider);

        // Act
        $response = $controller->previewAction();

        // Assert
        $this->assertEquals(200, $response->getStatusCode());
        $data = json_decode($response->getContent(), true);
        
        $this->assertTrue($data['valid']);
        $this->assertArrayHasKey('parsed', $data);
        $this->assertEquals('property', $data['parsed']['objectAlias']);
        $this->assertEquals('address', $data['parsed']['fieldAlias']);
        $this->assertEquals(5, $data['parsed']['limit']);
        $this->assertArrayHasKey('preview', $data);
    }

    public function testPreviewActionReturns400WhenTokenStringEmpty(): void
    {
        $request = new Request([], []);
        $requestStack = $this->createMock(RequestStack::class);
        $requestStack->method('getCurrentRequest')->willReturn($request);

        $tokenParser = $this->createMock(TokenParser::class);
        $tokenParser->expects($this->never())->method('findTokens');

        $permissionProvider = $this->createMock(CustomObjectPermissionProvider::class);

        $controller = new TokenPreviewController($requestStack, $tokenParser,$permissionProvider);
        $response = $controller->previewAction();

        $this->assertEquals(400, $response->getStatusCode());
        $data = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('error', $data);
    }

    public function testPreviewActionReturns400WhenTokenInvalid(): void
    {
        $tokenString = 'invalid-token-format';
        
        $tokenParser = $this->createMock(TokenParser::class);
        $tokenParser->method('findTokens')->willReturn(new ArrayCollection());

        $request = new Request([], ['token' => $tokenString]);
        $requestStack = $this->createMock(RequestStack::class);
        $requestStack->method('getCurrentRequest')->willReturn($request);

        $permissionProvider = $this->createMock(CustomObjectPermissionProvider::class);

        $controller = new TokenPreviewController($requestStack, $tokenParser, $permissionProvider);
        $response = $controller->previewAction();

        $this->assertEquals(400, $response->getStatusCode());
        $data = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('error', $data);
        $this->assertArrayHasKey('hint', $data);
    }

    public function testPreviewActionReturnsForbiddenWhenNoViewPermission(): void
    {
        $request = new Request([], ['token' => '{custom-object=property:address}']);
        $requestStack = $this->createMock(RequestStack::class);
        $requestStack->method('getCurrentRequest')->willReturn($request);

        $tokenParser = $this->createMock(TokenParser::class);
        $tokenParser->expects($this->never())->method('findTokens');

        $permissionProvider = $this->createMock(CustomObjectPermissionProvider::class);
        $permissionProvider->method('canViewAtAll')
            ->willThrowException(new ForbiddenException('view'));

        $controller = new TokenPreviewController($requestStack, $tokenParser, $permissionProvider);
        $response = $controller->previewAction();

        $this->assertEquals(403, $response->getStatusCode());
    }

    public function testPreviewActionHandlesParserException(): void
    {
        $tokenString = '{custom-object=malformed';
        
        $tokenParser = $this->createMock(TokenParser::class);
        $tokenParser->method('findTokens')
            ->willThrowException(new \Exception('Parsing error'));

        $request = new Request([], ['token' => $tokenString]);
        $requestStack = $this->createMock(RequestStack::class);
        $requestStack->method('getCurrentRequest')->willReturn($request);

        $permissionProvider = $this->createMock(CustomObjectPermissionProvider::class);

        $controller = new TokenPreviewController($requestStack, $tokenParser, $permissionProvider);
        $response = $controller->previewAction();

        $this->assertEquals(400, $response->getStatusCode());
        $data = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('error', $data);
        $this->assertArrayHasKey('details', $data);
    }
}
