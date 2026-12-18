<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class VerifyEmailNotification extends Notification
{
    use Queueable;

    public function __construct(public string $verifyUrl) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Verifikasi Email — RANAYA')
            ->greeting('Halo '.$notifiable->name.',')
            ->line('Klik tombol di bawah untuk memverifikasi alamat email akun RANAYA Anda.')
            ->action('Verifikasi Email', $this->verifyUrl)
            ->line('Tautan verifikasi berlaku selama 60 menit.');
    }
}
