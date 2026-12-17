@echo off
rem Builds bin\DoorCardsReader.exe (or the path given as the first argument) with the C# compiler that ships with Windows (.NET Framework 4.x). No SDK needed.
rem x86 on purpose: the Jet 4 provider that opens BTLock's .mdb files exists only as a 32-bit component.
setlocal
cd /d "%~dp0"

set "CSC=%SystemRoot%\Microsoft.NET\Framework\v4.0.30319\csc.exe"
if not exist "%CSC%" (
  echo ERROR: the C# compiler was not found at %CSC%
  echo This program builds with the .NET Framework 4.x that comes with Windows 10 and 11.
  exit /b 1
)

set "OUT=%~1"
if "%OUT%"=="" set "OUT=bin\DoorCardsReader.exe"
for %%F in ("%OUT%") do if not exist "%%~dpF" mkdir "%%~dpF"

"%CSC%" /nologo /target:winexe /platform:x86 /optimize+ /debug- /warn:4 /out:"%OUT%" ^
  /win32manifest:src\app.manifest ^
  /reference:System.dll /reference:System.Core.dll /reference:System.Data.dll /reference:System.Drawing.dll ^
  /reference:System.Windows.Forms.dll /reference:System.ServiceProcess.dll /reference:System.Configuration.Install.dll ^
  /reference:System.Security.dll /reference:System.Web.Extensions.dll ^
  src\*.cs
if errorlevel 1 (
  echo.
  echo BUILD FAILED
  exit /b 1
)

echo.
echo Built %OUT%
echo Next: %OUT% --selftest   (run it with:  start /wait %OUT% --selftest)
exit /b 0
