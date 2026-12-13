<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\Staff;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ServiceController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | List Active Services
    |--------------------------------------------------------------------------
    */

    public function index(Request $request): JsonResponse
    {
        $locale = $this->resolveLocale($request);

        $services = Service::query()
            ->where('is_active', true)
            ->with([
                'translations',
                'staff' => function ($query) {
                    $query
                        ->where('staff.role', 'doctor')
                        ->where('staff.is_active', true)
                        ->wherePivot('is_active', true)
                        ->orderBy('staff.id');
                },
            ])
            ->orderBy('id')
            ->get()
            ->map(
                fn (Service $service): array =>
                $this->formatService($service, $locale)
            )
            ->values();

        return response()->json([
            'status' => true,
            'statusCode' => 200,
            'message' => 'Services retrieved successfully.',
            'data' => $services,
        ], 200);
    }

    /*
    |--------------------------------------------------------------------------
    | Show Single Active Service
    |--------------------------------------------------------------------------
    */

    public function show(
        Request $request,
        int $id
    ): JsonResponse {
        $locale = $this->resolveLocale($request);

        $service = Service::query()
            ->where('is_active', true)
            ->with([
                'translations',
                'staff' => function ($query) {
                    $query
                        ->where('staff.role', 'doctor')
                        ->where('staff.is_active', true)
                        ->wherePivot('is_active', true)
                        ->orderBy('staff.id');
                },
            ])
            ->find($id);

        if (!$service) {
            return response()->json([
                'status' => false,
                'statusCode' => 404,
                'message' => 'Service not found.',
                'data' => null,
            ], 404);
        }

        return response()->json([
            'status' => true,
            'statusCode' => 200,
            'message' => 'Service retrieved successfully.',
            'data' => $this->formatService(
                $service,
                $locale
            ),
        ], 200);
    }

    /*
    |--------------------------------------------------------------------------
    | Resolve Locale
    |--------------------------------------------------------------------------
    */

    private function resolveLocale(Request $request): string
    {
        // Keep the previous API default for compatibility.
        $locale = $request->query('lang', 'fa');

        return in_array($locale, ['fa', 'en'], true)
            ? $locale
            : 'fa';
    }

    /*
    |--------------------------------------------------------------------------
    | Format Service
    |--------------------------------------------------------------------------
    */

    private function formatService(
        Service $service,
        string $locale
    ): array {
        $translation = $service->translations
            ->firstWhere('locale', $locale);

        $persian = $service->translations
            ->firstWhere('locale', 'fa');

        $localized = function (
            string $field,
                   $legacy = null
        ) use ($translation, $persian) {
            $values = [
                $translation?->{$field},
                $persian?->{$field},
                $legacy,
            ];

            foreach ($values as $value) {
                if (
                    $value !== null &&
                    trim((string) $value) !== ''
                ) {
                    return $value;
                }
            }

            return null;
        };

        $title1 = $localized(
            'title_1',
            $service->name
        );

        $description1 = $localized(
            'description_1',
            $service->description
        );

        return [
            /*
            |--------------------------------------------------------------------------
            | Service Identity
            |--------------------------------------------------------------------------
            */

            'id' => $service->id,
            'locale' => $locale,

            /*
            |--------------------------------------------------------------------------
            | Backward Compatibility
            |--------------------------------------------------------------------------
            */

            'name' => $title1,
            'description' => $description1,

            /*
            |--------------------------------------------------------------------------
            | First Section
            |--------------------------------------------------------------------------
            */

            'title_1' => $title1,

            'description_1' => $description1,

            'image_1_url' => $this->publicFileUrl(
                $service->image_1
            ),

            /*
            |--------------------------------------------------------------------------
            | Second Section
            |--------------------------------------------------------------------------
            */

            'title_2' => $localized(
                'title_2',
                $service->title_2
            ),

            'description_2' => $localized(
                'description_2',
                $service->description_2
            ),

            'image_2_url' => $this->publicFileUrl(
                $service->image_2
            ),

            /*
            |--------------------------------------------------------------------------
            | Pricing
            |--------------------------------------------------------------------------
            |
            | Current converted service price in Toman.
            | Never use staff_services.price.
            |
            | Existing bookings keep their own saved prices.
            |--------------------------------------------------------------------------
            */

            'duration' => $service->duration,

            'price' => $service->price,

            'deposit_amount' => $service->deposit_amount,

            /*
            |--------------------------------------------------------------------------
            | Doctors Offering This Service
            |--------------------------------------------------------------------------
            */

            'doctors' => $service->staff
                ->map(
                    fn (Staff $doctor): array =>
                    $this->formatDoctor(
                        $doctor,
                        $locale,
                        $service
                    )
                )
                ->values(),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Format Doctor
    |--------------------------------------------------------------------------
    */

    private function formatDoctor(
        Staff $doctor,
        string $locale,
        Service $service
    ): array {
        $name = $this->localizedDoctorField(
            $doctor,
            'name',
            'name_en',
            $locale
        );

        $specialty = $this->localizedDoctorField(
            $doctor,
            'specialty_fa',
            'specialty_en',
            $locale
        );

        return [
            'id' => $doctor->id,
            'slug' => $doctor->slug,

            'name' => $name,
            'name_fa' => $doctor->name,
            'name_en' => $doctor->name_en,

            'avatar' => $doctor->avatar,

            'avatar_url' => $this->publicFileUrl(
                $doctor->avatar
            ),

            'specialty' => $specialty,
            'specialty_fa' => $doctor->specialty_fa,
            'specialty_en' => $doctor->specialty_en,

            'degree' => $this->localizedDoctorField(
                $doctor,
                'degree_fa',
                'degree_en',
                $locale
            ),

            'experience_years' =>
                $doctor->experience_years,

            /*
            | Doctor-specific duration is allowed.
            | Doctor-specific pricing is NOT allowed.
            */

            'duration' => (int) (
                $doctor->pivot->duration
                ?? $service->duration
            ),

            'price' => $service->price,

            'deposit_amount' =>
                $service->deposit_amount,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Localized Doctor Field
    |--------------------------------------------------------------------------
    */

    private function localizedDoctorField(
        Staff $doctor,
        string $faField,
        string $enField,
        string $locale
    ): ?string {
        $primary = $locale === 'fa'
            ? $faField
            : $enField;

        $fallback = $locale === 'fa'
            ? $enField
            : $faField;

        return $doctor->{$primary}
            ?: $doctor->{$fallback};
    }

    /*
    |--------------------------------------------------------------------------
    | Public Image URL
    |--------------------------------------------------------------------------
    */

    private function publicFileUrl(
        ?string $path
    ): ?string {
        if (!$path) {
            return null;
        }

        if (Str::startsWith(
            $path,
            ['http://', 'https://']
        )) {
            return $path;
        }

        if (Str::startsWith($path, '/')) {
            return url($path);
        }

        return Storage::disk('api_public')->url($path);
    }
}
