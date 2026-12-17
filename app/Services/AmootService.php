<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * ارسال پیامک با وب‌سرویس REST سامانه‌ی پیامک آموت (portal.amootsms.com)
 */
class AmootService
{
    private const BASE = 'https://portal.amootsms.com/rest';

    public function sendArtistApproval(?string $mobile, string $name = ''): bool
    {
        if (! $mobile) {
            return false;
        }

        $normalizedMobile = User::normalizeMobile($mobile);

        if ($normalizedMobile === '') {
            return false;
        }

        $sanitizedName = $this->sanitizePatternValue($name) ?: 'هنرمند گرامی';
        $patternId = config('services.amoot.artist_approval_pattern_id');

        try {
            if ($patternId) {
                $this->sendWithPattern($normalizedMobile, (string) $patternId, [$sanitizedName]);
            } else {
                $this->send($normalizedMobile, 'هنرمند/کاربر گرامی حساب کاربری شما در سایت مجمع هنری هامین تایید شد.');
            }

            return true;
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }

    public function sendTicketReplyNotification(?string $mobile, string $name, string $subject): bool
    {
        if (! $mobile) {
            return false;
        }

        $normalizedMobile = User::normalizeMobile($mobile);

        if ($normalizedMobile === '') {
            return false;
        }

        $patternId = (string) config('services.amoot.ticket_reply_pattern_id', '7996');

        if ($patternId === '') {
            return false;
        }

        $sanitizedName = $this->sanitizePatternValue($name) ?: 'کاربر گرامی';
        $sanitizedSubject = $this->sanitizePatternValue($subject) ?: 'درخواست پشتیبانی';

        try {
            $this->sendWithPattern($normalizedMobile, $patternId, [$sanitizedName, $sanitizedSubject]);

            return true;
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }

    /**
     * @param  iterable<int, string|null>  $mobiles
     */
    public function sendNewTicketNotification(iterable $mobiles, string $subject): int
    {
        $patternId = (string) config('services.amoot.new_ticket_pattern_id', '7596');

        if ($patternId === '') {
            return 0;
        }

        $sanitizedSubject = $this->sanitizePatternValue($subject) ?: 'درخواست پشتیبانی';
        $uniqueMobiles = collect($mobiles)
            ->filter(fn ($mobile): bool => is_string($mobile) && trim($mobile) !== '')
            ->map(fn (string $mobile): string => User::normalizeMobile($mobile))
            ->filter(fn (string $mobile): bool => $mobile !== '')
            ->unique()
            ->values();

        $sent = 0;

        foreach ($uniqueMobiles as $mobile) {
            try {
                $this->sendWithPattern($mobile, $patternId, [$sanitizedSubject]);
                $sent++;
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $sent;
    }

    public function sendWithPattern(string $mobile, string $patternId, array|string $values): void
    {
        $normalizedMobile = User::normalizeMobile($mobile);
        $patternValues = is_array($values)
            ? implode(',', array_map(fn (string $value): string => $this->sanitizePatternValue($value), $values))
            : $this->sanitizePatternValue($values);

        if (config('services.amoot.driver') === 'log') {
            Log::info("[Amoot:log] pattern {$patternId} to {$normalizedMobile}: {$patternValues}");

            return;
        }

        $this->call('SendWithPattern', [
            'Mobile' => ltrim($normalizedMobile, '0'),
            'PatternCodeID' => $patternId,
            'PatternValues' => $patternValues,
        ]);
    }

    /**
     * ارسال کد تأیید.
     * - اگر AMOOT_PATTERN_ID تنظیم شده باشد: متد SendWithPattern (الگوی خودتان، مقدار اول = کد)
     * - در غیر این صورت: متد SendQuickOTP (الگوی OTP با متغیر code) و کد ما به‌عنوان OptionalCode ارسال می‌شود
     */
    public function sendVerify(string $mobile, string $code): void
    {
        $normalizedMobile = User::normalizeMobile($mobile);

        if (config('services.amoot.driver') === 'log') {
            Log::info("[Amoot:log] verify to {$normalizedMobile}: {$code}");

            return;
        }

        // طبق مستندات آموت شماره بدون صفر ابتدایی ارسال می‌شود: 9123456789
        $receptor = ltrim($normalizedMobile, '0');

        if ($patternId = config('services.amoot.pattern_id')) {
            $this->call('SendWithPattern', [
                'Mobile' => $receptor,
                'PatternCodeID' => $patternId,
                'PatternValues' => $code,
            ]);

            return;
        }

        $this->call('SendQuickOTP', [
            'Mobile' => $receptor,
            'CodeLength' => strlen($code),
            'OptionalCode' => $code,
        ]);
    }

    /** ارسال پیامک ساده (اختیاری؛ برای اعلان‌ها) */
    public function send(string $mobile, string $message): void
    {
        $normalizedMobile = User::normalizeMobile($mobile);

        if (config('services.amoot.driver') === 'log') {
            Log::info("[Amoot:log] sms to {$normalizedMobile}: {$message}");

            return;
        }

        $this->call('SendSimple', [
            'SendDateTime' => now('Asia/Tehran')->format('Y-m-d H:i:s'),
            'SMSMessageText' => $message,
            'LineNumber' => config('services.amoot.line', 'public'),
            'Mobiles' => ltrim($normalizedMobile, '0'),
        ]);
    }

    private function sanitizePatternValue(string $value): string
    {
        $clean = str_replace([',', '،'], ' ', $value);

        return trim((string) preg_replace('/\s+/u', ' ', $clean));
    }

    private function call(string $method, array $params): array
    {
        $token = config('services.amoot.token');

        if (! $token) {
            throw new OtpException('سامانه پیامک تنظیم نشده است.');
        }

        try {
            $response = Http::timeout(10)
                ->withHeaders(['Authorization' => $token])
                ->asForm()
                ->post(self::BASE.'/'.$method, ['Token' => $token] + $params);
        } catch (Throwable $e) {
            Log::error('Amoot connection error: '.$e->getMessage());
            throw new OtpException('ارتباط با سامانه پیامک برقرار نشد. کمی بعد دوباره تلاش کنید.');
        }

        $data = $response->json() ?? [];
        $status = strtolower((string) ($data['Status'] ?? ''));

        if (! $response->successful() || $status !== 'success') {
            // جزئیات خطا فقط در لاگ ذخیره می‌شود، نه برای کاربر
            Log::error('Amoot error', ['method' => $method, 'http' => $response->status(), 'body' => $response->body()]);
            throw new OtpException('ارسال پیامک ناموفق بود. کمی بعد دوباره تلاش کنید.');
        }

        return $data;
    }
}
