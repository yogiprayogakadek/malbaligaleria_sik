<?php

namespace Tests\Feature;

use App\Events\LoadingPermitSubmitted;
use App\Models\LoadingPermit;
use App\Models\User;
use App\Notifications\LoadingPermitSubmittedPush;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RealtimeLoadingNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_submission_notifies_each_tr_validator_in_realtime(): void
    {
        Event::fake([LoadingPermitSubmitted::class]);
        Notification::fake();
        Storage::fake('local');

        $firstValidator = $this->createValidator('TR');
        $secondValidator = $this->createValidator('TR');
        $otherValidator = $this->createValidator('MEP');

        $response = $this->post(route('loading.store'), $this->validPermitData());

        $response->assertRedirect();
        $this->assertDatabaseHas('permit_notifications', [
            'user_id' => $firstValidator->id,
            'type' => 'pending_review',
        ]);
        $this->assertDatabaseHas('permit_notifications', [
            'user_id' => $secondValidator->id,
            'type' => 'pending_review',
        ]);
        $this->assertDatabaseMissing('permit_notifications', [
            'user_id' => $otherValidator->id,
        ]);
        Event::assertDispatchedTimes(LoadingPermitSubmitted::class, 2);
        Notification::assertSentToTimes($firstValidator, LoadingPermitSubmittedPush::class, 1);
        Notification::assertSentToTimes($secondValidator, LoadingPermitSubmittedPush::class, 1);
        Notification::assertNotSentTo($otherValidator, LoadingPermitSubmittedPush::class);
        Event::assertDispatched(
            LoadingPermitSubmitted::class,
            fn (LoadingPermitSubmitted $event) => $event->permit->user_id === null
                && $event->pendingCount === 1
                && $event->broadcastWith()['notification']['workspace_division'] === 'TR'
        );

        $permit = LoadingPermit::firstOrFail();
        Storage::disk('local')->assertExists($permit->id_doc_path);
        Storage::disk('local')->assertExists($permit->instruction_letter_path);
    }

    public function test_loading_submission_requires_email_and_description_while_instruction_letter_is_optional(): void
    {
        Notification::fake();
        Storage::fake('local');
        $data = $this->validPermitData();
        unset($data['applicant_email'], $data['item_description'], $data['instruction_letter']);

        $this->from(route('loading.create'))
            ->post(route('loading.store'), $data)
            ->assertRedirect(route('loading.create'))
            ->assertSessionHasErrors(['applicant_email', 'item_description'])
            ->assertSessionDoesntHaveErrors('instruction_letter');

        $this->assertDatabaseCount('loading_permits', 0);
    }

    public function test_loading_submission_can_be_saved_without_an_instruction_letter(): void
    {
        Event::fake([LoadingPermitSubmitted::class]);
        Notification::fake();
        Storage::fake('local');
        $data = $this->validPermitData();
        unset($data['instruction_letter']);

        $this->post(route('loading.store'), $data)->assertRedirect();

        $permit = LoadingPermit::firstOrFail();
        $this->assertNull($permit->instruction_letter_path);
        $this->assertNull($permit->instruction_letter_type);
    }

    public function test_logged_in_tenant_submission_notifies_tr_validator_in_realtime(): void
    {
        Event::fake([LoadingPermitSubmitted::class]);
        Notification::fake();
        Storage::fake('local');

        $validator = $this->createValidator('TR');
        $tenant = User::factory()->create([
            'phone' => '081200000091',
            'tenant_name' => 'Tenant Login',
            'role' => 'tenant',
            'division' => null,
        ]);

        $response = $this->actingAs($tenant)->post(route('loading.store'), $this->validPermitData());

        $response->assertRedirect();
        $this->assertDatabaseHas('permit_notifications', [
            'user_id' => $validator->id,
            'title' => 'Permohonan Baru',
        ]);
        $this->assertDatabaseHas('permit_notifications', [
            'user_id' => $tenant->id,
            'title' => 'Permohonan Diterima',
        ]);
        Event::assertDispatched(
            LoadingPermitSubmitted::class,
            fn (LoadingPermitSubmitted $event) => $event->notification->user_id === $validator->id
                && $event->permit->user_id === $tenant->id
        );
        Notification::assertSentTo($validator, LoadingPermitSubmittedPush::class);
        Notification::assertNotSentTo($tenant, LoadingPermitSubmittedPush::class);
    }

    public function test_loading_submission_accepts_a_portrait_photo_from_an_android_camera(): void
    {
        Event::fake([LoadingPermitSubmitted::class]);
        Notification::fake();
        Storage::fake('local');
        $data = $this->validPermitData();
        $data['id_doc'] = UploadedFile::fake()->image('android-camera.jpg', 900, 1600);

        $this->post(route('loading.store'), $data)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('loading_permits', 1);
    }

    public function test_loading_submission_rejects_a_period_longer_than_three_calendar_days(): void
    {
        Event::fake([LoadingPermitSubmitted::class]);
        Notification::fake();
        Storage::fake('local');
        $data = $this->validPermitData();
        $data['end_date'] = now()->addDays(3)->toDateString();

        $this->from(route('loading.create'))
            ->post(route('loading.store'), $data)
            ->assertRedirect(route('loading.create'))
            ->assertSessionHasErrors('end_date');

        $this->assertDatabaseCount('loading_permits', 0);
    }

    public function test_guest_submission_notifies_active_admin_and_uses_admin_routes(): void
    {
        Event::fake([LoadingPermitSubmitted::class]);
        Notification::fake();
        Storage::fake('local');

        $admin = User::factory()->create([
            'phone' => '081200000093',
            'role' => 'admin',
            'division' => null,
        ]);
        $inactiveAdmin = User::factory()->create([
            'phone' => '081200000094',
            'role' => 'admin',
            'division' => null,
            'is_active' => false,
        ]);

        $this->post(route('loading.store'), $this->validPermitData())->assertRedirect();

        $this->assertDatabaseHas('permit_notifications', ['user_id' => $admin->id]);
        $this->assertDatabaseMissing('permit_notifications', ['user_id' => $inactiveAdmin->id]);
        Notification::assertSentTo($admin, LoadingPermitSubmittedPush::class);
        Notification::assertNotSentTo($inactiveAdmin, LoadingPermitSubmittedPush::class);
        Event::assertDispatched(LoadingPermitSubmitted::class, function (LoadingPermitSubmitted $event) use ($admin): bool {
            return $event->notification->user_id === $admin->id
                && str_contains($event->broadcastWith()['notification']['read_url'], '/admin/notifications/');
        });

        $this->actingAs($admin)
            ->getJson(route('admin.notifications.feed', ['after_id' => 0]))
            ->assertOk()
            ->assertJsonPath('notifications.0.title', 'Permohonan Baru')
            ->assertJsonPath('pending_count', 1);
    }

    public function test_validator_can_only_authorize_own_realtime_channel(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
        ]);
        require base_path('routes/channels.php');

        $validator = $this->createValidator('TR');
        $otherValidator = $this->createValidator('TR');
        $admin = User::factory()->create([
            'phone' => '081200000095',
            'role' => 'admin',
            'division' => null,
        ]);

        $this->actingAs($validator)
            ->post('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => "private-validators.{$validator->id}",
            ])
            ->assertOk();

        $this->actingAs($validator)
            ->post('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => "private-validators.{$otherValidator->id}",
            ])
            ->assertForbidden();

        $this->actingAs($admin)
            ->post('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => "private-validators.{$admin->id}",
            ])
            ->assertOk();
    }

    public function test_loading_time_accepts_the_overnight_window_boundaries(): void
    {
        Notification::fake();
        Storage::fake('local');

        foreach (['22:00', '23:59', '00:00', '10:00'] as $movementTime) {
            $data = $this->validPermitData();
            $data['movement_time'] = $movementTime;

            $this->post(route('loading.store'), $data)
                ->assertSessionDoesntHaveErrors('movement_time');
        }

        $this->assertDatabaseCount('loading_permits', 4);
    }

    public function test_loading_time_rejects_hours_outside_the_overnight_window(): void
    {
        Notification::fake();
        Storage::fake('local');

        foreach (['10:01', '12:00', '21:59'] as $movementTime) {
            $data = $this->validPermitData();
            $data['movement_time'] = $movementTime;

            $this->from(route('loading.create'))
                ->post(route('loading.store'), $data)
                ->assertRedirect(route('loading.create'))
                ->assertSessionHasErrors('movement_time');
        }

        $this->assertDatabaseCount('loading_permits', 0);
    }

    public function test_loading_form_explains_the_allowed_operating_window(): void
    {
        $this->get(route('loading.create'))
            ->assertOk()
            ->assertSee('Diizinkan pukul 22.00 sampai 10.00 WITA keesokan harinya.');
    }

    public function test_loading_summary_updates_without_the_disabled_instruction_letter_field(): void
    {
        $this->get(route('loading.create'))
            ->assertOk()
            ->assertDontSee('id="instructionUploadArea"', false)
            ->assertDontSee('id="instructionUploadPreview"', false)
            ->assertDontSee('id="instructionUploadRemove"', false)
            ->assertSee("window.showPermitSubmitProgress?.('Mengirim permohonan loading / unloading')", false)
            ->assertSee("loadingForm?.addEventListener('input', populateReview)", false)
            ->assertSee("loadingForm?.addEventListener('change', populateReview)", false)
            ->assertSee('populateReview();', false);
    }

    public function test_summary_edit_buttons_focus_the_related_form_fields(): void
    {
        $this->get(route('loading.create'))
            ->assertOk()
            ->assertSee("1: { section: '#pf-tenant_name', field: '#tenant_name' }", false)
            ->assertSee("2: { section: '#pf-direction', field: '[name=\"direction\"]' }", false)
            ->assertSee("3: { section: '#pf-movement_time', field: '#movement_time' }", false)
            ->assertSee("4: { section: '#pf-id_doc', field: '#idUploadArea' }", false)
            ->assertSee('goToReviewField(target);', false)
            ->assertSee('focus({ preventScroll: true })', false);
    }

    public function test_loading_form_only_offers_koli_unit_and_pack_options(): void
    {
        $this->get(route('loading.create'))
            ->assertOk()
            ->assertSee('data-max-duration-days="3"', false)
            ->assertSee('<select id="item_unit"', false)
            ->assertSee('<option value="koli"', false)
            ->assertSee('<option value="unit"', false)
            ->assertSee('<option value="pack"', false)
            ->assertDontSee('<option value="dus"', false)
            ->assertSee('Deskripsi barang yang akan keluar/masuk', false)
            ->assertSee('Hanya barang sesuai deskripsi yang akan diizinkan', false)
            ->assertDontSee('unit-suggestions', false);
    }

    public function test_loading_backend_rejects_units_outside_allowed_units(): void
    {
        Notification::fake();
        Storage::fake('local');
        $data = $this->validPermitData();
        $data['item_unit'] = 'dus';

        $this->from(route('loading.create'))
            ->post(route('loading.store'), $data)
            ->assertRedirect(route('loading.create'))
            ->assertSessionHasErrors('item_unit');

        $this->assertDatabaseCount('loading_permits', 0);
    }

    private function createValidator(string $division): User
    {
        return User::factory()->create([
            'phone' => fake()->unique()->numerify('08##########'),
            'role' => 'validator',
            'division' => $division,
        ]);
    }

    private function validPermitData(): array
    {
        return [
            'submission_token' => $this->submissionToken('loading'),
            'tenant_name' => 'Tenant Pengujian',
            'applicant_name' => 'Pemohon Pengujian',
            'applicant_phone' => '081200000099',
            'applicant_email' => 'pemohon@example.test',
            'direction' => 'in',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'movement_time' => '22:30',
            'item_count' => 3,
            'item_unit' => 'koli',
            'item_description' => 'Barang pengujian',
            'id_doc' => UploadedFile::fake()->image('ktp.jpg', 600, 400),
            'id_doc_type' => 'ktp',
            'instruction_letter' => UploadedFile::fake()->create('surat-perintah.pdf', 300, 'application/pdf'),
        ];
    }
}
