<?php

namespace App\Http\Middleware;

use App\Assessment\ResearchFinal;
use App\Auth\ResearchRoleCode;
use App\Models\PatientCredential;
use App\Models\StaffUser;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class EnsureActivePrincipal
{
    public function handle(Request $request, Closure $next): mixed
    {
        $actor = $request->user();
        $active = match (true) {
            $actor instanceof StaffUser => $actor->status === 'AKTIF' && ! $actor->hasRole(ResearchRoleCode::Patient),
            $actor instanceof PatientCredential => $actor->revoked_at === null && $actor->participant?->kelompok === 'INTERVENSI' && $actor->participant?->status === 'AKTIF',
            default => false,
        };
        $token = $actor?->currentAccessToken();
        if (! $active || ! $token instanceof PersonalAccessToken || ! $token->can('api') || $token->expires_at === null) {
            throw new AuthenticationException;
        }

        if ($actor instanceof PatientCredential && ResearchFinal::configured()
            && ! $request->is('api/v1/auth/logout', 'api/v1/auth/logout-all')) {
            abort_unless(ResearchFinal::active() && $request->header('X-TeleNapas-Mode') === 'research-final'
                && ! str_starts_with(strtoupper($actor->participant->versi_consent), 'SYNTHETIC-UAT'), 403);
        }

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Pragma', 'no-cache');

        return $response;
    }
}
