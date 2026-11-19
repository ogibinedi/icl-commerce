<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Pesanan Dikirim</title>
</head>
<body style="font-family: Arial, sans-serif; color: #1f2937; line-height: 1.5;">
    <h2 style="color: #165b33; margin-bottom: 8px;">Pesanan Dalam Pengiriman</h2>
    <p>Halo {{ $order->checkout?->customer_snapshot['name'] ?? 'Pelanggan' }},</p>
    <p>Pesanan <strong>{{ $order->code }}</strong> dari <strong>{{ $order->store?->name ?? 'Toko' }}</strong> telah diserahkan ke kurir pengiriman.</p>
    @if ($order->shipment)
        <ul>
            <li><strong>Kurir:</strong> {{ strtoupper($order->shipment->courier) }} ({{ $order->shipment->service }})</li>
            <li><strong>Nomor Resi:</strong> {{ $order->shipment->tracking_number }}</li>
        </ul>
    @endif
    <p>Anda dapat memantau status pengiriman melalui halaman akun atau endpoint pelacakan resi.</p>
</body>
</html>
