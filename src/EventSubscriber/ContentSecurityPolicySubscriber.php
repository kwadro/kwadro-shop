<?php

namespace App\EventSubscriber;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Sends Content-Security-Policy on HTML responses.
 *
 * Phase 1: enforce with 'unsafe-inline' for script/style so GTM, Meta Pixel and
 * existing inline blocks keep working. Tighten to nonces in a later pass.
 */
final class ContentSecurityPolicySubscriber implements EventSubscriberInterface
{
    public function __construct(
        #[Autowire('%env(bool:default:csp_enabled_default:CSP_ENABLED)%')]
        private readonly bool $enabled = true,
        #[Autowire('%env(bool:default:csp_report_only_default:CSP_REPORT_ONLY)%')]
        private readonly bool $reportOnly = false,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::RESPONSE => ['onKernelResponse', -85]];
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$this->enabled || !$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $response = $event->getResponse();

        if (!$this->isHtmlResponse($request, $response)) {
            return;
        }

        // Controllers that already set a page-specific CSP (e.g. mailbox HTML iframe).
        if ($response->headers->has('Content-Security-Policy')
            || $response->headers->has('Content-Security-Policy-Report-Only')
        ) {
            return;
        }

        $headerName = $this->reportOnly
            ? 'Content-Security-Policy-Report-Only'
            : 'Content-Security-Policy';

        $response->headers->set($headerName, $this->buildPolicy($request));
    }

    private function buildPolicy(Request $request): string
    {
        $isAdmin = $this->isAdminRequest($request);

        $scriptSrc = [
            "'self'",
            "'unsafe-inline'",
            'https://connect.facebook.net',
            'https://www.facebook.com',
            'https://www.googletagmanager.com',
            'https://www.google-analytics.com',
            'https://pay.google.com',
            'https://static.liqpay.ua',
            'https://cdn.jsdelivr.net',
        ];

        $styleSrc = [
            "'self'",
            "'unsafe-inline'",
            'https://fonts.googleapis.com',
            'https://cdn.jsdelivr.net',
        ];

        $fontSrc = [
            "'self'",
            'data:',
            'https://fonts.gstatic.com',
            'https://cdn.jsdelivr.net',
        ];

        $imgSrc = [
            "'self'",
            'data:',
            'blob:',
            'https:',
        ];

        $connectSrc = [
            "'self'",
            'https://connect.facebook.net',
            'https://www.facebook.com',
            'https://graph.facebook.com',
            'https://www.googletagmanager.com',
            'https://www.google-analytics.com',
            'https://region1.google-analytics.com',
            'https://stats.g.doubleclick.net',
            // Payment Request / Google Pay manifests (LiqPay checkout).
            'https://www.google.com',
            'https://pay.google.com',
            'https://google.com',
            'https://apple.com',
            'https://www.apple.com',
            'https://api.novaposhta.ua',
            'https://static.liqpay.ua',
            'https://www.liqpay.ua',
            'https://api.monobank.ua',
        ];

        $frameSrc = [
            "'self'",
            'https://www.googletagmanager.com',
            'https://www.facebook.com',
            'https://pay.google.com',
            'https://www.google.com',
            'https://static.liqpay.ua',
            'https://www.liqpay.ua',
        ];

        if ($isAdmin) {
            // EasyAdmin / Jodit / Flatpickr / Chart.js via jsDelivr + Google Fonts.
            $scriptSrc[] = "'unsafe-eval'"; // EasyAdmin / some admin widgets still need it.
        }

        // Intentionally omit form-action: Chrome also enforces it on post-submit redirects
        // (Monobank/LiqPay pay URLs) and reports the original form URL, which blocks checkout.
        $directives = [
            "default-src 'self'",
            "base-uri 'self'",
            "object-src 'none'",
            "frame-ancestors 'self'",
            'script-src '.implode(' ', array_unique($scriptSrc)),
            'style-src '.implode(' ', array_unique($styleSrc)),
            'img-src '.implode(' ', array_unique($imgSrc)),
            'font-src '.implode(' ', array_unique($fontSrc)),
            'connect-src '.implode(' ', array_unique($connectSrc)),
            'frame-src '.implode(' ', array_unique($frameSrc)),
            "worker-src 'self' blob:",
            "media-src 'self' data: blob:",
            "manifest-src 'self'",
        ];

        return implode('; ', $directives);
    }

    private function isAdminRequest(Request $request): bool
    {
        $path = $request->getPathInfo();

        return str_contains($path, '/admin');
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
