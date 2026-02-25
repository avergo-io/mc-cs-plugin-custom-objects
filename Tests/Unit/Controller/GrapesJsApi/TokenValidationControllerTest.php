<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Unit\Controller\GrapesJsApi;

use Doctrine\Common\Collections\ArrayCollection;
use MauticPlugin\CustomObjectsBundle\Controller\GrapesJsApi\TokenValidationController;
use MauticPlugin\CustomObjectsBundle\DTO\Token;
use MauticPlugin\CustomObjectsBundle\Entity\CustomField;
use MauticPlugin\CustomObjectsBundle\Entity\CustomObject;
use MauticPlugin\CustomObjectsBundle\Exception\ForbiddenException;
use MauticPlugin\CustomObjectsBundle\Exception\NotFoundException;
use MauticPlugin\CustomObjectsBundle\Helper\TokenParser;
use MauticPlugin\CustomObjectsBundle\Model\CustomObjectModel;
use MauticPlugin\CustomObjectsBundle\Provider\CustomObjectPermissionProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

class TokenValidationControllerTest extends TestCase
{
    public function testValidateActionReturnsValidForCorrectToken(): void
    {
        // Arrange
        $tokenString = '{custom-object=property:address | limit=5}';
        
        $token = $this->createMock(Token::class);
        $token->method('getCustomObjectAlias')->willReturn('property');
        $token->method('getCustomFieldAlias')->willReturn('address');
        $token->method('getLimit')->willReturn(5);
        $token->method('getOrder')->willReturn('latest');
        $token->method('getFormat')->willReturn('default');

        $tokens = new ArrayCollection([$token]);

        $field = $this->createMock(CustomField::class);
        $field->method('getAlias')->willReturn('address');

        $customObject = $this->createMock(CustomObject::class);
        $customObject->method('getPublishedFields')->willReturn(new ArrayCollection([$field]));

        $tokenParser = $this->createMock(TokenParser::class);
        $tokenParser->method('findTokens')->willReturn($tokens);

        $customObjectModel = $this->createMock(CustomObjectModel::class);
        $customObjectModel->method('fetchEntityByAlias')
            ->with('property')
            ->willReturn($customObject);

        $request = new Request([], ['token' => $tokenString]);
        $requestStack = $this->createMock(RequestStack::class);
        $requestStack->method('getCurrentRequest')->willReturn($request);

        $permissionProvider = $this->createMock(CustomObjectPermissionProvider::class);

        $controller = new TokenValidationController(
            $requestStack,
            $tokenParser,
            $customObjectModel,
            $permissionProvider
        );

        // Act
        $response = $controller->validateAction();

        // Assert
        $this->assertEquals(200, $response->getStatusCode());
        $data = json_decode($response->getContent(), true);
        
        $this->assertTrue($data['valid']);
        $this->assertEmpty($data['errors']);
        $this->assertArrayHasKey('token', $data);
        $this->assertEquals('property', $data['token']['objectAlias']);
        $this->assertEquals('address', $data['token']['fieldAlias']);
    }

    public function testValidateActionReturnsInvalidWhenObjectNotFound(): void
    {
        $tokenString = '{custom-object=nonexistent:field}';
        
        $token = $this->createMock(Token::class);
        $token->method('getCustomObjectAlias')->willReturn('nonexistent');
        $token->method('getCustomFieldAlias')->willReturn('field');

        $tokens = new ArrayCollection([$token]);

        $tokenParser = $this->createMock(TokenParser::class);
        $tokenParser->method('findTokens')->willReturn($tokens);

        $customObjectModel = $this->createMock(CustomObjectModel::class);
        $customObjectModel->method('fetchEntityByAlias')
            ->willThrowException(new NotFoundException('Not found'));

        $request = new Request([], ['token' => $tokenString]);
        $requestStack = $this->createMock(RequestStack::class);
        $requestStack->method('getCurrentRequest')->willReturn($request);

        $permissionProvider = $this->createMock(CustomObjectPermissionProvider::class);

        $controller = new TokenValidationController(
            $requestStack,
            $tokenParser,
            $customObjectModel,
            $permissionProvider
        );

        $response = $controller->validateAction();

        $data = json_decode($response->getContent(), true);
        $this->assertFalse($data['valid']);
        $this->assertNotEmpty($data['errors']);
        $this->assertStringContainsString('not found', $data['errors'][0]);
    }

