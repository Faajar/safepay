@extends('layouts.app')
@section('title', 'Verifikasi Transaksi')

@section('content')
<div class="page-head">
  <a href="{{ route('explorer') }}" class="small" style="font-weight:600">← Kembali ke Explorer</a>
  <h1 style="margin-top:6px">Verifikasi Transaksi</h1>
  <p class="muted">Membandingkan catatan database aplikasi dengan bukti asli yang tersimpan permanen di blockchain.</p>
</div>

<div class="card">
  <div class="small muted" style="font-weight:700;margin-bottom:4px">TRANSACTION HASH</div>
  <div class="mono" style="font-size:13px">{{ $txHash }}</div>
</div>

@if ($error)
  <div class="flash err" style="margin-top:14px">Node blockchain tidak bisa dihubungi: {{ $error }}</div>
@endif

@php
  $isValidChain = $onChain && ($onChain['status'] ?? '') === '0x1'
      && strtolower($onChain['to'] ?? '') === strtolower($escrow);
@endphp

@if (! $error)
  <div class="verify-banner {{ $isValidChain ? 'ok' : 'bad' }}">
    <div>
      <div style="font-weight:800;font-size:16px">
        {{ $isValidChain ? '✓ TERVERIFIKASI DI BLOCKCHAIN' : '✕ TIDAK TERVERIFIKASI' }}
      </div>
      <div class="small">
        {{ $isValidChain
            ? 'Transaksi ini sah, berhasil dieksekusi (0x1), dan ditujukan langsung ke smart contract SafePayEscrow.'
            : 'Transaksi tidak ditemukan, gagal dieksekusi, atau bukan menuju smart contract SafePayEscrow.' }}
      </div>
    </div>
    @if ($onChain && isset($onChain['blockNumber']))
      <span class="tag s3">Block #{{ hexdec($onChain['blockNumber']) }}</span>
    @endif
  </div>
@endif

<div class="grid g2" style="margin-top:16px">
  <div class="card">
    <h3 style="margin-bottom:12px">Catatan Aplikasi (Database)</h3>
    @if ($record)
      <div class="table-wrap">
      <table>
        <tbody>
          <tr><th>Event</th><td><span class="tag s2">{{ $record->event_type }}</span></td></tr>
          <tr><th>Pesanan</th><td><b>{{ $record->escrow?->order?->product_name ?? '—' }}</b></td></tr>
          <tr><th>Escrow ID</th><td>#{{ $record->escrow?->contract_id ?? '—' }}</td></tr>
          <tr><th>Status DB</th><td>{{ $record->escrow?->status ?? '—' }}</td></tr>
          <tr><th>Block</th><td>{{ $record->block_number ?? '—' }}</td></tr>
          <tr><th>Dicatat</th><td>{{ $record->created_at }}</td></tr>
        </tbody>
      </table>
      </div>
    @else
      <p class="muted small">Hash ini tidak ditemukan di database aplikasi. Jika bukti blockchain di sebelah kanan ada, artinya data on-chain tetap utuh meskipun catatan database dihapus.</p>
    @endif
  </div>

  <div class="card">
    <h3 style="margin-bottom:12px">Bukti Asli Blockchain</h3>
    @if ($onChain)
      <div class="table-wrap">
      <table>
        <tbody>
          <tr><th>Status Eksekusi</th><td>
            <span class="tag {{ ($onChain['status'] ?? '') === '0x1' ? 's3' : 's5' }}">
              {{ ($onChain['status'] ?? '') === '0x1' ? 'SUKSES (0x1)' : 'GAGAL' }}
            </span>
          </td></tr>
          <tr><th>Block</th><td><b>#{{ isset($onChain['blockNumber']) ? hexdec($onChain['blockNumber']) : '—' }}</b></td></tr>
          <tr><th>Dari</th><td class="mono">{{ $onChain['from'] ?? '—' }}</td></tr>
          <tr><th>Ke (Kontrak)</th><td class="mono">{{ $onChain['to'] ?? '—' }}</td></tr>
          <tr><th>Gas Terpakai</th><td>{{ isset($onChain['gasUsed']) ? number_format(hexdec($onChain['gasUsed']), 0, ',', '.') : '—' }}</td></tr>
          <tr><th>Jumlah Event Log</th><td>{{ count($onChain['logs'] ?? []) }}</td></tr>
        </tbody>
      </table>
      </div>
    @else
      <p class="muted small">Transaksi tidak ditemukan di jaringan blockchain.</p>
    @endif
  </div>
</div>
@endsection
