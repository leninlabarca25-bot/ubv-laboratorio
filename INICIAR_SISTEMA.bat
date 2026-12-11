@echo off
title UBV Laboratorio
echo Iniciando servicios del sistema...

net start postgresql-x64-18 >nul 2>&1

if not exist "C:\xampp\xampp-control.exe" (
    echo No se encontro XAMPP en C:\xampp.
    echo Instalelo o abra el panel de XAMPP manualmente.
    pause
    exit /b 1
)

start "" "C:\xampp\xampp-control.exe"
echo Espere unos segundos y pulse Start en Apache y MySQL si no estan en verde.
timeout /t 12 >nul
start "" http://localhost/ubv-lab/login.php
