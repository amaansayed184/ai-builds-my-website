<?php

namespace App\Policies;

use App\Models\Site;
use App\Models\User;

class SitePolicy
{
    /**
     * A site, its sources, facts and generated pages belong to one user.
     */
    public function view(User $user, Site $site): bool
    {
        return $site->user_id === $user->id;
    }
}
