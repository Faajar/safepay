@extends('layouts.app')
@section('title', 'Dashboard')

@section('content')
@php
  $isBuyer = $user->hasRole('buyer');
  $isSeller = $user->hasRole('seller');
  $isValidator = $user->hasRole('validator');
  $isAuditor = $user->hasRole('auditor');

  $roleDesc = match ($user->role) {
    'buyer' => 'Buat pesanan, kunci dana lewat escrow, dan konfirmasi saat barang diterima.',
    'seller' => 'Pantau pesanan masuk yang dananya sudah aman di escrow, lalu tandai pengiriman.',
    'validator' => 'Pantau seluruh transaksi dan putuskan penyelesaian jika terjadi sengketa.',
    default => 'Akses baca-saja untuk memantau seluruh transaksi dan memeriksa bukti on-chain.',
  };

  $statusLabel = [
    'CREATED' => 'Menunggu Pembayaran',
    'FUNDED' => 'Dana Dikunci di Escrow',
    'SHIPPED' => 'Barang Sedang Dikirim',
    'RELEASED' => 'Selesai — Dana Cair ke Penjual',
    'REFUNDED' => 'Dana Dikembalikan ke Pembeli',
    'DISPUTED' => 'Dalam Sengketa',
  ];

  $shortAddr = fn (?string $a) => $a ? substr($a, 0, 6).'…'.substr($a, -4) : 'belum ada';
@endphp

<div class="page-head">
  <h1>Dashboard {{ $user->name }}</h1>
  <p class="muted">{{ $roleDesc }}</p>
</div>

<div class="grid g4">
  <div class="kpi kpi-ok">
    <span class="kpi-label">Saldo Wallet Anda</span>
    <b data-bal="mine">{{ $myBalance !== null ? number_format($myBalance, 0, ',', '.').' USDT' : 'n/a' }}</b>
    <div style="display:flex;align-items:center;justify-content:space-between;gap:6px;margin-top:4px;flex-wrap:wrap">
      <span class="kpi-sub mono" style="margin:0">{{ $shortAddr($user->address()) }}</span>
      @if ($mode === 'dummy' && $user->address())
        <form method="POST" action="{{ route('wallet.topup') }}" style="margin:0">
          @csrf
          <button type="submit" class="btn-s" style="min-height:28px;padding:3px 8px;font-size:11.5px">+1.000 USDT</button>
        </form>
      @endif
    </div>
  </div>
  <div class="kpi kpi-blue">
    <span class="kpi-label">Dana Terkunci di Escrow</span>
    <b data-bal="escrow">{{ $chainBalance === null ? 'n/a' : number_format($chainBalance, 0, ',', '.').' USDT' }}</b>
    <span class="kpi-sub">Disimpan di smart contract</span>
  </div>
  <div class="kpi kpi-warn">
    <span class="kpi-label">Pesanan Terlihat</span>
    <b>{{ $orders->count() }}</b>
    <span class="kpi-sub">Sinkron antar semua device</span>
  </div>
  <div class="kpi kpi-slate">
    <span class="kpi-label">Status Jaringan</span>
    <b style="font-size:15px">{{ $chainBalance !== null ? '● Terhubung' : '○ Offline' }}</b>
    <span class="kpi-sub">{{ $mode === 'dummy' ? 'SafePay Simulated Chain (31337)' : 'Hardhat Local ('.config('safepay.chain_id').')' }}</span>
  </div>
</div>

@if ($isBuyer)
  <h2>Buat Pesanan Baru</h2>
  <form method="POST" action="{{ route('orders.store') }}" class="card bar">
    @csrf
    <label>Pilih Penjual
      <select name="seller_id" required>
        @foreach ($sellers as $seller)
          <option value="{{ $seller->id }}">{{ $seller->name }} ({{ $shortAddr($seller->address()) }})</option>
        @endforeach
      </select>
    </label>
    <label>Nama Barang / Jasa
      <input name="product_name" required placeholder="Contoh: Sepatu Sneakers">
    </label>
    <label>Nominal (USDT)
      <input name="amount" type="number" min="1" value="200" required>
    </label>
    <div style="flex:0 0 auto"><button class="btn-go">Buat Pesanan</button></div>
  </form>
@endif

<h2>Daftar Pesanan</h2>

