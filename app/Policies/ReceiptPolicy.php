<?php

namespace App\Policies;

use App\Models\Receipt;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * A receipt of another User does not exist for the caller (AC-48, AC-49): every ability answers 404.
 */
class ReceiptPolicy
{
    public function view(User $user, Receipt $receipt): Response
    {
        return $this->ownerOrNotFound($user, $receipt);
    }

    public function update(User $user, Receipt $receipt): Response
    {
        return $this->ownerOrNotFound($user, $receipt);
    }

    public function confirm(User $user, Receipt $receipt): Response
    {
        return $this->ownerOrNotFound($user, $receipt);
    }

    public function downloadFile(User $user, Receipt $receipt): Response
    {
        return $this->ownerOrNotFound($user, $receipt);
    }

    private function ownerOrNotFound(User $user, Receipt $receipt): Response
    {
        return $receipt->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }
}
