<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UploadResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'file_name' => $this->file_name,
            'status' => $this->status,
            'created_at' => $this->formatDateTime($this->created_at),
            'updated_at' => $this->formatDateTime($this->updated_at),
        ];
    }

    private function formatDateTime($dateTime)
    {
        return $dateTime
            ? (
                ($dateTime->format('y') . '-' .
                (int)$dateTime->format('n') . '-' .
                (int)$dateTime->format('j') . ' ' .
                (int)$dateTime->format('g') . ':' .
                $dateTime->format('i') .
                $dateTime->format('a') .
                ' (' .
                $dateTime->diffForHumans().')'
                )
            )
            : null;
    }
}
