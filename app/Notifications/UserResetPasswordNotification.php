<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class UserResetPasswordNotification extends Notification
{
    use Queueable;

    public function __construct(public string $token)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        // Alamatnya dari APP_URL, bukan dari permintaan yang masuk, supaya tautan di email
        // tidak bisa dibelokkan ke situs lain.
        $url = rtrim(config('app.url'), '/')
            . route('user.password.reset', ['token' => $this->token], false)
            . '?email=' . urlencode($notifiable->getEmailForPasswordReset());

        return (new MailMessage)
            ->subject('Atur Ulang Kata Sandi FoodLink')
            ->greeting("Halo {$notifiable->nama_lengkap},")
            ->line('Kami menerima permintaan untuk mengatur ulang kata sandi akun FoodLink Anda.')
            ->action('Atur Ulang Kata Sandi', $url)
            ->line('Tautan ini berlaku selama 60 menit.')
            ->line('Jika Anda tidak memintanya, abaikan saja email ini.')
            ->salutation('Salam hangat, Tim FoodLink');
    }
}
