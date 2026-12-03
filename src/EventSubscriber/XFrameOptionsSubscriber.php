<?php

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Sends X-Frame-Options: SAMEORIGIN to mitigate clickjacking.
 *
 * Complements CSP frame-ancestors 'self'. Controllers that already set
 * X-Frame-Options (e.g. mailbox HTML iframes) are left unchanged.
 */
final class XFrameOptionsSubscriber implements EventSubscriberInterface
{
    private const HEADER = 'X-Frame-Options';

    private const VALUE = 'SAMEORIGIN';

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::RESPONSE => ['onKernelResponse', -80]];
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $response = $event->getResponse();

        if (!$this->isHtmlResponse($request, $response)) {
            return;
        }

        if ($response->headers->has(self::HEADER)) {
            return;
        }

        $response->headers->set(self::HEADER, self::VALUE);
    }

    private function isHtmlResponse(Request $request, Response $response): bool
    {
        $contentType = (string) $response->headers->get('Content-Type', '');
        if ($contentType !== '' && !str_contains($contentType, 'text/html')) {
            return false;
        }

        if ($contentType === '' && !$request->isMethodSafe()) {
            return false;
        }

        return true;
    }
}
