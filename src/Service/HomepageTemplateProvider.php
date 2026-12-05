<?php

namespace App\Service;

use App\Entity\HomepageSetting;
use App\Repository\HomepageSettingRepository;
use App\Repository\LocaleRepository;
use App\Repository\SiteRepository;
use Symfony\Component\HttpFoundation\RequestStack;

final class HomepageTemplateProvider
{
    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly SiteRepository $siteRepository,
        private readonly LocaleRepository $localeRepository,
        private readonly HomepageSettingRepository $homepageSettingRepository,
    ) {
    }

    public function getForCurrentRequest(): string
    {
        $request = $this->requestStack->getCurrentRequest();
        if ($request === null) {
            return HomepageSetting::DEFAULT_TEMPLATE;
        }

        $site = $this->siteRepository->findOneBy(['domain' => $request->getHost()]);
        $locale = $this->localeRepository->findOneBy(['code' => $request->getLocale()]);
        if ($site === null || $locale === null) {
            return HomepageSetting::DEFAULT_TEMPLATE;
        }

        $homeSetting = $this->homepageSettingRepository->findOneBySiteAndLocale($site, $locale);

        return $homeSetting?->getTemplate() ?? HomepageSetting::DEFAULT_TEMPLATE;
    }
}