    public function testValidateActionReturnsInvalidWhenFieldNotFound(): void
    {
        $tokenString = '{custom-object=property:nonexistent}';
        
        $token = $this->createMock(Token::class);
        $token->method('getCustomObjectAlias')->willReturn('property');
        $token->method('getCustomFieldAlias')->willReturn('nonexistent');

        $tokens = new ArrayCollection([$token]);

        $field = $this->createMock(CustomField::class);
        $field->method('getAlias')->willReturn('address');

        $customObject = $this->createMock(CustomObject::class);
        $customObject->method('getPublishedFields')->willReturn(new ArrayCollection([$field]));

        $tokenParser = $this->createMock(TokenParser::class);
        $tokenParser->method('findTokens')->willReturn($tokens);

        $customObjectModel = $this->createMock(CustomObjectModel::class);
        $customObjectModel->method('fetchEntityByAlias')->willReturn($customObject);

        $request = new Request([], ['token' => $tokenString]);
        $requestStack = $this->createMock(RequestStack::class);
        $requestStack->method('getCurrentRequest')->willReturn($request);

        $permissionProvider = $this->createMock(CustomObjectPermissionProvider::class);

        $controller = new TokenValidationController(
            $requestStack,
            $tokenParser,
            $customObjectModel,
            $permissionProvider
        );

        $response = $controller->validateAction();

        $data = json_decode($response->getContent(), true);
        $this->assertFalse($data['valid']);
        $this->assertStringContainsString('Field with alias "nonexistent" not found', $data['errors'][0]);
    }

    public function testValidateActionReturns400WhenTokenStringEmpty(): void
    {
        $request = new Request([], []);
        $requestStack = $this->createMock(RequestStack::class);
        $requestStack->method('getCurrentRequest')->willReturn($request);

        $tokenParser = $this->createMock(TokenParser::class);
        $customObjectModel = $this->createMock(CustomObjectModel::class);
        $permissionProvider = $this->createMock(CustomObjectPermissionProvider::class);

        $controller = new TokenValidationController(
            $requestStack,
            $tokenParser,
            $customObjectModel,
            $permissionProvider
        );

        $response = $controller->validateAction();

        $this->assertEquals(400, $response->getStatusCode());
        $data = json_decode($response->getContent(), true);
        $this->assertFalse($data['valid']);
        $this->assertContains('Token string is required', $data['errors']);
    }

    public function testValidateActionReturnsInvalidForMalformedToken(): void
    {
        $tokenString = 'malformed-token';
        
        $tokenParser = $this->createMock(TokenParser::class);
        $tokenParser->method('findTokens')->willReturn(new ArrayCollection());

        $request = new Request([], ['token' => $tokenString]);
        $requestStack = $this->createMock(RequestStack::class);
        $requestStack->method('getCurrentRequest')->willReturn($request);

        $customObjectModel = $this->createMock(CustomObjectModel::class);
        $permissionProvider = $this->createMock(CustomObjectPermissionProvider::class);

        $controller = new TokenValidationController(
            $requestStack,
            $tokenParser,
            $customObjectModel,
            $permissionProvider
        );

        $response = $controller->validateAction();

        $data = json_decode($response->getContent(), true);
        $this->assertFalse($data['valid']);
        $this->assertNotEmpty($data['errors']);
    }

    public function testValidateActionReturnsForbiddenWhenNoViewPermission(): void
    {
        $request = new Request([], ['token' => '{custom-object=property:address}']);
        $requestStack = $this->createMock(RequestStack::class);
        $requestStack->method('getCurrentRequest')->willReturn($request);

        $tokenParser = $this->createMock(TokenParser::class);
        $customObjectModel = $this->createMock(CustomObjectModel::class);
        
        $permissionProvider = $this->createMock(CustomObjectPermissionProvider::class);
        $permissionProvider->method('canViewAtAll')
            ->willThrowException(new ForbiddenException('view'));

        $controller = new TokenValidationController(
            $requestStack,
            $tokenParser,
            $customObjectModel,
            $permissionProvider
        );

        $response = $controller->validateAction();

        $this->assertEquals(403, $response->getStatusCode());
    }
}
