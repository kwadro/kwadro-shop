<?php

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Sends Strict-Transport-Security on HTTPS responses so browsers refuse plain HTTP.
 *
 * max-age=1 year; includeSubDomains. Preload is omitted on purpose (irreversible
 * chrome preload list) — enable later only after HTTPS is confirmed on all hosts.
 */
final class HstsSubscriber implements EventSubscriberInterface
{
    private const HEADER = 'Strict-Transport-Security';

    private const VALUE = 'max-age=31536000; includeSubDomains';

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::RESPONSE => ['onKernelResponse', -90]];
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        if (!$this->isHttps($request)) {
            return;
        }

        $response = $event->getResponse();
        if ($response->headers->has(self::HEADER)) {
            return;
        }

        $response->headers->set(self::HEADER, self::VALUE);
    }

    private function isHttps(Request $request): bool
    {
        if ($request->isSecure()) {
            return true;
        }

        // Behind TLS-terminating proxies / CDN when trusted_proxies is not set yet.
        $forwarded = strtolower((string) $request->headers->get('X-Forwarded-Proto', ''));

        return $forwarded === 'https' || str_starts_with($forwarded, 'https,');
    }
}
