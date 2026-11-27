<?php

namespace App\Http\Controllers;

use App\Http\Requests\IndexTrainingRequest;
use App\Http\Requests\StoreTrainingRequest;
use App\Http\Requests\UpdateTrainingRequest;
use App\Http\Resources\TrainingResource;
use App\Models\Training;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class TrainingController extends Controller
{
    public function index(IndexTrainingRequest $request): AnonymousResourceCollection
    {
        $query = Training::query()->withCount('registrations');

        if ($request->filled('search')) {
            $query->where('name', 'like', '%'.$request->input('search').'%');
        }

        if ($request->filled('date')) {
            $query->whereDate('starts_at', $request->input('date'));
        }

        if ($request->filled('max_price')) {
            $query->where('price', '<=', $request->integer('max_price'));
        }

        if ($request->boolean('available')) {
            $query->where('free_spots', '>', 0);
        }

        $sort = $request->input('sort', 'starts_at');
        $query->orderBy(ltrim($sort, '-'), str_starts_with($sort, '-') ? 'desc' : 'asc');

        $trainings = $query->paginate($request->integer('per_page', 15))->withQueryString();

        return TrainingResource::collection($trainings);
    }

    public function store(StoreTrainingRequest $request): JsonResponse
    {
        $training = Training::create($request->validated());

        $training->refresh();

        return (new TrainingResource($training))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Training $training): TrainingResource
    {
        $training->loadCount('registrations')->load('registrations');

        return new TrainingResource($training);
    }

    public function update(UpdateTrainingRequest $request, Training $training): TrainingResource
    {
        $training->update($request->validated());

        return new TrainingResource($training->fresh());
    }

    public function destroy(Training $training): Response
    {
        if ($training->registrations()->exists()) {
            abort(409, 'This training cannot be deleted because it already has registrations.');
        }

        $training->delete();

        return response()->noContent();
    }
}
