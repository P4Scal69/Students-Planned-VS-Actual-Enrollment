<?php
require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();
$user = Illuminate\Support\Facades\DB::table('users')->where('username', 'admin001')->first();
var_dump($user);
