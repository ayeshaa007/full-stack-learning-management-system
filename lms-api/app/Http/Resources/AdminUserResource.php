<?php

namespace App\Http\Resources;

use App\Enums\UserRole;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\User
 */
class AdminUserResource extends JsonResource
{
    /**
     * Return safe administrative account fields without credentials or tokens.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isActive = $this->is_active === null ? true : (bool) $this->is_active;

        $data = [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role instanceof UserRole ? $this->role->value : (string) $this->role,
            'status' => $isActive ? 'active' : 'inactive',
            'isActive' => $isActive,
            'deactivatedAt' => $this->deactivated_at?->toISOString(),
            'createdAt' => $this->created_at?->toISOString(),
            'updatedAt' => $this->updated_at?->toISOString(),
        ];

        foreach ([
            'courses_count' => 'coursesCount',
            'enrollments_count' => 'enrollmentsCount',
            'orders_count' => 'ordersCount',
            'certificates_count' => 'certificatesCount',
        ] as $attribute => $key) {
            if ($this->{$attribute} !== null) {
                $data[$key] = (int) $this->{$attribute};
            }
        }

        return $data;
    }
}
