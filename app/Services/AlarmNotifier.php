<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

class AlarmNotifier
{
    /**
     * Dispatch alarm/recovery alerts across configured channels: Email (SMTP), Telegram Bot, and WhatsApp Gateway.
     * Safe fallback: if a channel still uses dummy/empty credentials, logs cleanly as SKIPPED_DUMMY without throwing.
     */
    public static function dispatch(string $subject, string $message, ?array $settings = null, ?string $onlyChannel = null): array
    {
        $s = $settings ?? DB::table('bms_settings')->pluck('value', 'key')->toArray();
        $results = [];

        if ($onlyChannel === null || $onlyChannel === 'email') {
            $results['email'] = self::sendEmail($subject, $message, $s);
        }
        if ($onlyChannel === null || $onlyChannel === 'telegram') {
            $results['telegram'] = self::sendTelegram($message, $s);
        }
        if ($onlyChannel === null || $onlyChannel === 'whatsapp') {
            $results['whatsapp'] = self::sendWhatsApp($message, $s);
        }

        return $results;
    }

    private static function logNotif(string $channel, string $target, string $message, string $status): void
    {
        try {
            DB::table('bms_notifications')->insert([
                'ts' => (int) (microtime(true) * 1000),
                'channel' => $channel,
                'target' => mb_substr($target, 0, 180),
                'message' => mb_substr($message, 0, 500),
                'status' => mb_substr($status, 0, 80),
            ]);
        } catch (\Throwable $e) {
            // Do not break telemetry loop if notification log insert fails
        }
    }

    private static function sendEmail(string $subject, string $message, array $s): string
    {
        $rawTo = trim((string) ($s['email_to'] ?? env('BMS_ALERT_EMAIL_TO', 'engineering.dummy@oneject.local')));
        $recipients = array_values(array_filter(array_map('trim', explode(',', $rawTo))));
        $targetStr = implode(', ', $recipients) ?: '(empty)';

        $mailer = (string) config('mail.default', 'log');
        $isDummy = empty($recipients) || str_contains($targetStr, '.local') || str_contains($targetStr, 'dummy');

        if ($mailer === 'log' || $mailer === 'array' || $isDummy) {
            $status = $isDummy ? 'SKIPPED_DUMMY' : 'LOGGED_MAILER';
            self::logNotif('email', $targetStr, $message, $status);
            return $status;
        }

        try {
            Mail::raw($message, function ($m) use ($recipients, $subject) {
                $m->to($recipients)->subject($subject);
            });
            self::logNotif('email', $targetStr, $message, 'SENT');
            return 'SENT';
        } catch (\Throwable $e) {
            $status = 'FAILED: ' . mb_substr($e->getMessage(), 0, 60);
            self::logNotif('email', $targetStr, $message, $status);
            return $status;
        }
    }

    private static function sendTelegram(string $message, array $s): string
    {
        $token = trim((string) ($s['telegram_token'] ?? env('BMS_TELEGRAM_BOT_TOKEN', '')));
        $chatId = trim((string) ($s['telegram_chat_id'] ?? env('BMS_TELEGRAM_CHAT_ID', '')));

        if ($token === '' || $chatId === '' || str_contains($token, 'DUMMY')) {
            self::logNotif('telegram', $chatId ?: 'Telegram Bot (Not Set)', $message, 'SKIPPED_DUMMY');
            return 'SKIPPED_DUMMY';
        }

        try {
            $resp = Http::timeout(6)->post("https://api.telegram.org/bot{$token}/sendMessage", [
                'chat_id' => $chatId,
                'text' => $message,
            ]);
            $status = $resp->successful() ? 'SENT' : 'FAILED_HTTP_' . $resp->status();
            self::logNotif('telegram', "chat:{$chatId}", $message, $status);
            return $status;
        } catch (\Throwable $e) {
            $status = 'FAILED: ' . mb_substr($e->getMessage(), 0, 60);
            self::logNotif('telegram', "chat:{$chatId}", $message, $status);
            return $status;
        }
    }

    private static function sendWhatsApp(string $message, array $s): string
    {
        $url = trim((string) ($s['whatsapp_url'] ?? env('BMS_WA_API_URL', 'https://api.fonnte.com/send')));
        $token = trim((string) ($s['whatsapp_token'] ?? env('BMS_WA_API_TOKEN', '')));
        $targets = trim((string) ($s['whatsapp_to'] ?? env('BMS_WA_TARGET', '6281200000001')));

        if ($token === '' || $targets === '' || str_contains($token, 'DUMMY') || str_contains($targets, '000000')) {
            self::logNotif('whatsapp', $targets ?: 'WhatsApp (Not Set)', $message, 'SKIPPED_DUMMY');
            return 'SKIPPED_DUMMY';
        }

        try {
            // Compatible with Fonnte (Authorization: <token>, target, message) and standard WA webhooks
            $resp = Http::timeout(6)
                ->withHeaders(['Authorization' => $token])
                ->post($url, [
                    'target' => $targets,
                    'message' => $message,
                ]);
            $status = $resp->successful() ? 'SENT' : 'FAILED_HTTP_' . $resp->status();
            self::logNotif('whatsapp', $targets, $message, $status);
            return $status;
        } catch (\Throwable $e) {
            $status = 'FAILED: ' . mb_substr($e->getMessage(), 0, 60);
            self::logNotif('whatsapp', $targets, $message, $status);
            return $status;
        }
    }
}
