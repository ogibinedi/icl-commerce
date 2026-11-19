<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Pesanan Dibuat</title>
</head>
<body style="font-family: Arial, sans-serif; color: #1f2937; line-height: 1.5;">
    <h2 style="color: #165b33; margin-bottom: 8px;">Pesanan Berhasil Dibuat</h2>
    <p>Halo {{ $checkout->customer_snapshot['name'] ?? 'Pelanggan' }},</p>
    <p>Transaksi checkout <strong>{{ $checkout->code }}</strong> telah berhasil dicatat dengan rincian:</p>
    <ul>
        @foreach ($checkout->orders as $order)
            <li>
                <strong>{{ $order->store?->name ?? 'Toko' }}</strong> ({{ $order->code }}):
                Rp {{ number_format($order->total, 0, ',', '.') }}
            </li>
        @endforeach
    </ul>
    <p><strong>Total Tagihan:</strong> Rp {{ number_format($checkout->grand_total, 0, ',', '.') }}</p>
    <p>Silakan selesaikan pembayaran sebelum {{ $checkout->expires_at?->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB.</p>
</body>
</html>
