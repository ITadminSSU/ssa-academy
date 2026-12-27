<?php

use App\Http\Controllers\PortalStudentProgressController;
use Illuminate\Support\Facades\Route;

Route::get('portal/student-progress', PortalStudentProgressController::class)
    ->name('portal.student-progress');
