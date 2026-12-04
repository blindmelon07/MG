# ACI Smart Information Kiosk - kiosk account setup (replaces Windows "Set up a kiosk")
#
# Windows' built-in kiosk mode (Assigned Access) froze Edge when the network
# was unplugged, while plain Edge in kiosk mode keeps working offline. This
# sets up the same locked-down experience without Assigned Access:
#
#   - a standard (non-admin) local account "Kiosk", no password;
#   - the PC signs in to it automatically at startup;
#   - its "desktop" is docs\kiosk-shell.ps1: Edge full screen on
#     http://localhost/, reopened if closed. No taskbar, Start menu or desktop;
#   - Task Manager, Lock and Change password are disabled for it.
#
# HOW TO RUN (as administrator, two passes):
#   Right-click PowerShell > Run as administrator, then:
#     powershell -ExecutionPolicy Bypass -File C:\xampp\htdocs\MG\docs\setup-kiosk-account.ps1
#   Pass 1 creates the account. Restart: the PC signs in to Kiosk with a normal
#   desktop once. Press Ctrl+Alt+Del > Sign out, sign in as admin and run the
#   same command again. Pass 2 locks the account down. Restart.
#
# To get back to admin: Ctrl+Alt+Del > Sign out, then sign in as admin.
# To undo everything: docs\remove-kiosk-account.ps1

$ErrorActionPreference = 'Stop'
$KioskUser = 'Kiosk'
$InstallDir = 'C:\ProgramData\ACIKiosk'
$ShellScript = Join-Path $InstallDir 'kiosk-shell.ps1'
$ShellCommand = "powershell.exe -NoProfile -WindowStyle Hidden -ExecutionPolicy Bypass -File `"$ShellScript`""
$Winlogon = 'HKLM:\SOFTWARE\Microsoft\Windows NT\CurrentVersion\Winlogon'

function Write-Step($text) { Write-Host ''; Write-Host " $text" -ForegroundColor Cyan }
function Write-Ok($text) { Write-Host "    OK  $text" -ForegroundColor Green }
function Write-Note($text) { Write-Host "    !   $text" -ForegroundColor Yellow }

# --- Must be administrator ---------------------------------------------------
$identity = [Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()
if (-not $identity.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
    Write-Host ''
    Write-Host ' Run this from PowerShell opened with "Run as administrator".' -ForegroundColor Red
    exit 1
}
if ($env:USERNAME -eq $KioskUser) {
    Write-Host " Sign in as the administrator account to run this, not as $KioskUser." -ForegroundColor Red
    exit 1
}

Write-Host ''
Write-Host ' ACI Kiosk account setup' -ForegroundColor White
Write-Host ' -----------------------'

# --- 1. Remove Windows' built-in kiosk (Assigned Access) ---------------------
Write-Step '[1/5] Removing the Windows built-in kiosk (it froze offline)'
$cleared = $false
try {
    if (Get-Command Clear-AssignedAccess -ErrorAction SilentlyContinue) {
        Clear-AssignedAccess -ErrorAction Stop
        $cleared = $true
    }
} catch {}
if ($cleared) {
    Write-Ok 'Assigned Access cleared.'
} else {
    Write-Note 'Could not clear it automatically. If you set one up, remove it in'
    Write-Note 'Settings > Accounts > Other users > Set up a kiosk > Kiosk > Remove kiosk.'
}

# --- 2. The Kiosk account ----------------------------------------------------
Write-Step "[2/5] Creating the standard account '$KioskUser'"
$user = Get-LocalUser -Name $KioskUser -ErrorAction SilentlyContinue
if (-not $user) {
    $user = New-LocalUser -Name $KioskUser -NoPassword -FullName 'ACI Kiosk' `
        -Description 'Kiosk display account (auto sign-in)' -UserMayNotChangePassword -AccountNeverExpires
    Write-Ok "Account '$KioskUser' created."
} else {
    Write-Ok "Account '$KioskUser' already exists."
}
Set-LocalUser -Name $KioskUser -PasswordNeverExpires $true
# Users group by SID, so it works on any Windows language.
$usersGroup = Get-LocalGroup -SID 'S-1-5-32-545'
if (-not (Get-LocalGroupMember -Group $usersGroup -ErrorAction SilentlyContinue | Where-Object { $_.SID -eq $user.SID })) {
    Add-LocalGroupMember -Group $usersGroup -Member $KioskUser
}
$adminsGroup = Get-LocalGroup -SID 'S-1-5-32-544'
if (Get-LocalGroupMember -Group $adminsGroup -ErrorAction SilentlyContinue | Where-Object { $_.SID -eq $user.SID }) {
    Remove-LocalGroupMember -Group $adminsGroup -Member $KioskUser
    Write-Note "Removed '$KioskUser' from Administrators."
}

