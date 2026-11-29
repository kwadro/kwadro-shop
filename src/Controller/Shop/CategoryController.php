<?php

namespace App\Controller\Shop;

use App\Entity\Category;
use App\Repository\CategoryRepository;
use App\Routing\ShopRoutes;
use App\Service\ProductListingService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\EventListener\ValidateRequestListener;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

class CategoryController extends AbstractController
{
    public function __construct(
        private readonly CategoryRepository $categoryRepository,
        private readonly ProductListingService $productListing,
    ) {
    }

    #[Route(
        '/{_locale}/category/{slug}',
        name: 'shop_category',
        requirements: [
            '_locale' => ShopRoutes::LOCALE_REQUIREMENTS,
            'slug' => ShopRoutes::SLUG_REQUIREMENTS,
        ],
        methods: ['GET'],
    )]
    public function show(string $_locale, string $slug, Request $request): Response
    {
        $category = $this->categoryRepository->findOneBySlug($slug);
        if ($category === null || $category->isDefault() || !$category->isEnabled()) {
            throw new NotFoundHttpException();
        }

        // Show a child only when that category itself has storefront-visible products.
        $directCounts = $this->categoryRepository->countStorefrontVisibleProductsGroupedByCategoryId();
        $children = $this->buildSubcategoryNavItems($category, $directCounts);
        $listing = $this->productListing->list(
            ['category' => $category],
            $request,
            $category->isShowFilters(),
        );

        if ($request->query->get('fragment') === 'products') {
            return $this->render('shop/partials/_product_cards.html.twig', [
                'products' => $listing['products'],
            ]);
        }
        return $this->render('shop/category/show.html.twig', [
            'category' => $category,
            'children' => $children,
            'breadcrumbAncestors' => $this->categoryRepository->findStorefrontBreadcrumbAncestors($category),
            ...$listing,
        ]);
    }

    /**
     * @param array $directCounts
     *
     * @return array
     */
    private function buildSubcategoryNavItems(Category $parent, array $directCounts): array
    {
        $children = [];
        foreach ($this->categoryRepository->findStorefrontDisplayChildren($parent) as $child) {
            $childId = $child->getId();
            if ($childId === null) {
                continue;
            }
            $movedHere = $child->getParent()?->getId() !== $parent->getId();
            if (!$movedHere && ($directCounts[$childId] ?? 0) < 1) {
                continue;
            }
            $children[] = [
                'id' => $childId,
                'name' => $child->getName(),
                'slug' => $child->getSlug(),
            ];
        }

        return $children;
    }
}
