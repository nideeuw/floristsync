<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class MeController extends Controller
{
    public function show(Request $request): UserResource
    {
        $user = $request->user()->load('role');
        $token = $user->currentAccessToken();

        return (new UserResource($user))->additional([
            'abilities' => $token instanceof PersonalAccessToken ? $token->abilities : [],
        ]);
    }
}
