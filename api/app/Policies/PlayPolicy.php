<?php

namespace App\Policies;

use App\Models\Play;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Solo se cambian y borran aquí las partidas apuntadas a mano: las importadas mandan en BGG, y la
 * siguiente importación volvería a traerlas tal como estén allí.
 */
class PlayPolicy
{
    public function update(User $user, Play $play): Response
    {
        if ($play->user_id !== $user->id) {
            return Response::denyAsNotFound();
        }

        return $play->isManual() ? Response::allow() : Response::deny(__('games.play_from_bgg'));
    }

    public function delete(User $user, Play $play): Response
    {
        return $this->update($user, $play);
    }
}
