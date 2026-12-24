<?php

use Illuminate\Support\Facades\Schedule;

// Untuk server biasa (perlu cron "php artisan schedule:run" setiap menit).
// Di Vercel pekerjaan yang sama dipanggil lewat /api/cron/harian, lihat vercel.json.
Schedule::command('foodlink:harian')->dailyAt('01:00');
