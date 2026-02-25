<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Controller\GrapesJsApi;

use Mautic\EmailBundle\EmailEvents;
use Mautic\EmailBundle\Entity\Email;
use Mautic\EmailBundle\Event\EmailSendEvent;
use Mautic\LeadBundle\Model\LeadModel;
use MauticPlugin\CustomObjectsBundle\Provider\CustomObjectPermissionProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Subscriber-specific preview: render email content with a specific contact's data.
 *
 * Enables marketers to see "what will this email look like for John Smith?"
 * with real Custom Object data rendered.
 *
 * Also provides error-detecting preview — identifies unresolved tokens and
 * returns them as errors that can block sending.
 */
class SubscriberPreviewController extends AbstractController
{
    private RequestStack $requestStack;
    private LeadModel $leadModel;
    private EventDispatcherInterface $dispatcher;
    private CustomObjectPermissionProvider $permissionProvider;

    public function __construct(
        RequestStack $requestStack,
        LeadModel $leadModel,
        EventDispatcherInterface $dispatcher,
        CustomObjectPermissionProvider $permissionProvider
    ) {
        $this->requestStack = $requestStack;
        $this->leadModel = $leadModel;
        $this->dispatcher = $dispatcher;
        $this->permissionProvider = $permissionProvider;
    }

    /**
     * POST /s/custom-objects/grapesjs-api/preview-subscriber.json
     *
     * Body: { "contactId": 123, "html": "<p>{custom-object=products:name}</p>" }
     * Returns: { "html": "<p>Laptop Pro, Wireless Mouse</p>", "errors": [], "tokens_resolved": 3 }
     */
    public function previewAction(): JsonResponse
    {
        try {
            $this->permissionProvider->canViewAtAll();
        } catch (\Throwable $e) {
            return new JsonResponse(['error' => 'Permission denied'], 403);
        }

        $request = $this->requestStack->getCurrentRequest();
        if (null === $request) {
            return new JsonResponse(['error' => 'No request'], 400);
        }

        $data = json_decode($request->getContent(), true);
        if (!$data) {
            $data = $request->request->all();
        }

        $contactId = (int) ($data['contactId'] ?? $data['contact_id'] ?? 0);
        $html = $data['html'] ?? '';

        if (0 === $contactId) {
            return new JsonResponse(['error' => 'contactId is required'], 400);
        }

        if (empty($html)) {
            return new JsonResponse(['error' => 'html is required'], 400);
        }

        // Fetch contact data
        $contact = $this->leadModel->getEntity($contactId);
        if (null === $contact) {
            return new JsonResponse(['error' => 'Contact not found'], 404);
        }

        $contactData = $contact->getProfileFields();
        $contactData['id'] = $contactId;

        // Count tokens before rendering
        $tokenPatterns = [
            '{custom-object=',
            '{custom-object-if=',
            '{custom-object-repeat=',
            '{foreach custom-object=',
            '{external-content',
            '{connected-content',
            '{data-feed=',
        ];
        $totalTokensBefore = 0;
        foreach ($tokenPatterns as $pattern) {
            $totalTokensBefore += substr_count($html, $pattern);
        }

        // Simulate email send to trigger all token subscribers
        $email = new Email();
        $email->setEmailType('template');
        $email->setSubject('Preview');
        $email->setCustomHtml($html);

        $event = new EmailSendEvent(
            null,
            [
                'content' => $html,
                'email' => $email,
                'lead' => $contactData,
                'source' => ['preview', 0],
                'tokens' => [],
            ]
        );

        $this->dispatcher->dispatch($event, EmailEvents::EMAIL_ON_SEND);

        $renderedContent = $event->getContent();
        $tokens = $event->getTokens();
        if (!empty($tokens)) {
            $renderedContent = str_replace(array_keys($tokens), array_values($tokens), $renderedContent);
        }

        // Detect unresolved tokens (errors)
        $errors = [];
        foreach ($tokenPatterns as $pattern) {
            if (preg_match_all('#' . preg_quote($pattern, '#') . '[^}]*\}#', $renderedContent, $matches)) {
                foreach ($matches[0] as $unresolvedToken) {
                    $errors[] = [
                        'type' => 'unresolved_token',
                        'token' => $unresolvedToken,
                        'message' => 'Token was not resolved. Check that the object alias and field names are correct.',
                    ];
                }
            }
        }

        // Check for unclosed blocks
        $blockPatterns = [
            '{custom-object-if=' => '{/custom-object-if=',
            '{custom-object-repeat=' => '{/custom-object-repeat=',
            '{foreach ' => '{/foreach}',
        ];
        foreach ($blockPatterns as $open => $close) {
            $openCount = substr_count($renderedContent, $open);
            $closeCount = substr_count($renderedContent, $close);
            if ($openCount !== $closeCount) {
                $errors[] = [
                    'type' => 'unclosed_block',
                    'message' => "Mismatched block: {$openCount} opening vs {$closeCount} closing tags for '{$open}'",
                ];
            }
        }

        // Count resolved tokens
        $tokensResolved = $totalTokensBefore;
        foreach ($tokenPatterns as $pattern) {
            $tokensResolved -= substr_count($renderedContent, $pattern);
        }

        // Determine if errors are severe enough to block sending
        $criticalErrors = array_filter($errors, fn ($e) => in_array($e['type'], ['unresolved_token', 'unclosed_block'], true));
        $sendBlocked = !empty($criticalErrors);

        return new JsonResponse([
            'html' => $renderedContent,
            'errors' => $errors,
            'tokens_resolved' => max(0, $tokensResolved),
            'tokens_total' => $totalTokensBefore,
            'has_errors' => !empty($errors),
            'send_blocked' => $sendBlocked,
            'send_blocked_reason' => $sendBlocked
                ? sprintf('%d critical error(s): unresolved tokens or unclosed blocks will cause broken emails', count($criticalErrors))
                : null,
            'contact' => [
                'id' => $contactId,
                'name' => ($contactData['firstname'] ?? '') . ' ' . ($contactData['lastname'] ?? ''),
                'email' => $contactData['email'] ?? '',
            ],
        ]);
    }

