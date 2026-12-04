# Undo docs\setup-kiosk-account.ps1: stop signing in to the Kiosk account
# automatically, and (optionally) delete the account and its files.
#
# Run from PowerShell opened with "Run as administrator":
#   powershell -ExecutionPolicy Bypass -File C:\xampp\htdocs\MG\docs\remove-kiosk-account.ps1

$ErrorActionPreference = 'Stop'
$KioskUser = 'Kiosk'
$Winlogon = 'HKLM:\SOFTWARE\Microsoft\Windows NT\CurrentVersion\Winlogon'

$identity = [Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()
if (-not $identity.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
    Write-Host ' Run this from PowerShell opened with "Run as administrator".' -ForegroundColor Red
    exit 1
}

Set-ItemProperty -Path $Winlogon -Name AutoAdminLogon -Value '0' -Type String
Remove-ItemProperty -Path $Winlogon -Name DefaultPassword -ErrorAction SilentlyContinue
Write-Host ' Automatic sign-in turned off.' -ForegroundColor Green

$answer = Read-Host " Also delete the '$KioskUser' account and its files? (y/N)"
if ($answer -match '^[yY]') {
    $user = Get-LocalUser -Name $KioskUser -ErrorAction SilentlyContinue
    if ($user) {
        Get-CimInstance Win32_UserProfile | Where-Object { $_.SID -eq $user.SID.Value } | Remove-CimInstance
        Remove-LocalUser -Name $KioskUser
        Write-Host " Account '$KioskUser' deleted." -ForegroundColor Green
    }
    Remove-Item 'C:\ProgramData\ACIKiosk' -Recurse -Force -ErrorAction SilentlyContinue
}

Write-Host ' Done. Restart the PC.'
