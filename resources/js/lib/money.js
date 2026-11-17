export function formatIdr(amount) {
    const num = Number(amount || 0);
    const prefix = num < 0 ? '-Rp ' : 'Rp ';
    return prefix + new Intl.NumberFormat('id-ID').format(Math.abs(Math.trunc(num)));
}
