<?php

namespace App\Http\Resources;

use App\Support\NotificationDestinations;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Safe client representation of an in-app notification.
 *
 * @mixin \App\Models\Notification
 */
class NotificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = is_array($this->data) ? $this->data : [];

        $actionUrl = isset($data['actionUrl']) && is_string($data['actionUrl'])
            ? NotificationDestinations::safeInternal($data['actionUrl'])
            : null;

        return [
            'id' => $this->id,
            'event' => isset($data['event']) && is_string($data['event']) ? $data['event'] : null,
            'category' => isset($data['category']) && is_string($data['category']) ? $data['category'] : null,
            'title' => isset($data['title']) && is_string($data['title']) ? $data['title'] : '',
            'message' => isset($data['message']) && is_string($data['message']) ? $data['message'] : '',
            'actionLabel' => isset($data['actionLabel']) && is_string($data['actionLabel'])
                ? $data['actionLabel']
                : null,
            'actionUrl' => $actionUrl,
            'metadata' => isset($data['metadata']) && is_array($data['metadata']) ? $data['metadata'] : [],
            'read' => $this->read_at !== null,
            'readAt' => $this->read_at?->toISOString(),
            'createdAt' => $this->created_at?->toISOString(),
        ];
    }
}
