@extends('layouts.app')
@section('title', 'Masuk')

@section('content')
<div class="page-head">
  <h1>Masuk SafePay</h1>
  <p class="muted">Sistem pembayaran rekening bersama (escrow) yang aman dan transparan di atas blockchain.</p>
</div>

<div class="grid g2">
  <form method="POST" action="{{ route('login') }}" class="card" id="login-form">
    @csrf
    <h3>Login Akun</h3>
    <p class="muted small" style="margin:0 0 14px">Masukkan email dan password Anda, atau pilih salah satu akun demo di samping.</p>

    <label>Email
      <input id="login-email" name="email" type="email" value="{{ old('email') }}" required autofocus placeholder="nama@safepay.test">
    </label>
    <label>Password
      <input id="login-password" name="password" type="password" required placeholder="••••••••">
    </label>
    <button class="btn-go" style="width:100%">Masuk</button>
    <p class="muted small" style="margin:14px 0 0;text-align:center">
      Belum punya akun? <a href="{{ route('register') }}"><b>Buat akun baru</b></a>
    </p>
  </form>

  <div class="card">
    <h3>Akun Demo Siap Pakai</h3>
    <p class="muted small" style="margin:0 0 12px">Tap tombol <b>Isi</b> untuk mengisi email &amp; password (<code>password</code>) secara otomatis:</p>

    <div class="demo-acc">
      <div>
        <div><b>Andi</b> <span class="tag s1">Pembeli</span></div>
        <div class="mono muted">andi@safepay.test</div>
      </div>
      <button type="button" class="btn-s" onclick="fillDemo('andi@safepay.test')">Isi</button>
    </div>

    <div class="demo-acc">
      <div>
        <div><b>Budi</b> <span class="tag s2">Penjual</span></div>
        <div class="mono muted">budi@safepay.test</div>
      </div>
      <button type="button" class="btn-s" onclick="fillDemo('budi@safepay.test')">Isi</button>
    </div>

    <div class="demo-acc">
      <div>
        <div><b>Citra</b> <span class="tag s4">Validator</span></div>
        <div class="mono muted">citra@safepay.test</div>
      </div>
      <button type="button" class="btn-s" onclick="fillDemo('citra@safepay.test')">Isi</button>
    </div>

    <div class="demo-acc">
      <div>
        <div><b>Dinda</b> <span class="tag s3">Auditor</span></div>
        <div class="mono muted">dinda@safepay.test</div>
      </div>
      <button type="button" class="btn-s" onclick="fillDemo('dinda@safepay.test')">Isi</button>
    </div>
  </div>
</div>

<script>
function fillDemo(email) {
  document.getElementById('login-email').value = email;
  document.getElementById('login-password').value = 'password';
  document.getElementById('login-form').submit();
}
</script>
@endsection