    /**
     * POST /s/custom-objects/grapesjs-api/validate-email.json
     *
     * Validates all tokens in the email without rendering (faster, no data lookup).
     * Returns list of issues that would prevent successful rendering.
     *
     * Body: { "html": "<p>{custom-object=products:name}</p>" }
     */
    public function validateEmailAction(): JsonResponse
    {
        try {
            $this->permissionProvider->canViewAtAll();
        } catch (\Throwable $e) {
            return new JsonResponse(['error' => 'Permission denied'], 403);
        }

        $request = $this->requestStack->getCurrentRequest();
        if (null === $request) {
            return new JsonResponse(['error' => 'No request'], 400);
        }

        $data = json_decode($request->getContent(), true);
        if (!$data) {
            $data = $request->request->all();
        }

        $html = $data['html'] ?? '';
        if (empty($html)) {
            return new JsonResponse(['error' => 'html is required'], 400);
        }

        $warnings = [];
        $errors = [];
        $info = [];

        // Check 1: Validate custom-object token syntax
        if (preg_match_all('#\{custom-object=([^}]+)\}#', $html, $matches)) {
            foreach ($matches[1] as $tokenBody) {
                $parts = explode('|', $tokenBody);
                $aliasPart = trim($parts[0]);

                if (!str_contains($aliasPart, ':')) {
                    $errors[] = [
                        'type' => 'syntax_error',
                        'token' => '{custom-object=' . $tokenBody . '}',
                        'message' => 'Missing field specification. Expected format: ALIAS:FIELD1,FIELD2',
                    ];
                }
            }
            $info[] = count($matches[0]) . ' custom-object token(s) found';
        }

        // Check 2: Validate repeat blocks are closed
        if (preg_match_all('#\{custom-object-repeat=([a-zA-Z0-9_-]+)#', $html, $openMatches)) {
            foreach ($openMatches[1] as $alias) {
                if (!str_contains($html, '{/custom-object-repeat=' . $alias . '}')) {
                    $errors[] = [
                        'type' => 'unclosed_block',
                        'message' => "Content Repeat block for '{$alias}' is not closed. Add {/custom-object-repeat={$alias}}",
                    ];
                }
            }
            $info[] = count($openMatches[0]) . ' repeat block(s) found';
        }

        // Check 3: Validate foreach blocks are closed
        $foreachOpens = substr_count($html, '{foreach ');
        $foreachCloses = substr_count($html, '{/foreach}');
        if ($foreachOpens !== $foreachCloses) {
            $errors[] = [
                'type' => 'unclosed_block',
                'message' => "Mismatched foreach blocks: {$foreachOpens} opening, {$foreachCloses} closing",
            ];
        }
        if ($foreachOpens > 0) {
            $info[] = $foreachOpens . ' foreach loop(s) found';
        }

        // Check 4: Validate conditional blocks are closed
        if (preg_match_all('#\{custom-object-if=([a-zA-Z0-9_-]+):#', $html, $condMatches)) {
            foreach ($condMatches[1] as $alias) {
                if (!str_contains($html, '{/custom-object-if=' . $alias . '}')) {
                    $errors[] = [
                        'type' => 'unclosed_block',
                        'message' => "Conditional block for '{$alias}' is not closed",
                    ];
                }
            }
        }

        // Check 5: Warn about external content/connected content
        $externalCount = substr_count($html, '{external-content');
        $connectedCount = substr_count($html, '{connected-content');
        if ($externalCount > 5) {
            $warnings[] = [
                'type' => 'performance',
                'message' => "Email contains {$externalCount} external content tokens. Maximum recommended is 5.",
            ];
        }
        if ($connectedCount > 3) {
            $warnings[] = [
                'type' => 'performance',
                'message' => "Email contains {$connectedCount} connected content tokens. Maximum allowed is 3.",
            ];
        }

        // Check 6: Validate data-feed syntax
        if (preg_match_all('#\{data-feed=([^}]+)\}#', $html, $dfMatches)) {
            foreach ($dfMatches[1] as $tokenBody) {
                $parts = explode('|', $tokenBody);
                $aliasPart = trim($parts[0]);
                if (!str_contains($aliasPart, ':')) {
                    $errors[] = [
                        'type' => 'syntax_error',
                        'token' => '{data-feed=' . $tokenBody . '}',
                        'message' => 'Missing field specification. Expected format: ALIAS:FIELD1,FIELD2',
                    ];
                }
            }
            $info[] = count($dfMatches[0]) . ' data-feed token(s) found';
        }

        $canSend = empty($errors);

        return new JsonResponse([
            'valid' => $canSend,
            'can_send' => $canSend,
            'errors' => $errors,
            'warnings' => $warnings,
            'info' => $info,
        ]);
    }
}
