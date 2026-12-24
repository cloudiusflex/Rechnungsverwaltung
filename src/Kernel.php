<?php

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    public function boot(): void
    {
        // "Heute" und das laufende Kalenderjahr sollen nicht von der php.ini abhängen.
        date_default_timezone_set('Europe/Berlin');
        parent::boot();
    }
}
