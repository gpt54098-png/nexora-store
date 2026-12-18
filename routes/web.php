<?php

use App\Http\Controllers\Api\HealthController;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class);

// The dashboard is a React single-page app; every other path serves it.
Route::get('/{any?}', function () {
    $index = public_path('app/index.html');

    abort_unless(file_exists($index), 503, 'الواجهة مش مبنية بعد. شغّل npm run build في مجلد frontend.');

    return response()->file($index);
})->where('any', '^(?!api|health).*$');
