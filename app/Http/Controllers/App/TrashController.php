<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Support\Trash;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Pengaturan → Tempat sampah (hanya founder): pulihkan atau hapus permanen. */
class TrashController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('App/Settings/Trash', [
            'items' => Trash::items(),
            'days' => Trash::DAYS,
        ]);
    }

    public function restore(string $type, int $id): RedirectResponse
    {
        $model = Trash::find($type, $id);
        Trash::restore($type, $model);

        return back()->with('status', Trash::LABELS[$type].' dipulihkan.');
    }

    public function destroy(string $type, int $id): RedirectResponse
    {
        $model = Trash::find($type, $id);

        if ($type === 'client' && $model->projects()->withTrashed()->exists()) {
            return back()->with('error', 'Klien ini masih punya project di tempat sampah. Hapus permanen project-nya dulu.');
        }

        $model->forceDelete();

        return back()->with('status', Trash::LABELS[$type].' dihapus permanen.');
    }
}
