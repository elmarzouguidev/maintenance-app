<?php

namespace App\Support\Facades;

use App\Support\PdfGenerator;
use Illuminate\Support\Facades\Facade;

class Pdf extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return PdfGenerator::class;
    }
}
