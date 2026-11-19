<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderShippedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public readonly Order $order,
    ) {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Pesanan {$this->order->code} Sedang Dikirim",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.orders.shipped',
            with: [
                'order' => $this->order->loadMissing(['checkout', 'store', 'shipment', 'items']),
            ],
        );
    }
}
