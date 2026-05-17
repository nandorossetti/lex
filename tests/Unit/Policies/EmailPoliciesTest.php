<?php

namespace Tests\Unit\Policies;

use App\Enums\UserRole;
use App\Models\EmailAccount;
use App\Models\EmailMessage;
use App\Policies\EmailAccountPolicy;
use App\Policies\EmailMessagePolicy;

/**
 * EmailAccount / EmailMessage: aislamiento por dueño. Sin lectura cruzada
 * entre usuarios, aunque ambos tengan `email.use`.
 */
class EmailPoliciesTest extends PolicyTestCase
{
    // ---------------- EmailAccountPolicy ----------------

    public function test_email_account_owner_can_operate_its_account(): void
    {
        $policy = new EmailAccountPolicy;
        $owner = $this->userWithRole(UserRole::Abogado->value);
        $account = EmailAccount::factory()->create(['user_id' => $owner->id]);

        self::assertTrue($policy->viewAny($owner));
        self::assertTrue($policy->view($owner, $account));
        self::assertTrue($policy->create($owner));
        self::assertTrue($policy->update($owner, $account));
        self::assertTrue($policy->delete($owner, $account));
        self::assertTrue($policy->sync($owner, $account));
    }

    public function test_email_account_not_visible_to_other_user_even_with_permission(): void
    {
        $policy = new EmailAccountPolicy;
        $owner = $this->userWithRole(UserRole::Abogado->value);
        $intruder = $this->userWithRole(UserRole::Abogado->value);
        $account = EmailAccount::factory()->create(['user_id' => $owner->id]);

        self::assertFalse($policy->view($intruder, $account));
        self::assertFalse($policy->update($intruder, $account));
        self::assertFalse($policy->delete($intruder, $account));
        self::assertFalse($policy->sync($intruder, $account));
    }

    public function test_email_account_requires_email_use_permission(): void
    {
        $policy = new EmailAccountPolicy;
        $noPerm = $this->userWithRole(UserRole::SoloLectura->value);
        $account = EmailAccount::factory()->create(['user_id' => $noPerm->id]);

        self::assertFalse($policy->viewAny($noPerm));
        self::assertFalse($policy->view($noPerm, $account));
        self::assertFalse($policy->create($noPerm));
        self::assertFalse($policy->update($noPerm, $account));
        self::assertFalse($policy->delete($noPerm, $account));
    }

    // ---------------- EmailMessagePolicy ----------------

    public function test_email_message_owner_can_view_and_act(): void
    {
        $policy = new EmailMessagePolicy;
        $owner = $this->userWithRole(UserRole::Administrativo->value);
        $account = EmailAccount::factory()->create(['user_id' => $owner->id]);
        $message = EmailMessage::factory()->create(['email_account_id' => $account->id]);

        self::assertTrue($policy->view($owner, $message));
        self::assertTrue($policy->link($owner, $message));
        self::assertTrue($policy->ignore($owner, $message));
        self::assertTrue($policy->delete($owner, $message));
        self::assertTrue($policy->downloadAttachment($owner, $message));
    }

    public function test_email_message_not_visible_to_non_owner(): void
    {
        $policy = new EmailMessagePolicy;
        $owner = $this->userWithRole(UserRole::Administrativo->value);
        $intruder = $this->userWithRole(UserRole::Administrativo->value);
        $account = EmailAccount::factory()->create(['user_id' => $owner->id]);
        $message = EmailMessage::factory()->create(['email_account_id' => $account->id]);

        self::assertFalse($policy->view($intruder, $message));
        self::assertFalse($policy->link($intruder, $message));
        self::assertFalse($policy->ignore($intruder, $message));
        self::assertFalse($policy->delete($intruder, $message));
        self::assertFalse($policy->downloadAttachment($intruder, $message));
    }

    public function test_email_message_requires_email_use_permission(): void
    {
        $policy = new EmailMessagePolicy;
        $noPerm = $this->userWithRole(UserRole::SoloLectura->value);
        $account = EmailAccount::factory()->create(['user_id' => $noPerm->id]);
        $message = EmailMessage::factory()->create(['email_account_id' => $account->id]);

        self::assertFalse($policy->view($noPerm, $message));
    }
}
