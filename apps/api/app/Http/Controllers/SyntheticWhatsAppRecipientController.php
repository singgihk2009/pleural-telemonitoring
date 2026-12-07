<?php

namespace App\Http\Controllers;

use App\Assessment\ResearchFinal;
use App\Auth\SecurityAudit;
use App\Models\Participant;
use App\Models\StaffUser;
use App\Monitoring\ClinicalRuleV2;
use App\Notifications\AlertStaff;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class SyntheticWhatsAppRecipientController extends Controller
{
    public function index(): JsonResponse
    {
        $this->authorizeManagement();
        $saved = DB::table('synthetic_whatsapp_recipients')->get()->keyBy('staff_id');
        $staff = StaffUser::query()->with('roles')->orderBy('id')->get()->filter(AlertStaff::eligible(...));

        return response()->json(['synthetic_uat' => true, 'data' => $staff->map(function ($actor) use ($saved) {
            $row = $saved->get($actor->id);

            return [
                'staff_id' => $actor->id,
                'label' => 'Staf #'.$actor->id.' · '.implode(', ', $actor->roleCodes()),
                'phone_mask' => $row ? '••••'.substr(Crypt::decryptString($row->phone_encrypted), -2) : null,
                'enabled' => (bool) $row?->enabled, 'verified' => (bool) $row?->verified, 'consent' => (bool) $row?->consent,
                'levels' => $row ? json_decode($row->levels, true, flags: JSON_THROW_ON_ERROR) : [],
            ];
        })->values()->all()]);
    }

    public function store(Request $request, StaffUser $staff, SecurityAudit $audit): JsonResponse
    {
        $this->authorizeManagement();
        $data = $request->validate([
            'phone' => ['required', 'regex:/\A\+120255501[0-9]{2}\z/'],
            'enabled' => ['required', 'boolean'], 'verified' => ['required', 'boolean'], 'consent' => ['required', 'boolean'],
            'levels' => ['present', 'array', 'max:2'], 'levels.*' => ['distinct', 'in:KUNING,MERAH'],
        ]);
        $phone = $data['phone'];
        try {
            DB::transaction(function () use ($request, $staff, $audit, $data, $phone) {
                $actor = StaffUser::query()->lockForUpdate()->findOrFail($staff->id);
                abort_unless(AlertStaff::eligible($actor), 422);
                $table = DB::table('synthetic_whatsapp_recipients');
                $existing = (clone $table)->where('staff_id', $actor->id)->exists();
                $record = [
                    'phone_encrypted' => Crypt::encryptString($phone), 'phone_digest' => hash('sha256', $phone),
                    'enabled' => $data['enabled'], 'verified' => $data['verified'], 'consent' => $data['consent'],
                    'levels' => json_encode($data['levels'], JSON_THROW_ON_ERROR), 'updated_at' => now(),
                ];
                if ($existing) {
                    $table->where('staff_id', $actor->id)->update($record);
                } else {
                    $table->insert($record + ['staff_id' => $actor->id, 'created_at' => now()]);
                }
                $audit->record($request, 'synthetic_whatsapp.recipient_updated', 'SUCCESS', (string) $actor->id, 'staff');
            }, 3);
        } catch (UniqueConstraintViolationException) {
            abort(409);
        }

        return response()->json(['synthetic_uat' => true]);
    }

    private function authorizeManagement(): void
    {
        abort_unless(! ResearchFinal::configured() && ClinicalRuleV2::enabled(), 404);
        Gate::authorize('create', Participant::class);
    }
}
