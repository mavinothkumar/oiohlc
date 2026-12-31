@echo off
cd /d D:\localserver\oiohlc
start "NIFTY 30-DOM Daemon" cmd /k "D:\localserver\oiohlc\cron\start-nifty-daemon.bat"
start "BANKNIFTY 30-DOM Daemon" cmd /k "D:\localserver\oiohlc\cron\start-banknifty-daemon.bat"
