<?php

declare(strict_types=1);

namespace App\Modules\Branding\Http;

use App\Core\Exceptions\NotFoundException;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Modules\Branding\Services\BrandService;
use App\Modules\Tenancy\Repositories\RestaurantRepository;

/**
 * Public, versioned brand assets. The version in the query string changes
 * whenever the restaurant edits its brand, so responses can be cached forever.
 */
final class BrandController
{
    public function __construct(private RestaurantRepository $restaurants, private BrandService $brand)
    {
    }

    public function css(Request $request, int $id): Response
    {
        $restaurant = $this->restaurants->find($id) ?? throw new NotFoundException();

        return $this->cacheable(
            new Response(BrandService::stylesheet($restaurant->accentColor), 200, ['Content-Type' => 'text/css; charset=UTF-8']),
            $request->query('v') === (string) $restaurant->brandVersion,
        );
    }

    public function logo(Request $request, int $id): Response
    {
        $restaurant = $this->restaurants->find($id) ?? throw new NotFoundException();
        $file = $this->brand->logoFile($restaurant) ?? throw new NotFoundException();
        $type = match (pathinfo($file, PATHINFO_EXTENSION)) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };

        return $this->cacheable(
            new Response((string) file_get_contents($file), 200, ['Content-Type' => $type, 'X-Content-Type-Options' => 'nosniff']),
            $request->query('v') === (string) $restaurant->brandVersion,
        );
    }

    private function cacheable(Response $response, bool $versioned): Response
    {
        return $response->setHeader('Cache-Control', $versioned ? 'public, max-age=31536000, immutable' : 'public, max-age=300');
    }
}
