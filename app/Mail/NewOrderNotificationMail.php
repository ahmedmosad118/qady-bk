<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class NewOrderNotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<string, mixed>  $orderSummary
     */
    public function __construct(
        public readonly array $orderSummary,
    ) {}

    public function envelope(): Envelope
    {
        $orderNumber = (string) ($this->orderSummary['order_number'] ?? '');

        return new Envelope(
            subject: "طلب جديد رقم {$orderNumber} - مكتبة دار القاضي",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.new-order-notification',
            with: [
                'orderSummary' => $this->orderSummary,
            ],
        );
    }
}