<div class="order-list">
  @forelse ($orders as $order)
    @php
      $escrow = $order->escrow;
      $contract = $escrow?->contract_id;
      $chain = $escrow?->getAttribute('chain');
      $status = $chain['status'] ?? $escrow?->status ?? 'CREATED';
      $tone = ['CREATED' => 's1', 'FUNDED' => 's1', 'SHIPPED' => 's2', 'RELEASED' => 's3', 'REFUNDED' => 's4', 'DISPUTED' => 's5'][$status] ?? '';
      $mismatch = $chain && $escrow && $escrow->status !== $chain['status'];

      $mineBuyer = $isBuyer && $order->buyer_id === $user->id;
      $mineSeller = $isSeller && $order->seller_id === $user->id;
      $manual = $mode === 'manual';
      $deadlineTxt = $escrow?->deadline ? date('d M Y H:i', (int) $escrow->deadline) : null;

      // Progress 4 tahap
      $step1 = $status === 'CREATED' ? 'now' : 'done';
      $step2 = match ($status) {
        'CREATED' => '',
        'FUNDED' => 'now',
        'DISPUTED' => 'alert',
        default => 'done',
      };
      $step3 = match ($status) {
        'CREATED', 'FUNDED' => '',
        'SHIPPED' => 'now',
        'DISPUTED' => 'alert',
        'REFUNDED' => '',
        default => 'done',
      };
      $step4 = match ($status) {
        'RELEASED' => 'done',
        'REFUNDED' => 'done',
        'DISPUTED' => 'alert',
        default => '',
      };

      $nextHint = match ($status) {
        'CREATED' => $mineBuyer
          ? ['cls' => '', 'text' => 'Langkah selanjutnya: Klik "Bayar & kunci dana" untuk mengunci pembayaran di smart contract.']
          : ['cls' => '', 'text' => 'Menunggu pembeli melakukan pembayaran ke smart contract.'],
        'FUNDED' => $mineSeller
          ? ['cls' => 'ok', 'text' => 'Dana pembeli sudah aman dikunci di escrow. Silakan kirim barang lalu klik "Tandai dikirim".']
          : ['cls' => 'ok', 'text' => 'Dana sudah terkunci aman di smart contract. Menunggu penjual mengirim barang.'],
        'SHIPPED' => $mineBuyer
          ? ['cls' => 'warn', 'text' => 'Penjual sudah mengirim barang. Jika barang sesuai, klik "Barang diterima" agar dana cair ke penjual.']
          : ['cls' => 'warn', 'text' => 'Barang sedang dikirim. Menunggu konfirmasi penerimaan dari pembeli.'],
        'RELEASED' => ['cls' => 'ok', 'text' => 'Transaksi selesai. Smart contract telah melepaskan dana ke wallet penjual.'],
        'REFUNDED' => ['cls' => '', 'text' => 'Transaksi dibatalkan/di-refund. Dana telah dikembalikan ke wallet pembeli.'],
        'DISPUTED' => $isValidator
          ? ['cls' => 'bad', 'text' => 'Pesanan ini sedang disengketakan. Periksa alasannya lalu putuskan dana ke penjual atau pembeli.']
          : ['cls' => 'bad', 'text' => 'Pesanan sedang dalam sengketa. Dana ditahan hingga Validator memberikan keputusan.'],
        default => null,
      };
    @endphp

    <div class="order-card">
      <div class="order-top">
        <div>
          <div>
            <span class="order-id">ORDER #{{ $order->id }}</span>
            <span class="tag {{ $tone }}">{{ $statusLabel[$status] ?? $status }}</span>
            @if ($mismatch)
              <span class="tag s5">⚠ DB TIDAK SINKRON</span>
            @endif
          </div>
          <div class="order-title" style="margin-top:6px">{{ $order->product_name }}</div>
        </div>
        <div class="order-price">{{ number_format($order->amount, 0, ',', '.') }} USDT</div>
      </div>

      <div class="stepper">
        <div class="step {{ $step1 }}"><span class="num">1</span>Pesanan Dibuat</div>
        <div class="step {{ $step2 }}"><span class="num">2</span>Dana Dikunci</div>
        <div class="step {{ $step3 }}"><span class="num">3</span>Dikirim</div>
        <div class="step {{ $step4 }}">
          <span class="num">4</span>
          {{ $status === 'REFUNDED' ? 'Dana Refund' : ($status === 'DISPUTED' ? 'Sengketa' : 'Dana Cair') }}
        </div>
      </div>

      <div class="order-meta">
        <div class="meta-item">
          <span class="meta-k">Pembeli</span>
          <b>{{ $order->buyer->name }}</b>
          <div class="mono muted">{{ $shortAddr($order->buyer->address()) }}</div>
        </div>
        <div class="meta-item">
          <span class="meta-k">Penjual</span>
          <b>{{ $order->seller->name }}</b>
          <div class="mono muted">{{ $shortAddr($order->seller->address()) }}</div>
        </div>
        <div class="meta-item">
          <span class="meta-k">Status Database vs Blockchain</span>
          <div>
            DB: <b>{{ $escrow?->status ?? 'BELUM TERCATAT' }}</b> ·
            Chain: <b>{{ $chain ? $chain['status'].' (#'.$contract.')' : '—' }}</b>
          </div>
          @if ($chain)
            <div class="small" style="color:{{ $mismatch ? 'var(--bad)' : 'var(--ok)' }};font-weight:600">
              {{ $mismatch ? '⚠ Data database diubah — mengikuti status blockchain' : '✓ Sinkron dengan smart contract' }}
            </div>
          @endif
        </div>
      </div>

      @if ($escrow?->dispute)
        <div class="hint-box bad">
          <b>Alasan Sengketa:</b> {{ $escrow->dispute->reason }}
          @if ($escrow->dispute->resolution)
            <div class="small" style="margin-top:3px"><b>Keputusan:</b> {{ $escrow->dispute->resolution }}</div>
          @endif
        </div>
      @elseif ($nextHint)
        <div class="hint-box {{ $nextHint['cls'] }}">{{ $nextHint['text'] }}</div>
      @endif

      <div class="order-actions">
        @if ($mineBuyer && $status === 'CREATED')
          @include('partials.action', ['act' => 'pay', 'label' => 'Bayar & Kunci Dana', 'primary' => true, 'manual' => $manual, 'order' => $order, 'contract' => $contract, 'extra' => []])
        @endif

        @if ($mineSeller && $status === 'FUNDED')
          @include('partials.action', ['act' => 'ship', 'label' => 'Tandai Barang Dikirim', 'primary' => true, 'manual' => $manual, 'order' => $order, 'contract' => $contract, 'extra' => []])
        @endif

        @if ($mineBuyer && $status === 'SHIPPED')
          @include('partials.action', ['act' => 'confirm', 'label' => 'Konfirmasi Barang Diterima', 'primary' => true, 'manual' => $manual, 'order' => $order, 'contract' => $contract, 'extra' => []])
        @endif

        @if (($mineBuyer || $mineSeller) && in_array($status, ['FUNDED', 'SHIPPED'], true))
          @include('partials.action', ['act' => 'dispute', 'label' => 'Ajukan Sengketa', 'primary' => false, 'manual' => $manual, 'order' => $order, 'contract' => $contract, 'extra' => ['reason' => 'Barang tidak sesuai deskripsi']])
        @endif

        @if ($mineBuyer && in_array($status, ['FUNDED', 'SHIPPED'], true))
          @include('partials.action', ['act' => 'refund', 'label' => $status === 'FUNDED' ? 'Batalkan & Refund' : 'Refund (Setelah Deadline)', 'primary' => false, 'manual' => $manual, 'order' => $order, 'contract' => $contract, 'extra' => []])
        @endif

        @if ($isValidator && $status === 'DISPUTED')
          @include('partials.action', ['act' => 'resolve', 'label' => 'Putuskan → Dana ke Penjual', 'primary' => true, 'manual' => $manual, 'order' => $order, 'contract' => $contract, 'extra' => ['to_seller' => 1]])
          @include('partials.action', ['act' => 'resolve', 'label' => 'Putuskan → Refund ke Pembeli', 'primary' => false, 'manual' => $manual, 'order' => $order, 'contract' => $contract, 'extra' => ['to_seller' => 0]])
        @endif

        @if ($mineBuyer && ! $escrow)
          <form method="POST" action="{{ route('orders.destroy', ['order' => $order->id]) }}" style="display:inline"
                onsubmit="return confirm('Hapus pesanan #{{ $order->id }}? Belum ada dana di kontrak.')">
            @csrf
            <button type="submit" class="btn-danger btn-s">Hapus Pesanan</button>
          </form>
        @endif

        @if ($isAuditor)
          <a href="{{ route('explorer') }}" class="btn-link btn-s">Periksa Bukti di Explorer →</a>
        @endif
      </div>

      @if ($deadlineTxt && in_array($status, ['FUNDED', 'SHIPPED'], true))
        <div class="small muted" style="margin-top:8px">Batas waktu refund: {{ $deadlineTxt }}</div>
      @endif

      @if ($escrow?->transactions->count())
        <div class="order-txs">
          <div class="small muted" style="font-weight:700;margin-bottom:4px">Riwayat Transaksi Blockchain</div>
          @foreach ($escrow->transactions as $tx)
            <div class="tx-row">
              <div>
                <span class="tag s2">{{ $tx->event_type }}</span>
                <span class="mono muted" style="margin-left:6px">{{ substr($tx->tx_hash, 0, 14).'…'.substr($tx->tx_hash, -8) }}</span>
              </div>
              <a href="{{ route('explorer.verify', ['tx' => $tx->tx_hash]) }}" class="small" style="font-weight:600">Lihat bukti →</a>
            </div>
          @endforeach
        </div>
      @endif
    </div>
  @empty
    <div class="card muted" style="text-align:center;padding:32px">
      Belum ada pesanan.
      @if ($isBuyer)
        Buat pesanan pertama Anda menggunakan form di atas.
      @endif
    </div>
  @endforelse
</div>

<p class="muted small" style="margin-top:18px">
  Status dan saldo selalu dibaca langsung dari smart contract melalui <code>eth_call</code> — bukan dari database lokal.
</p>
@endsection
