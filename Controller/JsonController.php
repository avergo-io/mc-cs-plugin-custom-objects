<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Twig\Environment;

class JsonController extends AbstractController
{
    /**
     * @var Environment|null
     */
    protected $twig;

    /**
     * Setter injection for Twig Environment.
     * Used instead of constructor injection to preserve child class compatibility.
     */
    public function setTwig(Environment $twig): void
    {
        $this->twig = $twig;
    }

    /**
     * Adds flashes stored in session (by addFlash() method) to the JsonResponse.
     *
     * @param mixed[] $responseData
     * @param int     $statusCode HTTP status code (default: 200)
     */
    protected function renderJson(array $responseData = [], int $statusCode = 200): JsonResponse
    {
        // Use injected Twig instead of AbstractController::renderView()
        // to avoid LogicException when TwigBundle is not in container
        $responseData['flashes'] = $this->twig->render('@MauticCore/Notification/flash_messages.html.twig');

        return new JsonResponse($responseData, $statusCode);
    }
}
