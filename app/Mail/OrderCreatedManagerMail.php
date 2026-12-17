<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderCreatedManagerMail extends Mailable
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
            from: new Address(
                (string) config('mail.from.address'),
                '64trava',
            ),
            subject: 'Новый заказ №'.$number.' — 64trava',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.order-created-manager',
            with: [
                'payload' => $this->payload,
            ],
        );
    }
}
