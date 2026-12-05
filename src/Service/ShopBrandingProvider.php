<?php

namespace App\Service;

use App\Entity\HomepageSetting;
use App\Repository\HeaderSettingRepository;
use App\Repository\HomepageSettingRepository;
use App\Repository\LocaleRepository;
use App\Repository\SiteRepository;
use Symfony\Component\HttpFoundation\RequestStack;

final class ShopBrandingProvider
{
    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly SiteRepository $siteRepository,
        private readonly LocaleRepository $localeRepository,
        private readonly HeaderSettingRepository $headerSettingRepository,
        private readonly HomepageSettingRepository $homepageSettingRepository,
        private readonly HomepageTemplateProvider $homepageTemplateProvider,
    ) {
    }

    /**
     * @return array{template: string, logo: ?string, favicon: ?string}
     */
    public function getForCurrentRequest(): array
    {
        $template = $this->homepageTemplateProvider->getForCurrentRequest();
        $header = $this->resolveHeaderSetting();
        $homeSetting = $this->resolveHomepageSetting();

        $logo = $header?->getLogo();
        $favicon = $header?->getFavicon();

        if ($template === HomepageSetting::TEMPLATE_2) {
            $logo = $homeSetting?->getLogoTemplate2() ?: $logo;
            $favicon = $homeSetting?->getFaviconTemplate2() ?: $favicon;
        }

        return [
            'template' => $template,
            'logo' => $logo,
            'favicon' => $favicon,
        ];
    }

    public function getLogoFilename(): ?string
    {
        return $this->getForCurrentRequest()['logo'];
    }

    public function getFaviconFilename(): ?string
    {
        return $this->getForCurrentRequest()['favicon'];
    }

    private function resolveHeaderSetting(): ?\App\Entity\HeaderSetting
    {
        $request = $this->requestStack->getCurrentRequest();
        if ($request === null) {
            return null;
        }

        $site = $this->siteRepository->findOneBy(['domain' => $request->getHost()]);
        if ($site === null || $site->getId() === null) {
            return null;
        }

        $locale = $this->localeRepository->findOneBy(['code' => $request->getLocale()]);
        $localeId = $locale?->getId();
        if ($localeId === null) {
            return null;
        }

        return $this->headerSettingRepository->findOneBySiteAndLocale($site->getId(), $localeId);
    }

    private function resolveHomepageSetting(): ?HomepageSetting
    {
        $request = $this->requestStack->getCurrentRequest();
        if ($request === null) {
            return null;
        }

        $site = $this->siteRepository->findOneBy(['domain' => $request->getHost()]);
        $locale = $this->localeRepository->findOneBy(['code' => $request->getLocale()]);
        if ($site === null || $locale === null) {
            return null;
        }

        return $this->homepageSettingRepository->findOneBySiteAndLocale($site, $locale);
    }
}
