<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\File;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Throwable;

/**
 * E-Mail-Testmodus (Administration → E-Mail-Versand): Nur Mails der Registrierung gehen an die echte Adresse,
 * alle anderen an die Testadresse. Jede Mail wird zusätzlich als .eml-Datei abgelegt.
 * Alles, was nicht ausdrücklich als Registrierung gekennzeichnet ist (registration()), wird umgeleitet.
 */
class MailTestMode
{
    public const DEFAULT_ADDRESS = 'postmaster@pfimi-sg.ch';

    private const HEADER = 'X-Easychurch-Registration';

    public static function active(): bool
    {
        return (bool) Settings::get(MailSettings::NS, 'test_mode', false);
    }

    public static function address(): string
    {
        return (string) (Settings::get(MailSettings::NS, 'test_address', '') ?: self::DEFAULT_ADDRESS);
    }

    public static function directory(): string
    {
        return (string) config('easychurch.mail_test_dir');
    }

    /** Lässt sich der Ordner anlegen und beschreiben? Sonst warnt die Verwaltung. */
    public static function writable(): bool
    {
        try {
            File::ensureDirectoryExists(self::directory());

            return is_writable(self::directory());
        } catch (Throwable) {
            return false;
        }
    }

    /** Mail der Registrierung (auch E-Mail-Bestätigung): geht auch im Testmodus an die angegebene Adresse. */
    public static function registration(Message $message): void
    {
        $message->getSymfonyMessage()->getHeaders()->addTextHeader(self::HEADER, '1');
    }

    /** Vor jedem Versand (Ereignis MessageSending, registriert im AppServiceProvider). */
    public static function handle(MessageSending $event): void
    {
        $mail = $event->message;
        $headers = $mail->getHeaders();
        $registration = $headers->has(self::HEADER);
        $headers->remove(self::HEADER);
        if (! self::active()) {
            return;
        }

        $original = array_map(fn (Address $a) => $a->getAddress(), [...$mail->getTo(), ...$mail->getCc(), ...$mail->getBcc()]);
        if (! $registration) {
            $headers->remove('Cc');
            $headers->remove('Bcc');
            $mail->to(self::address());
            $mail->subject('[Test, für '.implode(', ', $original).'] '.$mail->getSubject());
            $headers->addTextHeader('X-Original-To', implode(', ', $original));
        }
        self::store($mail, $original[0] ?? '');
    }

    /** .eml ablegen: 2026-12-14_083122_benutzername.eml. Ein Schreibfehler hält den Versand nicht auf. */
    private static function store(Email $mail, string $recipient): void
    {
        try {
            $name = User::whereRaw('lower(email) = ?', [mb_strtolower($recipient)])->value('username') ?: strstr($recipient.'@', '@', true);
            $name = preg_replace('/[^A-Za-z0-9._-]/', '', (string) $name) ?: 'unbekannt';
            $dir = self::directory();
            File::ensureDirectoryExists($dir);
            $base = rtrim($dir, '/\\').'/'.now()->format('Y-m-d_His').'_'.$name;
            $file = $base.'.eml';
            for ($i = 2; file_exists($file); $i++) {
                $file = "{$base}_{$i}.eml";
            }
            File::put($file, $mail->toString());
        } catch (Throwable $e) {
            report($e);
        }
    }
}
