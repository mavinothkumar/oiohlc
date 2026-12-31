@echo off
title NIFTY 30-Depth Order Flow Daemon
cd /d D:\localserver\oiohlc
php artisan orderflow:daemon --symbol=NIFTY
