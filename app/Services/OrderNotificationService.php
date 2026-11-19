<?php

namespace App\Services;

use App\Mail\OrderCreatedMail;
use App\Mail\OrderPaidMail;
use App\Mail\OrderShippedMail;
use App\Models\Checkout;
use App\Models\Order;
use Illuminate\Support\Facades\Mail;

class OrderNotificationService
{
    public function notifyCheckoutCreated(Checkout $checkout): void
    {
        $recipient = $this->resolveCheckoutEmail($checkout);
        if ($recipient === null) {
            return;
        }

        Mail::to($recipient)->send(new OrderCreatedMail($checkout));
    }

    public function notifyOrderPaid(Order $order): void
    {
        $order->loadMissing('checkout');
        $recipient = $order->checkout !== null ? $this->resolveCheckoutEmail($order->checkout) : null;
        if ($recipient === null) {
            return;
        }

        Mail::to($recipient)->send(new OrderPaidMail($order));
    }

    public function notifyOrderShipped(Order $order): void
    {
        $order->loadMissing(['checkout', 'shipment']);
        $recipient = $order->checkout !== null ? $this->resolveCheckoutEmail($order->checkout) : null;
        if ($recipient === null) {
            return;
        }

        Mail::to($recipient)->send(new OrderShippedMail($order));
    }

    private function resolveCheckoutEmail(Checkout $checkout): ?string
    {
        $email = is_array($checkout->customer_snapshot)
            ? trim((string) ($checkout->customer_snapshot['email'] ?? ''))
            : '';

        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
            return $email;
        }

        $checkout->loadMissing('user:id,email');
        $userEmail = trim((string) ($checkout->user?->email ?? ''));

        return $userEmail !== '' && filter_var($userEmail, FILTER_VALIDATE_EMAIL) !== false ? $userEmail : null;
    }
}
