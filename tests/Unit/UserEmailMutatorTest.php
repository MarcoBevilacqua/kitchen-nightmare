<?php

namespace Tests\Unit;

use App\Models\User;
use Tests\TestCase;

/**
 * Spec 000, AC-5: the model mutator is the second line of defence behind the Form Requests.
 */
class UserEmailMutatorTest extends TestCase
{
    public function test_ac5_email_is_stored_normalised(): void
    {
        $user = new User;
        $user->email = "  Mario.Rossi@Example.IT \t";

        $this->assertSame('mario.rossi@example.it', $user->email);
        $this->assertSame('mario.rossi@example.it', $user->getAttributes()['email']);
    }

    public function test_ac5_mass_assigned_email_is_normalised_too(): void
    {
        $user = new User;
        $user->forceFill(['email' => ' MixedCase@Example.IT ']);

        $this->assertSame('mixedcase@example.it', $user->email);
    }
}
