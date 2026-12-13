<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\HomeHero;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class HomeHeroController extends Controller
{
    public function show(): JsonResponse
    {
        $hero = HomeHero::first();

        if (!$hero) {
            return response()->json([
                'success' => true,
                'data' => null,
            ]);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $hero->id,

                'video' => $hero->video
                    ? Storage::disk('api_public')->url($hero->video)
                    : null,


            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'video' => [
                'nullable',
                'file',
                'mimes:mp4,webm',
                'max:51200',
            ],


        ]);

        $hero = HomeHero::first();

        if (!$hero) {
            $hero = new HomeHero();
        }

        if ($request->hasFile('video')) {

            if ($hero->video) {
                Storage::disk('api_public')->delete($hero->video);
            }

            $hero->video = $request
                ->file('video')
                ->store('hero', 'api_public');
        }


        $hero->save();

        return response()->json([
            'success' => true,
            'message' => 'Hero updated successfully.',
        ]);
    }

    public function destroy(): JsonResponse
    {
        $hero = HomeHero::first();

        if (!$hero) {
            return response()->json([
                'success' => false,
                'message' => 'Hero not found.',
            ], 404);
        }

        foreach ([
                     $hero->video,

                 ] as $file) {

            if ($file) {
                Storage::disk('api_public')->delete($file);
            }
        }

        $hero->delete();

        return response()->json([
            'success' => true,
            'message' => 'Hero deleted successfully.',
        ]);
    }
}
