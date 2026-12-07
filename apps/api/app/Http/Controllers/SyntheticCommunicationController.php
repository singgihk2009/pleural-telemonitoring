<?php

namespace App\Http\Controllers;

use App\Assessment\DailyCalendar;
use App\Assessment\DailyInstrument;
use App\Assessment\ResearchFinal;
use App\Auth\ResearchRoleCode;
use App\Auth\SecurityAudit;
use App\Communication\SyntheticCommunication;
use App\Models\Participant;
use App\Models\PatientCredential;
use App\Models\StaffUser;
use App\Monitoring\SyntheticMonitoring;
use App\Notifications\AlertStaff;
use App\Notifications\NotificationChannels;
use App\Notifications\StaffDestinations;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SyntheticCommunicationController extends Controller
{
    public function contacts(Request $request): JsonResponse
    {
        $participant = $this->patient($request)->participant;
        $now = now()->utc();
        $rows = DB::table('participant_assignments as a')->join('staff_contact_numbers as n', 'n.staff_id', '=', 'a.pengguna_id')
            ->where('a.responden_id', $participant->id)->where('a.mulai_pada', '<=', $now)
            ->where(fn ($q) => $q->whereNull('a.berakhir_pada')->orWhere('a.berakhir_pada', '>', $now))
            ->whereNull('n.deleted_at')->whereNotNull('n.verified_at')->where('n.is_active', true)
            ->orderBy('a.jenis', 'desc')->orderBy('n.priority')->orderBy('a.id')->get(['a.*', 'n.phone_encrypted', 'n.destination_key', 'n.availability']);
        $data = [];
        foreach ($rows as $row) {
            $staff = StaffUser::find($row->pengguna_id);
            $primary = $row->jenis === 'PEMANTAU';
            if (! $staff || ! AlertStaff::eligible($staff)
                || ! $staff->hasRole($primary ? ResearchRoleCode::Nurse : ResearchRoleCode::BackupNurse)) {
                continue;
            }
            $phone = StaffDestinations::read($row->phone_encrypted, $row->destination_key);
            if ($phone === null || ! preg_match('/\A\+[1-9][0-9]{7,14}\z/', $phone)) {
                continue;
            }
            $data[] = [
                'id' => $row->id, 'role' => $primary ? 'nurse' : 'backup',
                'label' => ($primary ? 'Perawat utama' : 'Perawat cadangan').' · '.$staff->nama,
                'phone' => $phone,
                'availability' => $row->availability,
            ];
        }

        return response()->json([...ResearchFinal::responseProfile(), 'data' => $data])->header('Cache-Control', 'no-store, private');
    }

    public function inbox(Request $request, SyntheticCommunication $communication, DailyInstrument $instruments): JsonResponse
    {
        $person = $this->patient($request)->participant;
        $now = CarbonImmutable::now('Asia/Jakarta');
        $utc = $now->utc()->toDateTimeString();
        $candidates = collect(NotificationChannels::enabled('in_app') ? $communication->candidates($person, $instruments, $now) : []);
        $due = $candidates->filter(fn ($item) => $item['due_at'] <= $utc)->values()->all();
        if ($due !== []) {
            DB::table('synthetic_inbox')->insertOrIgnore($due);
        }
        $rows = DB::table('synthetic_inbox')->where('participant_id', $person->id)->orderByDesc('due_at')->orderByDesc('id')->paginate(25);

        return response()->json([...ResearchFinal::responseProfile(), 'data' => $rows->getCollection()->map(fn ($row) => [
            'id' => $row->id, 'kind' => $row->kind, 'due_at' => $this->stamp($row->due_at),
            'read_at' => $row->read_at === null ? null : $this->stamp($row->read_at),
            'delivery_status' => 'IN_APP_AVAILABLE',
        ])->all(), 'schedule' => $candidates->filter(fn ($item) => $item['due_at'] > $utc)->values()
            ->map(fn ($item) => ['id' => $item['id'], 'kind' => $item['kind'], 'due_at' => $this->stamp($item['due_at'])])->all(),
            'meta' => ['current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage()]]);
    }

    public function read(Request $request, string $id): JsonResponse
    {
        $person = $this->patient($request);
        $query = DB::table('synthetic_inbox')->where('participant_id', $person->responden_id)->where('id', $id);
        $query->whereNull('read_at')->update(['read_at' => CarbonImmutable::now('UTC')->toDateTimeString()]);
        $row = DB::table('synthetic_inbox')->where('participant_id', $person->responden_id)->where('id', $id)->first();
        abort_unless($row, 404);

        return response()->json([...ResearchFinal::responseProfile(), 'data' => ['id' => $id, 'read_at' => $this->stamp($row->read_at)]]);
    }

    public function history(Request $request): JsonResponse
    {
        $person = $this->patient($request);
        $page = DB::table('synthetic_incidents')->where('participant_id', $person->responden_id)
            ->orderByDesc('received_at')->orderByDesc('id')->paginate(25);

        return $this->page($page);
    }

    public function researcher(Request $request, SecurityAudit $audit): JsonResponse
    {
        abort_unless(SyntheticCommunication::enabled(), 404);
        Gate::authorize('create', Participant::class);
        $page = DB::table('synthetic_incidents as i')->join('responden as p', 'p.id', '=', 'i.participant_id')
            ->select('i.*', 'p.kode as participant_code')->orderByDesc('i.received_at')->orderByDesc('i.id')->paginate(25);
        $audit->record($request, 'synthetic_incident.viewed', 'AUTHORIZED', entityType: 'synthetic_incident');

        return $this->page($page);
    }

    public function report(Request $request, SecurityAudit $audit): JsonResponse
    {
        $patient = $this->patient($request);
        $data = $request->validate([
            'submission_id' => ['required', 'uuid'],
            'kind' => ['required', 'in:IGD,RAWAT_INAP,TINDAKAN_ULANG'],
            'date_wib' => ['required', 'date_format:Y-m-d'],
            'place' => ['required', 'string', 'max:120'],
            'reason' => ['required', 'string', 'max:320'],
        ]);
        $id = strtolower($data['submission_id']);
        unset($data['submission_id']);

        return DB::transaction(function () use ($request, $audit, $patient, $data, $id) {
            $person = Participant::whereKey($patient->responden_id)->lockForUpdate()->firstOrFail();
            $credential = PatientCredential::whereKey($person->id)->lockForUpdate()->firstOrFail();
            $token = $credential->tokens()->whereKey($patient->currentAccessToken()->id)->first();
            abort_unless(SyntheticMonitoring::supports($person) && $person->status === 'AKTIF' && $credential->revoked_at === null
                && $token && $token->expires_at?->isFuture() && $token->can('api'), 401);
            $table = DB::table('synthetic_incidents');
            $saved = (clone $table)->where('id', $id)->first();
            if ($saved) {
                abort_unless($saved->participant_id === $person->id && collect($data)->every(fn ($value, $key) => $saved->{$key} === $value), 409);

                return response()->json([...ResearchFinal::responseProfile(), 'data' => $this->incident($saved), 'replayed' => true]);
            }
            abort_if($data['date_wib'] > DailyCalendar::today(), 422);
            if ($data['kind'] === 'RAWAT_INAP' && ($person->tanggal_pulang === null
                || $data['date_wib'] < $person->tanggal_pulang->toDateString())) {
                throw ValidationException::withMessages(['date_wib' => ['Tanggal rawat inap tidak boleh sebelum tanggal pulang.']]);
            }
            $record = $data + ['id' => $id, 'participant_id' => $person->id, 'received_at' => CarbonImmutable::now('UTC')->toDateTimeString()];
            abort_unless($table->insertOrIgnore($record), 409);
            $audit->record($request, 'synthetic_incident.submitted', 'SUCCESS', $id, 'synthetic_incident');

            return response()->json([...ResearchFinal::responseProfile(), 'data' => $this->incident((object) $record), 'replayed' => false], 201);
        }, 3);
    }

    private function patient(Request $request): PatientCredential
    {
        abort_unless(SyntheticCommunication::enabled(), 404);
        $patient = $request->user();
        abort_unless($patient instanceof PatientCredential && SyntheticMonitoring::supports($patient->participant), 403);

        return $patient;
    }

    private function incident(object $row): array
    {
        return ['submission_id' => $row->id, 'kind' => $row->kind, 'date_wib' => $row->date_wib, 'place' => $row->place,
            'reason' => $row->reason, 'received_at' => $this->stamp($row->received_at), 'verification' => 'BELUM_DIVERIFIKASI',
            ...isset($row->participant_code) ? ['participant_code' => $row->participant_code] : []];
    }

    private function page($page): JsonResponse
    {
        return response()->json([...ResearchFinal::responseProfile(), 'data' => $page->getCollection()->map(fn ($row) => $this->incident($row))->all(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage()]]);
    }

    private function stamp(string $time): string
    {
        return CarbonImmutable::parse($time, 'UTC')->toISOString();
    }
}
