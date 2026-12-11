php artisan upstox:sync-nifty-expiries
php artisan expired-expiries:create-fut


php artisan upstox:sync-nifty-expired-contracts --expiry=2026-08-04
php artisan upstox:sync-nifty-index-ohlc  2026-07-28 2026-08-04
php artisan upstox:sync-nifty-option-ohlc 2026-07-28 2026-08-04 --expiry=2026-08-04
php artisan index-gap:generate --from=2026-07-28 --to=2026-08-04
php artisan nse:generate-atm-day-data --from=2026-07-28 --to=2026-08-04


php artisan upstox:sync-expired-futures-to-options --expiry=2026-06-30
php artisan upstox:sync-expired-future-ohlc --expiry=2026-06-30

php artisan ohlc:update-buildup 2026-06-23 2026-07-07
``



{
"table": "expired_expiries",
"rows":
[

{
"id": 143,
"instrument_type": "OPT",
"expiry_date": "2026-12-01"
},
{
"id": 142,
"instrument_type": "OPT",
"expiry_date": "2026-11-23"
},
{
"id": 141,
"instrument_type": "OPT",
"expiry_date": "2026-11-17"
},
{
"id": 140,
"instrument_type": "OPT",
"expiry_date": "2026-11-09"
},
{
"id": 139,
"instrument_type": "OPT",
"expiry_date": "2026-11-03"
},
{
"id": 138,
"instrument_type": "OPT",
"expiry_date": "2026-10-27"
},
{
"id": 137,
"instrument_type": "OPT",
"expiry_date": "2026-10-19"
},
{
"id": 136,
"instrument_type": "OPT",
"expiry_date": "2026-10-13"
},
{
"id": 135,
"instrument_type": "OPT",
"expiry_date": "2026-10-06"
},
{
"id": 134,
"instrument_type": "OPT",
"expiry_date": "2026-09-29"
},
{
"id": 133,
"instrument_type": "OPT",
"expiry_date": "2026-09-22"
},
{
"id": 132,
"instrument_type": "OPT",
"expiry_date": "2026-09-15"
},
{
"id": 131,
"instrument_type": "OPT",
"expiry_date": "2026-09-08"
},
{
"id": 130,
"instrument_type": "OPT",
"expiry_date": "2026-09-01"
},
{
"id": 129,
"instrument_type": "OPT",
"expiry_date": "2026-08-25"
},
{
"id": 128,
"instrument_type": "OPT",
"expiry_date": "2026-08-18"
},
{
"id": 127,
"instrument_type": "OPT",
"expiry_date": "2026-08-11"
},
{
"id": 126,
"instrument_type": "OPT",
"expiry_date": "2026-08-04"
},


{
"id": 148,
"instrument_type": "FUT",
"expiry_date": "2026-11-23"
},
{
"id": 147,
"instrument_type": "FUT",
"expiry_date": "2026-10-27"
},
{
"id": 146,
"instrument_type": "FUT",
"expiry_date": "2026-09-29"
},
{
"id": 145,
"instrument_type": "FUT",
"expiry_date": "2026-08-25"
},
{
"id": 144,
"instrument_type": "FUT",
"expiry_date": "2026-07-28"
},

]
}
