<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderCreatedCustomerMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public array $payload,
    ) {}

    public function envelope(): Envelope
    {
        $number = (string) ($this->payload['order_number'] ?? '');

        return new Envelope(
            subject: 'Заказ №'.$number.' успешно оформлен — 64trava',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.order-created-customer',
            with: [
                'payload' => $this->payload,
            ],
        );
    }
}
