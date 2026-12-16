<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// 'tandai': login/unduh QR yang sukses mengikat No KK ke sesi peramban.
// 'cek'   : status pengambilan hanya untuk No KK milik sesi itu (anti tebak-tebakan).
class WargaSesi
{
    public function handle(Request $request, Closure $next, string $mode): Response
    {
        $nkk = preg_replace('/\D+/', '', (string) $request->input('nkk', ''));

        if ($mode === 'cek' && (!$nkk || session('warga_nkk') !== $nkk)) {
            // Bentuknya sama dengan jawaban untuk KK yang tidak dikenal.
            return response()->json(['success' => false, 'st_pengambilan' => 'pending']);
        }

        $response = $next($request);

        if ($mode === 'tandai' && $nkk && $response->getStatusCode() === 200) {
            session(['warga_nkk' => $nkk]);
        }

        return $response;
    }
}
