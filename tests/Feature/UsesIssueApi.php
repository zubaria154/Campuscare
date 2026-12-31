<?php

namespace Tests\Feature;

use App\Models\User;

trait UsesIssueApi
{
    private function signInAs(User $user): void
    {
        $user->refresh();
        $token = $user->createToken('test-portal', [
            'profile', 'portal', 'role:'.$user->role, 'version:'.$user->session_version,
        ]);

        $this->app['auth']->forgetGuards();
        $this->withToken($token->plainTextToken);
    }
}
