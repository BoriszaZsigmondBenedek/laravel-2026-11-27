<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreRegistrationRequest;
use App\Http\Requests\UpdateRegistrationRequest;
use App\Http\Resources\RegistrationResource;
use App\Models\Registration;
use App\Models\Training;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegistrationController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $registrations = Registration::query()
            ->with('training')
            ->latest()->latest('id')
            ->paginate(15);

        return RegistrationResource::collection($registrations);
    }

    public function forTraining(Training $training): AnonymousResourceCollection
    {
        $registrations = $training->registrations()
            ->with('training')
            ->latest()->latest('id')
            ->paginate(15);

        return RegistrationResource::collection($registrations);
    }

    public function store(StoreRegistrationRequest $request): JsonResponse
    {
        $data = $request->validated();
        $persons = $data['persons'] ?? 1;

        $registration = DB::transaction(function () use ($data, $persons) {
            $training = Training::query()->lockForUpdate()->findOrFail($data['training_id']);

            if ($training->starts_at->isPast()) {
                throw ValidationException::withMessages([
                    'training_id' => ['This training has already started.'],
                ]);
            }

            if ($persons > $training->free_spots) {
                throw ValidationException::withMessages([
                    'persons' => ["Not enough free spots (available: {$training->free_spots})."],
                ]);
            }

            $registration = $training->registrations()->create([
                'member_name' => $data['member_name'],
                'email' => $data['email'],
                'persons' => $persons,
            ]);

            $training->decrement('free_spots', $persons);

            return $registration;
        });

        return (new RegistrationResource($registration->load('training')))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Registration $registration): RegistrationResource
    {
        return new RegistrationResource($registration->load('training'));
    }

    public function update(UpdateRegistrationRequest $request, Registration $registration): RegistrationResource
    {
        $registration->update($request->validated());

        return new RegistrationResource($registration->load('training'));
    }

    public function destroy(Registration $registration): Response
    {
        DB::transaction(function () use ($registration) {
            $registration->training()->increment('free_spots', $registration->persons);
            $registration->delete();
        });

        return response()->noContent();
    }
}
