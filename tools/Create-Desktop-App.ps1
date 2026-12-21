<#
  RP Master CRM - Desktop App shortcut maker (Windows)
  -----------------------------------------------------
  Ye script Chrome / Edge ka "app mode" use karke desktop par ek asli
  app shortcut banata hai:

     chrome.exe --app=<CRM URL> --user-data-dir=...

  Fayda:
    * URL bar / tabs nahi - sirf CRM
    * Apna alag window + apna session (browser se mix nahi hota)
    * Taskbar / Start Menu me pin kar sakte hain
    * LAN IP par bhi chalta hai (PWA install ke liye HTTPS zaroori hai,
      is shortcut ke liye nahi)

  Istemaal:
    Create-Desktop-App.bat ko double click karein (recommended)
    ya: powershell -ExecutionPolicy Bypass -File Create-Desktop-App.ps1 -Url "http://localhost/rp-crm/"
#>

param(
    [string]$Url = "http://localhost/rp-crm/",
    [string]$Name = "RP Master CRM"
)

$ErrorActionPreference = "Stop"

function Find-Browser {
    $candidates = @(
        "$env:ProgramFiles\Google\Chrome\Application\chrome.exe",
        "${env:ProgramFiles(x86)}\Google\Chrome\Application\chrome.exe",
        "$env:LOCALAPPDATA\Google\Chrome\Application\chrome.exe",
        "$env:ProgramFiles\Microsoft\Edge\Application\msedge.exe",
        "${env:ProgramFiles(x86)}\Microsoft\Edge\Application\msedge.exe"
    )
    foreach ($c in $candidates) { if (Test-Path $c) { return $c } }
    return $null
}

$browser = Find-Browser
if (-not $browser) {
    Write-Host ""
    Write-Host "  Chrome ya Edge nahi mila." -ForegroundColor Red
    Write-Host "  Pehle Chrome/Edge install karein, ya manually:" -ForegroundColor Yellow
    Write-Host "  Chrome -> menu -> Cast, save and share -> Install page as app"
    Write-Host ""
    Read-Host "Enter dabakar band karein"
    exit 1
}

$root      = Split-Path -Parent (Split-Path -Parent $MyInvocation.MyCommand.Path)
$icon      = Join-Path $root "assets\img\icons\icon.ico"
$profile   = Join-Path $env:LOCALAPPDATA "RPCrmApp"
$desktop   = [Environment]::GetFolderPath("Desktop")
$lnkPath   = Join-Path $desktop "$Name.lnk"

# Purana shortcut hata dein (dobara chalane par duplicate na bane)
if (Test-Path $lnkPath) { Remove-Item $lnkPath -Force }

$appArgs = "--app=$Url --user-data-dir=`"$profile`" --window-size=1440,900 --no-first-run --no-default-browser-check"

$shell = New-Object -ComObject WScript.Shell
$sc = $shell.CreateShortcut($lnkPath)
$sc.TargetPath       = $browser
$sc.Arguments        = $appArgs
$sc.WorkingDirectory = Split-Path $browser
$sc.Description      = "RP Master CRM - app window"
if (Test-Path $icon) { $sc.IconLocation = "$icon,0" }
$sc.Save()

# Start Menu shortcut bhi
$startDir = Join-Path $env:APPDATA "Microsoft\Windows\Start Menu\Programs"
$startLnk = Join-Path $startDir "$Name.lnk"
try {
    $sc2 = $shell.CreateShortcut($startLnk)
    $sc2.TargetPath       = $browser
    $sc2.Arguments        = $appArgs
    $sc2.WorkingDirectory = Split-Path $browser
    $sc2.Description      = "RP Master CRM - app window"
    if (Test-Path $icon) { $sc2.IconLocation = "$icon,0" }
    $sc2.Save()
} catch { }

Write-Host ""
Write-Host "  ✔ Desktop shortcut ban gaya: $lnkPath" -ForegroundColor Green
Write-Host "  ✔ Start Menu me bhi mil jayega: $Name" -ForegroundColor Green
Write-Host ""
Write-Host "  Browser : $browser"
Write-Host "  URL     : $Url"
Write-Host "  Profile : $profile"
Write-Host ""
Write-Host "  Ab desktop ke '$Name' icon se kholiye - URL bar ke bina app window khulegi."
Write-Host "  Pehli baar login karna hoga (session us app window me yaad rahega)."
Write-Host ""
Read-Host "Enter dabakar band karein"