# --- 3. Install the kiosk shell script ---------------------------------------
Write-Step "[3/5] Installing the kiosk shell to $InstallDir"
New-Item -ItemType Directory -Force -Path $InstallDir | Out-Null
Copy-Item -Path (Join-Path $PSScriptRoot 'kiosk-shell.ps1') -Destination $ShellScript -Force
# Only administrators and SYSTEM may change it; everyone may read and run it.
icacls $InstallDir /inheritance:r /grant:r '*S-1-5-32-544:(OI)(CI)F' '*S-1-5-18:(OI)(CI)F' '*S-1-5-32-545:(OI)(CI)RX' | Out-Null
Write-Ok 'Installed.'

# --- 4. Automatic sign-in ----------------------------------------------------
Write-Step "[4/5] Signing in to '$KioskUser' automatically at startup"
Set-ItemProperty -Path $Winlogon -Name AutoAdminLogon -Value '1' -Type String
Set-ItemProperty -Path $Winlogon -Name DefaultUserName -Value $KioskUser -Type String
Set-ItemProperty -Path $Winlogon -Name DefaultDomainName -Value $env:COMPUTERNAME -Type String
Set-ItemProperty -Path $Winlogon -Name DefaultPassword -Value '' -Type String
Remove-ItemProperty -Path $Winlogon -Name AutoLogonCount -ErrorAction SilentlyContinue
# Windows 11's "only allow Windows Hello sign-in" option blocks automatic sign-in.
$passwordless = 'HKLM:\SOFTWARE\Microsoft\Windows NT\CurrentVersion\PasswordLess\Device'
New-Item -Path $passwordless -Force | Out-Null
Set-ItemProperty -Path $passwordless -Name DevicePasswordLessBuildVersion -Value 0 -Type DWord
Write-Ok 'Done.'

# --- 5. Lock the account down (needs its profile) ----------------------------
Write-Step "[5/5] Locking down '$KioskUser' (Edge only, no desktop)"
$kioskProfile = Get-CimInstance Win32_UserProfile | Where-Object { $_.SID -eq $user.SID.Value }
$hive = if ($kioskProfile) { Join-Path $kioskProfile.LocalPath 'NTUSER.DAT' } else { $null }

if (-not $hive -or -not (Test-Path $hive)) {
    Write-Note "'$KioskUser' has never signed in, so it has no settings to lock yet."
    Write-Host ''
    Write-Host ' NEXT:' -ForegroundColor White
    Write-Host "   1. Restart the PC. It signs in to '$KioskUser' with a normal desktop (just this once)."
    Write-Host '   2. Press Ctrl+Alt+Del > Sign out, then sign in as admin.'
    Write-Host '   3. Run this script again to finish.'
    Write-Host ''
    exit 0
}

$sessions = try { (& quser.exe 2>$null) -join "`n" } catch { '' }
if ($sessions -match "(?im)^\s*>?$KioskUser\s") {
    Write-Host ''
    Write-Host " '$KioskUser' is still signed in. Sign it out first (Ctrl+Alt+Del > Switch user," -ForegroundColor Red
    Write-Host '  pick Kiosk > Sign out), or restart and sign in as admin, then run this again.' -ForegroundColor Red
    exit 1
}

$mount = 'HKU\ACIKioskTemp'
& reg.exe load $mount "$hive" | Out-Null
if ($LASTEXITCODE -ne 0) {
    Write-Host " Could not open $KioskUser's settings ($hive). Sign the account out and try again." -ForegroundColor Red
    exit 1
}
try {
    $system = "$mount\Software\Microsoft\Windows\CurrentVersion\Policies\System"
    # Custom User Interface: the shell for this account only (Explorer is not started).
    & reg.exe add $system /v Shell /t REG_SZ /d $ShellCommand /f | Out-Null
    # Ctrl+Alt+Del keeps only "Sign out" (so staff can reach the admin account).
    & reg.exe add $system /v DisableTaskMgr /t REG_DWORD /d 1 /f | Out-Null
    & reg.exe add $system /v DisableLockWorkstation /t REG_DWORD /d 1 /f | Out-Null
    & reg.exe add $system /v DisableChangePassword /t REG_DWORD /d 1 /f | Out-Null
    $explorer = "$mount\Software\Microsoft\Windows\CurrentVersion\Policies\Explorer"
    & reg.exe add $explorer /v NoWinKeys /t REG_DWORD /d 1 /f | Out-Null
    & reg.exe add $explorer /v NoRun /t REG_DWORD /d 1 /f | Out-Null
    # No Windows notifications popping over the kiosk.
    & reg.exe add "$mount\Software\Microsoft\Windows\CurrentVersion\PushNotifications" /v ToastEnabled /t REG_DWORD /d 0 /f | Out-Null
} finally {
    [gc]::Collect()
    Start-Sleep -Milliseconds 500
    & reg.exe unload $mount | Out-Null
}
Write-Ok 'Locked down.'

Write-Host ''
Write-Host ' ==========================================================================' -ForegroundColor White
Write-Host '  Done. Restart the PC: it signs in to Kiosk and opens the kiosk full screen.'
Write-Host '  To reach the admin account: Ctrl+Alt+Del > Sign out, then sign in as admin.'
Write-Host '  Make sure the admin account has a strong password.'
Write-Host ' ==========================================================================' -ForegroundColor White
Write-Host ''
