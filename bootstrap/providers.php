<?php

use App\Providers\AppServiceProvider;
use App\Providers\HorizonServiceProvider;

return [
    AppServiceProvider::class,
    \App\Providers\PaymentServiceProvider::class,
    HorizonServiceProvider::class,
];
