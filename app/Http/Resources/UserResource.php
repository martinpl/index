<?php

namespace App\Http\Resources;

use App\Facades\Filter;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A user in the JSON API, whose fields plugins may change through the `api.user` filter, given the user and the request.
 *
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return Filter::apply('api.user', [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'roles' => $this->getRoles(),
        ], $this->resource, $request);
    }
}
