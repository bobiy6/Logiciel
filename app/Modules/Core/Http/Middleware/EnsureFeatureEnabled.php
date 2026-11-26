<?php

namespace App\Modules\Core\Http\Middleware;

use App\Modules\Core\Services\FeatureManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Usage : ->middleware('feature:points')
 */
class EnsureFeatureEnabled
{
    public function __construct(private readonly FeatureManager $features) {}

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        abort_unless($this->features->enabled($feature), 404);

        return $next($request);
    }
}
