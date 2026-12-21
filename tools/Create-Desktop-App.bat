@echo off
chcp 65001 >nul
title RP Master CRM - Desktop App shortcut
cls
echo.
echo  ============================================
echo   RP Master CRM  -  Desktop App shortcut
echo  ============================================
echo.
echo  Ye ek app-window shortcut banata hai (URL bar ke bina).
echo.
echo  URL ka poora path likhein, jaise:
echo    http://localhost/rp-crm/
echo    http://192.168.1.5/rp-crm/
echo    https://crm.yourdomain.com/
echo.
set "APP_URL=http://localhost/rp-crm/"
set /p "APP_URL=CRM ka URL (Enter = %APP_URL%): "
if "%APP_URL%"=="" set "APP_URL=http://localhost/rp-crm/"

powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0Create-Desktop-App.ps1" -Url "%APP_URL%" -Name "RP Master CRM"
