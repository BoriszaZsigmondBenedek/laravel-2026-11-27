<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RegistrationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'training_id' => $this->training_id,
            'training_name' => $this->whenLoaded('training', fn () => $this->training->name),
            'member_name' => $this->member_name,
            'email' => $this->email,
            'persons' => $this->persons,
            'total_price' => $this->whenLoaded('training', fn () => $this->persons * $this->training->price),
            'registered_at' => $this->created_at->format('Y-m-d H:i'),
        ];
    }
}
