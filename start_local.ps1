# JotnoHealthcare — Local All-in-One Launcher (Windows PowerShell)
$root = Split-Path -Parent $MyInvocation.MyCommand.Path
$py = Join-Path $root "ml-service\venv\Scripts\python.exe"

Write-Host "Starting JotnoHealthcare Local Stack..." -ForegroundColor Cyan

Start-Process powershell -ArgumentList "-NoExit", "-Command", "cd '$root\ml-service'; & '$py' app.py" -WindowStyle Normal
Start-Process powershell -ArgumentList "-NoExit", "-Command", "cd '$root\backend'; php artisan serve --host=127.0.0.1 --port=8000" -WindowStyle Normal
Start-Process powershell -ArgumentList "-NoExit", "-Command", "cd '$root\signaling-server'; node server.js" -WindowStyle Normal
Start-Process powershell -ArgumentList "-NoExit", "-Command", "cd '$root\frontend'; npm run dev" -WindowStyle Normal

Write-Host "Services launching:" -ForegroundColor Green
Write-Host "  Frontend:         http://localhost:5173"
Write-Host "  Laravel API:      http://127.0.0.1:8000/api/health"
Write-Host "  Flask ML Service: http://127.0.0.1:5005/api/health"
Write-Host "  WebRTC Signaling: ws://127.0.0.1:8081"
