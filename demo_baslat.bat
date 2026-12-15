@echo off
rem Akilli Tarim - demo baslatici. Cift tiklayin.
rem 1) Veritabanini temiz demo haline dondurur  2) Sunucuyu baslatir  3) Tarayiciyi acar
cd /d "%~dp0"
set PORT=8090

if not exist "veritabani\demo_temiz.db" (
  echo HATA: veritabani\demo_temiz.db bulunamadi. Proje klasorunu eksiksiz kopyalayin.
  pause
  exit /b 1
)
if not exist "php\index.php" (
  echo HATA: php\index.php bulunamadi. Bu dosyayi proje klasorunun icinde calistirin.
  pause
  exit /b 1
)

rem PHP: once PATH, sonra winget klasoru
set "PHPEXE=php"
where php >nul 2>nul
if errorlevel 1 set "PHPEXE=%LOCALAPPDATA%\Microsoft\WinGet\Packages\PHP.PHP.8.4_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe"
if not "%PHPEXE%"=="php" if not exist "%PHPEXE%" (
  echo HATA: PHP bulunamadi. Once PHP'yi kurun:  winget install PHP.PHP.8.4
  pause
  exit /b 1
)

rem Onceki sunucu ayni portu tutuyorsa kapat
for /f "tokens=5" %%p in ('netstat -ano ^| findstr /r /c:":%PORT% .*LISTENING"') do taskkill /f /pid %%p >nul 2>nul

rem Veritabanini temiz demo haline dondur
copy /y "veritabani\demo_temiz.db" "veritabani\akilli_tarim_v1.db" >nul
if errorlevel 1 (
  echo HATA: veritabani kopyalanamadi. Acik bir sunucu pencereniz varsa kapatip tekrar deneyin.
  pause
  exit /b 1
)

rem Sunucu ayri pencerede acilir; o pencereyi demo boyunca kapatmayin
start "Akilli Tarim sunucusu - KAPATMAYIN" cmd /k ""%PHPEXE%" -c php\php.ini -S localhost:%PORT% -t ."

rem Sunucunun acilmasini bekle (en fazla 15 sn)
set N=0
:bekle
powershell -NoProfile -Command "try { (Invoke-WebRequest -UseBasicParsing http://localhost:%PORT%/php/index.php).StatusCode } catch { 0 }" | findstr 200 >nul
if not errorlevel 1 goto hazir
set /a N+=1
if %N% geq 15 goto hata
timeout /t 1 /nobreak >nul
goto bekle

:hata
echo HATA: Sunucu 15 saniyede acilmadi. "Akilli Tarim sunucusu" penceresindeki yaziyi okuyun.
pause
exit /b 1

:hazir
echo.
echo  Sistem hazir:  http://localhost:%PORT%/php/index.php
echo.
echo  Giris:  mehmet@ornek.com   parola: 1234   (Ciftci)
echo          zeynep.danisman@ornek.com   parola: 1234   (Danisman)
echo          admin@ornek.com   parola: 1234   (Yonetici)
echo.
echo  Veritabani temiz demo haline donduruldu.
if not defined DEMO_TARAYICI_ACMA start "" "http://localhost:%PORT%/php/index.php"
timeout /t 5 >nul
