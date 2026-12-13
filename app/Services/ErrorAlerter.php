<?php

namespace App\Services;

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Emails ALERT_EMAIL when the server logs an error (crashes, "Envato API
 * error", missing ENVATO_TOKEN, ...). The same error is sent at most once
 * per license.alert_minutes. Only the message, the exception's class and
 * place, and the request path are sent: never the log context, request
 * data or query strings, which can hold codes, tokens or signatures.
 */
class ErrorAlerter
{
    public const LEVELS = ['error', 'critical', 'alert', 'emergency'];

    private static bool $sending = false;

    public function handle(MessageLogged $event): void
    {
        $to = (string) config('license.alert_email');
        if ($to === '' || self::$sending || ! in_array($event->level, self::LEVELS, true)) {
            return;
        }

        $exception = $event->context['exception'] ?? null;
        $exception = $exception instanceof Throwable ? $exception : null;
        $message = mb_substr($event->message, 0, 1000);
        $fingerprint = sha1($event->level.'|'.$message.'|'.($exception ? get_class($exception).$exception->getFile().$exception->getLine() : ''));

        self::$sending = true;
        try {
            if (! Cache::add('error-alert:'.$fingerprint, true, now()->addMinutes((int) config('license.alert_minutes', 60)))) {
                return;
            }
            $this->send($to, $event->level, $message, $exception);
        } catch (Throwable) {
            // Mail or cache is down: never let the alert itself break the request or loop.
        } finally {
            self::$sending = false;
        }
    }

    public function send(string $to, string $level, string $message, ?Throwable $exception = null): void
    {
        $lines = [
            'The license server logged an error.',
            '',
            'Site:    '.config('app.url'),
            'Time:    '.now()->toDateTimeString().' UTC',
            'Level:   '.$level,
            'Message: '.$message,
        ];
        if ($exception) {
            $lines[] = 'Error:   '.get_class($exception).' in '.str_replace(base_path().DIRECTORY_SEPARATOR, '', $exception->getFile()).':'.$exception->getLine();
        }
        if (! app()->runningInConsole()) {
            $lines[] = 'Request: '.request()->method().' /'.ltrim(request()->path(), '/').' from '.request()->ip();
        }
        $lines[] = '';
        $lines[] = 'Details are in storage/logs/laravel.log on the server. The same error is not emailed again for '.config('license.alert_minutes', 60).' minutes.';

        Mail::raw(implode("\n", $lines), fn ($mail) => $mail->to($to)->subject('['.config('app.name').'] '.ucfirst($level).': '.mb_substr($message, 0, 80)));
    }
}
