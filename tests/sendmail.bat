@echo off
rem Update Sentinel - local sendmail replacement for the test site (Windows).
rem The mail is written as .eml into tests\mails and is NOT sent. Adjust the PHP path if needed.
php "%~dp0mail-capture.php" %*
