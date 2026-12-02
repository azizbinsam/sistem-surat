<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use Illuminate\Support\Facades\Storage;

/**
 * Menyajikan bukti transfer dari disk privat. Rutenya memakai middleware `signed`: hanya tautan bertanda tangan
 * yang belum kedaluwarsa yang bisa membukanya — tanpa login, supaya tautan di pesan WhatsApp admin bisa dibuka
 * dari ponsel mana pun, tetapi tidak permanen dan tidak bisa ditebak.
 */
class BuktiTransferController extends Controller
{
    public function __invoke(Invoice $invoice)
    {
        $disk = Storage::disk(config('langganan.bukti.disk'));

        abort_unless($invoice->bukti_transfer && $disk->exists($invoice->bukti_transfer), 404);

        return $disk->response($invoice->bukti_transfer, null, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
