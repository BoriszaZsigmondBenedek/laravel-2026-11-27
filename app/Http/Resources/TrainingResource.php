<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TrainingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'trainer' => $this->trainer,
            'starts_at' => $this->starts_at->format('Y-m-d H:i:s'),
            'duration' => $this->duration,
            'price' => $this->price,
            'free_spots' => $this->free_spots,
            'full' => $this->free_spots === 0,
            'registrations_count' => $this->whenCounted('registrations'),
            'registrations' => RegistrationResource::collection($this->whenLoaded('registrations')),
        ];
    }
}
