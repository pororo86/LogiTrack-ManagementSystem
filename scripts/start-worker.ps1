# Menjalankan worker antrean dan menghidupkannya kembali bila berhenti.
#
#   powershell -ExecutionPolicy Bypass -File scripts\start-worker.ps1                    (antrean high,default)
#   powershell -ExecutionPolicy Bypass -File scripts\start-worker.ps1 -Queues low        (laporan besar)
#
# Hentikan dengan Ctrl+C.

param(
    [string]$Queues = 'high,default'
)

Set-Location (Join-Path $PSScriptRoot '..')

Write-Host "Worker antrean: $Queues  (Ctrl+C untuk berhenti)"

while ($true) {
    php artisan queue:work redis --queue=$Queues --tries=3 --sleep=1 --timeout=180 --max-time=3600 --max-jobs=500
    Write-Host "Worker berhenti (kode $LASTEXITCODE). Memulai ulang dalam 3 detik..."
    Start-Sleep -Seconds 3
}