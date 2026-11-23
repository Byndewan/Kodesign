<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ImageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UploadController extends Controller
{
    public function store(Request $request, ImageService $images): JsonResponse
    {
        $request->validate([
            'file' => [
                'required',
                'file',
                'image',
                'mimes:'.implode(',', config('kodesign.uploads.mimes')),
                'max:'.config('kodesign.uploads.max_kb'),
                'dimensions:max_width=6000,max_height=6000',
            ],
        ], [], ['file' => 'gambar']);

        return response()->json($images->store($request->file('file')), 201);
    }
}
