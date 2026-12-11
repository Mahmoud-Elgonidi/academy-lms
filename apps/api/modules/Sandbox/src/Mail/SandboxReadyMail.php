<?php

namespace Modules\Sandbox\Mail;

use Carbon\CarbonImmutable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Modules\SharedKernel\Time\Clock;
use Modules\SharedKernel\Time\TimeFormat;

/**
 * "Your Sanad demo academy is ready" (docs/architecture/02, section 30): the
 * only place a sandbox's passwords ever go. Sanad's own look (the landing
 * page's deep green and gold), Arabic right to left or English, made for mail
 * clients (tables and inline styles, 600 px, light and dark), with a plain
 * text part. Sent by the platform, never by the sandbox academy.
 */
final class SandboxReadyMail extends Mailable
{
    /** Where the expiry is written for people (the demo academy's own clock), beside UTC. */
    public const TIMEZONE = 'Asia/Riyadh';

    /**
     * @param  list<array{role: string, person: string, email: string, password: string, sign_in_url: string, enter_url: string}>  $roles
     */
    public function __construct(
        public readonly string $lang,
        public readonly string $name,
        public readonly string $academy,
        public readonly string $academyUrl,
        public readonly string $appCode,
        public readonly CarbonImmutable $expiresAt,
        public readonly string $openUrl,
        public readonly string $demoUrl,
        public readonly array $roles,
    ) {
        $this->locale($lang);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: trans('sandbox::mail.subject', [], $this->lang),
            from: new Address((string) config('mail.from.address'), trans('sandbox::mail.from', [], $this->lang)),
        );
    }

    public function headers(): Headers
    {
        // Sent by a machine on request: no out-of-office replies to it.
        return new Headers(text: ['X-Auto-Response-Suppress' => 'All', 'Auto-Submitted' => 'auto-generated']);
    }

    public function content(): Content
    {
        $rtl = $this->lang === 'ar';
        $local = $this->expiresAt->setTimezone(self::TIMEZONE)->locale($this->lang);
        $utc = $this->expiresAt->setTimezone('UTC')->locale($this->lang);

        return new Content(
            view: 'sandbox::mail.ready',
            text: 'sandbox::mail.ready-text',
            with: [
                'rtl' => $rtl,
                'dir' => $rtl ? 'rtl' : 'ltr',
                'start' => $rtl ? 'right' : 'left',
                'end' => $rtl ? 'left' : 'right',
                'expiresLocal' => $local->translatedFormat(Clock::pattern($rtl ? 'l j F Y، H:i' : 'l, j F Y, H:i', TimeFormat::Twelve)),
                'expiresUtc' => $utc->translatedFormat(Clock::pattern($rtl ? 'j F Y، H:i' : 'j F Y, H:i', TimeFormat::TwentyFour)),
                't' => fn (string $key, array $replace = []) => trans('sandbox::mail.'.$key, $replace, $this->lang),
            ],
        );
    }
}
