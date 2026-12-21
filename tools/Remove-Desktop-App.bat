@echo off
chcp 65001 >nul
title RP Master CRM - Remove app shortcut
echo.
echo  Desktop + Start Menu shortcut hata rahe hain...
echo.
powershell -NoProfile -ExecutionPolicy Bypass -Command ^
  "$n='RP Master CRM'; $d=[Environment]::GetFolderPath('Desktop'); $s=Join-Path $env:APPDATA 'Microsoft\Windows\Start Menu\Programs'; foreach($p in @((Join-Path $d ($n+'.lnk')), (Join-Path $s ($n+'.lnk')))){ if(Test-Path $p){ Remove-Item $p -Force; Write-Host ('  deleted: ' + $p) -ForegroundColor Green } }; Write-Host ''; Write-Host '  Note: app ka login session %LOCALAPPDATA%\RPCrmApp me hai. Usse hatane ke liye wo folder delete karein.' -ForegroundColor Yellow"
echo.
pause
