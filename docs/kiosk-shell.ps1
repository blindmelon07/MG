# ACI Smart Information Kiosk - the "desktop" of the Kiosk account.
#
# setup-kiosk-account.ps1 makes this script the Kiosk account's shell instead
# of the Windows desktop (Explorer), so there is no taskbar, Start menu or
# desktop to escape to. It:
#   1. waits until the kiosk web server on this PC answers;
#   2. opens Microsoft Edge full screen on http://localhost/;
#   3. reopens Edge within a few seconds if it is ever closed or crashes.
#
# Don't run this by hand on an admin account: it opens Edge in kiosk mode.
# (If you do, press Alt+F4 and close this script's window.)

$ErrorActionPreference = 'SilentlyContinue'

$edge = 'C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe'
if (-not (Test-Path $edge)) {
    $edge = 'C:\Program Files\Microsoft\Edge\Application\msedge.exe'
}
$url = 'http://localhost/'
$edgeArgs = @(
    "--kiosk $url",
    '--edge-kiosk-type=fullscreen',
    '--no-first-run',
    '--disable-features=msImplicitSignin'
) -join ' '

# Apache and MySQL start as Windows services, possibly a little after sign-in.
# Wait up to 2 minutes so Edge doesn't open on an error page.
$deadline = (Get-Date).AddMinutes(2)
while ((Get-Date) -lt $deadline) {
    try {
        $r = Invoke-WebRequest $url -UseBasicParsing -TimeoutSec 5
        if ($r.StatusCode -eq 200) { break }
    } catch {}
    Start-Sleep -Seconds 2
}

$session = (Get-Process -Id $PID).SessionId

while ($true) {
    $running = Get-Process msedge -ErrorAction SilentlyContinue |
        Where-Object { $_.SessionId -eq $session }

    if (-not $running) {
        Start-Process -FilePath $edge -ArgumentList $edgeArgs
        Start-Sleep -Seconds 10
    }

    Start-Sleep -Seconds 3
}
