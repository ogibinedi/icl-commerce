<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderPaidMail extends Mailable implements ShouldQueue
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
            subject: "Pembayaran Pesanan {$this->order->code} Terkonfirmasi",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.orders.paid',
            with: [
                'order' => $this->order->loadMissing(['checkout', 'store', 'items']),
            ],
        );
    }
}
