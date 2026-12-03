<?php

namespace Tests\Feature;

use App\Contracts\MalwareScanner;
use App\Events\WorkPermitSubmitted;
use App\Events\WorkPermitWorkflowUpdated;
use App\Jobs\SendWhatsappMessage;
use App\Models\LoadingPermit;
use App\Models\PermitNotification;
use App\Models\User;
use App\Models\ValidatorDelegation;
use App\Models\WhatsappMessageLog;
use App\Models\WhatsappSetting;
use App\Models\WorkPermit;
use App\Models\WorkPermitDurationSetting;
use App\Notifications\WorkPermitApplicantMail;
use App\Notifications\WorkPermitSubmittedPush;
use App\Services\PermitPdfService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WorkPermitTest extends TestCase
{
    use RefreshDatabase;

    public function test_success_page_renders_private_link_copy_without_blade_leaks(): void
    {
        $mepPermit = WorkPermit::create(array_merge($this->modelData(), [
            'permit_number' => 'MBG/WORK/ENGINEERING/2026/000000000001',
        ]));
        $mepPermit->workers()->create(['name' => 'Pekerja Pengujian', 'position' => 1]);

        $this->get(URL::temporarySignedRoute('work-permits.success', now()->addMinutes(5), ['token' => $mepPermit->public_token]))
            ->assertOk()
            ->assertSee('dan mengunggah bukti deposit jika diminta')
            ->assertDontSee('@if')
            ->assertDontSee('@endif');

        $trPermit = WorkPermit::create(array_merge($this->modelData(), [
            'assigned_division' => 'TR',
            'status' => 'tr_review',
        ]));
        $trPermit->workers()->create(['name' => 'Pekerja Pengujian', 'position' => 1]);

        $this->get(URL::temporarySignedRoute('work-permits.success', now()->addMinutes(5), ['token' => $trPermit->public_token]))
            ->assertOk()
            ->assertDontSee('mengunggah bukti deposit jika diminta');

        $styles = file_get_contents(public_path('styles.css'));
        $this->assertStringContainsString('grid-template-columns: minmax(0, 1fr) auto;', $styles);
        $this->assertStringContainsString('overflow-wrap: anywhere;', $styles);
        $this->assertStringContainsString('min-width: var(--touch-target);', $styles);
    }

    public function test_work_permit_form_uses_a_wizard_and_displays_the_rules(): void
    {
        $this->get(route('work-permits.create'))
            ->assertOk()
            ->assertSee('data-wizard-step="1"', false)
            ->assertSee('data-wizard-step="4"', false)
            ->assertSee('Nomor ID (Opsional)')
            ->assertSee('inputmode="numeric" pattern="[0-9]*"', false)
            ->assertSee("replace(/\\D+/g, '')", false)
            ->assertSee('General Cleaning')
            ->assertSee('Sebar Flyer')
            ->assertSee('Stock Opname')
            ->assertSee('Pest Control')
            ->assertDontSee('KOL Event')
            ->assertDontSee('Grand Opening')
            ->assertSee('Termasuk aktivitas loading / unloading barang')
            ->assertSee('tidak membuat surat loading terpisah')
            ->assertSee('id="includes_loading_material" type="checkbox"', false)
            ->assertDontSee('name="other_work_type" value="loading_material"', false)
            ->assertSee('Fit Out / Renovasi')
            ->assertSee('Pembongkaran')
            ->assertSee('Tambahan Penerangan')
            ->assertSee('Pekerjaan di rooftop')
            ->assertSee('Perbaikan ATM')
            ->assertSee('Maintenance AC')
            ->assertSee('Pilih satu rincian yang paling sesuai dengan pekerjaan.')
            ->assertSee('name="other_work_type" value="rooftop"', false)
            ->assertSee('name="other_work_type" value="atm_repair"', false)
            ->assertSee('id="other_work_description"', false)
            ->assertSee('class="pf-wrap"><svg class="pf-icon"', false)
            ->assertSee('data-max-duration-days="7"', false)
            ->assertSee('const allowsRooftop = isOther && outsideSchedule.checked;', false)
            ->assertSee('rooftopWorkOption.hidden = !allowsRooftop;', false)
            ->assertSee('Surat Tugas')
            ->assertSee('Boleh pilih keduanya')
            ->assertSee('Maksimal 7 hari kalender')
            ->assertSee('Setiap pekerja wajib membawa KTP')
            ->assertSee('Unggah foto KTP / SIM')
            ->assertSee('id="workUploadPreview"', false)
            ->assertSee('form-image.js')
            ->assertSee('id="permitSubmitProgress"', false)
            ->assertSee("window.showPermitSubmitProgress?.('Mengirim surat izin kerja')", false)
            ->assertSee('Saya telah membaca, memahami, dan menyetujui')
            ->assertSeeInOrder(['Waktu Kerja', 'Lokasi Pekerjaan']);
    }

    public function test_loading_uses_bentuk_perizinan_label_everywhere(): void
    {
        $this->get(route('loading.create'))->assertOk()->assertSee('Bentuk Perizinan')->assertDontSee('Arah Pergerakan');
        $pdf = file_get_contents(resource_path('views/pdf/loading-permit.blade.php'));
        $revision = file_get_contents(resource_path('views/portal/permits/revisions/loading.blade.php'));
        $this->assertStringContainsString('Bentuk Perizinan', $pdf);
        $this->assertStringContainsString('Bentuk perizinan', $revision);
        $this->assertStringNotContainsString('Arah Pergerakan', $pdf.$revision);
    }

    public function test_guest_can_submit_a_work_permit_with_optional_worker_ids(): void
    {
        Notification::fake();
        Storage::fake('local');

        $response = $this->post(route('work-permits.store'), $this->validData());

        $response->assertRedirect();
        $permit = WorkPermit::query()->with('workers')->firstOrFail();

        $this->assertSame('mep_review', $permit->status);
        $this->assertSame('Kontraktor Pengujian', $permit->contractor_name);
        $this->assertSame('Tenant Pengujian', $permit->tenant_name);
        $this->assertCount(2, $permit->workers);
        $this->assertSame('000001', $permit->workers->first()->identity_number);
        $this->assertNull($permit->workers->last()->identity_number);
        $this->assertSame(['inside_store', 'outside_store'], $permit->work_schedules);
        $this->assertFalse($permit->security_deposit);
        $this->assertSame(64, strlen($permit->public_token));
        Storage::disk('local')->assertExists($permit->id_doc_path);

        $this->get($response->headers->get('Location'))
            ->assertOk()
            ->assertSee($permit->permit_number)
            ->assertSee('2 orang');
    }

    public function test_work_permit_rejects_a_non_numeric_worker_identity_number(): void
    {
        Storage::fake('local');
        $data = $this->validData();
        $data['workers'][0]['identity_number'] = 'ID-001';

        $this->post(route('work-permits.store'), $data)
            ->assertSessionHasErrors([
                'workers.0.identity_number' => 'Nomor ID hanya boleh berisi angka.',
            ]);

        $this->assertDatabaseCount('work_permits', 0);
    }

    public function test_success_page_requires_a_valid_signature_and_random_token(): void
    {
        $permit = WorkPermit::create($this->modelData());

        $this->get(route('work-permits.success', $permit->public_token))->assertForbidden();
        $this->get(route('work-permits.success', str_repeat('A', 64)))->assertForbidden();
    }

    public function test_backend_rejects_missing_workers_consent_and_invalid_identity_document(): void
    {
        Notification::fake();
        Storage::fake('local');

        $data = $this->validData();
        $data['workers'] = [];
        $data['consent'] = '0';
        $data['work_category'] = 'mep';
        $data['id_doc'] = UploadedFile::fake()->create('identitas.pdf', 100, 'application/pdf');

        $this->from(route('work-permits.create'))
            ->post(route('work-permits.store'), $data)
            ->assertRedirect(route('work-permits.create'))
            ->assertSessionHasErrors(['workers', 'work_category', 'consent', 'id_doc']);

        $this->assertDatabaseCount('work_permits', 0);
    }

    public function test_backend_accepts_a_portrait_camera_photo_as_an_identity_document(): void
    {
        Notification::fake();
        Storage::fake('local');
        $data = $this->validData();
        $data['id_doc'] = UploadedFile::fake()->image('android-camera.jpg', 900, 1600);

        $this->post(route('work-permits.store'), $data)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('work_permits', 1);
    }

    public function test_backend_rejects_an_empty_schedule_and_a_period_longer_than_seven_days(): void
    {
        Notification::fake();
        Storage::fake('local');
        $data = $this->validData();
        $data['work_schedules'] = [];
        $data['end_date'] = now()->addDays(7)->toDateString();

        $this->from(route('work-permits.create'))
            ->post(route('work-permits.store'), $data)
            ->assertRedirect(route('work-permits.create'))
            ->assertSessionHasErrors(['work_schedules', 'end_date']);

        $this->assertDatabaseCount('work_permits', 0);
    }

    public function test_work_permit_accepts_exactly_seven_calendar_days(): void
    {
        Notification::fake();
        Storage::fake('local');
        $data = $this->validData();
        $data['end_date'] = now()->addDays(6)->toDateString();

        $this->post(route('work-permits.store'), $data)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('work_permits', 1);
    }

    public function test_other_work_duration_uses_the_admin_configuration(): void
    {
        Notification::fake();
        Storage::fake('local');
        WorkPermitDurationSetting::current()->update([
            'default_days' => 7,
            'fit_out_days' => 30,
            'demolition_days' => 12,
        ]);

        $fitOut = $this->validData();
        $fitOut['other_work_type'] = 'fit_out';
        $fitOut['includes_loading_material'] = '1';
        unset($fitOut['other_work_description']);
        $fitOut['end_date'] = now()->addDays(29)->toDateString();
        $this->post(route('work-permits.store'), $fitOut)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $fitOutPermit = WorkPermit::query()->firstOrFail();
        $this->assertSame('fit_out', $fitOutPermit->other_work_type);
        $this->assertTrue($fitOutPermit->includes_loading_material);
        $this->assertDatabaseCount((new LoadingPermit)->getTable(), 0);

        $demolition = $this->validData();
        $demolition['other_work_type'] = 'demolition';
        unset($demolition['other_work_description']);
        $demolition['end_date'] = now()->addDays(12)->toDateString();
        $this->from(route('work-permits.create'))
            ->post(route('work-permits.store'), $demolition)
            ->assertRedirect(route('work-permits.create'))
            ->assertSessionHasErrors('end_date');

        $this->assertDatabaseCount('work_permits', 1);
    }

    public function test_admin_can_update_work_duration_limits_with_password_confirmation(): void
    {
        $admin = $this->staff('admin');
        $session = ['sensitive_action.confirmed_at' => now()->timestamp];

        $this->actingAs($admin)->withSession($session)
            ->get(route('admin.settings.work-permit-durations.edit'))
            ->assertOk()
            ->assertSee('Batas durasi izin kerja');

        $this->actingAs($admin)->withSession($session)
            ->put(route('admin.settings.work-permit-durations.update'), [
                'default_days' => 7,
                'fit_out_days' => 31,
                'demolition_days' => 10,
                'current_password' => 'password',
            ])->assertRedirect();

        $this->assertDatabaseHas('work_permit_duration_settings', [
            'default_days' => 7,
            'fit_out_days' => 31,
            'demolition_days' => 10,
        ]);
    }

    public function test_shared_date_picker_uses_each_forms_duration_limit(): void
    {
        $script = file_get_contents(resource_path('js/loading-permit-dates.js'));

        $this->assertIsString($script);
        $this->assertStringContainsString('endInput?.dataset.maxDurationDays', $script);
        $this->assertStringContainsString('durationDays() - 1', $script);
        $this->assertStringContainsString('permit-duration:change', $script);
        $this->assertStringNotContainsString('addDays(selectedDate, 2)', $script);
    }

    public function test_hidden_rooftop_option_is_not_overridden_by_checkbox_styles(): void
    {
        $styles = file_get_contents(public_path('styles.css'));

        $this->assertIsString($styles);
        $this->assertStringContainsString('.work-extra-options label[hidden] { display: none; }', $styles);
    }

    public function test_at_least_one_worker_name_is_required(): void
    {
        Notification::fake();
        Storage::fake('local');
        $data = $this->validData();
        $data['workers'] = [['name' => '', 'identity_number' => '']];

        $this->post(route('work-permits.store'), $data)
            ->assertRedirect()
            ->assertSessionHasErrors('workers');

        $this->assertDatabaseCount('work_permits', 0);
    }

    public function test_other_rooftop_or_atm_work_requires_an_assignment_letter(): void
    {
        Notification::fake();
        Storage::fake('local');
        $data = $this->validData();
        $data['work_schedules'] = ['outside_store'];
        $data['other_work_type'] = 'rooftop';
        unset($data['other_work_description']);
        $data['rooftop_network_type'] = 'internet_installation';

        $this->from(route('work-permits.create'))
            ->post(route('work-permits.store'), $data)
            ->assertRedirect(route('work-permits.create'))
            ->assertSessionHasErrors('assignment_letter');

        $data['other_work_type'] = 'atm_repair';
        unset($data['rooftop_network_type']);
        $data['id_doc'] = UploadedFile::fake()->image('ktp-second.jpg', 600, 400);
        $data['assignment_letter'] = UploadedFile::fake()->create('surat-tugas.pdf', 300, 'application/pdf');

        $this->post(route('work-permits.store'), $data)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $permit = WorkPermit::query()->firstOrFail();
        $this->assertFalse($permit->includes_loading_material);
        $this->assertFalse($permit->is_rooftop_work);
        $this->assertTrue($permit->is_atm_repair);
        $this->assertNull($permit->rooftop_network_type);
        Storage::disk('local')->assertExists($permit->assignment_letter_path);
    }

    public function test_server_derives_only_one_work_detail_from_the_canonical_choice(): void
    {
        Notification::fake();
        Storage::fake('local');
        $data = $this->validData();
        $data['work_schedules'] = ['outside_store'];
        $data['other_work_type'] = 'rooftop';
        unset($data['other_work_description']);
        $data['is_rooftop_work'] = '1';
        $data['is_atm_repair'] = '1';
        $data['includes_loading_material'] = '1';
        $data['rooftop_network_type'] = 'internet_installation';
        $data['assignment_letter'] = UploadedFile::fake()->create('surat-tugas.pdf', 300, 'application/pdf');

        $this->post(route('work-permits.store'), $data)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $permit = WorkPermit::query()->firstOrFail();
        $this->assertTrue($permit->is_rooftop_work);
        $this->assertFalse($permit->is_atm_repair);
        $this->assertTrue($permit->includes_loading_material);
    }

    public function test_loading_activity_cannot_replace_the_required_primary_work_detail(): void
    {
        Notification::fake();
        Storage::fake('local');
        $data = $this->validData();
        $data['other_work_type'] = 'loading_material';
        $data['includes_loading_material'] = '1';
        unset($data['other_work_description']);

        $this->from(route('work-permits.create'))
            ->post(route('work-permits.store'), $data)
            ->assertRedirect(route('work-permits.create'))
            ->assertSessionHasErrors('other_work_type');

        $this->assertDatabaseCount('work_permits', 0);
        $this->assertDatabaseCount((new LoadingPermit)->getTable(), 0);
    }

    public function test_rooftop_work_is_allowed_when_inside_and_outside_store_are_selected(): void
    {
        Notification::fake();
        Storage::fake('local');
        $data = $this->validData();
        $data['other_work_type'] = 'rooftop';
        unset($data['other_work_description']);
        $data['rooftop_network_type'] = 'ac_cleaning';

        $this->post(route('work-permits.store'), $data)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $permit = WorkPermit::query()->firstOrFail();
        $this->assertSame(['inside_store', 'outside_store'], $permit->work_schedules);
        $this->assertTrue($permit->is_rooftop_work);
    }

    public function test_rooftop_work_is_rejected_without_the_outside_store_schedule(): void
    {
        Notification::fake();
        Storage::fake('local');
        $data = $this->validData();
        $data['work_schedules'] = ['inside_store'];
        $data['other_work_type'] = 'rooftop';
        unset($data['other_work_description']);
        $data['rooftop_network_type'] = 'ac_cleaning';

        $this->from(route('work-permits.create'))
            ->post(route('work-permits.store'), $data)
            ->assertRedirect(route('work-permits.create'))
            ->assertSessionHasErrors('is_rooftop_work');

        $this->assertDatabaseCount('work_permits', 0);
    }

    public function test_rooftop_ac_cleaning_does_not_require_an_assignment_letter(): void
    {
        Notification::fake();
        Storage::fake('local');
        $data = $this->validData();
        $data['work_schedules'] = ['outside_store'];
        $data['other_work_type'] = 'rooftop';
        unset($data['other_work_description']);
        $data['rooftop_network_type'] = 'ac_cleaning';

        $this->post(route('work-permits.store'), $data)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $permit = WorkPermit::query()->firstOrFail();
        $this->assertTrue($permit->is_rooftop_work);
        $this->assertSame('ac_cleaning', $permit->rooftop_network_type);
        $this->assertNull($permit->assignment_letter_path);
    }

    public function test_other_work_rejects_invalid_rooftop_network_type(): void
    {
        Notification::fake();
        Storage::fake('local');
        $data = $this->validData();
        $data['work_schedules'] = ['outside_store'];
        $data['other_work_type'] = 'rooftop';
        unset($data['other_work_description']);
        $data['rooftop_network_type'] = 'arbitrary-network-work';
        $data['assignment_letter'] = UploadedFile::fake()->create('surat-tugas.pdf', 300, 'application/pdf');

        $this->from(route('work-permits.create'))
            ->post(route('work-permits.store'), $data)
            ->assertRedirect(route('work-permits.create'))
            ->assertSessionHasErrors('rooftop_network_type');
    }

    public function test_kol_event_cannot_be_submitted_through_the_work_permit_form(): void
    {
        Event::fake([WorkPermitSubmitted::class]);
        Notification::fake();
        Storage::fake('local');
        $data = $this->validData();
        $data['work_category'] = 'kol_event';

        $this->from(route('work-permits.create'))
            ->post(route('work-permits.store'), $data)
            ->assertRedirect(route('work-permits.create'))
            ->assertSessionHasErrors('work_category');

        $this->assertDatabaseCount('work_permits', 0);
    }

    public function test_grand_opening_is_hidden_and_cannot_be_submitted_as_a_work_permit(): void
    {
        Event::fake([WorkPermitSubmitted::class]);
        Notification::fake();
        Storage::fake('local');
        $this->get(route('work-permits.create'))
            ->assertOk()
            ->assertDontSee('<option value="grand_opening"', false)
            ->assertDontSee('Grand Opening');

        $data = $this->validData();
        $data['work_category'] = 'grand_opening';

        $this->from(route('work-permits.create'))
            ->post(route('work-permits.store'), $data)
            ->assertRedirect(route('work-permits.create'))
            ->assertSessionHasErrors('work_category');

        $this->assertDatabaseCount('work_permits', 0);
    }

    public function test_assignment_letter_requires_a_signed_authorized_staff_url(): void
    {
        Storage::fake('local');
        $this->putPdf('permits/work/assignment-letters/task.pdf');
        $permit = WorkPermit::query()->create(array_merge($this->modelData(), [
            'assigned_division' => 'EP',
            'status' => 'ep_review',
            'work_category' => 'kol_event',
            'assignment_letter_path' => 'permits/work/assignment-letters/task.pdf',
            'assignment_letter_type' => 'pdf',
        ]));
        $ep = $this->staff('validator', 'EP');
        $mep = $this->staff('validator', 'MEP');
        $url = URL::temporarySignedRoute('staff.work-permits.assignment-letter', now()->addMinutes(5), ['token' => $permit->public_token]);

        $this->actingAs($ep)->get(route('staff.work-permits.assignment-letter', $permit->public_token))->assertForbidden();
        $this->actingAs($mep)->get($url)->assertForbidden();
        $this->actingAs($ep)->get($url)->assertOk();
    }

    public function test_logged_in_tenant_is_linked_to_the_work_permit(): void
    {
        Notification::fake();
        Storage::fake('local');
        $tenant = User::factory()->create([
            'role' => 'tenant',
            'tenant_name' => 'Tenant Login',
            'phone' => '081234567899',
        ]);

        $this->actingAs($tenant)->post(route('work-permits.store'), $this->validData())
            ->assertRedirect();

        $this->assertDatabaseHas('work_permits', ['user_id' => $tenant->id]);
    }

    public function test_submission_notifies_only_active_mep_validators_and_admins(): void
    {
        Event::fake([WorkPermitSubmitted::class]);
        Notification::fake();
        Storage::fake('local');

        $mep = $this->staff('validator', 'MEP');
        $admin = $this->staff('admin');
        $tr = $this->staff('validator', 'TR');
        $inactiveMep = $this->staff('validator', 'MEP', false);

        $this->post(route('work-permits.store'), $this->validData())->assertRedirect();
        $permit = WorkPermit::firstOrFail();

        $this->assertDatabaseHas('permit_notifications', [
            'user_id' => $mep->id,
            'work_permit_id' => $permit->id,
            'permit_id' => null,
            'workspace_division' => 'MEP',
        ]);
        $this->assertDatabaseHas('permit_notifications', [
            'user_id' => $admin->id,
            'work_permit_id' => $permit->id,
        ]);
        $this->assertDatabaseMissing('permit_notifications', ['user_id' => $tr->id]);
        $this->assertDatabaseMissing('permit_notifications', ['user_id' => $inactiveMep->id]);

        Event::assertDispatchedTimes(WorkPermitSubmitted::class, 2);
        Notification::assertSentTo($mep, WorkPermitSubmittedPush::class);
        Notification::assertSentTo($admin, WorkPermitSubmittedPush::class);
        Notification::assertNotSentTo($tr, WorkPermitSubmittedPush::class);
        Notification::assertNotSentTo($inactiveMep, WorkPermitSubmittedPush::class);

        $this->actingAs($mep)
            ->get(route('mep.index'))
            ->assertOk()
            ->assertSee($permit->permit_number);

        $notification = PermitNotification::where('user_id', $mep->id)->firstOrFail();
        $this->actingAs($mep)
            ->post(route('mep.notifications.read', $notification))
            ->assertRedirect(route('staff.work-permits.show', $permit->public_token));
        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_selected_categories_are_routed_to_tr_by_the_server(): void
    {
        Event::fake([WorkPermitSubmitted::class]);
        Notification::fake();
        Storage::fake('local');

        $tr = $this->staff('validator', 'TR');
        $mep = $this->staff('validator', 'MEP');
        $admin = $this->staff('admin');

        foreach (WorkPermit::TR_CATEGORIES as $category) {
            $data = $this->validData();
            $data['work_category'] = $category;
            $data['assigned_division'] = 'MEP';

            $this->post(route('work-permits.store'), $data)->assertRedirect();
        }

        $this->assertSame(4, WorkPermit::where('assigned_division', 'TR')->where('status', 'tr_review')->count());
        $this->assertSame(0, WorkPermit::where('assigned_division', 'MEP')->count());
        $this->assertSame(4, PermitNotification::where('user_id', $tr->id)->whereNotNull('work_permit_id')->count());
        $this->assertSame(4, PermitNotification::where('user_id', $admin->id)->whereNotNull('work_permit_id')->count());
        $this->assertSame(0, PermitNotification::where('user_id', $mep->id)->whereNotNull('work_permit_id')->count());
        Event::assertDispatchedTimes(WorkPermitSubmitted::class, 8);

        $permit = WorkPermit::firstOrFail();
        $this->actingAs($tr)->get(route('tr.work-permits.index'))
            ->assertOk()
            ->assertSee($permit->permit_number)
            ->assertSee($permit->work_category_label);
    }

    public function test_tr_can_review_only_work_permits_assigned_to_tr(): void
    {
        Notification::fake();
        Storage::fake('local');
        $this->putImage('permits/work/id-docs/test.jpg');

        $tr = $this->staff('validator', 'TR');
        $mep = $this->staff('validator', 'MEP');
        $permit = WorkPermit::create(array_merge($this->modelData(), [
            'work_category' => 'general_cleaning',
            'assigned_division' => 'TR',
            'status' => 'tr_review',
        ]));

        $detailUrl = route('staff.work-permits.show', $permit->public_token);
        $this->actingAs($mep)->get($detailUrl)->assertForbidden();
        $this->actingAs($tr)->get($detailUrl)->assertOk()->assertSee('Keputusan TR');

        $this->actingAs($tr)->post(route('tr.work-permits.decision', $permit->public_token), [
            'decision' => 'approved',
            'review_notes' => 'Jadwal dan pekerja telah sesuai.',
        ])->assertRedirect(route('tr.work-permits.index'));

        $permit->refresh();
        $this->assertSame('approved', $permit->status);
        $this->assertSame($tr->id, $permit->reviewed_by);
        $this->assertFalse($permit->deposit_required);
        $this->assertNotNull($permit->official_document_id);
        $this->assertNotNull($permit->official_document_sha256);
        Storage::disk('local')->assertExists($permit->official_document_path);
        $this->assertDatabaseHas('work_permit_status_logs', [
            'work_permit_id' => $permit->id,
            'action' => 'tr_decision',
            'to_status' => 'approved',
        ]);
    }

    public function test_work_permit_staff_pages_are_restricted_to_mep_and_admin(): void
    {
        Storage::fake('local');
        $this->putImage('permits/work/id-docs/test.jpg');
        $permit = WorkPermit::create($this->modelData());
        $mep = $this->staff('validator', 'MEP');
        $admin = $this->staff('admin');
        $tr = $this->staff('validator', 'TR');
        $tenant = $this->staff('tenant');

        $detailUrl = route('staff.work-permits.show', $permit->public_token);
        $documentUrl = URL::temporarySignedRoute(
            'staff.work-permits.document',
            now()->addMinutes(5),
            ['token' => $permit->public_token],
        );

        $this->actingAs($mep)->get($detailUrl)->assertOk()->assertSee($permit->permit_number);
        $this->actingAs($admin)->get($detailUrl)->assertOk()->assertSee($permit->contractor_name);
        $this->actingAs($tr)->get($detailUrl)->assertForbidden();
        $this->actingAs($tenant)->get($detailUrl)->assertForbidden();
        $this->actingAs($mep)->get($documentUrl)->assertOk();
        $previewUrl = URL::temporarySignedRoute(
            'staff.work-permits.document.preview',
            now()->addMinutes(5),
            ['token' => $permit->public_token],
        );
        $this->actingAs($mep)
            ->get($previewUrl)
            ->assertOk()
            ->assertSee('data-document-back', false)
            ->assertSee(route('staff.work-permits.show', $permit->public_token), false);
        $this->actingAs($tenant)->get($documentUrl)->assertForbidden();
        $this->actingAs($mep)
            ->get(route('staff.work-permits.document', $permit->public_token))
            ->assertForbidden();
    }

    public function test_admin_can_view_work_permits_but_cannot_run_validator_actions(): void
    {
        $admin = $this->staff('admin');
        $mepPermit = WorkPermit::create($this->modelData());

        $this->actingAs($admin)
            ->get(route('staff.work-permits.show', $mepPermit->public_token))
            ->assertOk()
            ->assertDontSee(route('mep.work-permits.deposit', $mepPermit->public_token), false);
        $this->actingAs($admin)
            ->post(route('mep.work-permits.deposit', $mepPermit->public_token), [
                'deposit_required' => '0',
            ])
            ->assertForbidden();
        $this->assertSame('mep_review', $mepPermit->fresh()->status);

        $trPermit = WorkPermit::create(array_merge($this->modelData(), [
            'assigned_division' => 'TR',
            'status' => 'tr_review',
            'work_category' => 'general_cleaning',
        ]));
        $this->actingAs($admin)
            ->get(route('staff.work-permits.show', $trPermit->public_token))
            ->assertOk()
            ->assertDontSee(route('tr.work-permits.decision', $trPermit->public_token), false);
        $this->actingAs($admin)
            ->post(route('tr.work-permits.decision', $trPermit->public_token), [
                'decision' => 'approved',
            ])
            ->assertForbidden();
        $this->assertSame('tr_review', $trPermit->fresh()->status);

        $financePermit = WorkPermit::create(array_merge($this->modelData(), [
            'status' => 'payment_review',
            'deposit_required' => true,
            'deposit_amount' => 1000000,
        ]));
        $this->actingAs($admin)
            ->post(route('finance.work-permits.verify', $financePermit->public_token), [
                'decision' => 'verified',
            ])
            ->assertForbidden();
        $this->assertSame('payment_review', $financePermit->fresh()->status);
    }

    public function test_applicant_status_link_redirects_staff_to_their_authorized_layout(): void
    {
        $permit = WorkPermit::create($this->modelData());
        $admin = $this->staff('admin');
        $mep = $this->staff('validator', 'MEP');
        $statusUrl = route('work-permits.status', $permit->applicant_token);
        $staffUrl = route('staff.work-permits.show', $permit->public_token);

        $this->actingAs($admin)
            ->get($statusUrl)
            ->assertRedirect($staffUrl);
        $this->followingRedirects()
            ->get($statusUrl)
            ->assertOk()
            ->assertSee('aria-label="Navigasi Admin"', false)
            ->assertDontSee('Tindakan MEP');

        $this->actingAs($mep)
            ->get($statusUrl)
            ->assertRedirect($staffUrl);
        $this->followingRedirects()
            ->get($statusUrl)
            ->assertOk()
            ->assertSee('Pemeriksaan Engineering');
    }

    public function test_mep_can_subscribe_to_push_and_open_its_realtime_channel(): void
    {
        $mep = $this->staff('validator', 'MEP');

        $this->actingAs($mep)
            ->postJson(route('mep.push-subscriptions.store'), [
                'endpoint' => 'https://push.example.test/mep-device',
                'keys' => [
                    'p256dh' => str_repeat('A', 87),
                    'auth' => str_repeat('B', 22),
                ],
                'content_encoding' => 'aes128gcm',
            ])
            ->assertCreated();

        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
        ]);
        require base_path('routes/channels.php');

        $this->actingAs($mep)
            ->post('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => "private-validators.{$mep->id}",
            ])
            ->assertOk();
    }

    public function test_deposit_workflow_requires_final_engineering_approval_after_finance_verification(): void
    {
        Event::fake([WorkPermitWorkflowUpdated::class]);
        Notification::fake();
        Storage::fake('local');

        $permit = WorkPermit::create($this->modelData());
        $mep = $this->staff('validator', 'MEP');
        $finance = $this->staff('validator', 'FIN');
        $tr = $this->staff('validator', 'TR');

        $this->actingAs($mep)->post(route('mep.work-permits.deposit', $permit->public_token), [
            'deposit_required' => '1',
            'deposit_amount' => '5000000',
            'deposit_notes' => 'Risiko pekerjaan instalasi listrik.',
        ])->assertRedirect();

        $permit->refresh();
        $this->assertSame('awaiting_invoice', $permit->status);
        $this->assertSame('5000000.00', $permit->deposit_amount);
        $this->assertTrue($permit->deposit_required);
        $this->assertNull($permit->deposit_invoice_path);
        $this->assertDatabaseHas('work_permit_status_logs', [
            'work_permit_id' => $permit->id,
            'action' => 'deposit_requested',
        ]);

        $this->post(route('work-permits.payment-proof.store', $permit->applicant_token), [
            'payment_proof' => UploadedFile::fake()->image('too-early.jpg', 800, 500),
        ])->assertConflict();

        $this->actingAs($finance)->post(route('finance.work-permits.invoice', $permit->public_token), [
            'deposit_invoice' => UploadedFile::fake()->create('invoice.pdf', 120, 'application/pdf'),
        ])->assertRedirect();

        $permit->refresh();
        $this->assertSame('awaiting_payment', $permit->status);
        $this->assertSame($finance->id, $permit->deposit_invoice_uploaded_by);
        Storage::disk('local')->assertExists($permit->deposit_invoice_path);

        $this->actingAs($tr)->post(route('mep.work-permits.deposit', $permit->public_token), [
            'deposit_required' => '0',
        ])->assertForbidden();

        $this->post(route('work-permits.payment-proof.store', $permit->applicant_token), [
            'payment_proof' => UploadedFile::fake()->image('transfer.jpg', 800, 500),
        ])->assertRedirect();

        $permit->refresh();
        $this->assertSame('payment_review', $permit->status);
        Storage::disk('local')->assertExists($permit->payment_proof_path);
        $this->assertDatabaseHas('permit_notifications', [
            'user_id' => $finance->id,
            'work_permit_id' => $permit->id,
        ]);
        $this->assertDatabaseMissing('permit_notifications', [
            'user_id' => $tr->id,
            'work_permit_id' => $permit->id,
        ]);

        $this->enableWhatsapp();
        $delegate = $this->staff('validator', 'TR');
        ValidatorDelegation::query()->create([
            'validator_id' => $delegate->id,
            'division' => 'MEP',
            'starts_on' => today(),
            'ends_on' => today()->addDay(),
            'reason' => 'Menggantikan pemeriksa Engineering sementara.',
        ]);
        $admin = $this->staff('admin');
        $secretary = $this->staff('secretary');
        $optedOutMep = $this->staff('validator', 'MEP');
        User::whereKey([$mep->id, $delegate->id, $finance->id, $tr->id, $admin->id, $secretary->id])
            ->update(['whatsapp_notifications_enabled' => true]);
        $optedOutMep->update(['whatsapp_notifications_enabled' => false]);

        $this->actingAs($mep)->post(route('mep.work-permits.decision', $permit->public_token), [
            'decision' => 'approved',
        ])->assertConflict();

        $verifyUrl = route('finance.work-permits.verify', $permit->public_token);
        $this->actingAs($finance)->post($verifyUrl, [
            'decision' => 'verified',
            'notes' => 'Dana sesuai mutasi rekening.',
        ])->assertRedirect(route('finance.index'));

        $permit->refresh();
        $this->assertSame('mep_final_review', $permit->status);
        $this->assertSame($finance->id, $permit->payment_verified_by);
        $this->assertSame('Dana sesuai mutasi rekening.', $permit->finance_notes);
        $this->assertNull($permit->reviewed_by);
        $this->assertNotNull($permit->payment_verified_at);
        $this->assertNull($permit->official_document_id);
        Notification::assertSentOnDemandTimes(WorkPermitApplicantMail::class, 0);

        $this->post($verifyUrl, ['decision' => 'verified'])->assertConflict();
        $decisionUrl = route('mep.work-permits.decision', $permit->public_token);
        $this->post($decisionUrl, ['decision' => 'approved'])->assertForbidden();
        foreach ([$mep, $delegate] as $recipient) {
            $this->assertDatabaseHas('permit_notifications', [
                'user_id' => $recipient->id,
                'work_permit_id' => $permit->id,
                'workspace_division' => 'MEP',
                'title' => 'Deposit Terverifikasi, Menunggu Engineering',
            ]);
        }
        $logs = WhatsappMessageLog::query()->where('permit_type', 'work')->where('permit_id', $permit->id)->orderBy('user_id')->get();
        $this->assertSame([$mep->id, $delegate->id], $logs->pluck('user_id')->all());
        foreach ($logs as $log) {
            $this->assertSame('staff', $log->recipient_kind);
            $this->assertStringContainsString(route('staff.work-permits.show', $permit->public_token), $log->message);
        }

        auth()->logout();
        $letterUrl = route('work-permits.letter', $permit->applicant_token);
        $this->get(route('work-permits.status', $permit->applicant_token))->assertOk()
            ->assertSee('Pembayaran deposit telah diverifikasi.')
            ->assertDontSee('QR Code Verifikasi Pos Security')->assertDontSee($letterUrl, false);
        $this->get($letterUrl)->assertNotFound();
        $this->actingAs($delegate)->get(route('mep.index'))->assertOk()->assertSee($permit->permit_number);
        $this->post($decisionUrl, ['decision' => 'approved'])->assertRedirect();

        $permit->refresh();
        $this->assertSame('approved', $permit->status);
        $this->assertSame($delegate->id, $permit->reviewed_by);
        $this->assertNotNull($permit->official_document_id);
        Storage::disk('local')->assertExists($permit->official_document_path);
        Notification::assertSentOnDemandTimes(WorkPermitApplicantMail::class, 1);
        auth()->logout();
        $this->get(route('work-permits.status', $permit->applicant_token))->assertOk()
            ->assertSee('QR Code Verifikasi Pos Security')->assertSee($letterUrl, false);
        $this->get($letterUrl)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_finance_requires_a_reason_for_payment_revision_and_applicant_can_replace_proof(): void
    {
        Storage::fake('local');
        $finance = $this->staff('validator', 'FIN');
        $permit = WorkPermit::create(array_merge($this->modelData(), [
            'status' => 'payment_review',
            'deposit_required' => true,
            'security_deposit' => true,
            'deposit_amount' => 1500000,
            'deposit_invoice_path' => 'permits/work/deposit-invoices/revision.pdf',
        ]));
        $this->putPdf($permit->deposit_invoice_path);

        $this->actingAs($finance)->post(route('finance.work-permits.verify', $permit->public_token), [
            'decision' => 'revision',
            'notes' => '',
        ])->assertSessionHasErrors('notes');
        $this->assertSame('payment_review', $permit->fresh()->status);

        $this->post(route('finance.work-permits.verify', $permit->public_token), [
            'decision' => 'revision',
            'notes' => 'Foto bukti transfer tidak terbaca jelas.',
        ])->assertRedirect(route('finance.index'));
        $this->assertSame('payment_revision', $permit->fresh()->status);

        auth()->logout();
        $this->post(route('work-permits.payment-proof.store', $permit->applicant_token), [
            'payment_proof' => UploadedFile::fake()->image('transfer-pengganti.jpg', 800, 500),
        ])->assertRedirect();
        $this->assertSame('payment_review', $permit->fresh()->status);
    }

    public function test_final_engineering_approval_rolls_back_when_official_letter_cannot_be_sealed(): void
    {
        $mep = $this->staff('validator', 'MEP');
        $permit = WorkPermit::create(array_merge($this->modelData(), [
            'status' => 'mep_final_review',
            'deposit_required' => true,
            'security_deposit' => true,
            'deposit_amount' => 1500000,
            'payment_verified_at' => now(),
        ]));
        $this->mock(PermitPdfService::class, function ($mock): void {
            $mock->shouldReceive('sealWorkPermit')->once()->andThrow(new \RuntimeException('PDF gagal dibuat.'));
        });
        $this->withoutExceptionHandling();

        try {
            $this->actingAs($mep)->post(route('mep.work-permits.decision', $permit->public_token), [
                'decision' => 'approved',
            ]);
            $this->fail('Kegagalan penyegelan surat seharusnya diteruskan.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('PDF gagal dibuat.', $exception->getMessage());
        }

        $permit->refresh();
        $this->assertSame('mep_final_review', $permit->status);
        $this->assertNotNull($permit->payment_verified_at);
        $this->assertNull($permit->official_document_id);
        $this->assertFalse($permit->statusLogs()->where('action', 'mep_final_decision')->exists());
    }

    public function test_engineering_rejection_preserves_payment_and_explains_manual_refund(): void
    {
        Notification::fake();
        $mep = $this->staff('validator', 'MEP');
        $finance = $this->staff('validator', 'FIN');
        $tenant = $this->staff('tenant');
        $permit = WorkPermit::create(array_merge($this->modelData(), [
            'status' => 'mep_final_review',
            'user_id' => $tenant->id,
            'deposit_required' => true,
            'security_deposit' => true,
            'deposit_amount' => 1500000,
            'payment_verified_at' => now(),
            'payment_verified_by' => $finance->id,
            'payment_proof_path' => 'permits/payment-proofs/transfer.jpg',
        ]));
        $url = route('mep.work-permits.decision', $permit->public_token);
        $reason = 'Rencana kerja belum memenuhi ketentuan Engineering.';

        $this->actingAs($mep)->post($url, ['decision' => 'rejected'])->assertSessionHasErrors('review_notes');
        $this->post($url, ['decision' => 'rejected', 'review_notes' => $reason])->assertRedirect();

        $permit->refresh();
        $this->assertSame('rejected', $permit->status);
        $this->assertSame($reason, $permit->review_notes);
        $this->assertSame($finance->id, $permit->payment_verified_by);
        $this->assertNotNull($permit->payment_verified_at);
        $this->assertSame('permits/payment-proofs/transfer.jpg', $permit->payment_proof_path);
        $this->assertNull($permit->official_document_id);
        $this->assertDatabaseHas('permit_notifications', [
            'user_id' => $tenant->id,
            'work_permit_id' => $permit->id,
            'body' => $reason.' Hubungi pengelola Mal Bali Galeria untuk pengembalian deposit secara manual.',
        ]);
        $this->actingAs($tenant)->get(route('work-permits.status', $permit->applicant_token))
            ->assertOk()->assertSee('pengembalian deposit secara manual');
    }

    public function test_mep_decision_notifies_the_linked_tenant(): void
    {
        Notification::fake();
        $tenant = $this->staff('tenant');
        $mep = $this->staff('validator', 'MEP');
        $permit = WorkPermit::create(array_merge($this->modelData(), [
            'user_id' => $tenant->id,
            'applicant_email' => 'tenant@example.com',
        ]));

        $this->actingAs($mep)->post(route('mep.work-permits.deposit', $permit->public_token), [
            'deposit_required' => '0',
            'deposit_notes' => 'Tidak ada pekerjaan berisiko deposit.',
        ])->assertRedirect();

        $this->assertDatabaseHas('permit_notifications', [
            'user_id' => $tenant->id,
            'work_permit_id' => $permit->id,
            'type' => 'workflow_update',
            'title' => 'Permohonan Izin Kerja Disetujui',
        ]);
    }

    public function test_applicant_reports_completed_work_for_mep_review_and_finance_refund(): void
    {
        Event::fake([WorkPermitWorkflowUpdated::class]);
        Notification::fake();
        Storage::fake('local');
        $this->enableWhatsapp();

        $mep = $this->staff('validator', 'MEP');
        $finance = $this->staff('validator', 'FIN');
        $delegate = $this->staff('validator', 'TR');
        $inactiveFinance = $this->staff('validator', 'FIN', false);
        $optedOutMep = $this->staff('validator', 'MEP');
        $admin = $this->staff('admin');
        User::whereKey([$mep->id, $finance->id, $delegate->id, $inactiveFinance->id, $admin->id])
            ->update(['whatsapp_notifications_enabled' => true]);
        $optedOutMep->update(['whatsapp_notifications_enabled' => false]);
        foreach (['MEP', 'FIN'] as $division) {
            ValidatorDelegation::query()->create([
                'validator_id' => $delegate->id,
                'division' => $division,
                'starts_on' => today(),
                'ends_on' => today()->addDay(),
                'reason' => 'Menggantikan validator sementara.',
            ]);
        }
        $permit = WorkPermit::create(array_merge($this->modelData(), [
            'status' => 'mep_final_review',
            'security_deposit' => true,
            'deposit_required' => true,
            'deposit_amount' => 5000000,
            'payment_verified_at' => now(),
            'start_date' => today()->subDays(5),
            'end_date' => today()->subDay(),
        ]));

        $this->actingAs($mep)->post(route('mep.work-permits.decision', $permit->public_token), [
            'decision' => 'approved',
            'review_notes' => 'Pekerjaan dapat dilaksanakan.',
        ])->assertRedirect();
        $this->assertSame('approved', $permit->fresh()->status);

        $refundUrl = route('finance.work-permits.refund.finish', $permit->public_token);
        $makeRefund = fn (int $amount = 5000000): array => [
            'refund_amount' => $amount,
            'refund_proof' => UploadedFile::fake()->create('refund.pdf', 300, 'application/pdf'),
        ];
        $this->actingAs($finance)->post($refundUrl, $makeRefund())->assertConflict();
        auth()->logout();
        $statusUrl = route('work-permits.status', $permit->applicant_token);
        $uploadUrl = route('work-permits.completion-report.store', $permit->applicant_token);
        $this->get($statusUrl)->assertOk()
            ->assertSee('MASA BERLAKU BERAKHIR')
            ->assertSee('Lapor Pekerjaan Selesai')->assertSee($uploadUrl, false);
        $this->post($uploadUrl, [
            'attachments' => [UploadedFile::fake()->image('hasil.jpg', 800, 500)->size(3072), UploadedFile::fake()->image('hasil-kedua.png')],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $report = $permit->completionReports()->sole();
        Storage::disk('local')->assertExists($report->attachments);
        $this->assertCount(2, $report->attachments);
        $this->get($statusUrl)->assertOk()->assertSee('Engineering sedang memeriksa')->assertDontSee($uploadUrl, false);
        $this->post($uploadUrl, [
            'attachments' => [UploadedFile::fake()->image('duplikat.jpg')],
        ])->assertConflict();
        $this->assertSame(1, $permit->completionReports()->count());
        $this->assertCount(2, Storage::disk('local')->allFiles('permits/work/completion-reports'));
        $staffLogs = WhatsappMessageLog::query()->where('permit_type', 'work')->where('permit_id', $permit->id)->where('recipient_kind', 'staff');
        $firstUploadLogs = (clone $staffLogs)->where('event', 'completion_report_uploaded_'.$report->id)->orderBy('user_id')->get();
        $this->assertSame([$mep->id, $delegate->id], $firstUploadLogs->pluck('user_id')->all());
        $this->assertStringContainsString(route('staff.work-permits.show', $permit->public_token), $firstUploadLogs->first()->message);

        $this->assertDatabaseHas('permit_notifications', [
            'user_id' => $mep->id, 'work_permit_id' => $permit->id, 'workspace_division' => 'MEP', 'title' => 'Bukti Pekerjaan Perlu Diperiksa',
        ]);
        $attachmentUrl = route('mep.work-permits.completion-attachment', [$permit->public_token, $report->id, 0]);
        $this->actingAs($finance)->get($attachmentUrl)->assertForbidden();
        $this->actingAs($mep)->get(route('mep.index'))->assertOk()->assertSee('Bukti Pekerjaan Perlu Diperiksa');
        $this->get($attachmentUrl)->assertOk()->assertHeader('X-Document-Watermark', 'applied');
        $this->get(route('mep.work-permits.completion-attachment', [$permit->public_token, $report->id, 9]))->assertNotFound();
        $this->get(route('staff.work-permits.show', $permit->public_token))->assertOk()->assertSee('Setujui dan Teruskan ke Finance');
        $reviewUrl = route('mep.work-permits.complete', $permit->public_token);
        $this->post($reviewUrl, ['report_id' => $report->id, 'decision' => 'revision'])->assertSessionHasErrors('completion_review_notes');
        $this->post($reviewUrl, [
            'report_id' => $report->id,
            'decision' => 'revision',
            'completion_review_notes' => 'Lampirkan foto hasil pekerjaan yang lebih jelas.',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('revision', $report->fresh()->status);
        $this->assertSame('approved', $permit->fresh()->status);
        auth()->logout();
        $this->get($statusUrl)->assertOk()->assertSee('Lampirkan foto hasil pekerjaan yang lebih jelas.')->assertSee('Kirim Bukti Ulang');
        $this->post($uploadUrl, ['attachments' => [UploadedFile::fake()->image('hasil-baru.jpg')]])->assertRedirect();
        $latest = $permit->completionReports()->latest('id')->firstOrFail();
        $this->assertSame([$mep->id, $delegate->id], (clone $staffLogs)
            ->where('event', 'completion_report_uploaded_'.$latest->id)->orderBy('user_id')->pluck('user_id')->all());
        $this->actingAs($mep)->post($reviewUrl, ['report_id' => $report->id, 'decision' => 'approved'])->assertConflict();
        $this->post($reviewUrl, ['report_id' => $latest->id, 'decision' => 'approved'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post($reviewUrl, ['report_id' => $latest->id, 'decision' => 'approved'])->assertConflict();
        $this->assertSame('refund_processing', $permit->fresh()->status);
        $this->assertSame('approved', $latest->fresh()->status);
        $this->assertSame(2, $permit->completionReports()->count());
        $this->post($refundUrl, $makeRefund())->assertForbidden();
        $this->assertDatabaseHas('permit_notifications', [
            'user_id' => $finance->id, 'work_permit_id' => $permit->id, 'workspace_division' => 'FIN', 'title' => 'Pengembalian Deposit Perlu Diproses',
        ]);
        $financeDetailUrl = route('staff.work-permits.show', ['token' => $permit->public_token, 'workspace' => 'FIN']);
        $transitionId = $permit->statusLogs()->where('action', 'completion_report_approved')->sole()->id;
        $refundLogs = (clone $staffLogs)->where('event', 'refund_processing_'.$transitionId)->orderBy('user_id')->get();
        $this->assertSame([$finance->id, $delegate->id], $refundLogs->pluck('user_id')->all());
        foreach ($refundLogs as $log) {
            $this->assertStringContainsString($financeDetailUrl, $log->message);
        }
        $this->assertSame(6, $staffLogs->count());
        foreach ($staffLogs->pluck('id') as $logId) {
            Queue::assertPushed(SendWhatsappMessage::class, fn (SendWhatsappMessage $job) => $job->messageLogId === $logId);
        }
        $this->actingAs($delegate)->get($financeDetailUrl)->assertOk()->assertSee('Catat Deposit Dikembalikan');
        $this->actingAs($finance)->get(route('finance.index'))->assertOk()->assertSee($permit->permit_number);
        $this->get($financeDetailUrl)->assertOk()->assertSee('Catat Deposit Dikembalikan');
        $this->post($refundUrl, $makeRefund(5000001))->assertUnprocessable();
        $this->post($refundUrl, [
            'refund_amount' => 5000000,
            'refund_proof' => UploadedFile::fake()->create('refund.pdf', 300, 'application/pdf'),
            'refund_notes' => 'Dikembalikan penuh.',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->post($refundUrl, $makeRefund())->assertConflict();

        $permit->refresh();
        $this->assertSame('refunded', $permit->status);
        $this->assertSame('5000000.00', $permit->refund_amount);
        $this->assertSame($finance->id, $permit->refund_processed_by);
        Storage::disk('local')->assertExists($permit->refund_proof_path);
        $this->assertDatabaseHas('work_permit_status_logs', [
            'work_permit_id' => $permit->id,
            'action' => 'refund_completed',
        ]);
        auth()->logout();
        $this->get($statusUrl)->assertOk()->assertSee('Lihat Bukti Pengembalian')->assertSee('Rp 5.000.000');
        $this->get(URL::temporarySignedRoute('work-permits.refund-proof', now()->addMinutes(10), ['token' => $permit->applicant_token]))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_starting_a_legacy_refund_notifies_finance_once(): void
    {
        Notification::fake();
        $this->enableWhatsapp();
        $mep = $this->staff('validator', 'MEP');
        $finance = $this->staff('validator', 'FIN');
        User::whereKey([$mep->id, $finance->id])->update(['whatsapp_notifications_enabled' => true]);
        $permit = WorkPermit::create(array_merge($this->modelData(), [
            'status' => 'completed',
            'deposit_required' => true,
            'payment_verified_at' => now(),
        ]));

        $url = route('mep.work-permits.refund.start', $permit->public_token);
        $this->actingAs($mep)->post($url)->assertRedirect();
        $this->post($url)->assertConflict();
        $this->assertSame('refund_processing', $permit->fresh()->status);
        $transitionId = $permit->statusLogs()->where('action', 'refund_started')->sole()->id;
        $log = WhatsappMessageLog::query()->where('permit_type', 'work')->where('permit_id', $permit->id)->sole();
        $this->assertSame($finance->id, $log->user_id);
        $this->assertSame('refund_processing_'.$transitionId, $log->event);
        $this->assertStringContainsString(route('staff.work-permits.show', ['token' => $permit->public_token, 'workspace' => 'FIN']), $log->message);
        Queue::assertPushed(SendWhatsappMessage::class, fn (SendWhatsappMessage $job) => $job->messageLogId === $log->id);
    }

    public function test_completion_evidence_requires_an_eligible_permit_and_valid_attachments(): void
    {
        Storage::fake('local');
        $tenant = $this->staff('tenant');
        $other = $this->staff('tenant');
        $mep = $this->staff('validator', 'MEP');
        $permit = WorkPermit::create(array_merge($this->modelData(), [
            'status' => 'approved', 'user_id' => $tenant->id,
            'start_date' => today()->subDays(2), 'end_date' => today()->subDay(),
        ]));
        $uploadUrl = route('work-permits.completion-report.store', $permit->applicant_token);
        $statusUrl = route('work-permits.status', $permit->applicant_token);
        $makeEvidence = fn () => ['attachments' => [UploadedFile::fake()->image('bukti.jpg')]];

        $this->actingAs($tenant)->get($statusUrl)->assertOk()
            ->assertSee('MASA BERLAKU BERAKHIR')
            ->assertDontSee('QR Code Verifikasi Pos Security')
            ->assertDontSee('Lapor Pekerjaan Selesai');
        $this->post($uploadUrl, $makeEvidence())->assertConflict();
        $this->actingAs($mep)->get(route('staff.work-permits.show', $permit->public_token))->assertOk()
            ->assertDontSee('Tandai Pekerjaan Selesai');
        $this->post(route('mep.work-permits.complete', $permit->public_token), [
            'report_id' => 1, 'decision' => 'approved',
        ])->assertConflict();

        $permit->update([
            'deposit_required' => true, 'payment_verified_at' => now(),
            'start_date' => today()->addDay(), 'end_date' => today()->addDays(2),
        ]);
        $this->actingAs($tenant)->post($uploadUrl, $makeEvidence())->assertConflict();
        $permit->update(['start_date' => today(), 'payment_verified_at' => null]);
        $this->post($uploadUrl, $makeEvidence())->assertConflict();
        $permit->update(['payment_verified_at' => now()]);
        $this->actingAs($other)->post($uploadUrl, $makeEvidence())->assertForbidden();
        $this->actingAs($tenant)->post($uploadUrl, [])->assertSessionHasErrors('attachments');
        $this->post($uploadUrl, ['attachments' => array_map(fn ($i) => UploadedFile::fake()->image("image-{$i}.jpg"), range(1, 6))])
            ->assertSessionHasErrors('attachments');
        $this->post($uploadUrl, ['attachments' => [UploadedFile::fake()->image('oversized.jpg')->size(5121)]])
            ->assertSessionHasErrors(['attachments.0' => 'Lampiran ke-1 melebihi batas 5 MB.']);
        $this->post($uploadUrl, ['attachments' => [UploadedFile::fake()->create('notes.txt', 1, 'text/plain')]])
            ->assertSessionHasErrors('attachments.0');
        $this->assertSame(0, $permit->completionReports()->count());

        auth()->logout();
        $signedStatus = URL::temporarySignedRoute('work-permits.status', now()->addMinutes(10), ['token' => $permit->applicant_token], false);
        $response = $this->get($signedStatus)->assertOk();
        preg_match('/action="([^"]*\/completion-report\?[^"]+)"/', $response->getContent(), $match);
        $this->assertNotEmpty($match, 'Halaman status bertanda tangan harus menyediakan formulir unggah bertanda tangan.');
        $this->post(html_entity_decode($match[1]), [
            'attachments' => array_map(fn ($i) => UploadedFile::fake()->image("bukti-{$i}.jpg"), range(1, 5)),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertCount(5, $permit->completionReports()->sole()->attachments);
    }

    public function test_php_upload_errors_are_localized_and_leave_no_partial_report(): void
    {
        Storage::fake('local');
        Log::spy();
        $permit = WorkPermit::create(array_merge($this->modelData(), [
            'status' => 'approved',
            'start_date' => today(),
            'end_date' => today()->addDay(),
            'deposit_required' => true,
            'payment_verified_at' => now(),
        ]));

        $statusUrl = route('work-permits.status', $permit->applicant_token);
        $response = $this->from($statusUrl)->post(route('work-permits.completion-report.store', $permit->applicant_token), [
            'attachments' => [
                UploadedFile::fake()->image('bukti-pertama.jpg'),
                new UploadedFile('', 'bukti-kedua.jpg', 'image/jpeg', UPLOAD_ERR_INI_SIZE, true),
                new UploadedFile('', 'bukti-ketiga.jpg', 'image/jpeg', UPLOAD_ERR_PARTIAL, true),
            ],
        ])->assertRedirect($statusUrl)->assertSessionHasErrors([
            'attachments.1' => 'Lampiran ke-2 melebihi batas unggahan server. Pilih file yang lebih kecil.',
            'attachments.2' => 'Lampiran ke-3 gagal diunggah. Pilih ulang file dan coba lagi.',
        ]);

        $requestId = $response->headers->get('X-Request-ID');
        $this->assertNotEmpty($requestId);
        Log::shouldHaveReceived('warning')->with('Unggahan bukti penyelesaian izin kerja gagal di PHP.', [
            'request_id' => $requestId,
            'attachment_position' => 2,
            'upload_error' => UPLOAD_ERR_INI_SIZE,
        ])->once();
        $this->assertSame(0, $permit->completionReports()->count());
        $this->assertSame([], Storage::disk('local')->allFiles('permits/work/completion-reports'));
    }

    public function test_random_applicant_link_and_private_financial_documents_are_protected(): void
    {
        Storage::fake('local');
        $permit = WorkPermit::create(array_merge($this->modelData(), [
            'status' => 'payment_review',
            'deposit_required' => true,
            'deposit_amount' => 1000000,
            'payment_proof_path' => 'permits/work/payment-proofs/test.pdf',
        ]));
        $this->putPdf($permit->payment_proof_path);
        $finance = $this->staff('validator', 'FIN');
        $tenant = $this->staff('tenant');

        $this->get(route('work-permits.status', str_repeat('X', 64)))->assertNotFound();
        $this->get(route('work-permits.status', $permit->applicant_token))->assertOk();
        $this->get(route('staff.work-permits.payment-proof', $permit->public_token))->assertRedirect(route('login'));

        $signedProof = URL::temporarySignedRoute('staff.work-permits.payment-proof', now()->addMinutes(5), [
            'token' => $permit->public_token,
        ]);
        $this->actingAs($tenant)->get($signedProof)->assertForbidden();
        $this->actingAs($finance)->get($signedProof)->assertOk();

        $permit->update(['refund_proof_path' => 'permits/work/refund-proofs/test.pdf']);
        Storage::disk('local')->put($permit->refund_proof_path, 'private-refund');
        $signedRefund = URL::temporarySignedRoute('staff.work-permits.refund-proof', now()->addMinutes(5), [
            'token' => $permit->public_token,
        ]);
        $this->actingAs($finance)->get($signedRefund)->assertForbidden();
    }

    public function test_deposit_invoice_is_private_to_applicant_mep_finance_and_admin(): void
    {
        Storage::fake('local');
        $owner = $this->staff('tenant');
        $permit = WorkPermit::create(array_merge($this->modelData(), [
            'user_id' => $owner->id,
            'deposit_required' => true,
            'security_deposit' => true,
            'deposit_amount' => 1000000,
            'deposit_invoice_path' => 'permits/work/deposit-invoices/invoice.pdf',
            'deposit_invoice_type' => 'application/pdf',
            'status' => 'awaiting_payment',
        ]));
        $this->putPdf($permit->deposit_invoice_path);

        $this->get(route('work-permits.deposit-invoice.preview', $permit->applicant_token))->assertForbidden();
        $applicantUrl = URL::temporarySignedRoute('work-permits.deposit-invoice.preview', now()->addMinutes(5), ['token' => $permit->applicant_token]);
        $this->actingAs($owner)->get($applicantUrl)
            ->assertOk()
            ->assertSee('Invoice Security Deposit')
            ->assertSee('document-preview-open-tab', false)
            ->assertSee('document-preview-download', false);

        $applicantInline = URL::temporarySignedRoute('work-permits.deposit-invoice', now()->addMinutes(5), ['token' => $permit->applicant_token]);
        $applicantDownload = URL::temporarySignedRoute('work-permits.deposit-invoice', now()->addMinutes(5), [
            'token' => $permit->applicant_token,
            'download' => 1,
        ]);
        $inlineResponse = $this->get($applicantInline);
        $inlineResponse->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $this->assertStringContainsString("frame-ancestors 'self'", (string) $inlineResponse->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('inline;', (string) $inlineResponse->headers->get('Content-Disposition'));
        $this->get($applicantDownload)
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename=invoice-deposit.pdf');
        $this->get($applicantInline.'&download=1')->assertForbidden();
        $expiredApplicantUrl = URL::temporarySignedRoute('work-permits.deposit-invoice', now()->subMinute(), [
            'token' => $permit->applicant_token,
        ]);
        $this->get($expiredApplicantUrl)->assertForbidden();

        $mep = $this->staff('validator', 'MEP');
        foreach ([$mep, $this->staff('validator', 'FIN'), $this->staff('admin')] as $staff) {
            $url = URL::temporarySignedRoute('staff.work-permits.deposit-invoice.preview', now()->addMinutes(5), ['token' => $permit->public_token]);
            $this->actingAs($staff)->get($url)->assertOk();
        }
        $staffInline = URL::temporarySignedRoute('staff.work-permits.deposit-invoice', now()->addMinutes(5), ['token' => $permit->public_token]);
        $staffDownload = URL::temporarySignedRoute('staff.work-permits.deposit-invoice', now()->addMinutes(5), [
            'token' => $permit->public_token,
            'download' => 1,
        ]);
        $staffInlineResponse = $this->actingAs($mep)->get($staffInline);
        $staffInlineResponse->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Document-Watermark', 'applied');
        $this->assertStringContainsString("frame-ancestors 'self'", (string) $staffInlineResponse->headers->get('Content-Security-Policy'));
        $this->get($staffDownload)
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="invoice-deposit-terlindungi.pdf"');
        $this->assertContains('staff.work-permits.payment-proof', config('http_security.same_origin_frame_routes'));
        $this->assertNotContains('staff.work-permits.document', config('http_security.same_origin_frame_routes'));

        $url = URL::temporarySignedRoute('staff.work-permits.deposit-invoice.preview', now()->addMinutes(5), ['token' => $permit->public_token]);
        $this->actingAs($this->staff('validator', 'TR'))->get($url)->assertForbidden();
    }

    public function test_only_finance_can_upload_and_replace_an_invoice_before_payment_proof(): void
    {
        Event::fake([WorkPermitWorkflowUpdated::class]);
        Notification::fake();
        Storage::fake('local');

        $permit = WorkPermit::create(array_merge($this->modelData(), [
            'status' => 'awaiting_invoice',
            'deposit_required' => true,
            'security_deposit' => true,
            'deposit_amount' => 2750000,
        ]));
        $finance = $this->staff('validator', 'FIN');
        $mep = $this->staff('validator', 'MEP');

        $this->actingAs($mep)->post(route('finance.work-permits.invoice', $permit->public_token), [
            'deposit_invoice' => UploadedFile::fake()->create('invoice.pdf', 100, 'application/pdf'),
        ])->assertForbidden();

        $this->actingAs($finance)->post(route('finance.work-permits.invoice', $permit->public_token), [
            'deposit_invoice' => UploadedFile::fake()->create('invoice.txt', 10, 'text/plain'),
        ])->assertSessionHasErrors('deposit_invoice');
        $this->assertSame('awaiting_invoice', $permit->fresh()->status);

        $this->post(route('finance.work-permits.invoice', $permit->public_token), [
            'deposit_invoice' => UploadedFile::fake()->create('invoice-awal.pdf', 100, 'application/pdf'),
        ])->assertRedirect();
        $permit->refresh();
        $firstPath = $permit->deposit_invoice_path;
        $invoiceNumber = $permit->deposit_invoice_number;
        $this->assertSame('awaiting_payment', $permit->status);
        $this->assertSame('uploaded', $permit->deposit_invoice_source);
        $this->assertNotNull($invoiceNumber);
        $this->assertNotNull($permit->deposit_invoice_issued_at);
        $this->assertNotNull($permit->deposit_invoice_due_date);
        $this->assertSame(hash_file('sha256', Storage::disk('local')->path($firstPath)), $permit->deposit_invoice_sha256);
        Storage::disk('local')->assertExists($firstPath);

        $this->post(route('finance.work-permits.invoice', $permit->public_token), [
            'deposit_invoice' => UploadedFile::fake()->image('invoice-pengganti.png'),
        ])->assertRedirect();
        $permit->refresh();
        Storage::disk('local')->assertMissing($firstPath);
        Storage::disk('local')->assertExists($permit->deposit_invoice_path);
        $this->assertSame($invoiceNumber, $permit->deposit_invoice_number);
        $this->assertSame('uploaded', $permit->deposit_invoice_source);
        $this->assertDatabaseHas('work_permit_status_logs', [
            'work_permit_id' => $permit->id,
            'action' => 'deposit_invoice_replaced',
        ]);
        Notification::assertSentOnDemandTimes(WorkPermitApplicantMail::class, 0);
    }

    public function test_finance_invoice_scan_failure_keeps_status_and_storage_unchanged(): void
    {
        Storage::fake('local');
        $this->app->instance(MalwareScanner::class, new class implements MalwareScanner
        {
            public function scan(UploadedFile $file, string $field): void
            {
                throw ValidationException::withMessages([$field => 'File ditolak oleh pemindai.']);
            }
        });
        $permit = WorkPermit::create(array_merge($this->modelData(), [
            'status' => 'awaiting_invoice',
            'deposit_required' => true,
            'security_deposit' => true,
            'deposit_amount' => 2750000,
        ]));

        $this->actingAs($this->staff('validator', 'FIN'))
            ->post(route('finance.work-permits.invoice', $permit->public_token), [
                'deposit_invoice' => UploadedFile::fake()->create('invoice.pdf', 100, 'application/pdf'),
            ])
            ->assertSessionHasErrors('deposit_invoice');

        $this->assertSame('awaiting_invoice', $permit->fresh()->status);
        $this->assertNull($permit->fresh()->deposit_invoice_path);
        Storage::disk('local')->assertDirectoryEmpty('permits/work/deposit-invoices');
    }

    public function test_finance_invoice_transaction_failure_removes_the_new_file(): void
    {
        Storage::fake('local');
        $permit = WorkPermit::create(array_merge($this->modelData(), [
            'status' => 'payment_review',
            'deposit_required' => true,
            'security_deposit' => true,
            'deposit_amount' => 2750000,
        ]));

        $this->actingAs($this->staff('validator', 'FIN'))
            ->post(route('finance.work-permits.invoice', $permit->public_token), [
                'deposit_invoice' => UploadedFile::fake()->create('invoice.pdf', 100, 'application/pdf'),
            ])
            ->assertConflict();

        $this->assertSame('payment_review', $permit->fresh()->status);
        Storage::disk('local')->assertDirectoryEmpty('permits/work/deposit-invoices');
    }

    public function test_only_the_owner_can_open_and_upload_proof_for_an_authenticated_application(): void
    {
        Event::fake([WorkPermitWorkflowUpdated::class]);
        Notification::fake();
        Storage::fake('local');

        $owner = $this->staff('tenant');
        $otherTenant = $this->staff('tenant');
        $permit = WorkPermit::create(array_merge($this->modelData(), [
            'user_id' => $owner->id,
            'status' => 'awaiting_payment',
            'deposit_required' => true,
            'deposit_amount' => 1500000,
            'deposit_invoice_path' => 'permits/work/deposit-invoices/owner-invoice.pdf',
        ]));
        $this->putPdf($permit->deposit_invoice_path);

        $statusUrl = route('work-permits.status', $permit->applicant_token);
        $uploadUrl = route('work-permits.payment-proof.store', $permit->applicant_token);

        $this->get($statusUrl)->assertForbidden();
        $this->actingAs($otherTenant)->get($statusUrl)->assertForbidden();
        $this->actingAs($otherTenant)->post($uploadUrl, [
            'payment_proof' => UploadedFile::fake()->image('other-tenant.jpg'),
        ])->assertForbidden();

        $this->actingAs($owner)->get($statusUrl)->assertOk();
        $this->actingAs($owner)->post($uploadUrl, [
            'payment_proof' => UploadedFile::fake()->create('deposit.pdf', 200, 'application/pdf'),
        ])->assertRedirect();

        $permit->refresh();
        $this->assertSame('payment_review', $permit->status);
        Storage::disk('local')->assertExists($permit->payment_proof_path);
    }

    /**
     * @return array<string, mixed>
     */
    private function validData(): array
    {
        return [
            'submission_token' => $this->submissionToken('work'),
            'contractor_name' => 'Kontraktor Pengujian',
            'tenant_name' => 'Tenant Pengujian',
            'applicant_name' => 'Penanggung Jawab',
            'applicant_phone' => '081234567890',
            'applicant_email' => 'pemohon@example.test',
            'workers' => [
                ['name' => 'Pekerja Pertama', 'identity_number' => '000001'],
                ['name' => 'Pekerja Kedua', 'identity_number' => ''],
            ],
            'work_location' => 'Unit GF-12',
            'work_category' => 'other',
            'work_type' => 'Perbaikan instalasi listrik',
            'other_work_type' => 'other',
            'other_work_description' => 'Perbaikan instalasi listrik',
            'work_schedules' => ['inside_store', 'outside_store'],
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(2)->toDateString(),
            'needs_water' => '1',
            'notes' => 'Koordinasi dengan petugas keamanan.',
            'id_doc_type' => 'ktp',
            'id_doc' => UploadedFile::fake()->image('ktp.jpg', 600, 400),
            'consent' => '1',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function modelData(): array
    {
        return [
            'contractor_name' => 'Kontraktor Pengujian',
            'tenant_name' => 'Tenant Pengujian',
            'applicant_name' => 'Penanggung Jawab',
            'applicant_phone' => '081234567890',
            'applicant_email' => 'pemohon@example.test',
            'work_location' => 'Unit GF-12',
            'work_category' => 'other',
            'assigned_division' => 'MEP',
            'work_type' => 'Perbaikan instalasi listrik',
            'other_work_type' => 'other',
            'other_work_description' => 'Perbaikan instalasi listrik',
            'work_schedule' => 'inside_store',
            'work_schedules' => ['inside_store'],
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(2)->toDateString(),
            'needs_water' => false,
            'security_deposit' => false,
            'id_doc_type' => 'ktp',
            'id_doc_path' => 'permits/work/id-docs/test.jpg',
            'status' => 'mep_review',
        ];
    }

    private function enableWhatsapp(): void
    {
        Queue::fake();
        WhatsappSetting::query()->create([
            'base_url' => 'http://192.168.0.253:3000',
            'api_key' => 'test-api-key',
            'session' => 'default',
            'timeout' => 10,
            'is_active' => true,
            'notify_applicants' => true,
        ]);
    }

    private function staff(string $role, ?string $division = null, bool $active = true): User
    {
        return User::factory()->create([
            'phone' => fake()->unique()->numerify('08##########'),
            'role' => $role,
            'division' => $division,
            'is_active' => $active,
        ]);
    }

    private function putImage(string $path): void
    {
        $image = UploadedFile::fake()->image('document.jpg', 800, 500);
        Storage::disk('local')->put($path, file_get_contents($image->getRealPath()));
    }

    private function putPdf(string $path): void
    {
        $pdf = new \FPDF;
        $pdf->AddPage();
        $pdf->SetFont('Arial', '', 12);
        $pdf->Cell(0, 10, 'Dokumen sensitif pengujian');
        Storage::disk('local')->put($path, $pdf->Output('S'));
    }
}
