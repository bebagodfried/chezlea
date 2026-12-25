@echo off
setlocal EnableExtensions
rem Initialise l'autorite locale et le certificat serveur Traefik (Windows).
rem Usage:
rem   Init-TraefikTls.bat [domaine] [ip-serveur]
rem Exemple:
rem   Init-TraefikTls.bat api.chezlea.test 192.168.1.90

set "SCRIPT_DIR=%~dp0"
set "PS_SCRIPT=%SCRIPT_DIR%Init-TraefikTls.ps1"

if not exist "%PS_SCRIPT%" (
  echo [ERREUR] Script introuvable: %PS_SCRIPT%
  exit /b 1
)

set "DOMAIN=%~1"
set "SERVER_IP=%~2"
if "%DOMAIN%"=="" set "DOMAIN=api.chezlea.test"
if "%SERVER_IP%"=="" set "SERVER_IP=127.0.0.1"

echo.
echo === Initialisation TLS Traefik (Chez Lea) ===
echo Domaine : %DOMAIN%
echo IP      : %SERVER_IP%
echo.

where powershell >nul 2>nul
if errorlevel 1 (
  echo [ERREUR] PowerShell est introuvable.
  exit /b 1
)

powershell -NoLogo -NoProfile -ExecutionPolicy Bypass -File "%PS_SCRIPT%" -Domain "%DOMAIN%" -ServerIp "%SERVER_IP%"
if errorlevel 1 (
  echo.
  echo [ERREUR] Echec de l'initialisation TLS.
  echo Verifiez qu'OpenSSL est installe ^(Git for Windows ou OpenSSL^).
  exit /b 1
)

echo.
echo [OK] Certificat genere.
echo     - Autorite a installer sur les appareils : .docker\traefik\pki\ca.crt
echo     - Ne jamais distribuer : .docker\traefik\pki\ca.key
echo     - Redemarrez Traefik apres renouvellement.
exit /b 0
