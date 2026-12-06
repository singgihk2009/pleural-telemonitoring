<?php

namespace App\Notifications;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class StaffDestinations
{
    public static function canonicalEmail(string $address): string
    {
        $split = strrpos($address, '@');

        return $split === false ? $address : substr($address, 0, $split + 1).strtolower(substr($address, $split + 1));
    }

    public static function digest(string $value): string
    {
        return hash_hmac('sha256', $value, (string) config('app.key'));
    }

    public static function verifiedEmail(int $staff): ?object
    {
        $row = DB::table('staff_notification_emails')->where('staff_id', $staff)->where('is_active', true)
            ->whereNotNull('verified_at')->whereNotNull('verified_by')->whereNull('deleted_at')->first();
        if (! $row) {
            return null;
        }
        try {
            $row->address = Crypt::decryptString($row->notification_email);
        } catch (DecryptException) {
            return null;
        }

        return filter_var($row->address, FILTER_VALIDATE_EMAIL) && hash_equals($row->destination_key, self::digest($row->address)) ? $row : null;
    }
}
