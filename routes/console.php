<?php

use Illuminate\Support\Facades\Artisan;

Artisan::command('app:about', function () {
    $this->comment('Heladerias Fidelizacion API');
})->purpose('Muestra informacion del proyecto');
