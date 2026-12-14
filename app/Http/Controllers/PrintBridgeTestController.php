<?php

namespace App\Http\Controllers;

use App\Models\Printer;
use App\Services\PrintFormatter;
use Illuminate\View\View;

class PrintBridgeTestController extends Controller
{
    public function show(): View
    {
        $cashier = Printer::cashier();
        $kitchen = Printer::kitchen() ?? $cashier;

        return view('printbridge.test', [
            'bridge' => config('printing.bridge'),
            'cashierPayload' => $cashier ? PrintFormatter::for($cashier)->test() : null,
            'kitchenPayload' => $kitchen ? PrintFormatter::for($kitchen)->test() : null,
        ]);
    }
}
