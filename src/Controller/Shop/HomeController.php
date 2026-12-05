<?php

namespace App\Controller\Shop;

use App\Entity\Category;
use App\Entity\HomepageHeroSlide;
use App\Entity\HomepageSetting;
use App\Entity\Site;
use App\Repository\BlogArticleRepository;
use App\Repository\CategoryRepository;
use App\Repository\HomepageSettingRepository;
use App\Repository\LocaleRepository;
use App\Repository\SiteRepository;
use App\Routing\ShopRoutes;
use App\Service\Menu\ShopMegaMenuBuilder;
use App\Service\ProductCatalog;
use Doctrine\Common\Collections\Collection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class HomeController extends AbstractController
{
    public function __construct(
        private readonly ProductCatalog $productCatalog,
        private readonly CategoryRepository $categoryRepository,
        private readonly BlogArticleRepository $blogArticleRepository,
        private readonly SiteRepository $siteRepository,
        private readonly LocaleRepository $localeRepository,
        private readonly HomepageSettingRepository $homepageSettingRepository,
        private readonly ShopMegaMenuBuilder $megaMenuBuilder,
    ) {
    }

    #[Route(
        [
            'ua' => '/',
            'en' => '/en',
        ],
        name: 'shop_home',
        priority: 30,
    )]
    #[Route(
        [
            'en' => '/en/',
        ],
        name: 'shop_home_trailing_slash',
        priority: 20,
    )]
    public function index(string $_locale, Request $request): Response
    {
        return $this->renderHome($request, $_locale);
    }

    #[Route('/{_locale}/admser', name: 'shop_admser', requirements: ['_locale' => ShopRoutes::LOCALE_REQUIREMENTS])]
    public function admser(string $_locale, Request $request): Response
    {
        $response = $this->renderHome($request, $_locale, showTopbar: true, blockSearchEngines: true);
        $response->headers->set('X-Robots-Tag', self::SEARCH_ENGINE_BLOCK_DIRECTIVE);

        return $response;
    }

    private function renderHome(
        Request $request,
        string $localeCode,
        bool $showTopbar = false,
        bool $blockSearchEngines = false,
    ): Response {
        $site = $this->siteRepository->findOneBy(['domain' => $request->getHost()]);
        $locale = $this->localeRepository->findOneBy(['code' => $localeCode]);
        $homeSetting = $site !== null && $locale !== null
            ? $this->homepageSettingRepository->findOneBySiteAndLocale($site, $locale)
            : null;

        $subtreeCounts = $this->categoryRepository->countEnabledProductsInSubtreeGroupedByCategoryId();
        $menu = $this->megaMenuBuilder->buildForHost($request->getHost(), $localeCode);
        $autoCategories = $this->mapMenuCategories($menu, $subtreeCounts);
        $categories = $this->resolveHomepageCategories($homeSetting, $autoCategories, $subtreeCounts);
        $categoriesPerRow = $homeSetting?->getCategoriesPerRow() ?? HomepageSetting::DEFAULT_CATEGORIES_PER_ROW;
        $primaryCategory = $categories[0] ?? $autoCategories[0] ?? null;

        $productsSliderMin = $homeSetting?->getProductsLimit() ?? HomepageSetting::DEFAULT_PRODUCTS_LIMIT;
        $products = [];
        if ($homeSetting === null || $homeSetting->isProductsEnabled()) {
            $products = $this->resolveHomepageProducts($homeSetting, $productsSliderMin);
        }

        $articles = [];
        if ($site !== null && $locale !== null && ($homeSetting === null || $homeSetting->isArticlesEnabled())) {
            $articles = $this->blogArticleRepository->findLatestPublished(
                $site,
                $locale,
                $homeSetting?->getArticlesLimit() ?? HomepageSetting::DEFAULT_ARTICLES_LIMIT,
                $this->manualSelectionIds($homeSetting?->getArticlesSource(), $homeSetting?->getArticles()),
            );
        }

        $heroSlides = $this->resolveHeroSlides($homeSetting);
        $featuredDeals = $this->resolveFeaturedDeals($homeSetting, $products);

        return $this->render('shop/home/index.html.twig', [
            'homeTemplate' => $homeSetting?->getTemplate() ?? HomepageSetting::DEFAULT_TEMPLATE,
            'heroSlides' => $heroSlides,
            'categories' => $categories,
            'categoriesPerRow' => $categoriesPerRow,
            'primaryCategory' => $primaryCategory,
            'products' => $products,
            'featuredDeals' => $featuredDeals,
            'productsSliderMin' => $productsSliderMin,
            'articles' => $articles,
            'sliderAutoplay' => [
                'hero' => $homeSetting?->isHeroSliderAutoplay() ?? false,
                'heroInterval' => $homeSetting?->getHeroSliderIntervalMs() ?? HomepageSetting::DEFAULT_SLIDER_INTERVAL_MS,
                'categories' => $homeSetting?->isCategoriesSliderAutoplay() ?? false,
                'categoriesInterval' => $homeSetting?->getCategoriesSliderIntervalMs() ?? HomepageSetting::DEFAULT_SLIDER_INTERVAL_MS,
                'products' => $homeSetting?->isProductsSliderAutoplay() ?? false,
                'productsInterval' => $homeSetting?->getProductsSliderIntervalMs() ?? HomepageSetting::DEFAULT_SLIDER_INTERVAL_MS,
            ],
            'homeBlocks' => [
                'categories_top_title' => $homeSetting?->getCategoriesTopTitle(),
                'categories_title' => $homeSetting?->getCategoriesTitle(),
                'categories_sub_title' => $homeSetting?->getCategoriesSubTitle(),
                'products_top_title' => $homeSetting?->getProductsTopTitle(),
                'products_title' => $homeSetting?->getProductsTitle(),
                'products_lead' => $homeSetting?->getProductsLead(),
                'articles_top_title' => $homeSetting?->getArticlesTopTitle(),
                'articles_title' => $homeSetting?->getArticlesTitle(),
                'articles_lead' => $homeSetting?->getArticlesLead(),
            ],
            'contactCta' => $this->resolveContactCta($homeSetting, $site),
            'show_topbar' => $showTopbar,
            'block_search_engines' => $blockSearchEngines,
        ]);
    }

    /**
     * @return array{
     *     enabled: bool,
     *     eyebrow: ?string,
     *     title: ?string,
     *     lead: ?string,
     *     badges: list<string>,
     *     phoneLabel: ?string,
     *     phone: ?string,
     *     phoneHref: ?string,
     *     email: ?string,
     *     links: list<array{label: string, url: string}>,
     *     note: ?string
     * }
     */
    private function resolveContactCta(?HomepageSetting $homeSetting, ?Site $site): array
    {
        $enabled = $homeSetting === null || $homeSetting->isContactCtaEnabled();
        $phone = $homeSetting?->getContactCtaPhone();
        $email = $homeSetting?->getContactCtaEmail() ?? $site?->getAdminEmail();

        $badges = array_values(array_filter([
            $homeSetting?->getContactCtaBadge1(),
            $homeSetting?->getContactCtaBadge2(),
            $homeSetting?->getContactCtaBadge3(),
        ], static fn (?string $value): bool => $value !== null && $value !== ''));

        $links = [];
        foreach ([
            [$homeSetting?->getContactCtaLink1Label(), $homeSetting?->getContactCtaLink1Url()],
            [$homeSetting?->getContactCtaLink2Label(), $homeSetting?->getContactCtaLink2Url()],
            [$homeSetting?->getContactCtaLink3Label(), $homeSetting?->getContactCtaLink3Url()],
        ] as [$label, $url]) {
            if ($label === null || $label === '' || $url === null || $url === '') {
                continue;
            }
            $links[] = ['label' => $label, 'url' => $url];
        }

        return [
            'enabled' => $enabled,
            'eyebrow' => $homeSetting?->getContactCtaEyebrow(),
            'title' => $homeSetting?->getContactCtaTitle(),
            'lead' => $homeSetting?->getContactCtaLead(),
            'badges' => $badges,
            'phoneLabel' => $homeSetting?->getContactCtaPhoneLabel(),
            'phone' => $phone,
            'phoneHref' => $this->formatContactPhoneHref($phone),
            'email' => $email,
            'links' => $links,
            'note' => $homeSetting?->getContactCtaNote(),
        ];
    }

    private function formatContactPhoneHref(?string $phone): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '380')) {
            return 'tel:+'.$digits;
        }

        if (str_starts_with($digits, '0')) {
            return 'tel:+38'.$digits;
        }

        return 'tel:+'.$digits;
    }

    /**
     * @return list<array{
     *     brand: ?string,
     *     title: ?string,
     *     lead: ?string,
     *     image: ?string,
     *     imagePosition: int,
     *     primaryCtaLabel: ?string,
     *     primaryCtaUrl: ?string,
     *     secondaryCtaLabel: ?string,
     *     secondaryCtaUrl: ?string,
     *     isDefault: bool
     * }>
     */
    private function resolveHeroSlides(?HomepageSetting $homeSetting): array
    {
        if ($homeSetting !== null && !$homeSetting->isHeroEnabled()) {
            return [];
        }

        $slides = [];
        if ($homeSetting !== null) {
            foreach ($homeSetting->getHeroSlides() as $slide) {
                if (!$slide instanceof HomepageHeroSlide || !$slide->isEnabled()) {
                    continue;
                }
                $slides[] = [
                    'brand' => $slide->getBrand(),
                    'title' => $slide->getTitle(),
                    'lead' => $slide->getLead(),
                    'image' => $slide->getImage(),
                    'imagePosition' => $slide->getImagePosition(),
                    'primaryCtaLabel' => $slide->getPrimaryCtaLabel(),
                    'primaryCtaUrl' => $slide->getPrimaryCtaUrl(),
                    'secondaryCtaLabel' => $slide->getSecondaryCtaLabel(),
                    'secondaryCtaUrl' => $slide->getSecondaryCtaUrl(),
                    'isDefault' => false,
                ];
            }
        }

        if ($slides !== []) {
            return $slides;
        }

        // No configured slides: keep the previous single default hero.
        return [[
            'brand' => null,
            'title' => null,
            'lead' => null,
            'image' => null,
            'imagePosition' => HomepageHeroSlide::DEFAULT_IMAGE_POSITION,
            'primaryCtaLabel' => null,
            'primaryCtaUrl' => null,
            'secondaryCtaLabel' => null,
            'secondaryCtaUrl' => null,
            'isDefault' => true,
        ]];
    }

    /**
     * @param list<array{id: int, name: string, slug: string, og_image?: ?string, children?: list}> $menu
     * @param array<int, int> $subtreeCounts
     *
     * @return list<array{id: int, name: string, slug: string, ogImage: ?string, productCount: int, childrenCount: int}>
     */
    private function mapMenuCategories(array $menu, array $subtreeCounts): array
    {
        $categories = [];
        foreach ($menu as $item) {
            $id = (int) ($item['id'] ?? 0);
            $categories[] = [
                'id' => $id,
                'name' => (string) $item['name'],
                'slug' => (string) $item['slug'],
                'ogImage' => $item['og_image'] ?? null,
                'productCount' => $subtreeCounts[$id] ?? 0,
                'childrenCount' => \count($item['children'] ?? []),
            ];
        }

        return $categories;
    }

    /**
     * @param list<array{id: int, name: string, slug: string, ogImage: ?string, productCount: int, childrenCount: int}> $autoCategories
     * @param array<int, int> $subtreeCounts
     *
     * @return list<array{id: int, name: string, slug: string, ogImage: ?string, productCount: int, childrenCount: int}>
     */
    private function resolveHomepageCategories(
        ?HomepageSetting $homeSetting,
        array $autoCategories,
        array $subtreeCounts,
    ): array {
        if ($homeSetting !== null && !$homeSetting->isCategoriesEnabled()) {
            return [];
        }

        if ($homeSetting?->getCategoriesSource() !== HomepageSetting::SOURCE_MANUAL) {
            return $autoCategories;
        }

        $ordered = [];
        foreach ($homeSetting->getCategoryItems() as $item) {
            if (!$item->isEnabled()) {
                continue;
            }
            $category = $item->getCategory();
            if (!$category instanceof Category || !$category->isEnabled() || $category->isDefault()) {
                continue;
            }
            $id = $category->getId();
            if ($id === null) {
                continue;
            }
            $childrenCount = 0;
            foreach ($category->getChildren() as $child) {
                if ($child->isEnabled()) {
                    ++$childrenCount;
                }
            }
            $ordered[] = [
                'id' => $id,
                'name' => $category->getName(),
                'slug' => $category->getSlug(),
                'ogImage' => $category->getOgImage(),
                'productCount' => $subtreeCounts[$id] ?? 0,
                'childrenCount' => $childrenCount,
            ];
        }

        // Empty manual list falls back to auto (same as products/articles).
        return $ordered !== [] ? $ordered : $autoCategories;
    }

    /**
     * Top products always lead; remaining come from manual selection or latest.
     *
     * @return list<array<string, mixed>>
     */
    /**
     * Template 2 pink band: up to two selected products with optional custom images.
     *
     * @param list<array<string, mixed>> $fallbackProducts
     *
     * @return list<array{product: array<string, mixed>, customImage: ?string, customImageMobile: ?string}>
     */
    private function resolveFeaturedDeals(?HomepageSetting $homeSetting, array $fallbackProducts): array
    {
        $images = [
            $homeSetting?->getFeaturedImage1(),
            $homeSetting?->getFeaturedImage2(),
        ];
        $mobileImages = [
            $homeSetting?->getFeaturedImage1Mobile(),
            $homeSetting?->getFeaturedImage2Mobile(),
        ];
        $featuredIds = $homeSetting?->getFeaturedProductIds() ?? [];
        $byId = [];

        if ($featuredIds !== []) {
            foreach ($this->productCatalog->getHomepageProducts(\count($featuredIds), $featuredIds) as $product) {
                $id = (int) ($product['id'] ?? 0);
                if ($id > 0) {
                    $byId[$id] = $product;
                }
            }
        }

        $deals = [];
        foreach ($featuredIds as $index => $id) {
            if (!isset($byId[$id])) {
                continue;
            }
            $deals[] = [
                'product' => $byId[$id],
                'customImage' => $images[$index] ?? null,
                'customImageMobile' => $mobileImages[$index] ?? null,
            ];
        }

        if ($deals !== []) {
            return $deals;
        }

        // Fallback: first two products from the products block.
        foreach (\array_slice($fallbackProducts, 0, 2) as $index => $product) {
            $deals[] = [
                'product' => $product,
                'customImage' => $images[$index] ?? null,
                'customImageMobile' => $mobileImages[$index] ?? null,
            ];
        }

        return $deals;
    }

    private function resolveHomepageProducts(?HomepageSetting $homeSetting, int $limit): array
    {
        $topIds = $homeSetting?->getTopProductIds() ?? [];
        $topProducts = $topIds !== []
            ? $this->productCatalog->getHomepageProducts(\count($topIds), $topIds)
            : [];
        $topIdSet = [];
        foreach ($topProducts as $product) {
            $id = (int) ($product['id'] ?? 0);
            if ($id > 0) {
                $topIdSet[$id] = true;
            }
        }

        $manualIds = $this->manualSelectionIds($homeSetting?->getProductsSource(), $homeSetting?->getProducts());
        $isManual = $manualIds !== null;
        if ($isManual) {
            $manualIds = array_values(array_filter(
                $manualIds,
                static fn (int $id): bool => !isset($topIdSet[$id]),
            ));
        }

        $restLimit = max(0, $limit - \count($topProducts));
        $rest = [];
        if ($isManual) {
            if ($manualIds !== []) {
                $rest = $this->productCatalog->getHomepageProducts(\count($manualIds), $manualIds);
            }
        } elseif ($restLimit > 0) {
            // Over-fetch so excluded top products do not shrink the visible list.
            $fetchLimit = $restLimit + \count($topIdSet);
            $rest = $this->productCatalog->getHomepageProducts(max(1, $fetchLimit));
            $rest = array_values(array_filter(
                $rest,
                static fn (array $product): bool => !isset($topIdSet[(int) ($product['id'] ?? 0)]),
            ));
            $rest = \array_slice($rest, 0, $restLimit);
        }

        return array_merge($topProducts, $rest);
    }

    /**
     * Manual source with an empty selection falls back to the latest items.
     *
     * @param Collection<int, object>|null $selected
     *
     * @return list<int>|null
     */
    private function manualSelectionIds(?string $source, ?Collection $selected): ?array
    {
        if ($source !== HomepageSetting::SOURCE_MANUAL || $selected === null || $selected->isEmpty()) {
            return null;
        }

        return array_values(array_filter(
            $selected->map(static fn (object $item): ?int => $item->getId())->toArray(),
            static fn (?int $id): bool => $id !== null,
        ));
    }

    private const SEARCH_ENGINE_BLOCK_DIRECTIVE = 'noindex, nofollow, noarchive, nosnippet';
}
