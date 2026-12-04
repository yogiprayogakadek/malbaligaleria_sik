<?php

namespace Tests\Feature;

use App\Events\LoadingPermitSubmitted;
use App\Models\LoadingPermit;
use App\Models\User;
use App\Models\WhatsappMessageLog;
use App\Models\WhatsappSetting;
use App\Models\WorkPermit;
use App\Services\PermitRevisionService;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class PermitRevisionTest extends TestCase
{
    use RefreshDatabase;

    public function test_validator_panels_render_their_revision_fields_inside_the_same_form_dialog(): void
    {
        $tr = $this->validator('TR', '081200000001');
        $mep = $this->validator('MEP', '081200000002');
        $ep = $this->validator('EP', '081200000003');
        $loading = $this->loadingPermit();
        $trWork = $this->workPermit();
        $mepWork = $this->workPermit(['assigned_division' => 'MEP', 'status' => 'mep_review']);
        $event = $this->workPermit(['permit_kind' => 'event', 'assigned_division' => 'EP', 'status' => 'ep_review']);
        $cases = [
            [$tr, route('tr.show', $loading->permit_number), PermitRevisionService::LOADING_FIELDS],
            [$tr, route('staff.work-permits.show', $trWork->public_token), PermitRevisionService::WORK_FIELDS],
            [$mep, route('staff.work-permits.show', $mepWork->public_token), PermitRevisionService::WORK_FIELDS],
            [$ep, route('staff.work-permits.show', $event->public_token), PermitRevisionService::EVENT_FIELDS],
        ];

        foreach ($cases as [$validator, $url, $fields]) {
            $response = $this->actingAs($validator)->get($url)->assertOk();
            $document = new DOMDocument;
            $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new DOMXPath($document);
            $form = '//form[@data-revision-request-form]';
            $dialog = $form.'/dialog[@id="revisionPicker"]';

            $checkboxes = $xpath->query($dialog.'//input[@name="fields[]"]');
            $this->assertSame(array_keys($fields), array_map(fn ($input) => $input->getAttribute('value'), iterator_to_array($checkboxes)));
            $this->assertSame(count($fields), $xpath->query($form.'//input[@name="fields[]"]')->length);
            $this->assertSame(0, $xpath->query($dialog.'//input[@name="coordination_required" or @name="deposit_required"]')->length);
        }
    }

    public function test_tr_can_request_structured_loading_revisions(): void
    {
        Notification::fake();
        $validator = $this->validator('TR');
        $permit = $this->loadingPermit();

        $this->actingAs($validator)->post(route('staff.permit-revisions.store', ['loading', $permit->id]), [
            'fields' => ['applicant_phone', 'item_description'],
            'reasons' => [
                'applicant_phone' => 'Nomor WhatsApp tidak dapat dihubungi.',
                'item_description' => 'Jenis dan jumlah barang perlu dijelaskan lebih rinci.',
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $permit->refresh();
        $this->assertSame('revision_required', $permit->status);
        $this->assertSame('pending', $permit->revision_return_status);
        $this->assertSame($validator->id, $permit->reviewed_by);
        $this->assertDatabaseCount('permit_revisions', 2);
        $this->assertDatabaseHas('permit_revisions', [
            'revisable_type' => LoadingPermit::class,
            'revisable_id' => $permit->id,
            'field_key' => 'applicant_phone',
            'resolved_at' => null,
        ]);
    }

    public function test_revision_requires_a_reason_for_every_selected_field(): void
    {
        $validator = $this->validator('TR');
        $permit = $this->loadingPermit();

        $this->actingAs($validator)->from(route('tr.show', $permit->permit_number))
            ->post(route('staff.permit-revisions.store', ['loading', $permit->id]), [
                'fields' => ['applicant_phone'],
                'reasons' => ['applicant_phone' => 'Pendek'],
            ])
            ->assertRedirect(route('tr.show', $permit->permit_number))
            ->assertSessionHasErrors('reasons.applicant_phone');

        $this->assertSame('pending', $permit->fresh()->status);
        $this->assertDatabaseCount('permit_revisions', 0);
        $this->get(route('tr.show', $permit->permit_number))
            ->assertOk()
            ->assertSee('data-revision-reopen', false)
            ->assertSee('aria-describedby="revision_reason_error_applicant_phone"', false)
            ->assertSee('>Pendek</textarea>', false)
            ->assertSee('1 field dipilih');
    }

    public function test_loading_revision_page_requires_owner_or_signed_url(): void
    {
        $permit = $this->loadingPermit(['status' => 'revision_required', 'revision_return_status' => 'pending']);
        $this->addRevision($permit, 'item_description');

        $this->get(route('loading.revision.edit', $permit->permit_number))->assertForbidden();

        $url = URL::temporarySignedRoute('loading.revision.edit', now()->addMinutes(10), [
            'permitNumber' => $permit->permit_number,
        ]);
        $this->get($url)
            ->assertOk()
            ->assertSee('Deskripsi barang')
            ->assertSee('Jenis barang belum cukup jelas.');
    }

    public function test_loading_applicant_can_only_change_requested_fields(): void
    {
        Event::fake([LoadingPermitSubmitted::class]);
        Notification::fake();
        $permit = $this->loadingPermit([
            'status' => 'revision_required',
            'revision_return_status' => 'pending',
            'direction' => 'in',
            'item_description' => 'Deskripsi lama',
        ]);
        $this->addRevision($permit, 'item_description');
        $url = URL::temporarySignedRoute('loading.revision.update', now()->addMinutes(10), [
            'permitNumber' => $permit->permit_number,
        ]);

        $this->post($url, [
            'item_description' => 'Deskripsi baru yang sudah lengkap',
            'direction' => 'out',
            'tenant_name' => 'Tenant yang dimanipulasi',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $permit->refresh();
        $this->assertSame('pending', $permit->status);
        $this->assertSame('Deskripsi baru yang sudah lengkap', $permit->item_description);
        $this->assertSame('in', $permit->direction);
        $this->assertSame('Tenant Pengujian', $permit->tenant_name);
        $this->assertNotNull($permit->revisions()->first()->resolved_at);

        $this->post($url, ['item_description' => 'Pengiriman kedua'])->assertStatus(409);
    }

    public function test_validator_from_another_division_cannot_request_work_revision(): void
    {
        $permit = $this->workPermit(['assigned_division' => 'TR', 'status' => 'tr_review']);
        $mep = $this->validator('MEP');

        $this->actingAs($mep)->post(route('staff.permit-revisions.store', ['work', $permit->id]), [
            'fields' => ['work_type'],
            'reasons' => ['work_type' => 'Uraian pekerjaan perlu diperjelas.'],
        ])->assertForbidden();

        $this->assertSame('tr_review', $permit->fresh()->status);
        $this->assertDatabaseCount('permit_revisions', 0);
    }

    public function test_admin_and_inactive_validator_cannot_request_a_revision(): void
    {
        $permit = $this->loadingPermit();
        $payload = [
            'fields' => ['item_description'],
            'reasons' => ['item_description' => 'Keterangan barang perlu dibuat lebih rinci.'],
        ];
        $admin = User::factory()->create([
            'role' => 'admin',
            'division' => null,
            'phone' => '081299999999',
        ]);
        $inactiveValidator = $this->validator('TR');
        $inactiveValidator->update(['is_active' => false]);

        $this->actingAs($admin)
            ->post(route('staff.permit-revisions.store', ['loading', $permit->id]), $payload)
            ->assertForbidden();
        $this->actingAs($inactiveValidator)
            ->post(route('staff.permit-revisions.store', ['loading', $permit->id]), $payload)
            ->assertRedirect(route('login'));

        $this->assertSame('pending', $permit->fresh()->status);
        $this->assertDatabaseCount('permit_revisions', 0);
    }

    public function test_work_applicant_can_update_requested_workers_but_not_other_fields(): void
    {
        Notification::fake();
        $validator = $this->validator('TR');
        $permit = $this->workPermit(['assigned_division' => 'TR', 'status' => 'tr_review']);
        $permit->workers()->create(['name' => 'Nama Lama', 'identity_number' => '000001', 'position' => 1]);

        $this->actingAs($validator)->post(route('staff.permit-revisions.store', ['work', $permit->id]), [
            'fields' => ['workers'],
            'reasons' => ['workers' => 'Daftar pekerja perlu diperbarui sesuai tim yang hadir.'],
        ])->assertRedirect();
        auth()->logout();

        $this->post(route('work-permits.revision.update', $permit->applicant_token), [
            'workers' => [
                ['name' => 'Pekerja Baru', 'identity_number' => '000002'],
                ['name' => '', 'identity_number' => ''],
            ],
            'work_type' => 'Nilai ini tidak boleh diterapkan',
        ])->assertRedirect(route('work-permits.status', $permit->applicant_token));

        $permit->refresh()->load('workers');
        $this->assertSame('tr_review', $permit->status);
        $this->assertSame('Pekerjaan pengujian', $permit->work_type);
        $this->assertCount(2, $permit->workers);
        $this->assertSame('Pekerja Baru', $permit->workers->first()->name);
        $this->assertSame('000002', $permit->workers->first()->identity_number);
        $this->assertNull($permit->workers->last()->name);
        $this->assertDatabaseHas('work_permit_status_logs', [
            'work_permit_id' => $permit->id,
            'action' => 'revision_submitted',
            'to_status' => 'tr_review',
        ]);
    }

    public function test_work_revision_rejects_a_non_numeric_worker_identity_number(): void
    {
        $validator = $this->validator('TR');
        $permit = $this->workPermit(['assigned_division' => 'TR', 'status' => 'tr_review']);
        $permit->workers()->create(['name' => 'Nama Lama', 'identity_number' => '000001', 'position' => 1]);

        $this->actingAs($validator)->post(route('staff.permit-revisions.store', ['work', $permit->id]), [
            'fields' => ['workers'],
            'reasons' => ['workers' => 'Nomor ID pekerja perlu diperbaiki.'],
        ])->assertRedirect();
        auth()->logout();

        $this->get(route('work-permits.revision.edit', $permit->applicant_token))
            ->assertOk()
            ->assertSee('inputmode="numeric" pattern="[0-9]*"', false);

        $this->from(route('work-permits.revision.edit', $permit->applicant_token))
            ->post(route('work-permits.revision.update', $permit->applicant_token), [
                'workers' => [
                    ['name' => 'Pekerja Baru', 'identity_number' => 'ID-002'],
                ],
            ])->assertSessionHasErrors([
                'workers.0.identity_number' => 'Nomor ID hanya boleh berisi angka.',
            ]);

        $this->assertDatabaseHas('work_permit_workers', [
            'work_permit_id' => $permit->id,
            'identity_number' => '000001',
        ]);
    }

    public function test_requested_category_change_routes_work_back_to_the_correct_division(): void
    {
        Notification::fake();
        $validator = $this->validator('TR');
        $permit = $this->workPermit(['work_category' => 'general_cleaning', 'assigned_division' => 'TR', 'status' => 'tr_review']);

        $this->actingAs($validator)->post(route('staff.permit-revisions.store', ['work', $permit->id]), [
            'fields' => ['work_category', 'work_options'],
            'reasons' => [
                'work_category' => 'Kategori tidak sesuai dengan kegiatan yang dijelaskan.',
                'work_options' => 'Rincian pekerjaan perlu disesuaikan dengan kategori baru.',
            ],
        ])->assertRedirect();
        auth()->logout();

        $revisionData = [
            'work_category' => 'other',
            'other_work_type' => 'other',
            'other_work_description' => 'Perbaikan instalasi listrik',
            'includes_loading_material' => '1',
            'is_rooftop_work' => '0',
            'is_atm_repair' => '0',
        ];
        $url = route('work-permits.revision.update', $permit->applicant_token);
        $this->post($url, $revisionData)->assertSessionHasErrors('loading_material_description');
        $this->post($url, $revisionData + ['loading_material_description' => 'Kabel dan panel pengganti'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $permit->refresh();
        $this->assertSame('MEP', $permit->assigned_division);
        $this->assertSame('mep_review', $permit->status);
        $this->assertSame('other', $permit->other_work_type);
        $this->assertTrue($permit->includes_loading_material);
        $this->assertSame('Kabel dan panel pengganti', $permit->loading_material_description);
    }

    public function test_loading_revision_notifies_staff_only_after_the_applicant_resubmits(): void
    {
        Queue::fake();
        $this->enableWhatsapp();
        $validator = $this->validator('TR');
        $validator->update(['whatsapp_notifications_enabled' => true]);
        $permit = $this->loadingPermit();

        $this->actingAs($validator)->post(route('staff.permit-revisions.store', ['loading', $permit->id]), [
            'fields' => ['item_description'],
            'reasons' => ['item_description' => 'Deskripsi barang perlu diperjelas sebelum pemeriksaan dilanjutkan.'],
        ])->assertRedirect();

        $this->assertDatabaseHas('whatsapp_message_logs', [
            'permit_type' => 'loading',
            'permit_id' => $permit->id,
            'recipient_kind' => 'applicant',
        ]);
        $this->assertDatabaseMissing('whatsapp_message_logs', [
            'permit_type' => 'loading',
            'permit_id' => $permit->id,
            'recipient_kind' => 'staff',
        ]);

        auth()->logout();
        $url = URL::temporarySignedRoute('loading.revision.update', now()->addMinutes(10), [
            'permitNumber' => $permit->permit_number,
        ]);
        $this->post($url, ['item_description' => 'Deskripsi barang telah dilengkapi oleh pemohon.'])
            ->assertRedirect();

        $this->assertTrue(WhatsappMessageLog::query()
            ->where('permit_type', 'loading')
            ->where('permit_id', $permit->id)
            ->where('recipient_kind', 'staff')
            ->where('event', 'like', 'revision_submitted_%')
            ->exists());
    }

    public function test_work_revision_notifies_staff_only_after_the_applicant_resubmits(): void
    {
        Queue::fake();
        $this->enableWhatsapp();
        $validator = $this->validator('TR');
        $validator->update(['whatsapp_notifications_enabled' => true]);
        $permit = $this->workPermit();

        $this->actingAs($validator)->post(route('staff.permit-revisions.store', ['work', $permit->id]), [
            'fields' => ['work_type'],
            'reasons' => ['work_type' => 'Uraian pekerjaan perlu diperjelas sebelum pemeriksaan dilanjutkan.'],
        ])->assertRedirect();

        $this->assertDatabaseHas('whatsapp_message_logs', [
            'permit_type' => 'work',
            'permit_id' => $permit->id,
            'recipient_kind' => 'applicant',
        ]);
        $this->assertDatabaseMissing('whatsapp_message_logs', [
            'permit_type' => 'work',
            'permit_id' => $permit->id,
            'recipient_kind' => 'staff',
        ]);

        auth()->logout();
        $this->post(route('work-permits.revision.update', $permit->applicant_token), [
            'work_type' => 'Uraian pekerjaan telah diperjelas oleh pemohon.',
        ])->assertRedirect(route('work-permits.status', $permit->applicant_token));

        $this->assertTrue(WhatsappMessageLog::query()
            ->where('permit_type', 'work')
            ->where('permit_id', $permit->id)
            ->where('recipient_kind', 'staff')
            ->where('event', 'like', 'revision_submitted_%')
            ->exists());
    }

    public function test_mep_coordination_and_applicant_fields_are_resolved_independently(): void
    {
        Notification::fake();
        Queue::fake();
        $this->enableWhatsapp();
        $mep = $this->validator('MEP');
        $finance = $this->validator('FIN');
        $mep->update(['whatsapp_notifications_enabled' => true]);
        $finance->update(['whatsapp_notifications_enabled' => true]);
        $permit = $this->workPermit(['assigned_division' => 'MEP', 'status' => 'mep_review']);

        $this->actingAs($mep)->post(route('mep.work-permits.deposit', $permit->public_token), [
            'has_revision' => '1',
            'fields' => ['work_type'],
            'reasons' => [
                'work_type' => 'Uraian pekerjaan perlu diperjelas.',
            ],
            'coordination_required' => '1',
            'coordination_notes' => 'Koordinasikan kebutuhan daya dengan Engineering.',
            'deposit_required' => '1',
            'deposit_amount' => 2500000,
        ])->assertRedirect();

        $this->assertTrue($permit->fresh()->deposit_required);
        $this->assertSame('2500000.00', $permit->fresh()->deposit_amount);
        $this->assertDatabaseMissing('permit_notifications', [
            'user_id' => $finance->id,
            'work_permit_id' => $permit->id,
        ]);

        $this->assertTrue(WhatsappMessageLog::query()
            ->where('permit_type', 'work')
            ->where('permit_id', $permit->id)
            ->where('recipient_kind', 'applicant')
            ->exists());
        $this->assertFalse(WhatsappMessageLog::query()
            ->where('permit_type', 'work')
            ->where('permit_id', $permit->id)
            ->where('recipient_kind', 'staff')
            ->exists());

        auth()->logout();
        $this->post(route('work-permits.revision.update', $permit->applicant_token), [
            'work_type' => 'Uraian pekerjaan telah diperjelas oleh pemohon.',
        ])->assertRedirect(route('work-permits.status', $permit->applicant_token));
        $this->assertSame('revision_required', $permit->fresh()->status);
        $this->assertNull($permit->revisions()->where('field_key', 'other_mep_coordination')->value('resolved_at'));
        $this->assertNotNull($permit->revisions()->where('field_key', 'work_type')->value('resolved_at'));

        $this->actingAs($mep)->post(route('mep.work-permits.coordination.complete', $permit->public_token), [
            'deposit_invoice_recipient_mode' => 'application',
        ])->assertRedirect();
        $this->assertSame('mep_review', $permit->fresh()->status);
        $this->assertNotNull($permit->revisions()->where('field_key', 'other_mep_coordination')->value('resolved_at'));

        $this->post(route('mep.work-permits.deposit', $permit->public_token), [
            'deposit_required' => '1',
            'deposit_amount' => 2500000,
        ])->assertRedirect();
        $this->assertSame('awaiting_invoice', $permit->fresh()->status);
        $this->assertDatabaseHas('permit_notifications', [
            'user_id' => $finance->id,
            'work_permit_id' => $permit->id,
        ]);
        $this->assertDatabaseHas('whatsapp_message_logs', [
            'user_id' => $finance->id,
            'permit_type' => 'work',
            'permit_id' => $permit->id,
            'recipient_kind' => 'staff',
        ]);
        $this->assertDatabaseMissing('whatsapp_message_logs', [
            'user_id' => $mep->id,
            'permit_type' => 'work',
            'permit_id' => $permit->id,
            'recipient_kind' => 'staff',
        ]);
    }

    public function test_manual_mep_coordination_page_has_no_empty_applicant_submit(): void
    {
        $permit = $this->workPermit(['assigned_division' => 'MEP', 'status' => 'revision_required', 'revision_return_status' => 'mep_review']);
        $permit->revisions()->create([
            'batch_id' => 'a94094ea-812a-47ca-9657-84fb31189f91',
            'field_key' => 'other_mep_coordination',
            'reason' => 'Koordinasikan kebutuhan teknis dengan Engineering.',
        ]);

        $this->get(route('work-permits.revision.edit', $permit->applicant_token))
            ->assertOk()
            ->assertSee('Menunggu koordinasi dengan Office Management')
            ->assertDontSee('Kirim Perbaikan');
    }

    public function test_mep_coordination_is_separate_from_revision_fields_and_instructions_are_optional(): void
    {
        Queue::fake();
        $this->enableWhatsapp();
        $mep = $this->validator('MEP');
        $permit = $this->workPermit(['assigned_division' => 'MEP', 'status' => 'mep_review']);

        $detail = $this->actingAs($mep)->get(route('staff.work-permits.show', $permit->public_token));
        $detail->assertOk()
            ->assertSee('Tidak perlu koordinasi lebih lanjut')
            ->assertSee('Perlu koordinasi dengan Office Management')
            ->assertSee('Keputusan Security Deposit')
            ->assertDontSee('Invoice Deposit')
            ->assertDontSee('value="other_mep_coordination"', false);

        $this->post(route('mep.work-permits.deposit', $permit->public_token), [
            'coordination_required' => '1',
            'coordination_notes' => 'Pendek',
            'deposit_required' => '0',
        ])->assertRedirect();

        $permit->refresh();
        $this->assertSame('revision_required', $permit->status);
        $this->assertDatabaseHas('permit_revisions', [
            'revisable_type' => $permit->getMorphClass(),
            'revisable_id' => $permit->id,
            'field_key' => 'other_mep_coordination',
            'reason' => 'Pendek',
        ]);

        $message = app(PermitRevisionService::class)->coordinationMessage('Pendek');
        $this->assertStringContainsString("kebutuhan MEP.\nInstruksi koordinasi: Pendek\n", $message);
        $this->assertStringContainsString(
            "kebutuhan MEP.\nInstruksi koordinasi: Pendek\n",
            (string) WhatsappMessageLog::query()
                ->where('permit_type', 'work')
                ->where('permit_id', $permit->id)
                ->where('recipient_kind', 'applicant')
                ->value('message'),
        );

        $this->post(route('mep.work-permits.deposit', $permit->public_token), [
            'deposit_required' => '0',
        ])->assertStatus(409);
        $this->assertFalse($permit->fresh()->deposit_required);

        $permitWithoutInstruction = $this->workPermit(['assigned_division' => 'MEP', 'status' => 'mep_review']);
        $this->post(route('mep.work-permits.deposit', $permitWithoutInstruction->public_token), [
            'coordination_required' => '1',
            'coordination_notes' => '',
            'deposit_required' => '0',
        ])->assertRedirect();
        $this->assertDatabaseHas('permit_revisions', [
            'revisable_type' => $permitWithoutInstruction->getMorphClass(),
            'revisable_id' => $permitWithoutInstruction->id,
            'field_key' => 'other_mep_coordination',
            'reason' => PermitRevisionService::MEP_COORDINATION_DEFAULT_REASON,
        ]);
    }

    public function test_coordination_without_deposit_requires_a_final_mep_decision(): void
    {
        Storage::fake('local');
        $mep = $this->validator('MEP');
        $permit = $this->workPermit(['assigned_division' => 'MEP', 'status' => 'mep_review']);

        $this->actingAs($mep)->post(route('mep.work-permits.deposit', $permit->public_token), [
            'coordination_required' => '1',
            'coordination_notes' => '',
            'deposit_required' => '0',
        ])->assertRedirect();

        $this->post(route('mep.work-permits.coordination.complete', $permit->public_token))->assertRedirect();
        $this->assertSame('mep_final_review', $permit->fresh()->status);

        $this->get(route('staff.work-permits.show', $permit->public_token))
            ->assertOk()
            ->assertSee('Simpan dan Terbitkan Surat')
            ->assertSee('Batalkan Permintaan');

        $this->post(route('mep.work-permits.decision', $permit->public_token), [
            'decision' => 'rejected',
            'review_notes' => '',
        ])->assertSessionHasErrors('review_notes');

        $this->post(route('mep.work-permits.decision', $permit->public_token), [
            'decision' => 'approved',
        ])->assertRedirect();
        $this->assertSame('approved', $permit->fresh()->status);
        $this->assertNotNull($permit->fresh()->official_document_id);
    }

    public function test_coordination_with_deposit_enters_manual_invoice_queue_after_completion(): void
    {
        $mep = $this->validator('MEP');
        $finance = $this->validator('FIN');
        $permit = $this->workPermit(['assigned_division' => 'MEP', 'status' => 'mep_review']);

        $this->actingAs($mep)->post(route('mep.work-permits.deposit', $permit->public_token), [
            'coordination_required' => '1',
            'coordination_notes' => '',
            'deposit_required' => '1',
            'deposit_amount' => 2500000,
        ])->assertRedirect();
        $this->assertSame('revision_required', $permit->fresh()->status);

        $this->post(route('mep.work-permits.coordination.complete', $permit->public_token), [
            'deposit_invoice_recipient_mode' => 'application',
        ])->assertRedirect();
        $permit->refresh();
        $this->assertSame('awaiting_invoice', $permit->status);
        $this->assertSame($mep->id, $permit->deposit_set_by);
        $this->assertDatabaseHas('permit_notifications', [
            'user_id' => $finance->id,
            'work_permit_id' => $permit->id,
            'title' => 'Invoice Deposit Perlu Diunggah',
        ]);
    }

    private function addRevision(LoadingPermit|WorkPermit $permit, string $field): void
    {
        $permit->revisions()->create([
            'batch_id' => '70c53a28-7b76-49c4-a5a0-2cf63d8e04d3',
            'field_key' => $field,
            'reason' => 'Jenis barang belum cukup jelas.',
        ]);
    }

    private function validator(string $division, ?string $phone = null): User
    {
        return User::factory()->create([
            'role' => 'validator',
            'division' => $division,
            'phone' => $phone ?? '0812000000'.random_int(10, 99),
        ]);
    }

    private function enableWhatsapp(): void
    {
        WhatsappSetting::query()->create([
            'base_url' => 'http://192.168.0.253:3000',
            'api_key' => 'test-api-key',
            'session' => 'default',
            'timeout' => 10,
            'is_active' => true,
            'notify_applicants' => true,
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function loadingPermit(array $overrides = []): LoadingPermit
    {
        return LoadingPermit::create(array_merge([
            'permit_number' => 'MBG/SIK/X/REV1',
            'tenant_name' => 'Tenant Pengujian',
            'applicant_name' => 'Pemohon Pengujian',
            'applicant_phone' => '081234567890',
            'applicant_email' => null,
            'direction' => 'in',
            'movement_time' => '22:00',
            'start_date' => now()->addDay()->toDateString(),
            'end_date' => now()->addDays(2)->toDateString(),
            'item_count' => 2,
            'item_unit' => 'koli',
            'item_description' => 'Deskripsi lama',
            'id_doc_path' => 'permits/id-docs/test.jpg',
            'id_doc_type' => 'ktp',
            'status' => 'pending',
        ], $overrides));
    }

    /** @param array<string, mixed> $overrides */
    private function workPermit(array $overrides = []): WorkPermit
    {
        return WorkPermit::create(array_merge([
            'contractor_name' => 'Kontraktor Pengujian',
            'applicant_name' => 'Pemohon Pengujian',
            'applicant_phone' => '081234567890',
            'applicant_email' => null,
            'work_location' => 'Unit GF-10',
            'work_category' => 'general_cleaning',
            'assigned_division' => 'TR',
            'work_type' => 'Pekerjaan pengujian',
            'work_schedule' => 'inside_store',
            'work_schedules' => ['inside_store'],
            'start_date' => now()->addDay()->toDateString(),
            'end_date' => now()->addDays(2)->toDateString(),
            'needs_water' => false,
            'security_deposit' => false,
            'deposit_required' => false,
            'id_doc_path' => 'permits/work/id-docs/test.jpg',
            'id_doc_type' => 'ktp',
            'status' => 'tr_review',
        ], $overrides));
    }
}
