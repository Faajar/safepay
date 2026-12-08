{{--
  Satu tempat render aksi pesanan, tiga mode:
  - dummy: form POST ke orders.manual yang dicegat oleh Modal Konfirmasi Dummy Wallet (dummy-wallet.js).
  - manual: form POST langsung ke orders.manual (server tanda tangan via Hardhat lokal).
  - wallet: tombol data-act yang ditangani safepay.js (tanda tangan MetaMask).
--}}
@php
  $cls = trim(($primary ? 'btn-go ' : '') . 'btn-s');
  $isDummy = ($mode ?? config('safepay.mode')) === 'dummy';
@endphp

@if ($isDummy)
  <form method="POST" action="{{ route('orders.manual', ['order' => $order->id]) }}" style="display:inline"
        class="dummy-action-form"
        data-act="{{ $act }}"
        data-label="{{ $label }}"
        data-amount="{{ $order->amount }}"
        data-product="{{ $order->product_name }}">
    @csrf
    <input type="hidden" name="action" value="{{ $act }}">
    @foreach ($extra as $key => $value)
      <input type="hidden" name="{{ $key }}" value="{{ $value }}">
    @endforeach
    <button type="submit" class="{{ $cls }}">{{ $label }}</button>
  </form>
@elseif ($manual)
  <form method="POST" action="{{ route('orders.manual', ['order' => $order->id]) }}" style="display:inline"
        onsubmit="const b=this.querySelector('button'); if(b){b.disabled=true; b.textContent='Memproses…';}">
    @csrf
    <input type="hidden" name="action" value="{{ $act }}">
    @foreach ($extra as $key => $value)
      <input type="hidden" name="{{ $key }}" value="{{ $value }}">
    @endforeach
    <button type="submit" class="{{ $cls }}">{{ $label }}</button>
  </form>
@else
  <button type="button" class="{{ $cls }}" data-act="{{ $act }}" data-order="{{ $order->id }}"
          data-contract="{{ $contract ?? 0 }}"
          @if ($act === 'pay')
            data-seller="{{ $order->seller->address() }}" data-amount="{{ $order->amount }}"
            data-deadline="{{ now()->addSeconds(30 * 86400)->timestamp }}"
          @endif
          @if ($act === 'resolve' && isset($extra['to_seller']))
            data-to-seller="{{ $extra['to_seller'] }}"
          @endif>{{ $label }}</button>
@endif
