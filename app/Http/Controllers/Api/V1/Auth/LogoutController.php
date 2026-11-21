<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domains\Audit\Enums\AuditEvent;
use App\Domains\Audit\Enums\AuditModule;
use App\Domains\Audit\Services\AuditLogger;
use App\Domains\User\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LogoutController extends Controller
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        // Record the logout before revoking the current token.
        $this->auditLogger->log(
            AuditEvent::LOGOUT->value,
            AuditModule::AUTH->value,
            'User logged out.',
            [
                'subject_type' => User::class,
                'subject_id' => $user->id,
                'subject_label' => $user->name,
            ],
        );

        /** @var \Laravel\Sanctum\PersonalAccessToken $token */
        $token = $user->currentAccessToken();

        $token->delete();

        return response()->json([
            'message' => 'Logout successful.',
        ]);
    }
}