<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Staff;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DoctorController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | List Active Doctors
    |--------------------------------------------------------------------------
    */

    public function index(Request $request): JsonResponse
    {
        $lang = $this->language($request);

        $doctors = Staff::query()
            ->doctors()
            ->where('is_active', true)
            ->with(['services' => function ($query) {
                $query
                    ->where('services.is_active', true)
                    ->wherePivot('is_active', true);
            }])
            ->orderBy('id')
            ->get();

        return response()->json([
            'status' => true,
            'statusCode' => 200,
            'message' => 'Doctors retrieved successfully.',
            'data' => $doctors->map(
                fn (Staff $doctor): array =>
                $this->doctorData($doctor, $lang)
            )->values(),
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Single Doctor By ID Or Slug
    |--------------------------------------------------------------------------
    */

    public function show(
        Request $request,
        string $doctor
    ): JsonResponse {
        $query = Staff::query()
            ->doctors()
            ->where('is_active', true)
            ->with(['services' => function ($query) {
                $query
                    ->where('services.is_active', true)
                    ->wherePivot('is_active', true);
            }]);

        if (ctype_digit($doctor)) {
            $query->whereKey((int) $doctor);
        } else {
            $query->where('slug', $doctor);
        }

        $record = $query->first();

        if (!$record) {
            return $this->notFound();
        }

        return response()->json([
            'status' => true,
            'statusCode' => 200,
            'message' => 'Doctor retrieved successfully.',
            'data' => $this->doctorData(
                $record,
                $this->language($request)
            ),
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Doctor Schedule
    |--------------------------------------------------------------------------
    */

    public function schedule(
        Request $request,
        int $id
    ): JsonResponse {
        $doctor = Staff::query()
            ->doctors()
            ->where('is_active', true)
            ->whereKey($id)
            ->with([
                'schedules' => fn ($query) => $query
                    ->where('is_active', true)
                    ->orderBy('day_of_week')
                    ->orderBy('start_time'),

                'breaks' => fn ($query) => $query
                    ->where('is_active', true)
                    ->orderBy('day_of_week')
                    ->orderBy('start_time'),
            ])
            ->first();

        if (!$doctor) {
            return $this->notFound();
        }

        $lang = $this->language($request);

        return response()->json([
            'status' => true,
            'statusCode' => 200,
            'message' => 'Doctor schedule retrieved successfully.',
            'data' => [
                'doctor' => [
                    'id' => $doctor->id,
                    'slug' => $doctor->slug,
                    'name' => $this->localized(
                        $doctor,
                        'name',
                        'name_en',
                        $lang
                    ),
                    'avatar' => $doctor->avatar,
                    'avatar_url' => $this->avatarUrl(
                        $doctor->avatar
                    ),
                ],

                'schedules' => $doctor->schedules
                    ->map(fn ($schedule): array => [
                        'id' => $schedule->id,
                        'day_of_week' => $schedule->day_of_week,
                        'start_time' => $schedule->start_time,
                        'end_time' => $schedule->end_time,
                    ])
                    ->values(),

                'breaks' => $doctor->breaks
                    ->map(fn ($break): array => [
                        'id' => $break->id,
                        'day_of_week' => $break->day_of_week,
                        'start_time' => $break->start_time,
                        'end_time' => $break->end_time,
                    ])
                    ->values(),
            ],
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Doctor Response
    |--------------------------------------------------------------------------
    */

    private function doctorData(
        Staff $doctor,
        string $lang
    ): array {
        return [
            'id' => $doctor->id,
            'slug' => $doctor->slug,
            'role' => 'doctor',

            'name' => $this->localized(
                $doctor,
                'name',
                'name_en',
                $lang
            ),
            'name_fa' => $doctor->name,
            'name_en' => $doctor->name_en,

            'avatar' => $doctor->avatar,
            'avatar_url' => $this->avatarUrl(
                $doctor->avatar
            ),

            'specialty' => $this->localized(
                $doctor,
                'specialty_fa',
                'specialty_en',
                $lang
            ),
            'specialty_fa' => $doctor->specialty_fa,
            'specialty_en' => $doctor->specialty_en,

            'degree' => $this->localized(
                $doctor,
                'degree_fa',
                'degree_en',
                $lang
            ),
            'degree_fa' => $doctor->degree_fa,
            'degree_en' => $doctor->degree_en,

            'bio' => $this->localized(
                $doctor,
                'bio_fa',
                'bio_en',
                $lang
            ),
            'bio_fa' => $doctor->bio_fa,
            'bio_en' => $doctor->bio_en,

            'education' => $this->localized(
                $doctor,
                'education_fa',
                'education_en',
                $lang
            ),
            'education_fa' => $doctor->education_fa,
            'education_en' => $doctor->education_en,

            'experience' => $this->localized(
                $doctor,
                'experience_fa',
                'experience_en',
                $lang
            ),
            'experience_fa' => $doctor->experience_fa,
            'experience_en' => $doctor->experience_en,

            'experience_years' => $doctor->experience_years,

            'medical_license_number' =>
                $doctor->medical_license_number,

            'certifications' => $this->localized(
                $doctor,
                'certifications_fa',
                'certifications_en',
                $lang
            ),
            'certifications_fa' =>
                $doctor->certifications_fa,
            'certifications_en' =>
                $doctor->certifications_en,

            'services' => $doctor->services
                ->map(fn ($service): array => [
                    'id' => $service->id,
                    'name' => $service->name,

                    'duration' => (int) (
                        $service->pivot->duration
                        ?? $service->duration
                    ),

                    // Price from services, never staff_services
                    'price' => (float) $service->price,

                    // Fixed deposit in Toman
                    'deposit_amount' =>
                        (float) $service->deposit_amount,
                ])
                ->values(),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Language
    |--------------------------------------------------------------------------
    */

    private function language(Request $request): string
    {
        return $request->query('lang') === 'fa'
            ? 'fa'
            : 'en';
    }

    private function localized(
        Staff $doctor,
        string $faField,
        string $enField,
        string $lang
    ): ?string {
        $primary = $lang === 'fa'
            ? $faField
            : $enField;

        $fallback = $lang === 'fa'
            ? $enField
            : $faField;

        return $doctor->{$primary}
            ?: $doctor->{$fallback};
    }

    /*
    |--------------------------------------------------------------------------
    | Avatar URL
    |--------------------------------------------------------------------------
    */

    private function avatarUrl(
        ?string $avatar
    ): ?string {
        if (!$avatar) {
            return null;
        }

        if (Str::startsWith(
            $avatar,
            ['http://', 'https://']
        )) {
            return $avatar;
        }

        if (Str::startsWith($avatar, '/')) {
            return url($avatar);
        }

        return Storage::disk('api_public')->url($avatar);
    }

    /*
    |--------------------------------------------------------------------------
    | Not Found
    |--------------------------------------------------------------------------
    */

    private function notFound(): JsonResponse
    {
        return response()->json([
            'status' => false,
            'statusCode' => 404,
            'message' => 'Doctor not found.',
            'data' => null,
        ], 404);
    }
}
