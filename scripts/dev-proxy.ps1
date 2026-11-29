# Dua instance Laravel (8001, 8002), Reverb, dan dua worker, untuk diuji lewat Nginx lokal.
#   powershell -ExecutionPolicy Bypass -File scripts\dev-proxy.ps1
# Prasyarat: Redis menyala. Di .env lokal: TRUSTED_PROXIES=*  (HANYA untuk uji ini).

$root = Split-Path $PSScriptRoot -Parent

function Start-Window([string]$title, [string]$command) {
    Start-Process powershell -ArgumentList '-NoExit', '-Command',
        "`$Host.UI.RawUI.WindowTitle = '$title'; Set-Location '$root'; $command"
}

Start-Window 'LogiTrack: Instance A (8001)' 'php artisan serve --port=8001'
Start-Window 'LogiTrack: Instance B (8002)' 'php artisan serve --port=8002'
Start-Window 'LogiTrack: Reverb'            'php artisan reverb:start --debug'
Start-Window 'LogiTrack: Worker'            'powershell -ExecutionPolicy Bypass -File scripts\start-worker.ps1'
Start-Window 'LogiTrack: Laporan'           'powershell -ExecutionPolicy Bypass -File scripts\start-worker.ps1 -Queues low'

Write-Host "Lima jendela dibuka. Nginx dijalankan terpisah (lihat panduan)."