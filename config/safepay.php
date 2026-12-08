<?php

// Alamat kontrak dibaca dari blockchain/deployments.json (hasil scripts/deploy.ts).
// .env tetap menang kalau diisi, supaya bisa arahkan ke node lain tanpa edit file.
$deploy = json_decode(@file_get_contents(base_path('blockchain/deployments.json')) ?: '', true) ?: [];

return [
    'rpc' => env('SAFEPAY_RPC', $deploy['rpc'] ?? 'http://127.0.0.1:8545'),
    'public_rpc' => env('SAFEPAY_PUBLIC_RPC', env('SAFEPAY_RPC', $deploy['rpc'] ?? 'http://127.0.0.1:8545')),
    'chain_id' => (int) env('SAFEPAY_CHAIN_ID', $deploy['chainId'] ?? 31337),
    // 'dummy'  = wallet dummy + simulasi smart contract 100% di server (tanpa MetaMask & tanpa node eksternal).
    // 'manual' = server tanda tangan pakai akun Hardhat lokal (tanpa MetaMask).
    // 'wallet' = pengguna tanda tangan sendiri lewat MetaMask di browser.
    'mode' => env('SAFEPAY_MODE', 'dummy'),
    'token' => env('SAFEPAY_TOKEN', $deploy['token'] ?? ''),
    'escrow' => env('SAFEPAY_ESCROW', $deploy['escrow'] ?? ''),
    'arbiter' => env('SAFEPAY_ARBITER', $deploy['arbiter'] ?? ''),
];
