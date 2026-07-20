<?php

declare(strict_types=1);

use App\Http\Controllers\NotificationController;
use Illuminate\Support\Facades\Route;

Route::post('/notify', [NotificationController::class, 'send']);

Route::get('/metrics', function () {
    $registry = app(\Prometheus\CollectorRegistry::class);
    $renderer = new \Prometheus\RenderTextFormat();
    return response($renderer->render($registry->getMetricFamilySamples()))
        ->header('Content-Type', \Prometheus\RenderTextFormat::MIME_TYPE);
});
