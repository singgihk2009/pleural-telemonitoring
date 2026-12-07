<?php

namespace App\Http\Middleware;

use App\Assessment\ResearchFinal;
use App\Assessment\ResearchPilot;
use App\Assessment\SyntheticUatPublication;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureResearchRelease
{
    public function handle(Request $request, Closure $next): Response
    {
        if (ResearchFinal::configured() || $request->header('X-TeleNapas-Mode') === 'research-final') {
            abort_unless(ResearchFinal::enabled() && $request->header('X-TeleNapas-Mode') !== 'research-pilot', 503);
        }

        if (ResearchPilot::configured() || $request->header('X-TeleNapas-Mode') === 'research-pilot') {
            abort_unless(ResearchPilot::enabled(), 503);
        }

        if (ResearchPilot::configuredDatabase() === SyntheticUatPublication::DATABASE) {
            abort_unless(SyntheticUatPublication::isIsolated(), 503);
        }

        return $next($request);
    }
}
