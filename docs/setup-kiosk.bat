@echo off
setlocal EnableExtensions EnableDelayedExpansion
title ACI Kiosk setup

rem ===========================================================================
rem  ACI Smart Information Kiosk - one-click setup for a kiosk PC
rem
rem  Right-click this file and choose "Run as administrator".
rem
rem  It:
rem    1. checks the project's .env for the kiosk settings;
rem    2. makes Apache and MySQL start with Windows (as services);
rem    3. creates the "Kiosk scheduler" task that runs Laravel's scheduler
rem       every minute (sync with the main server every 5 minutes, nightly
rem       full sync and database backup);
rem    4. optionally locks Edge to http://localhost (kiosk-edge-policies.reg);
rem    5. runs the first sync and shows its status.
rem
rem  Safe to run again: it skips whatever is already set up.
rem  Windows kiosk mode itself (Settings > Accounts > Other users > Set up a
rem  kiosk) is still done by hand - see docs\kiosk-setup.md, step 4.
rem ===========================================================================

rem --- Must run as administrator ---------------------------------------------
net session >nul 2>&1
if errorlevel 1 (
    echo.
    echo  This setup must be run as administrator.
    echo  Right-click setup-kiosk.bat and choose "Run as administrator".
    echo.
    pause
    exit /b 1
)

rem --- Find the project and XAMPP folders ------------------------------------
rem This file lives in <project>\docs, and the project in <xampp>\htdocs\<name>.
for %%I in ("%~dp0..") do set "PROJECT=%%~fI"
for %%I in ("%PROJECT%\..\..") do set "XAMPP=%%~fI"
set "PHP=%XAMPP%\php\php.exe"
set "TASK=Kiosk scheduler"

echo.
echo  ACI Kiosk setup
echo  ---------------
echo  Project: %PROJECT%
echo  XAMPP:   %XAMPP%
echo.

if not exist "%PROJECT%\artisan" (
    echo  [X] Can't find artisan in %PROJECT%.
    echo      Keep this file in the project's docs folder.
    goto :fail
)
if not exist "%PHP%" (
    echo  [X] Can't find PHP at %PHP%.
    echo      The project must be inside XAMPP's htdocs folder, e.g. C:\xampp\htdocs\MG.
    goto :fail
)

rem --- 1. Check .env ----------------------------------------------------------
echo  [1/5] Checking .env
if not exist "%PROJECT%\.env" (
    echo  [X] %PROJECT%\.env is missing. Copy .env.example to .env and fill it in first.
    goto :fail
)
set "ENV_OK=1"
call :check_env SYNC_CLOUD_URL "SYNC_CLOUD_URL=https://your-main-server"
call :check_env SYNC_TOKEN "SYNC_TOKEN=the same secret as the main server's SYNC_SERVER_TOKEN"
findstr /r /i /c:"^KIOSK_MODE=true" "%PROJECT%\.env" >nul || (
    echo      [!] KIOSK_MODE=true is not set - this PC would also serve the staff pages.
    set "ENV_OK="
)
if not defined ENV_OK (
    echo.
    choice /c YN /m "      Some kiosk settings are missing. Continue anyway"
    if errorlevel 2 goto :fail
) else (
    echo      OK
)
echo.

rem --- 2. Apache and MySQL as Windows services -------------------------------
echo  [2/5] Making Apache and MySQL start with Windows
call :install_service Apache2.4 Apache
call :install_service mysql MySQL
echo.

rem --- 3. Scheduled task ------------------------------------------------------
echo  [3/5] Creating the "%TASK%" task (runs every minute, even when nobody is signed in)
schtasks /create /tn "%TASK%" /sc minute /mo 1 /ru SYSTEM /rl HIGHEST /f ^
    /tr "\"%PHP%\" \"%PROJECT%\artisan\" schedule:run" >nul
if errorlevel 1 (
    echo  [X] Couldn't create the scheduled task.
    goto :fail
)
echo      OK
echo.

rem --- 4. Edge policies -------------------------------------------------------
echo  [4/5] Locking Edge to http://localhost
if exist "%~dp0kiosk-edge-policies.reg" (
    choice /c YN /m "      Apply kiosk-edge-policies.reg now (blocks every site except localhost)"
    if errorlevel 2 (
        echo      Skipped.
    ) else (
        reg import "%~dp0kiosk-edge-policies.reg" >nul 2>&1 && echo      OK || echo      [!] Couldn't apply the Edge policies.
    )
) else (
    echo      [!] kiosk-edge-policies.reg not found next to this file - skipped.
)
echo.

rem --- 5. First sync ----------------------------------------------------------
echo  [5/5] First sync with the main server
pushd "%PROJECT%"
"%PHP%" artisan config:clear >nul
rem Pictures synced from the main server are served from public\storage.
if not exist "%PROJECT%\public\storage" "%PHP%" artisan storage:link >nul
"%PHP%" artisan kiosk:sync
"%PHP%" artisan kiosk:sync --status
popd
echo.

echo  ==========================================================================
echo   Done. Still to do by hand (see docs\kiosk-setup.md):
echo    - Turn on Windows kiosk mode: Settings ^> Accounts ^> Other users ^>
echo      Set up a kiosk, Edge as a digital sign, URL http://localhost/
echo    - Power: Screen and Sleep set to Never; BIOS "Restore on AC power loss"
echo      set to Power On.
echo    - Restart the PC and check it opens the kiosk home map.
echo  ==========================================================================
echo.
pause
exit /b 0

rem ===========================================================================
:check_env
rem %1 = variable name, %2 = example line
findstr /r /i /c:"^%~1=." "%PROJECT%\.env" >nul
if errorlevel 1 (
    echo      [!] %~1 is not set in .env. Add: %~2
    set "ENV_OK="
)
exit /b 0

:install_service
rem %1 = service name (Apache2.4 or mysql), %2 = label
sc query "%~1" >nul 2>&1
if errorlevel 1 (
    if /i "%~1"=="mysql" (
        "%XAMPP%\mysql\bin\mysqld.exe" --install mysql --defaults-file="%XAMPP%\mysql\bin\my.ini" >nul 2>&1
    ) else (
        "%XAMPP%\apache\bin\httpd.exe" -k install -n "%~1" >nul 2>&1
    )
    sc query "%~1" >nul 2>&1
    if errorlevel 1 (
        echo      [X] Couldn't install the %~2 service. Close the XAMPP Control Panel,
        echo          stop %~2 there, and run this setup again.
        exit /b 1
    )
    echo      %~2 service installed.
) else (
    echo      %~2 service already installed.
)
sc config "%~1" start= auto >nul
sc query "%~1" | find "RUNNING" >nul
if errorlevel 1 (
    net start "%~1" >nul 2>&1
    if errorlevel 1 (
        echo      [!] %~2 didn't start. If XAMPP Control Panel is running it, stop it
        echo          there - the service will start on the next restart.
        exit /b 0
    )
)
echo      %~2 is running and starts with Windows.
exit /b 0

:fail
echo.
echo  Setup stopped. Fix the problem above and run it again.
echo.
pause
exit /b 1
