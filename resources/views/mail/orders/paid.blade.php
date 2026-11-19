<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Pembayaran Dikonfirmasi</title>
</head>
<body style="font-family: Arial, sans-serif; color: #1f2937; line-height: 1.5;">
    <h2 style="color: #165b33; margin-bottom: 8px;">Pembayaran Terkonfirmasi</h2>
    <p>Halo {{ $order->checkout?->customer_snapshot['name'] ?? 'Pelanggan' }},</p>
    <p>Pembayaran untuk pesanan <strong>{{ $order->code }}</strong> di toko <strong>{{ $order->store?->name ?? 'Toko' }}</strong> telah kami terima.</p>
    <p><strong>Total Dibayar:</strong> Rp {{ number_format($order->total, 0, ',', '.') }}</p>
    <p>Tim toko akan segera memproses dan mengemas pesanan Anda.</p>
</body>
</html>
