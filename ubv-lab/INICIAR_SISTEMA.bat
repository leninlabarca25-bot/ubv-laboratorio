@echo off
title UBV Laboratorio - Iniciar sistema
cd /d "%~dp0"

echo ============================================
echo   UBV Laboratorio - Control de Practicas
echo ============================================
echo.

echo [1/2] Verificando MySQL...
netstat -an | findstr "LISTENING" | findstr ":3306 " >nul
if errorlevel 1 (
    echo      Iniciando MySQL...
    start "MySQL UBV" /min "C:\xampp\mysql\bin\mysqld.exe" --defaults-file=C:\xampp\mysql\bin\my.ini --standalone
    timeout /t 5 >nul
) else (
    echo      MySQL ya esta activo.
)

echo [2/2] Verificando servidor PHP...
netstat -an | findstr "LISTENING" | findstr ":8080 " >nul
if errorlevel 1 (
    echo      Iniciando servidor PHP...
    start "PHP UBV" /min "C:\xampp\php\php.exe" -S 127.0.0.1:8080 -t .
    timeout /t 3 >nul
) else (
    echo      Servidor PHP ya esta activo.
)

echo.
echo Abriendo el sistema en el navegador...
start "" "http://127.0.0.1:8080/login.php"

echo.
echo Sistema disponible en: http://127.0.0.1:8080/login.php
echo Usuario administrador: 31249847 / lenin654321
echo.
echo IMPORTANTE: no cierre las ventanas minimizadas
echo "MySQL UBV" ni "PHP UBV" mientras use el sistema.
echo.
timeout /t 8 >nul
