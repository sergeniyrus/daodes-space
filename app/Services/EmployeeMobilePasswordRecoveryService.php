<?php

namespace App\Services;

use App\Contracts\SmsTransport;
use App\Exceptions\SmsTransportException;
use App\Models\OrganizationEmployee;
use App\Support\EmployeePhone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class EmployeeMobilePasswordRecoveryService
{
    private const TTL_MINUTES = 10;
    private const COOLDOWN_SECONDS = 60;
    private const MAX_SENDS_PER_HOUR = 3;
    private const MAX_ATTEMPTS = 5;

    public function __construct(private readonly SmsTransport $sms) {}

    public function request(string $phone): void
    {
        $phone = EmployeePhone::normalize($phone);
        $payload = DB::transaction(function () use ($phone) {
            $employee = OrganizationEmployee::query()->where('phone', $phone)->lockForUpdate()->first();
            if (!$employee || !$employee->phone_verified_at || !$employee->activeMemberships()->exists()) return null;

            $now = now();
            $recent = DB::table('employee_mobile_recovery_challenges')->where('employee_id', $employee->id)
                ->where('created_at', '>=', $now->copy()->subHour())->orderByDesc('id')->lockForUpdate()->get();
            if ($recent->count() >= self::MAX_SENDS_PER_HOUR) return null;
            if ($recent->first() && \Illuminate\Support\Carbon::parse($recent->first()->created_at)
                ->gt($now->copy()->subSeconds(self::COOLDOWN_SECONDS))) return null;

            DB::table('employee_mobile_recovery_challenges')->where('employee_id', $employee->id)
                ->whereNull('consumed_at')->whereNull('revoked_at')
                ->update(['revoked_at' => $now, 'updated_at' => $now]);

            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $id = DB::table('employee_mobile_recovery_challenges')->insertGetId([
                'employee_id' => $employee->id, 'phone' => $phone, 'code_hash' => str_repeat('0', 64),
                'attempts' => 0, 'expires_at' => $now->copy()->addMinutes(self::TTL_MINUTES),
                'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('employee_mobile_recovery_challenges')->where('id', $id)->update([
                'code_hash' => $this->hashCode($code, (string) $id), 'updated_at' => $now,
            ]);
            return ['id' => $id, 'phone' => $phone, 'code' => $code];
        });

        if (!$payload) return;
        try {
            $this->sms->send($payload['phone'], 'DAODES: код восстановления пароля сотрудника ' . $payload['code'] . '. Действует 10 минут. Никому не сообщайте код.');
        } catch (Throwable $e) {
            DB::table('employee_mobile_recovery_challenges')->where('id', $payload['id'])
                ->whereNull('consumed_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
            throw $e instanceof SmsTransportException ? $e : new SmsTransportException('Не удалось отправить SMS. Код аннулирован.', previous: $e);
        }
        DB::table('employee_mobile_recovery_challenges')->where('id', $payload['id'])
            ->whereNull('revoked_at')->update(['sent_at' => now(), 'updated_at' => now()]);
    }

    public function reset(string $phone, string $code, string $password): bool
    {
        $phone = EmployeePhone::normalize($phone);
        if (preg_match('/\A[0-9]{6}\z/', $code) !== 1) return false;

        return DB::transaction(function () use ($phone, $code, $password) {
            $employee = OrganizationEmployee::query()->where('phone', $phone)->lockForUpdate()->first();
            if (!$employee || !$employee->phone_verified_at || !$employee->activeMemberships()->exists()) return false;
            $challenge = DB::table('employee_mobile_recovery_challenges')->where('employee_id', $employee->id)
                ->where('phone', $phone)->whereNotNull('sent_at')->whereNull('consumed_at')->whereNull('revoked_at')
                ->latest('id')->lockForUpdate()->first();
            if (!$challenge) return false;
            if (\Illuminate\Support\Carbon::parse($challenge->expires_at)->isPast() || $challenge->attempts >= self::MAX_ATTEMPTS) {
                DB::table('employee_mobile_recovery_challenges')->where('id', $challenge->id)->update(['revoked_at' => now()]);
                return false;
            }
            $attempts = $challenge->attempts + 1;
            $valid = hash_equals($challenge->code_hash, $this->hashCode($code, (string) $challenge->id));
            if (!$valid) {
                DB::table('employee_mobile_recovery_challenges')->where('id', $challenge->id)->update([
                    'attempts' => $attempts, 'revoked_at' => $attempts >= self::MAX_ATTEMPTS ? now() : null, 'updated_at' => now(),
                ]);
                return false;
            }

            DB::table('employee_mobile_recovery_challenges')->where('id', $challenge->id)->update([
                'attempts' => $attempts, 'consumed_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('employee_mobile_recovery_challenges')->where('employee_id', $employee->id)
                ->where('id', '!=', $challenge->id)->whereNull('consumed_at')->whereNull('revoked_at')
                ->update(['revoked_at' => now(), 'updated_at' => now()]);
            $employee->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            $employee->tokens()->delete();
            return true;
        });
    }

    private function hashCode(string $code, string $id): string
    {
        $key = (string) config('app.key');
        if ($key === '') throw new RuntimeException('APP_KEY is required for employee mobile recovery.');
        return hash_hmac('sha256', $id . '|' . $code, $key);
    }
}
