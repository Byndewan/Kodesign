<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Support\ViewAsClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Mulai / akhiri mode "Lihat sebagai klien" (hanya developer, hanya-baca, tercatat). */
class ViewAsClientController extends Controller
{
    public function start(Request $request, Client $client): Response
    {
        ViewAsClient::start($request, $client, $request->user('web'));

        // Portal memakai layout berbeda: muat ulang penuh agar tampil persis seperti di sisi klien.
        return Inertia::location(route('portal.dashboard'));
    }

    public function stop(Request $request): RedirectResponse|Response
    {
        $client = ViewAsClient::stop($request);

        return Inertia::location($client ? route('app.clients.show', $client) : route('app.clients.index'));
    }
}
