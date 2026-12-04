<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\LoadingPermit;
use App\Models\PermitNotification;
use App\Models\SecurityGateEvent;
use App\Models\SecurityOfficer;
use App\Models\User;
use App\Models\ValidatorDelegation;
use App\Models\WorkPermit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

class SecurityPermitAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_security_bell_only_shows_counts_reads_and_clears_its_own_workspace(): void
    {
        $security = $this->security();
        $security->update(['division' => 'TR']);
        $makeNotification = fn (User $user, ?string $division, string $title) => PermitNotification::create([
            'user_id' => $user->id,
            'workspace_division' => $division,
            'type' => 'workflow_update',
            'title' => $title,
            'body' => 'Pesan pengujian isolasi ruang kerja.',
        ]);
        $hidden = collect(['TR', 'MEP', 'FIN', 'EP', null])
            ->map(fn ($division) => $makeNotification($security, $division, 'Riwayat '.($division ?? 'tanpa divisi')));
        $security->update(['division' => 'SEC']);
        ValidatorDelegation::create([
            'validator_id' => $security->id,
            'division' => 'MEP',
            'starts_on' => today(),
            'ends_on' => today()->addDay(),
            'reason' => 'Pengujian parameter ruang kerja.',
        ]);
        $own = $makeNotification($security, 'SEC', 'Pemberitahuan khusus pos');
        $otherUser = User::factory()->create(['role' => 'validator', 'division' => 'SEC', 'phone' => '081200009903']);
        $other = $makeNotification($otherUser, 'SEC', 'Pemberitahuan pos akun lain');

        $page = $this->actingAs($security)->get(route('security.index', ['workspace' => 'MEP']))
            ->assertOk()->assertSee('data-notification-workspace="SEC"', false)
            ->assertSee('data-unread-count="1"', false)
            ->assertSee($own->title)->assertDontSee($other->title);
        foreach ($hidden as $notification) {
            $page->assertDontSee($notification->title);
            $this->post(route('security.notifications.read', ['notification' => $notification, 'workspace' => 'MEP']))->assertForbidden();
            $this->assertNull($notification->fresh()->read_at);
        }
        $this->post(route('security.notifications.read', $other))->assertForbidden();
        $feedUrl = route('security.notifications.feed', ['workspace' => 'MEP']);
        $this->getJson($feedUrl)->assertOk()->assertJsonPath('pending_count', 1)
            ->assertJsonCount(1, 'notifications')->assertJsonPath('notifications.0.id', $own->id)
            ->assertJsonPath('notifications.0.workspace_division', 'SEC')
            ->assertJsonPath('notifications.0.read_url', route('security.notifications.read', $own));
        $this->post(route('security.notifications.read', $own))->assertRedirect(route('security.index'));
        $this->assertNotNull($own->fresh()->read_at);
        $this->getJson($feedUrl)->assertOk()->assertJsonPath('pending_count', 0)->assertJsonCount(0, 'notifications');

        $this->post(route('security.notifications.clear', ['workspace' => 'MEP']))->assertRedirect();
        $this->assertModelMissing($own);
        $this->assertModelExists($other);
        foreach ($hidden as $notification) {
            $this->assertModelExists($notification);
        }
    }

    public function test_security_archive_combines_permit_types_and_filters_today_search_and_revocations(): void
    {
        $security = $this->security();
        $loading = $this->loadingPermit([
            'tenant_name' => 'Tenant Arsip Lama',
            'start_date' => now()->subDays(5)->toDateString(),
            'end_date' => now()->subDay()->toDateString(),
        ]);
        $work = $this->workPermit([
            'contractor_name' => 'Kontraktor Hari Ini',
            'work_type' => 'Perbaikan panel listrik utama',
            'other_work_type' => 'atm_repair',
            'status' => 'completed',
        ]);
        $event = $this->workPermit([
            'permit_kind' => 'event',
            'contractor_name' => 'Penyelenggara Festival',
            'official_scan_token' => Str::random(64),
        ]);
        $completedLoading = $this->loadingPermit([
            'direction' => 'out',
            'item_count' => 1,
        ]);
        SecurityGateEvent::query()->create([
            'permit_type' => 'loading',
            'permit_id' => $completedLoading->id,
            'event' => 'check_out',
            'item_quantity' => 1,
            'token_hash' => hash('sha256', $completedLoading->barcode_token),
            'occurred_at' => now(),
        ]);
        $revoked = $this->loadingPermit([
            'tenant_name' => 'Tenant Dicabut',
            'revoked_at' => now(),
        ]);

        $this->actingAs($security)->get(route('security.index', ['status' => 'all']))
            ->assertOk()
            ->assertSee($loading->permit_number)
            ->assertSee($work->permit_number)
            ->assertSee('Perbaikan panel listrik utama')
            ->assertSee('Perbaikan ATM')
            ->assertSee($event->permit_number)
            ->assertSee('Loading / Unloading')
            ->assertSee('Surat Izin Kerja')
            ->assertSee('Surat Izin Event')
            ->assertSee(route('scanner.index', ['token' => $event->official_scan_token]), false)
            ->assertSee('Selesai')
            ->assertDontSee(route('scanner.index', ['token' => $completedLoading->barcode_token]), false)
            ->assertDontSee($revoked->permit_number);

        $this->actingAs($security)->get(route('security.index'))
            ->assertOk()
            ->assertDontSee($loading->permit_number)
            ->assertDontSee($work->permit_number)
            ->assertSee($event->permit_number)
            ->assertViewHas('permits', fn (LengthAwarePaginator $permits) => $permits->total() === 1);

        $this->actingAs($security)->get(route('security.index', ['q' => 'Festival']))
            ->assertOk()
            ->assertSee($event->permit_number)
            ->assertDontSee($loading->permit_number)
            ->assertDontSee($work->permit_number);

        $this->actingAs($security)->get(route('security.index', ['status' => 'completed', 'q' => 'panel listrik']))
            ->assertOk()
            ->assertSee($work->permit_number)
            ->assertDontSee($event->permit_number);
    }

    public function test_security_filters_operational_status_and_permit_type_before_pagination(): void
    {
        $security = $this->security();
        $this->travelTo(today('Asia/Makassar')->setTime(14, 20));
        $matches = collect(range(1, 11))->map(fn (int $index) => $this->workPermit([
            'contractor_name' => "Kontraktor Acara Uji {$index}",
            'permit_kind' => 'event',
            'reviewed_at' => now()->subMinutes($index),
        ]));
        $upcoming = $this->workPermit(['permit_kind' => 'event', 'contractor_name' => 'Kontraktor Acara Uji', 'start_date' => today()->addDay()]);
        $expired = $this->workPermit(['permit_kind' => 'event', 'contractor_name' => 'Kontraktor Acara Uji', 'end_date' => today()->subDay()]);
        foreach (['rejected', 'ep_review'] as $status) {
            $this->workPermit(['permit_kind' => 'event', 'contractor_name' => 'Kontraktor Acara Uji', 'status' => $status]);
        }
        $this->workPermit(['permit_kind' => 'event', 'contractor_name' => 'Kontraktor Acara Uji', 'revoked_at' => now()]);
        $this->workPermit(['contractor_name' => 'Kontraktor Acara Uji']);
        $this->workPermit(['permit_kind' => 'event', 'contractor_name' => 'Kata Kunci Lain']);
        $filters = ['status' => 'today', 'type' => 'event', 'q' => 'acara uji', 'per_page' => 10];

        $this->actingAs($security)->get(route('security.index', $filters))->assertOk()
            ->assertViewHas('permits', fn (LengthAwarePaginator $permits) => $permits->total() === 11 && $permits->count() === 10)
            ->assertSee($matches->first()->permit_number)->assertDontSee($matches->last()->permit_number)
            ->assertSee(route('security.index', [...$filters, 'page' => 2]));
        $this->get(route('security.index', [...$filters, 'page' => 2]))->assertOk()
            ->assertViewHas('permits', fn (LengthAwarePaginator $permits) => $permits->total() === 11 && $permits->count() === 1)
            ->assertSee($matches->last()->permit_number);
        foreach (['upcoming' => $upcoming, 'expired' => $expired] as $status => $permit) {
            $this->get(route('security.index', [...$filters, 'status' => $status]))->assertOk()
                ->assertViewHas('permits', fn (LengthAwarePaginator $permits) => $permits->total() === 1)
                ->assertSee($permit->permit_number)->assertDontSee(route('scanner.index', ['token' => $permit->public_token]), false);
        }
    }

    public function test_only_eligible_completed_loading_permits_offer_a_supplemental_photo_action(): void
    {
        $eligible = $this->loadingPermit(['direction' => 'both', 'item_count' => 100]);
        $this->gateEvent($eligible, ['item_quantity' => 40]);
        $this->gateEvent($eligible, ['item_quantity' => 60]);
        $withPhoto = $this->loadingPermit(['direction' => 'both']);
        $this->gateEvent($withPhoto, ['evidence_path' => 'scanner/evidence/masuk.jpg', 'event' => 'check_in']);
        $this->gateEvent($withPhoto);
        $expired = $this->loadingPermit(['direction' => 'both', 'end_date' => today()->subDay()]);
        $this->gateEvent($expired);
        $outOnly = $this->loadingPermit(['direction' => 'out']);
        $this->gateEvent($outOnly, ['item_quantity' => null]);
        $partial = $this->loadingPermit(['direction' => 'both', 'item_count' => 100]);
        $this->gateEvent($partial, ['item_quantity' => 60]);

        $this->actingAs($this->security())->get(route('security.index', ['status' => 'completed', 'type' => 'loading']))->assertOk()
            ->assertViewHas('permits', fn (LengthAwarePaginator $permits) => $permits->total() === 4)
            ->assertSee(route('scanner.index', ['token' => $eligible->barcode_token]), false)
            ->assertSee('Buka Scanner untuk Tambah Foto')
            ->assertDontSee(route('scanner.index', ['token' => $withPhoto->barcode_token]), false)
            ->assertDontSee(route('scanner.index', ['token' => $expired->barcode_token]), false)
            ->assertDontSee(route('scanner.index', ['token' => $outOnly->barcode_token]), false)
            ->assertDontSee(route('scanner.index', ['token' => $partial->barcode_token]), false);
        $this->get(route('security.index', ['type' => 'loading']))->assertOk()
            ->assertViewHas('permits', fn (LengthAwarePaginator $permits) => $permits->total() === 1)
            ->assertSee(route('scanner.index', ['token' => $partial->barcode_token]), false)
            ->assertDontSee('Buka Scanner untuk Tambah Foto');
    }

    public function test_gate_history_is_separate_searchable_and_keeps_supplements_out_of_inbound_counts(): void
    {
        $this->travelTo(today('Asia/Makassar')->setTime(14, 20));
        $security = $this->security();
        $permit = $this->loadingPermit(['tenant_name' => 'Tenant Riwayat']);
        $other = $this->loadingPermit(['tenant_name' => 'Tenant Lain']);
        $officer = SecurityOfficer::query()->create([
            'name' => 'Petugas Uji Pos', 'officer_id' => 'SEC-UJI-POS', 'whatsapp' => '6281200009910', 'pin_hash' => 'unused-in-this-test',
        ]);

        foreach (range(1, 21) as $index) {
            $this->gateEvent($permit, ['occurred_at' => now()->subMinutes($index), 'item_quantity' => 60, 'security_officer_id' => $officer->id]);
        }
        $this->gateEvent($other, ['event' => 'check_in', 'item_quantity' => null, 'occurred_at' => now()->subHour()]);
        $supplement = $this->gateEvent($permit, ['event' => 'check_in', 'item_quantity' => null, 'is_supplemental' => true, 'security_officer_id' => $officer->id]);

        $this->get(route('security.gate-history'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create(['role' => 'validator', 'division' => 'TR', 'phone' => '081200009911']))
            ->get(route('security.gate-history'))->assertForbidden();
        $this->actingAs($security)->get(route('security.index', ['status' => 'expired', 'q' => 'Tidak ada']))->assertOk()
            ->assertViewHas('gateEvents', fn ($events) => $events->count() === 5 && $events->first()->id === $supplement->id)
            ->assertSee('Riwayat Pencatatan di Pos')->assertSee('Foto masuk pelengkap')
            ->assertSee('Petugas Uji Pos')->assertSee('Diunggah '.now()->format('d M Y, H:i').' WITA')
            ->assertSee('60 koli')->assertSee('1 catatan masuk dan 21 catatan keluar')
            ->assertDontSee($other->tenant_name);

        $this->get(route('security.gate-history', ['q' => 'Tenant Riwayat']))->assertOk()
            ->assertViewHas('gateEvents', fn (LengthAwarePaginator $events) => $events->total() === 22 && $events->count() === 20)
            ->assertSee(route('security.gate-history', ['q' => 'Tenant Riwayat', 'page' => 2]))
            ->assertDontSee($other->tenant_name);
        $this->get(route('security.gate-history', ['q' => $permit->permit_number, 'page' => 2]))->assertOk()
            ->assertViewHas('gateEvents', fn (LengthAwarePaginator $events) => $events->total() === 22 && $events->count() === 2);
    }

    private function gateEvent(LoadingPermit $permit, array $attributes = []): SecurityGateEvent
    {
        return $permit->gateEvents()->create([
            'permit_type' => 'loading',
            'event' => 'check_out',
            'item_quantity' => 1,
            'token_hash' => hash('sha256', $permit->barcode_token),
            'occurred_at' => now(),
            ...$attributes,
        ]);
    }

    public function test_only_security_can_download_non_revoked_official_letters(): void
    {
        $security = $this->security();
        $tr = User::factory()->create(['role' => 'validator', 'division' => 'TR', 'phone' => '081200009902']);
        $loading = $this->loadingPermit();
        $work = $this->workPermit(['status' => 'completed']);
        $event = $this->workPermit(['permit_kind' => 'event']);

        $this->actingAs($security)->get(route('security.permits.loading.letter', $loading))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($security)->get(route('security.permits.work.letter', $work))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($security)->get(route('security.permits.work.letter', $event))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->actingAs($tr)->get(route('security.permits.loading.letter', $loading))->assertForbidden();

        $loading->update(['revoked_at' => now()]);
        $this->actingAs($security)->get(route('security.permits.loading.letter', $loading))->assertNotFound();

        $work->update(['status' => 'mep_review']);
        $this->actingAs($security)->get(route('security.permits.work.letter', $work))->assertNotFound();
    }

    public function test_security_account_can_open_watermarked_identity_for_permits_in_its_list(): void
    {
        $security = $this->security();
        $loading = $this->loadingPermit(['start_date' => today()->addDay(), 'end_date' => today()->addDays(2)]);
        $work = $this->workPermit(['status' => 'completed']);
        $event = $this->workPermit([
            'permit_kind' => 'event', 'id_doc_path' => 'permits/work/id-docs/event.jpg',
            'start_date' => today()->subDays(2), 'end_date' => today()->subDay(),
        ]);
        $withoutDocument = $this->workPermit(['id_doc_path' => null]);
        $photo = UploadedFile::fake()->image('identity.jpg', 800, 500)->get();
        foreach ([$loading, $work, $event] as $permit) {
            Storage::disk('local')->put($permit->id_doc_path, $photo);
        }

        $page = $this->actingAs($security)->get(route('security.index', ['status' => 'all']))->assertOk()
            ->assertSee('Lihat KTP/SIM')->assertSee('Dokumen identitas tidak tersedia')
            ->assertDontSee($loading->id_doc_path, false);
        $rows = $page->viewData('permits')->getCollection()->keyBy('permit_number');
        $this->assertNull($rows->get($withoutDocument->permit_number)->identity_preview_url);

        foreach ([[$loading, 'upcoming'], [$work, 'completed'], [$event, 'expired']] as [$permit, $status]) {
            $row = $rows->get($permit->permit_number);
            $this->assertSame($status, $row->usage_status);
            $this->assertNotNull($row->identity_preview_url);
            $preview = $this->get($row->identity_preview_url)
                ->assertOk()->assertHeader('X-Document-Watermark', 'applied')->assertHeader('Content-Type', 'image/jpeg');
            $this->assertNotSame($photo, $preview->getContent());
            $this->assertStringContainsString('no-store', $preview->headers->get('Cache-Control'));
            $this->assertDatabaseHas('audit_logs', [
                'actor_id' => $security->id,
                'route_name' => 'security.permits.identity',
                'auditable_type' => $permit::class,
                'auditable_id' => $permit->id,
                'event' => 'viewed',
            ]);
        }
    }

    public function test_security_account_identity_url_is_account_bound_and_rechecks_permits_and_files(): void
    {
        $security = $this->security();
        $other = User::factory()->create(['role' => 'validator', 'division' => 'SEC', 'phone' => '081200009906']);
        $tr = User::factory()->create(['role' => 'validator', 'division' => 'TR', 'phone' => '081200009902']);
        $permit = $this->workPermit();
        $photo = UploadedFile::fake()->image('identity.jpg')->get();
        Storage::disk('local')->put($permit->id_doc_path, $photo);

        $parameters = ['type' => 'work', 'permitId' => $permit->id, 'viewer' => $security->id];
        $url = URL::temporarySignedRoute('security.permits.identity', now()->addMinutes(3), $parameters);
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($tr)->get($url)->assertForbidden();
        $this->actingAs($other)->get($url)->assertForbidden();
        $this->actingAs($security)->get(route('security.permits.identity', $parameters))->assertForbidden();

        $this->travel(4)->minutes();
        $this->get($url)->assertForbidden();
        $this->travelBack();
        foreach (['mep_review', 'rejected'] as $status) {
            $permit->update(['status' => $status]);
            $this->get($url)->assertNotFound();
        }
        $permit->update(['status' => 'approved', 'revoked_at' => now()]);
        $this->get($url)->assertNotFound();
        $permit->update(['revoked_at' => null]);
        Storage::disk('local')->delete($permit->id_doc_path);
        $this->get($url)->assertNotFound();
        Storage::disk('local')->put($permit->id_doc_path, 'bukan foto');
        $this->get($url)->assertUnprocessable();
        $this->assertFalse(AuditLog::query()->where('route_name', 'security.permits.identity')->exists());
    }

    private function security(): User
    {
        return User::factory()->create([
            'role' => 'validator',
            'division' => 'SEC',
            'phone' => '081200009901',
        ]);
    }

    private function loadingPermit(array $attributes = []): LoadingPermit
    {
        return LoadingPermit::query()->create(array_merge([
            'permit_number' => 'MBG/SEC/LOAD/'.Str::upper(Str::random(8)),
            'tenant_name' => 'Tenant Security',
            'applicant_name' => 'Pemohon Security',
            'applicant_phone' => '081211110005',
            'applicant_email' => 'security@example.test',
            'direction' => 'in',
            'movement_time' => '22:00',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'item_count' => 1,
            'item_unit' => 'koli',
            'item_description' => 'Barang pengujian',
            'id_doc_path' => 'permits/id-docs/security-test.jpg',
            'id_doc_type' => 'ktp',
            'status' => 'approved',
            'barcode_token' => Str::random(64),
            'barcode_expires_at' => now()->addDay(),
            'reviewed_at' => now(),
        ], $attributes));
    }

    private function workPermit(array $attributes = []): WorkPermit
    {
        return WorkPermit::query()->create(array_merge([
            'permit_kind' => 'work',
            'contractor_name' => 'Kontraktor Security',
            'tenant_name' => 'Tenant Security',
            'applicant_name' => 'Penanggung Jawab',
            'applicant_phone' => '081234567890',
            'applicant_email' => 'security-work@example.test',
            'work_location' => 'Unit GF-12',
            'work_category' => 'other',
            'assigned_division' => 'MEP',
            'work_type' => 'Perbaikan instalasi',
            'work_schedule' => 'inside_store',
            'work_schedules' => ['inside_store'],
            'event_requirements' => [],
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'needs_water' => false,
            'security_deposit' => false,
            'deposit_required' => false,
            'id_doc_type' => 'ktp',
            'id_doc_path' => 'permits/work/id-docs/security-test.jpg',
            'status' => 'approved',
            'reviewed_at' => now(),
        ], $attributes));
    }
}
