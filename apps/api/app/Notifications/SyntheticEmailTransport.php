<?php

namespace App\Notifications;

use App\Assessment\ResearchFinal;
use App\Monitoring\ClinicalRuleV2;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Throwable;

final class SyntheticEmailTransport
{
    public function mode(): ?string
    {
        $mode = config('telenapas_notifications.email_mode');

        if (ResearchFinal::configured() && $mode !== 'smtp') {
            return null;
        }

        return in_array($mode, ['array', 'smtp'], true) ? $mode : null;
    }

    public function smtpReady(): bool
    {
        $config = config('mail.mailers.telenapas_gmail');

        return config('telenapas_notifications.smtp_enabled') === true
            && ($config['transport'] ?? null) === 'smtp' && ($config['scheme'] ?? null) === 'smtps'
            && ($config['host'] ?? null) === 'smtp.gmail.com' && ($config['port'] ?? null) === 465
            && empty($config['url']) && ($config['verify_peer'] ?? true) === true
            && filter_var($config['username'] ?? null, FILTER_VALIDATE_EMAIL) !== false
            && is_string($config['password'] ?? null) && preg_match('/\A[a-zA-Z0-9]{16}\z/', $config['password']) === 1;
    }

    /** Return only controlled outcomes. Provider exception text may contain secrets. */
    public function deliver(string $mode, string $address, string $messageId, ?string $level = null, ?string $verificationCode = null, bool $canReviewDashboard = false, ?string $testReference = null, int $verificationMinutes = 10): string
    {
        $operational = $testReference !== null || ($verificationCode !== null && ResearchFinal::configured());
        if (! ($operational ? ResearchFinal::enabled() && $level === null && $mode === 'smtp' : ClinicalRuleV2::enabled())
            || ! NotificationChannels::enabled('email') || $mode !== $this->mode()
            || ($mode === 'smtp' && ! $this->smtpReady())) {
            return 'CONFIGURATION';
        }
        try {
            $message = new SyntheticAlertEmail($messageId, $level, $verificationCode, ResearchFinal::configured(), $canReviewDashboard, $testReference, $verificationMinutes);
            if ($mode === 'smtp') {
                $message->from(config('mail.mailers.telenapas_gmail.username'), 'TeleNapas');
            }
            $result = Mail::mailer($mode === 'smtp' ? 'telenapas_gmail' : 'array')->to($address)->send($message);
            // Laravel can cancel a send from a MessageSending event.
            if ($mode === 'smtp' && $result === null) {
                return 'UNCERTAIN';
            }

            return $mode === 'smtp' ? 'ACCEPTED' : 'SIMULATED';
        } catch (UnexpectedResponseException $failure) {
            $code = $failure->getCode();

            return match (true) {
                $code >= 400 && $code < 500 => 'TEMPORARY_REFUSAL',
                $code >= 500 && $code < 600 => 'PERMANENT_REFUSAL',
                default => 'UNCERTAIN',
            };
        } catch (TransportException $failure) {
            if ($mode !== 'smtp') {
                return 'SIMULATION_ERROR';
            }
            // These Symfony diagnostics identify errors before MAIL FROM or DATA.
            // Never store the diagnostic itself, which may include credentials.
            if (str_starts_with($failure->getMessage(), 'Connection could not be established with host "ssl://smtp.gmail.com:465":')) {
                return 'CONNECTION_FAILED';
            }
            if (str_starts_with($failure->getMessage(), 'Failed to authenticate on SMTP server with username ')
                || str_starts_with($failure->getMessage(), 'Failed to find an authenticator supported by the SMTP server')) {
                return $failure->getCode() >= 400 && $failure->getCode() < 500 ? 'TEMPORARY_REFUSAL' : 'AUTHENTICATION_FAILED';
            }

            return 'UNCERTAIN';
        } catch (Throwable) {
            return $mode === 'smtp' ? 'UNCERTAIN' : 'SIMULATION_ERROR';
        }
    }
}
