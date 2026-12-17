<?php

namespace Tests\Feature;

use App\Enums\PlanStatus;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\TrialEndingNotification;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class TrialWarningTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_dashboard_shows_the_trial_warning_from_the_tenth_day_with_the_price(): void
    {
        Carbon::setTestNow('2026-12-01 09:00:00');
        $organization = Organization::factory()->create(['country' => 'BR', 'currency' => 'BRL']);
        $this->signIn($organization);

        Carbon::setTestNow('2026-12-10 09:00:00');
        $this->get(route('inicio'))->assertOk()->assertDontSee('data-trial-warning', false);

        Carbon::setTestNow('2026-12-11 09:00:00');
        $this->get(route('inicio'))
            ->assertOk()
            ->assertSee('data-trial-warning', false)
            ->assertSee('Faltam 4 dias. Gostou?')
            ->assertSee('Continue por R$ 69/mês.');

        Carbon::setTestNow('2026-12-15 09:00:01');
        $this->get(route('inicio'))->assertOk()->assertDontSee('data-trial-warning', false);
    }

    public function test_dashboard_warning_uses_the_language_and_currency_of_the_customer(): void
    {
        Carbon::setTestNow('2026-12-01 09:00:00');
        $organization = Organization::factory()->create(['country' => 'ES', 'currency' => 'EUR']);
        $this->signIn(User::factory()->for($organization)->create(['locale' => 'es']));

        Carbon::setTestNow('2026-12-14 09:00:00');
        $this->get(route('inicio'))
            ->assertOk()
            ->assertSee('Falta 1 día. ¿Te gustó?')
            ->assertSee('Sigue por 14 € al mes.');
    }

    public function test_dashboard_does_not_warn_organizations_that_already_pay(): void
    {
        Carbon::setTestNow('2026-12-01 09:00:00');
        $organization = Organization::factory()->create(['plan_status' => PlanStatus::Active]);
        $this->signIn($organization);

        Carbon::setTestNow('2026-12-12 09:00:00');
        $this->get(route('inicio'))->assertOk()->assertDontSee('data-trial-warning', false);
    }

    public function test_daily_command_emails_the_warning_once_in_the_language_of_the_user(): void
    {
        Notification::fake();
        Carbon::setTestNow('2026-12-01 09:00:00');
        $organization = Organization::factory()->create(['country' => 'CO', 'currency' => 'USD']);
        $user = User::factory()->for($organization)->create(['name' => 'Camila Rojas', 'locale' => 'es']);

        Carbon::setTestNow('2026-12-10 09:00:00');
        $newerAccount = User::factory()->for(Organization::factory()->create())->create();
        $this->artisan('billing:send-trial-warnings')->assertSuccessful();
        Notification::assertNothingSent();

        Carbon::setTestNow('2026-12-11 09:00:00');
        $this->artisan('billing:send-trial-warnings')->assertSuccessful();
        $this->artisan('billing:send-trial-warnings')->assertSuccessful();

        Notification::assertSentToTimes($user, TrialEndingNotification::class, 1);
        Notification::assertSentTo($user, TrialEndingNotification::class, function (TrialEndingNotification $notification, array $channels, User $notifiable, ?string $locale): bool {
            $this->assertSame('es', $locale);

            app()->setLocale($locale);
            $mail = $notification->toMail($notifiable);

            $this->assertSame('Tu prueba gratis está por terminar', $mail->subject);
            $this->assertSame('¡Hola, Camila!', $mail->greeting);
            $this->assertSame(['Faltan 4 días. ¿Te gustó?', 'Sigue por US$ 14 al mes.'], $mail->introLines);

            return true;
        });
        $this->assertNotNull($organization->fresh()->trial_warning_sent_at);
        Notification::assertNotSentTo($newerAccount, TrialEndingNotification::class);
    }

    public function test_portuguese_email_shows_the_brazilian_price(): void
    {
        Notification::fake();
        Carbon::setTestNow('2026-12-01 09:00:00');
        $user = User::factory()->for(Organization::factory()->create(['country' => 'BR', 'currency' => 'BRL']))->create(['locale' => 'pt_BR']);

        Carbon::setTestNow('2026-12-12 09:00:00');
        $this->artisan('billing:send-trial-warnings')->assertSuccessful();

        Notification::assertSentTo($user, TrialEndingNotification::class, function (TrialEndingNotification $notification, array $channels, User $notifiable, ?string $locale): bool {
            app()->setLocale($locale);
            $mail = $notification->toMail($notifiable);

            $this->assertSame('Seu teste grátis está acabando', $mail->subject);
            $this->assertSame(['Faltam 3 dias. Gostou?', 'Continue por R$ 69/mês.'], $mail->introLines);

            return true;
        });
    }

    public function test_command_skips_paying_and_expired_organizations(): void
    {
        Notification::fake();
        Carbon::setTestNow('2026-12-01 09:00:00');
        $paying = User::factory()->for(Organization::factory()->create(['plan_status' => PlanStatus::Active]))->create();
        $expired = User::factory()->for(Organization::factory()->create(['trial_ends_at' => Carbon::parse('2026-11-30 09:00:00')]))->create();

        Carbon::setTestNow('2026-12-12 09:00:00');
        $this->artisan('billing:send-trial-warnings')->assertSuccessful();

        Notification::assertNotSentTo([$paying, $expired], TrialEndingNotification::class);
    }

    public function test_command_is_scheduled_daily(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event): bool => str_contains((string) $event->command, 'billing:send-trial-warnings'));

        $this->assertNotNull($event);
        $this->assertSame('0 9 * * *', $event->expression);
    }
}
