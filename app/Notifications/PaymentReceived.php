<?php

namespace App\Notifications;

use App\Models\FeePayment;
use App\Support\Money;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PaymentReceived extends Notification
{
    public function __construct(public FeePayment $payment) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $inv = $this->payment->invoice;

        return (new MailMessage)
            ->subject('Payment received — ' . $this->payment->receipt_no)
            ->greeting('Hello ' . $notifiable->name . ',')
            ->line('We have received your payment of ' . Money::format($this->payment->amount) . " for {$inv->title}.")
            ->line('Receipt: ' . $this->payment->receipt_no)
            ->line('Outstanding balance: ' . Money::format($inv->balance))
            ->action('View receipt', route('fees.receipt', $this->payment))
            ->line('Thank you.');
    }
}
