@echo off
rem Inicia el sistema con el servidor local rapido. Necesita Node.js 18 o superior.
rem Usa el PHP portable de dev-tools si existe; si no, el que este en el PATH.
cd /d "%~dp0"
title Sistema Bananos (no cierres esta ventana)
set "PHP_LOCAL=%USERPROFILE%\dev-tools\php-8.4\php.exe"
if exist "%PHP_LOCAL%" (
    node herramientas\servidor.mjs --php="%PHP_LOCAL%" %*
) else (
    node herramientas\servidor.mjs %*
)
echo.
echo El sistema se detuvo.
pause
