<?php

namespace App\Http\Controllers;

use App\Models\Printer;
use App\Models\PrintJob;
use App\Services\ActivityLogger;
use App\Services\PrintFormatter;
use App\Services\PrintService;
use App\Services\PrintWorker;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class PrinterController extends Controller
{
    public function __construct(
        private readonly PrintService $print,
        private readonly PrintWorker $worker,
    ) {}

    public function index(): View
    {
        $stations = [
            'cashier' => Printer::cashier(),
            'kitchen' => Printer::kitchen(),
        ];

        $cashierPayload = $stations['cashier']
            ? PrintFormatter::for($stations['cashier'])->test()
            : null;

        $jobs = PrintJob::with(['printer', 'order'])->latest()->limit(30)->get();

        return view('printers.index', compact('stations', 'jobs', 'cashierPayload'));
    }

    public function testPrint(Printer $printer): RedirectResponse
    {
        $job = $this->print->createTestJob($printer);

        ActivityLogger::log('printer_test', 'Test print ke '.$printer->name, $printer);

        if (config('printing.bridge.enabled') || $printer->is_cashier_bluetooth) {
            return back()->with('success', "Test print antre untuk {$printer->name}. Tablet akan mengambilnya lewat PrintBridge/RawBT.");
        }

        $result = $this->worker->process($job->fresh());
        $this->worker->heartbeat();

        if ($result === 'printed') {
            return back()->with('success', "Test print terkirim ke {$printer->name}.");
        }

        return back()->withErrors(['print' => "Test print ke {$printer->name} gagal: ".($job->fresh()->last_error ?? 'periksa koneksi printer.')]);
    }

    public function requeue(PrintJob $job): RedirectResponse
    {
        if ($job->status !== 'failed') {
            return back()->withErrors(['print' => 'Hanya job gagal yang bisa dicetak ulang.']);
        }

        $this->worker->requeue($job);

        $printer = $job->printer;
        if ($printer && ! $printer->is_cashier_bluetooth) {
            $this->worker->process($job->fresh());
        }

        ActivityLogger::log('print_requeue', 'Job cetak diulang', $job);

        return back()->with('success', 'Job cetak dikirim ulang.');
    }

    public function refreshStatus(): RedirectResponse
    {
        $count = $this->worker->heartbeat();

        return back()->with('success', "Status {$count} printer diperbarui.");
    }
}
