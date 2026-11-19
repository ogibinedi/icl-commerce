<?php

namespace App\Mail;

use App\Models\Checkout;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderCreatedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public readonly Checkout $checkout,
    ) {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Pesanan {$this->checkout->code} Berhasil Dibuat",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.orders.created',
            with: [
                'checkout' => $this->checkout->loadMissing(['orders.store', 'orders.items']),
            ],
        );
    }
}
