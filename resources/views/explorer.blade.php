@extends('layouts.app')
@section('title', 'Blockchain Explorer')

@section('content')
<div class="page-head">
  <h1>Blockchain Explorer</h1>
  <p class="muted">Halaman audit baca-saja untuk memeriksa status smart contract, block number, dan bukti transaction hash secara transparan.</p>
</div>

<div class="grid g4">
  <div class="kpi kpi-blue">
    <span class="kpi-label">Dana Terkunci di Kontrak</span>
    <b>{{ $chainBalance === null ? 'Offline' : number_format($chainBalance, 0, ',', '.').' USDT' }}</b>
  </div>
  <div class="kpi kpi-ok">
    <span class="kpi-label">Total Escrow On-Chain</span>
    <b>{{ $escrows->count() }}</b>
  </div>
  <div class="kpi kpi-warn">
    <span class="kpi-label">Transaksi Tercatat</span>
    <b>{{ $txs->count() }}</b>
  </div>
  <div class="kpi kpi-slate">
    <span class="kpi-label">Alamat Kontrak Escrow</span>
    <span class="mono" style="display:block;margin-top:4px">{{ config('safepay.escrow') }}</span>
  </div>
</div>

<form method="GET" action="{{ route('explorer') }}" class="card bar" style="margin-top:16px">
  <label>Cari atau Verifikasi Transaction Hash
    <input name="tx" value="{{ $query }}" placeholder="Tempel hash transaksi 0x…">
  </label>
  <div style="flex:0 0 auto"><button class="btn-go">Cari Hash</button></div>
</form>

@if ($query && preg_match('/^0x[a-fA-F0-9]{64}$/', $query))
  <div class="flash ok" style="margin-top:12px">
    Hash valid terdeteksi.
    <a href="{{ route('explorer.verify', ['tx' => $query]) }}" style="margin-left:8px;font-weight:700">
      Verifikasi langsung ke blockchain →
    </a>
  </div>
@endif

<h2>Status Escrow di Smart Contract</h2>
<div class="card" style="padding:0;overflow:hidden">
<div class="table-wrap">
<table class="mob-cards">
  <thead><tr><th>Escrow ID</th><th>Pesanan</th><th>Pembeli (On-Chain)</th><th>Penjual (On-Chain)</th><th>Nominal</th><th>Status</th><th>Deadline</th></tr></thead>
  <tbody>
    @forelse ($escrows as $escrow)
      @php
        $c = $escrow->getAttribute('chain');
        $tone = ['FUNDED' => 's1', 'SHIPPED' => 's2', 'RELEASED' => 's3', 'REFUNDED' => 's4', 'DISPUTED' => 's5'][$c['status'] ?? ''] ?? '';
      @endphp
      <tr>
        <td data-label="Escrow ID"><b>#{{ $escrow->contract_id }}</b></td>
        <td data-label="Pesanan">{{ $escrow->order?->product_name ?? '—' }}</td>
        @if ($c)
          <td data-label="Pembeli (On-Chain)" class="mono">{{ $c['buyer'] }}</td>
          <td data-label="Penjual (On-Chain)" class="mono">{{ $c['seller'] }}</td>
          <td data-label="Nominal"><b>{{ number_format($c['amount'], 0, ',', '.') }} USDT</b></td>
          <td data-label="Status"><span class="tag {{ $tone }}">{{ $c['status'] }}</span></td>
          <td data-label="Deadline" class="small muted">{{ date('d M Y H:i', $c['deadline']) }}</td>
        @else
          <td colspan="5" class="muted small">Node blockchain tidak bisa dibaca</td>
        @endif
      </tr>
    @empty
      <tr><td colspan="7" class="muted" style="text-align:center;padding:24px">Belum ada escrow tercatat di smart contract.</td></tr>
    @endforelse
  </tbody>
</table>
</div>
</div>

<h2>Riwayat Transaksi Tercatat</h2>
<div class="card" style="padding:0;overflow:hidden">
<div class="table-wrap">
<table class="mob-cards">
  <thead><tr><th>Waktu</th><th>Event</th><th>Pesanan</th><th>Block</th><th>Transaction Hash</th><th>Bukti</th></tr></thead>
  <tbody>
    @forelse ($txs as $tx)
      <tr>
        <td data-label="Waktu" class="small muted">{{ $tx->created_at->format('d M H:i:s') }}</td>
        <td data-label="Event"><span class="tag s2">{{ $tx->event_type }}</span></td>
        <td data-label="Pesanan" class="small"><b>{{ $tx->escrow?->order?->product_name ?? '—' }}</b></td>
        <td data-label="Block"><b>#{{ $tx->block_number ?? '—' }}</b></td>
        <td data-label="Transaction Hash" class="mono">{{ $tx->tx_hash }}</td>
        <td data-label="Verifikasi"><a href="{{ route('explorer.verify', ['tx' => $tx->tx_hash]) }}" style="font-weight:600">Periksa bukti →</a></td>
      </tr>
    @empty
      <tr><td colspan="6" class="muted" style="text-align:center;padding:24px">Belum ada transaksi. Jalankan pembayaran di <a href="{{ route('dashboard') }}">Dashboard</a>.</td></tr>
    @endforelse
  </tbody>
</table>
</div>
</div>
@endsection
