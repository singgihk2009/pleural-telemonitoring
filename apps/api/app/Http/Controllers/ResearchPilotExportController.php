<?php

namespace App\Http\Controllers;

use App\Assessment\ResearchPilot;
use App\Auth\SecurityAudit;
use App\Models\Participant;
use App\Research\ResearchCsv;
use App\Research\SyntheticResearchData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ResearchPilotExportController extends Controller
{
    public function __invoke(Request $request, string $dataset, SecurityAudit $audit, SyntheticResearchData $data): StreamedResponse
    {
        abort_unless(ResearchPilot::configured() && config('research_pilot.export_enabled') === true, 404);
        Gate::authorize('create', Participant::class);
        $audit->record($request, 'research_pilot.export_requested', 'AUTHORIZED', $dataset, 'research_export');

        return ResearchCsv::download('telenapas-research-'.$dataset.'.csv', SyntheticResearchData::COLUMNS[$dataset],
            $data->rawRows($dataset, Participant::query()
                ->whereRaw("UPPER(kode) NOT LIKE 'SYN-UAT-%'")
                ->whereRaw("UPPER(versi_consent) NOT LIKE 'SYNTHETIC-UAT%'")));
    }
}
