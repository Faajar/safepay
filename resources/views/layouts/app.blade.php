<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>SafePay — @yield('title', 'Blockchain Escrow')</title>
<link rel="stylesheet" href="/css/safepay.css?v={{ filemtime(public_path('css/safepay.css')) }}">
<script>
window.SAFEPAY = {
  escrow: "{{ config('safepay.escrow') }}",
  token: "{{ config('safepay.token') }}",
  rpc: "{{ config('safepay.public_rpc') }}",
  chainHex: "0x{{ dechex((int) config('safepay.chain_id')) }}",
  expectedWallet: "{{ auth()->user()?->address() ?? '' }}",
  routes: {
    wallet: "{{ route('wallet.bind') }}",
    walletUnbind: "{{ route('wallet.unbind') }}",
    tx: "{{ route('orders.tx', ['order' => '__ID__']) }}"
  }
};
</script>
</head>
<body>
@php
  $roleLabels = [
    'buyer' => 'Pembeli',
    'seller' => 'Penjual',
    'validator' => 'Validator',
    'auditor' => 'Auditor',
  ];
@endphp
<nav>
  <div class="brand-wrap">
    <span class="brand-icon">S</span>
    <span class="brand">SafePay</span>
  </div>

  @auth
    <div class="nav-links">
      <a href="{{ route('dashboard') }}" class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">Dashboard</a>
      <a href="{{ route('explorer') }}" class="nav-link {{ request()->routeIs('explorer*') ? 'active' : '' }}">Explorer</a>
    </div>

    <span class="sp"></span>

    <div class="nav-right">
      @if (in_array(config('safepay.mode'), ['wallet', 'dummy'], true))
        @php
          $boundWallet = auth()->user()->address();
          $isDummyMode = config('safepay.mode') === 'dummy';
        @endphp
        @if ($boundWallet)
          <span class="tag s3" data-wallet>● {{ $isDummyMode ? 'Dummy Wallet' : 'Wallet' }}: {{ substr($boundWallet, 0, 6).'…'.substr($boundWallet, -4) }}</span>
          <form method="POST" action="{{ route('wallet.unbind') }}" id="disconnect-wallet-form">
            @csrf
            <button type="button" id="disconnect-wallet" class="btn-danger btn-s">Putuskan Wallet</button>
          </form>
        @else
          <span class="tag s2" data-wallet>Wallet belum terhubung</span>
          @if ($isDummyMode)
            <button type="button" id="connect-dummy" class="btn-go btn-s">Hubungkan Wallet Dummy</button>
          @else
            <button id="connect" class="btn-go btn-s">Connect MetaMask</button>
          @endif
        @endif
      @else
        <span class="tag s2">Mode Demo Manual</span>
      @endif

      <span class="user-pill">
        {{ auth()->user()->name }}
        <span class="role-badge">{{ $roleLabels[auth()->user()->role] ?? auth()->user()->role }}</span>
      </span>

      <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button class="btn-s">Keluar</button>
      </form>
    </div>
  @endauth
</nav>

<main>
  <div id="flash" class="flash" style="display:none"></div>
  @if (session('status'))
    <div class="flash ok">{{ session('status') }}</div>
  @endif
  @if (session('error'))
    <div class="flash err">{{ session('error') }}</div>
  @endif
  @yield('content')
</main>

@auth
@if (config('safepay.mode') === 'dummy')
  {{-- Modal Hubungkan Dummy Wallet --}}
  <div id="dummy-connect-modal" class="modal-bg">
    <div class="modal-box">
      <div class="modal-head">
        <div>
          <span class="tag s1">SafePay Dummy Wallet</span>
          <h3 style="margin:6px 0 0">Hubungkan Wallet Simulasi</h3>
        </div>
        <button type="button" class="btn-s" data-close-modal="dummy-connect-modal">✕</button>
      </div>
      <p class="muted small" style="margin:0 0 14px">
        Tidak perlu MetaMask. Buat alamat wallet dummy baru secara instan lengkap dengan saldo demo <b>1.000.000 USDT</b>.
      </p>
      <button type="button" id="dw-gen-wallet" class="btn-go" style="width:100%">
        Buat &amp; Hubungkan Wallet Dummy Baru
      </button>
      <p class="muted small" style="margin:12px 0 6px;font-weight:600">Atau gunakan alamat dummy preset:</p>
      <div style="display:grid;gap:6px">
        <button type="button" class="btn-s" data-dummy-preset="0xf39Fd6e51aad88F6F4ce6aB8827279cffFb92266">Preset #1 · 0xf39F…2266 (Andi)</button>
        <button type="button" class="btn-s" data-dummy-preset="0x70997970C51812dc3A010C7d01b50e0d17dc79C8">Preset #2 · 0x7099…79C8 (Budi)</button>
        <button type="button" class="btn-s" data-dummy-preset="0x3C44CdDdB6a900fa2b585dd299e03d12FA4293BC">Preset #3 · 0x3C44…93BC (Citra)</button>
        <button type="button" class="btn-s" data-dummy-preset="0x90F79bf6EB2c4f870365E785982E1f101E93b906">Preset #4 · 0x90F7…b906 (Dinda)</button>
      </div>
    </div>
  </div>

  {{-- Modal Konfirmasi Tanda Tangan Transaksi Dummy Wallet --}}
  <div id="dummy-tx-modal" class="modal-bg">
    <div class="modal-box">
      <div class="modal-head">
        <div>
          <span class="tag s3">● SafePay Dummy Wallet</span>
          <h3 id="dw-tx-title" style="margin:6px 0 0">Konfirmasi Transaksi</h3>
        </div>
        <button type="button" class="btn-s" data-close-modal="dummy-tx-modal">✕</button>
      </div>

      <div class="modal-summary">
        <div class="modal-row"><span class="muted">Pesanan</span><b id="dw-tx-item">—</b></div>
        <div class="modal-row"><span class="muted">Dari Wallet</span><span id="dw-tx-from" class="mono">—</span></div>
        <div class="modal-row"><span class="muted">Kontrak Escrow</span><span id="dw-tx-to" class="mono">—</span></div>
        <div class="modal-row"><span class="muted">Nominal</span><b id="dw-tx-amount">0 USDT</b></div>
        <div class="modal-row"><span class="muted">Estimasi Gas</span><span class="small muted">~0.0001 ETH (Simulasi)</span></div>
      </div>

      <div id="dw-reason-wrap" style="display:none;margin-bottom:10px">
        <label style="margin-bottom:0">Alasan Sengketa
          <input id="dw-reason-input" type="text" maxlength="255" placeholder="Jelaskan kendala barang/pesanan...">
        </label>
      </div>

      <div class="modal-actions">
        <button type="button" data-close-modal="dummy-tx-modal">Batal</button>
        <button type="button" id="dw-tx-confirm" class="btn-go">Konfirmasi &amp; Tanda Tangani</button>
      </div>
    </div>
  </div>

  <script src="/js/dummy-wallet.js?v={{ filemtime(public_path('js/dummy-wallet.js')) }}"></script>
@elseif (config('safepay.mode') === 'wallet')
  <script src="/vendor/ethers.umd.min.js"></script>
  <script src="/js/safepay.js?v={{ filemtime(public_path('js/safepay.js')) }}"></script>
@endif
@endauth
</body>
</html>
