<?php

namespace App\Twig;

use App\Service\HomepageTemplateProvider;
use App\Service\ShopBrandingProvider;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class HomepageTemplateExtension extends AbstractExtension
{
    public function __construct(
        private readonly HomepageTemplateProvider $homepageTemplateProvider,
        private readonly ShopBrandingProvider $shopBrandingProvider,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('home_template', [$this, 'getHomeTemplate']),
            new TwigFunction('shop_logo', [$this, 'getShopLogo']),
            new TwigFunction('shop_favicon', [$this, 'getShopFavicon']),
        ];
    }

    public function getHomeTemplate(): string
    {
        return $this->homepageTemplateProvider->getForCurrentRequest();
    }

    public function getShopLogo(): ?string
    {
        return $this->shopBrandingProvider->getLogoFilename();
    }

    public function getShopFavicon(): ?string
    {
        return $this->shopBrandingProvider->getFaviconFilename();
    }
}
