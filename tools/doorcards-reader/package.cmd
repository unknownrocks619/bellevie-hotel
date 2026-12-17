@echo off
rem Builds the zip that the hotel system hands out (Daily Sheet > Download reader, and Door cards > Set up):
rem   resources\door-cards\DoorCardsReader.zip  =  DoorCardsReader.exe + INSTALL.txt
rem The exe is built into obj\package, so this also works while a copy in bin\ is open or locked.
rem Run it after EVERY change in src\ and commit the new zip together with the change (the zip is what the hotel installs).
setlocal
cd /d "%~dp0"

call "%~dp0build.cmd" "obj\package\DoorCardsReader.exe"
if errorlevel 1 exit /b 1

copy /y "package\INSTALL.txt" "obj\package\INSTALL.txt" >nul
if errorlevel 1 (
  echo ERROR: package\INSTALL.txt was not found
  exit /b 1
)

set "ZIP=%~dp0..\..\resources\door-cards\DoorCardsReader.zip"
for %%F in ("%ZIP%") do if not exist "%%~dpF" mkdir "%%~dpF"
if exist "%ZIP%" del /q "%ZIP%"

powershell -NoProfile -ExecutionPolicy Bypass -Command "Compress-Archive -Path 'obj\package\DoorCardsReader.exe','obj\package\INSTALL.txt' -DestinationPath '%ZIP%' -CompressionLevel Optimal"
if errorlevel 1 (
  echo ZIP FAILED
  exit /b 1
)

echo.
echo Packaged %ZIP%
echo Before committing it: start /wait obj\package\DoorCardsReader.exe --selftest   (needs the tests folder next to the exe to run every check)
exit /b 0
