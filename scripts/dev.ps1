# Menyalakan semua proses pengembangan LogiTrack, masing-masing di jendela sendiri.
#   powershell -ExecutionPolicy Bypass -File scripts\dev.ps1
#
# Prasyarat: Redis menyala (di WSL: lihat catatan Phase 18).

$root = Split-Path $PSScriptRoot -Parent

$redis = Test-NetConnection 127.0.0.1 -Port 6379 -WarningAction SilentlyContinue
if (-not $redis.TcpTestSucceeded) {
    Write-Warning "Redis di 127.0.0.1:6379 tidak terjangkau. Nyalakan dulu, atau antrean dan sesi tidak akan jalan."
}

function Start-Window([string]$title, [string]$command) {
    Start-Process powershell -ArgumentList '-NoExit', '-Command',
        "`$Host.UI.RawUI.WindowTitle = '$title'; Set-Location '$root'; $command"
}

Start-Window 'LogiTrack: Web'     'php artisan serve'
Start-Window 'LogiTrack: Reverb'  'php artisan reverb:start --debug'
Start-Window 'LogiTrack: Worker'  'powershell -ExecutionPolicy Bypass -File scripts\start-worker.ps1'
Start-Window 'LogiTrack: Laporan' 'powershell -ExecutionPolicy Bypass -File scripts\start-worker.ps1 -Queues low'

Write-Host "Empat jendela dibuka. Tutup jendelanya untuk menghentikan prosesnya."