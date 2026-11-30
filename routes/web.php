<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\EmployerController;
use App\Http\Controllers\EmployerJobPostController;
use App\Http\Controllers\JobApplicationController;
use App\Http\Controllers\JobController;
use App\Http\Controllers\MyJobApplicationController;
use Illuminate\Support\Facades\Route;

Route::get("login", fn() => to_route("auth.create"))->name("login"); 
Route::resource("auth", AuthController::class)->only(["create", "store"]);
Route::delete("logout", fn() => to_route("auth.destroy"));  // Security POV: must be 'delete' verb and not 'get' 
// Route::delete("auth", "AuthController@destroy");
Route::delete("auth", [AuthController::class, "destroy"])->name("auth.destroy");

// Route::redirect("", "jobs");
Route::get("", fn() => to_route("jobs.index"));
Route::resource("jobs", JobController::class)->only(["index", "show"]);

Route::middleware("auth")->group(function() {
    Route::resource("job.application", JobApplicationController::class)->only("create", "store");

    Route::resource("my-job-applications", MyJobApplicationController::class)->only("index", "destroy"); 

    Route::resource("employer", EmployerController::class)->only("create", "store"); 

    Route::middleware('employer-check')
        ->resource("employer-job-post", EmployerJobPostController::class); 
});