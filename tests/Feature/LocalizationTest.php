<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Enums\JobStatus;
use App\Mail\ApplicationConfirmationMail;
use App\Models\Company;
use App\Models\Job;
use App\Models\User;
use App\Services\Localization;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\FreshDatabase;
use Tests\TestCase;

class LocalizationTest extends TestCase
{
    use FreshDatabase;

    public function test_guest_switches_language_and_timezone_using_session_only(): void
    {
        $this->withoutVite();
        $this->get(route('jobs.index'))->assertOk()->assertSee('lang="en"', false)->assertSee('Search jobs');
        $this->post(route('locale.update'), ['locale' => 'hi', 'timezone' => 'Asia/Kolkata'])
            ->assertRedirect(route('jobs.index'))->assertSessionHas('locale', 'hi')
            ->assertSessionHas('display_timezone', 'Asia/Kolkata');
        $this->get(route('jobs.index'))->assertOk()->assertSee('lang="hi"', false)->assertSee('नौकरियाँ खोजें');
        $this->assertSame('UTC', config('app.timezone'));
        $this->assertGuest();
    }

    public function test_user_preference_takes_precedence_and_only_own_preferences_are_updated(): void
    {
        $this->withoutVite();
        $actor = User::factory()->create();
        $other = User::factory()->create();
        $actor->forceFill(['locale' => 'hi', 'timezone' => 'Asia/Kolkata'])->saveOrFail();
        $this->actingAs($actor)->withSession(['locale' => 'en', 'display_timezone' => 'UTC'])
            ->get(route('jobs.index'))->assertOk()->assertSee('lang="hi"', false);
        $this->post(route('locale.update'), [
            'locale' => 'en', 'timezone' => 'Europe/London', 'user_id' => $other->id,
            'is_platform_admin' => true, 'email' => 'attacker@example.com',
        ])->assertRedirect(route('jobs.index'));
        $this->assertSame('en', $actor->fresh()->locale);
        $this->assertSame('Europe/London', $actor->fresh()->timezone);
        $this->assertFalse($actor->fresh()->is_platform_admin);
        $this->assertSame($actor->email, $actor->fresh()->email);
        $this->assertNull($other->fresh()->locale);
        $this->actingAs($actor->fresh())->get(route('jobs.index'))->assertOk()->assertSee('lang="en"', false);
    }

    public function test_unsupported_preferences_are_rejected_and_invalid_stored_preferences_fall_back(): void
    {
        $this->withoutVite();
        $actor = User::factory()->create();
        $this->actingAs($actor)->withSession(['locale' => 'hi', 'display_timezone' => 'Asia/Kolkata'])
            ->postJson(route('locale.update'), ['locale' => '../en', 'timezone' => 'not/a/timezone'])
            ->assertUnprocessable()->assertJsonValidationErrors(['locale', 'timezone']);
        $this->assertNull($actor->fresh()->locale);
        $this->assertNull($actor->fresh()->timezone);
        $this->assertSame('hi', session('locale'));
        DB::table('users')->where('id', $actor->id)->update(['locale' => 'bogus', 'timezone' => 'invalid']);
        $this->actingAs($actor->fresh())->withSession(['locale' => ['hi'], 'display_timezone' => 'invalid'])
            ->get(route('jobs.index'))->assertOk()->assertSee('lang="en"', false);
    }

    public function test_builtin_validation_and_business_labels_are_translated(): void
    {
        $this->withSession(['locale' => 'hi'])
            ->postJson(route('auth.store'), [])->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'ईमेल आवश्यक है।');
        app()->setLocale('hi');
        $this->assertSame('समीक्षा में', ApplicationStatus::UnderReview->label());
        $this->assertSame('स्वीकृति लंबित', JobStatus::PendingApproval->label());
        $this->assertSame('under_review', ApplicationStatus::UnderReview->value);
        $this->assertSame('1 आवेदन अपडेट हुआ।', trans_choice('recruitment.applications_updated', 1));
        $this->assertSame('2 आवेदन अपडेट हुए।', trans_choice('recruitment.applications_updated', 2));
        app()->setLocale('en');
        $this->assertSame('Under review', ApplicationStatus::UnderReview->label());
        $this->assertSame('1 application updated.', trans_choice('recruitment.applications_updated', 1));
        $this->assertSame('2 applications updated.', trans_choice('recruitment.applications_updated', 2));
    }

    public function test_display_formatting_preserves_utc_currency_and_calendar_dates(): void
    {
        $instant = Carbon::parse('2026-12-27 10:00:00', 'UTC');
        app()->setLocale('hi');
        $this->assertSame('12,34,567.50', Localization::number('1234567.50', 2));
        $this->assertSame('INR 12,34,567.50', Localization::money('INR', '1234567.50'));
        $formatted = Localization::dateTime($instant, 'Asia/Kolkata');
        $this->assertStringContainsString('+05:30 (Asia/Kolkata)', $formatted);
        $this->assertSame('2026-12-27 10:00:00', $instant->format('Y-m-d H:i:s'));
        $this->assertSame('UTC', $instant->timezoneName);
        $this->assertStringContainsString('+00:00 (UTC)', Localization::dateTime($instant, 'bad/zone'));
        $job = Job::factory()->create([
            'company_id' => Company::factory()->create()->id, 'employer_id' => null,
            'salary_min' => 1234567.50, 'salary_max' => 1234567.50,
            'currency' => 'INR', 'salary_period' => 'monthly',
        ]);
        $this->assertStringContainsString('INR 12,34,567.50', $job->compensationLabel());
        $this->assertSame('monthly', $job->fresh()->salary_period->value);
        app()->setLocale('en');
        $this->assertSame('INR 1,234,567.50', Localization::money('INR', '1234567.50'));
        $this->assertStringContainsString('Dec 2026', Localization::month($instant));
    }

    public function test_mail_uses_recipient_locale_and_catalogs_have_key_parity(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['locale' => 'hi'])->saveOrFail();
        $this->assertSame('hi', $user->preferredLocale());
        app()->setLocale('en');
        $html = (new ApplicationConfirmationMail)->locale($user->preferredLocale())->render();
        $this->assertStringContainsString('आपका आवेदन प्राप्त हुआ।', $html);
        $this->assertSame('en', app()->getLocale());

        $en = json_decode(file_get_contents(lang_path('en.json')), true, flags: JSON_THROW_ON_ERROR);
        $hi = json_decode(file_get_contents(lang_path('hi.json')), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(array_keys($en), array_keys($hi));
    }
}
