<?php

namespace App\Helpers;

use App\Settings\TicketSettings;
use Illuminate\Support\Facades\Storage;

class Helper
{
    use BackHelpers;
    use CalculatorHelpers;
    use FrontHelpers;
    use InvoiceHelpers;

    public static function new()
    {
        return new self;
    }

    public function getName(): string
    {
        return 'Abdelghafour Elmarzougui';
    }

    public function image($path)
    {
        return Storage::url($path);
    }

    public function ticketSetting(): TicketSettings
    {
        return app(TicketSettings::class);
    }
}
