<?php

namespace App\Http\Controllers;

use App\Assessment\DailyCalendar;
use App\Assessment\ResearchFinal;
use App\Assessment\SyntheticUatPublication;
use App\Auth\SecurityAudit;
use App\Models\Outcome;
use App\Models\Participant;
use App\Research\HealthItuesPreview;
use App\Research\ResearchCsv;
use App\Research\SyntheticResearchData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SyntheticResearchController extends Controller
{
    public function preview(Request $request, SecurityAudit $audit): JsonResponse
    {
        abort_if(ResearchFinal::configured(), 404);
        $this->authorizeResearch();
        $contract = SyntheticResearchData::decode(file_get_contents(resource_path('instruments/health-itues-response-v1.json')));
        $page = SyntheticResearchData::responses()->where('r.version', $contract['instrument_version'])
            ->orderByDesc('r.received_at')->orderByDesc('r.submission_id')->paginate(25);
        $audit->record($request, 'synthetic_health_itues.previewed', 'AUTHORIZED', entityType: 'health_itues');

        return $this->page($page, fn ($row) => [
            'participant_code' => $row->kode,
            'instrument_version' => $row->version,
            'preview' => HealthItuesPreview::summarize(SyntheticResearchData::decode($row->answers), SyntheticResearchData::decode($row->definition) + $contract),
        ]);
    }

    public function outcomes(Request $request, SecurityAudit $audit): JsonResponse
    {
        $this->authorizeResearch();
        $page = SyntheticResearchData::outcomes()->orderByDesc('o.tanggal_penilaian')->orderByDesc('o.id')->paginate(25);
        $audit->record($request, 'synthetic_outcomes.reviewed', 'AUTHORIZED', entityType: 'synthetic_outcome');

        return $this->page($page, fn ($row) => SyntheticResearchData::outcome($row));
    }

    public function participantDischarge(Request $request, SecurityAudit $audit): JsonResponse
    {
        $this->authorizeResearch();
        $data = $request->validate(['participant_code' => ['required', 'string', 'max:32']]);
        $participant = SyntheticResearchData::participants()
            ->where('kode', $data['participant_code'])->firstOrFail(['kode', 'tanggal_pulang']);
        $audit->record($request, 'synthetic_outcomes.participant_discharge_viewed', 'AUTHORIZED', entityType: 'synthetic_outcome');

        return response()->json(['data' => [
            'participant_code' => $participant->kode,
            'discharge_date_wib' => $participant->tanggal_pulang?->toDateString(),
        ]])->header('Cache-Control', 'no-store, private');
    }

    public function recordOutcome(Request $request, SecurityAudit $audit): JsonResponse
    {
        $this->authorizeResearch();
        $data = $request->validate([
            'participant_code' => ['required', 'string', 'max:32'],
            'vas_day30_mm' => ['nullable', 'integer', 'between:0,100'],
            'readmission' => ['nullable', 'boolean'],
            'readmission_date_wib' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.DailyCalendar::today()],
            'source' => ['required', Rule::in(SyntheticResearchData::OUTCOME_SOURCES)],
        ]);
        $readmission = isset($data['readmission']) ? (bool) $data['readmission'] : null;
        if (isset($data['readmission_date_wib']) && $readmission !== true) {
            throw ValidationException::withMessages(['readmission_date_wib' => ['Tanggal memerlukan laporan rawat inap kembali.']]);
        }
        if (! isset($data['vas_day30_mm']) && $readmission === null) {
            throw ValidationException::withMessages(['vas_day30_mm' => ['Isi setidaknya satu observasi.']]);
        }
        DB::transaction(function () use ($request, $audit, $data, $readmission) {
            $participant = SyntheticResearchData::participants()->where('kode', $data['participant_code'])->lockForUpdate()->firstOrFail();
            if (isset($data['readmission_date_wib']) && $data['readmission_date_wib'] < $participant->tanggal_pulang->toDateString()) {
                throw ValidationException::withMessages(['readmission_date_wib' => ['Tanggal rawat inap kembali tidak boleh sebelum tanggal pulang.']]);
            }
            abort_if(Outcome::where('responden_id', $participant->id)->exists(), 409);
            $outcome = Outcome::create([
                'responden_id' => $participant->id,
                'vas_hari30' => $data['vas_day30_mm'] ?? null,
                'readmission' => $readmission,
                'tanggal_readmission' => $data['readmission_date_wib'] ?? null,
                'sumber_data' => $data['source'],
                'dinilai_oleh' => $request->user()->id,
                'tanggal_penilaian' => now()->utc(),
            ]);
            $audit->record($request, 'synthetic_outcome.recorded', 'SUCCESS', $outcome->id, 'synthetic_outcome');
        }, 3);

        return response()->json([
            ...ResearchFinal::responseProfile(),
            'data' => SyntheticResearchData::outcome(SyntheticResearchData::outcomes()->where('p.kode', $data['participant_code'])->first()),
        ], 201)->header('Cache-Control', 'no-store, private');
    }

    public function export(Request $request, string $dataset, SecurityAudit $audit, SyntheticResearchData $research): StreamedResponse
    {
        $this->authorizeResearch();
        abort_unless(isset(SyntheticResearchData::COLUMNS[$dataset]), 404);
        $audit->record($request, 'synthetic_research.export_requested', 'AUTHORIZED', $dataset, 'research_export');

        return ResearchCsv::download((ResearchFinal::configured() ? 'telenapas-' : 'telenapas-synthetic-').$dataset.'.csv', SyntheticResearchData::COLUMNS[$dataset],
            $research->rows($dataset));
    }

    private function authorizeResearch(): void
    {
        abort_unless(SyntheticUatPublication::isIsolated() || ResearchFinal::active(), 404);
        Gate::authorize('create', Participant::class);
    }

    private function page($page, callable $map): JsonResponse
    {
        return response()->json([
            ...ResearchFinal::responseProfile(),
            'data' => $page->getCollection()->map($map)->all(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage()],
        ])->header('Cache-Control', 'no-store, private');
    }
}
