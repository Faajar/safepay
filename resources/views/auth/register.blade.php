@extends('layouts.app')
@section('title', 'Buat Akun')

@section('content')
<div class="page-head">
  <h1>Buat Akun SafePay</h1>
  <p class="muted">Daftar sebagai pembeli, penjual, atau auditor. Wallet bisa ditautkan sekarang atau nanti lewat MetaMask.</p>
</div>

@if ($errors->any())
  <div class="flash err">{{ $errors->first() }}</div>
@endif

<div class="grid g2">
  <form method="POST" action="{{ route('register') }}" class="card">
    @csrf
    <h3>Data Pendaftaran</h3>
    <label>Nama lengkap
      <input name="name" type="text" value="{{ old('name') }}" required autofocus placeholder="Contoh: Eka">
    </label>
    <label>Email
      <input name="email" type="email" value="{{ old('email') }}" required placeholder="eka@safepay.test">
    </label>
    <label>Peran
      <select name="role" required>
        <option value="buyer" @selected(old('role', 'buyer') === 'buyer')>Pembeli — buat &amp; bayar pesanan</option>
        <option value="seller" @selected(old('role') === 'seller')>Penjual — terima pesanan &amp; kirim barang</option>
        <option value="auditor" @selected(old('role') === 'auditor')>Auditor — pantau &amp; verifikasi blockchain</option>
      </select>
    </label>
    <label>Alamat wallet Ethereum (opsional)
      <input name="wallet_address" type="text" value="{{ old('wallet_address') }}" placeholder="0x… (boleh dikosongkan)">
    </label>
    <label>Password (minimal 6 karakter)
      <input name="password" type="password" minlength="6" required placeholder="Minimal 6 karakter">
    </label>
    <label>Ulangi password
      <input name="password_confirmation" type="password" minlength="6" required placeholder="Ketik ulang password">
    </label>
    <button class="btn-go" style="width:100%">Buat Akun</button>
    <p class="muted small" style="margin:14px 0 0;text-align:center">
      Sudah punya akun? <a href="{{ route('login') }}"><b>Masuk di sini</b></a>
    </p>
  </form>

  <div class="card">
    <h3>Informasi Wallet Demo</h3>
    <p class="muted small">
      Peran <b>Validator (Arbiter)</b> dikunci langsung di smart contract ke akun Citra sehingga tidak tersedia pada pendaftaran umum.
    </p>
    <p class="muted small">
      Jika mendaftar sebagai <b>Auditor</b>, Anda tidak memerlukan saldo maupun MetaMask untuk membuka Dashboard &amp; Explorer.
    </p>
    <p class="muted small" style="margin-bottom:6px">
      Untuk akun demo tambahan (Hardhat #4 dengan saldo <b>1.000.000 USDT</b>):
    </p>
    <code style="display:block;padding:10px">0x15d34AAf54267DB7D7c367839AAf71A00a2C6A65</code>
  </div>
</div>
@endsection
