<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SanggahanDiputuskanNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly bool $disetujui, private readonly ?string $catatan)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $email = (new MailMessage)
            ->subject('Hasil Sanggahan Akun FoodLink')
            ->greeting("Halo {$notifiable->nama_mitra},")
            ->line($this->disetujui
                ? 'Sanggahan Anda disetujui dan akun Anda sudah aktif kembali.'
                : 'Setelah kami tinjau, sanggahan Anda belum bisa kami setujui. Akun Anda tetap diblokir.');

        if ($this->catatan) {
            $email->line("Catatan admin: {$this->catatan}");
        }
        if ($this->disetujui) {
            $email->action('Masuk ke Akun', rtrim(config('app.url'), '/') . route('mitra.login', [], false));
        }

        return $email->salutation('Salam hormat, Tim FoodLink');
    }
}
