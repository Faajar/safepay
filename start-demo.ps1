# Jalankan seluruh stack SafePay Demo (Hardhat + Deploy + Laravel + Cloudflare Tunnel)
# Penggunaan: powershell -ExecutionPolicy Bypass -File .\start-demo.ps1

$ErrorActionPreference = "Stop"
$root = Split-Path -Parent $MyInvocation.MyCommand.Path
$cloudflared = "$env:LOCALAPPDATA\cloudflared\cloudflared.exe"

Write-Host "1. Menyalakan Hardhat Node di jendela baru..." -ForegroundColor Cyan
Start-Process powershell -ArgumentList "-NoExit", "-Command", "Set-Location '$root\blockchain'; npm run node"

Write-Host "   Menunggu node Hardhat siap di 127.0.0.1:8545..."
for ($i = 0; $i -lt 30; $i++) {
    Start-Sleep -Seconds 1
    try {
        $null = Invoke-RestMethod -Uri "http://127.0.0.1:8545" -Method Post -ContentType "application/json" -Body '{"jsonrpc":"2.0","method":"eth_chainId","params":[],"id":1}' -TimeoutSec 2
        break
    } catch {}
}

Write-Host "2. Deploy smart contract & mint saldo awal..." -ForegroundColor Cyan
Push-Location "$root\blockchain"
npm run deploy
Pop-Location

Write-Host "3. Reset & seed database agar sinkron dengan blockchain baru..." -ForegroundColor Cyan
Push-Location $root
php artisan migrate:fresh --seed --force
Pop-Location

Write-Host "4. Menyalakan server Laravel di http://127.0.0.1:8010..." -ForegroundColor Cyan
Start-Process powershell -ArgumentList "-NoExit", "-Command", "Set-Location '$root'; php artisan serve --host=127.0.0.1 --port=8010"
Start-Sleep -Seconds 2

if (Test-Path $cloudflared) {
    Write-Host "5. Membuka link HTTPS publik (Cloudflare Tunnel)..." -ForegroundColor Green
    Write-Host "   Salin URL https://*.trycloudflare.com yang muncul di bawah ini untuk dibagikan!" -ForegroundColor Yellow
    & $cloudflared tunnel --url http://127.0.0.1:8010
} else {
    Write-Host "SafePay berjalan lokal di http://127.0.0.1:8010" -ForegroundColor Green
    Write-Host "(cloudflared tidak ditemukan di $cloudflared)" -ForegroundColor Yellow
}
